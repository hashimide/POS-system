<?php

namespace App\Actions\Shifts;

use App\Models\Branch;
use App\Models\Shift;
use App\Models\User;
use App\Support\Money;
use App\Support\TenantContext;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class OpenShift
{
    /**
     * Open a new cash drawer shift for the authenticated staff member (max one open shift per user).
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, array $input): Shift
    {
        Gate::forUser($actor)->authorize('create', Shift::class);

        $normalized = $input;

        if (is_string($normalized['note'] ?? null)) {
            $trimmedNote = trim($normalized['note']);
            $normalized['note'] = $trimmedNote === '' ? null : $trimmedNote;
        }

        $validated = Validator::make($normalized, [
            'branch_id' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_bool($value) || is_float($value)) {
                        $fail(__('validation.integer', ['attribute' => $attribute]));
                    }
                },
                'integer',
                'min:1',
            ],
            'note' => ['nullable', 'string'],
        ])->validate();

        $openingCashPaisa = $this->parseOpeningCash($input['opening_cash_paisa'] ?? null);

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $validated, $openingCashPaisa): Shift {
            return DB::transaction(function () use ($actor, $validated, $openingCashPaisa): Shift {
                $lockedActor = User::withoutTenantScope()
                    ->with('tenant')
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($actor->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                Gate::forUser($lockedActor)->authorize('create', Shift::class);

                $branch = Branch::withoutTenantScope()
                    ->where('tenant_id', $lockedActor->tenant_id)
                    ->whereKey((int) $validated['branch_id'])
                    ->first();

                if ($branch === null) {
                    throw ValidationException::withMessages([
                        'branch_id' => __('messages.invalid_branch_for_tenant'),
                    ]);
                }

                Gate::forUser($lockedActor)->authorize('create', [Shift::class, $branch]);

                if (! $branch->is_active) {
                    throw ValidationException::withMessages([
                        'branch_id' => __('messages.branch_inactive'),
                    ]);
                }

                $hasOpenShift = Shift::withoutTenantScope()
                    ->where('tenant_id', $lockedActor->tenant_id)
                    ->where('user_id', $lockedActor->getKey())
                    ->whereNull('closed_at')
                    ->exists();

                if ($hasOpenShift) {
                    throw ValidationException::withMessages([
                        'shift' => __('messages.shift_already_open'),
                    ]);
                }

                $shift = new Shift;
                $shift->tenant_id = $lockedActor->tenant_id;
                $shift->branch_id = $branch->getKey();
                $shift->user_id = $lockedActor->getKey();
                $shift->opened_at = now();
                $shift->opening_cash_paisa = $openingCashPaisa;
                $shift->note = $validated['note'] ?? null;

                try {
                    $shift->save();
                } catch (QueryException $exception) {
                    if ($this->isOneOpenShiftConstraintViolation($exception)) {
                        throw ValidationException::withMessages([
                            'shift' => __('messages.shift_already_open'),
                        ]);
                    }

                    throw $exception;
                }

                return $shift->refresh();
            });
        });
    }

    private function parseOpeningCash(mixed $value): int
    {
        try {
            return Money::parseWholePaisa($value, allowZero: true, allowNegative: false);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'opening_cash_paisa' => __('messages.opening_cash_invalid'),
            ]);
        }
    }

    private function isOneOpenShiftConstraintViolation(QueryException $exception): bool
    {
        return (string) $exception->getCode() === '23505'
            && str_contains($exception->getMessage(), 'shifts_one_open_per_user_unique');
    }
}
