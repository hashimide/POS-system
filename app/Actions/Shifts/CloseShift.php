<?php

namespace App\Actions\Shifts;

use App\Enums\CashMovementDirection;
use App\Models\Shift;
use App\Models\User;
use App\Support\Money;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CloseShift
{
    public function __construct(
        private readonly CalculateShiftCashSales $calculateShiftCashSales = new CalculateShiftCashSales,
    ) {}

    /**
     * Atomically reconcile expected cash and close an open shift, locking it permanently.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, Shift $shift, array $input): Shift
    {
        Gate::forUser($actor)->authorize('view', $shift);

        $countedCashPaisa = $this->parseCountedCash($input['counted_cash_paisa'] ?? null);
        $hasNoteKey = array_key_exists('note', $input);
        $normalizedNote = null;

        if ($hasNoteKey) {
            $noteInput = $input['note'];

            if (is_string($noteInput)) {
                $trimmedNote = trim($noteInput);
                $noteInput = $trimmedNote === '' ? null : $trimmedNote;
            }

            $validatedNote = Validator::make(['note' => $noteInput], [
                'note' => ['nullable', 'string'],
            ])->validate();

            $normalizedNote = $validatedNote['note'];
        }

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $shift, $countedCashPaisa, $hasNoteKey, $normalizedNote): Shift {
            return DB::transaction(function () use ($actor, $shift, $countedCashPaisa, $hasNoteKey, $normalizedNote): Shift {
                $lockedShift = Shift::withoutTenantScope()
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($shift->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $freshActor = User::withoutTenantScope()
                    ->with('tenant')
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($actor->getKey())
                    ->firstOrFail();

                Gate::forUser($freshActor)->authorize('view', $lockedShift);

                if ($lockedShift->isClosed()) {
                    throw ValidationException::withMessages([
                        'shift' => __('messages.shift_already_closed'),
                    ]);
                }

                Gate::forUser($freshActor)->authorize('close', $lockedShift);

                $totals = DB::table('cash_movements')
                    ->where('tenant_id', $lockedShift->tenant_id)
                    ->where('shift_id', $lockedShift->getKey())
                    ->selectRaw(
                        'COALESCE(SUM(CASE WHEN direction = ? THEN amount_paisa ELSE 0 END), 0)::text AS cash_in_paisa, '
                        .'COALESCE(SUM(CASE WHEN direction = ? THEN amount_paisa ELSE 0 END), 0)::text AS cash_out_paisa',
                        [CashMovementDirection::In->value, CashMovementDirection::Out->value],
                    )
                    ->first();

                $cashInPaisa = (string) ($totals->cash_in_paisa ?? '0');
                $cashOutPaisa = (string) ($totals->cash_out_paisa ?? '0');
                $cashSalesPaisa = $this->calculateShiftCashSales->execute($lockedShift);

                try {
                    $grossInflow = Money::addExact(
                        $lockedShift->opening_cash_paisa,
                        $cashSalesPaisa,
                        $cashInPaisa,
                    );
                    $expectedCashPaisa = Money::subtractPaisa($grossInflow, $cashOutPaisa);
                } catch (InvalidArgumentException) {
                    throw ValidationException::withMessages([
                        'expected_cash_paisa' => __('messages.expected_cash_overflow'),
                    ]);
                }

                $lockedShift->closed_by = $freshActor->getKey();
                $lockedShift->closed_at = now();
                $lockedShift->expected_cash_paisa = $expectedCashPaisa;
                $lockedShift->counted_cash_paisa = $countedCashPaisa;

                if ($hasNoteKey) {
                    $lockedShift->note = $normalizedNote;
                }

                $lockedShift->save();

                return $lockedShift->refresh()->load('cashMovements');
            });
        });
    }

    private function parseCountedCash(mixed $value): int
    {
        try {
            return Money::parseWholePaisa($value, allowZero: true, allowNegative: false);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'counted_cash_paisa' => __('messages.counted_cash_invalid'),
            ]);
        }
    }
}
