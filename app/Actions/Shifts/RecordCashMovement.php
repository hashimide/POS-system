<?php

namespace App\Actions\Shifts;

use App\Enums\CashMovementDirection;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Shift;
use App\Models\User;
use App\Support\Money;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class RecordCashMovement
{
    /**
     * Append an immutable mid-shift cash-in or cash-out drawer movement on an open shift.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, Shift $shift, array $input): CashMovement
    {
        Gate::forUser($actor)->authorize('view', $shift);

        $direction = $this->parseDirection($input['direction'] ?? null);
        $amountPaisa = $this->parseAmount($input['amount_paisa'] ?? null);

        $normalized = $input;

        if (is_string($normalized['reason'] ?? null)) {
            $normalized['reason'] = trim($normalized['reason']);
        }

        $validated = Validator::make($normalized, [
            'reason' => ['required', 'string', 'min:1'],
        ], [
            'reason.required' => __('messages.cash_movement_reason_required'),
            'reason.string' => __('messages.cash_movement_reason_required'),
            'reason.min' => __('messages.cash_movement_reason_required'),
        ])->validate();

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $shift, $direction, $amountPaisa, $validated): CashMovement {
            return DB::transaction(function () use ($actor, $shift, $direction, $amountPaisa, $validated): CashMovement {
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

                Gate::forUser($freshActor)->authorize('recordCashMovement', $lockedShift);
                Gate::forUser($freshActor)->authorize('create', [CashMovement::class, $lockedShift]);

                $branch = Branch::withoutTenantScope()
                    ->where('tenant_id', $lockedShift->tenant_id)
                    ->whereKey($lockedShift->branch_id)
                    ->firstOrFail();

                if (! $branch->is_active) {
                    throw ValidationException::withMessages([
                        'branch_id' => __('messages.branch_inactive'),
                    ]);
                }

                $movement = new CashMovement;
                $movement->tenant_id = $lockedShift->tenant_id;
                $movement->shift_id = $lockedShift->getKey();
                $movement->direction = $direction;
                $movement->amount_paisa = $amountPaisa;
                $movement->reason = $validated['reason'];
                $movement->user_id = $freshActor->getKey();
                $movement->save();

                return $movement->refresh();
            });
        });
    }

    private function parseDirection(mixed $value): CashMovementDirection
    {
        if ($value instanceof CashMovementDirection) {
            return $value;
        }

        if (is_string($value)) {
            $direction = CashMovementDirection::tryFrom($value);

            if ($direction !== null) {
                return $direction;
            }
        }

        throw ValidationException::withMessages([
            'direction' => __('messages.cash_movement_direction_invalid'),
        ]);
    }

    private function parseAmount(mixed $value): int
    {
        try {
            return Money::parseWholePaisa($value, allowZero: false, allowNegative: false);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'amount_paisa' => __('messages.cash_movement_amount_invalid'),
            ]);
        }
    }
}
