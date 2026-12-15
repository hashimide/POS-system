<?php

namespace App\Policies;

use App\Models\CashMovement;
use App\Models\Shift;
use App\Models\User;

class CashMovementPolicy
{
    public function __construct(
        private readonly ShiftPolicy $shiftPolicy = new ShiftPolicy,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->canManageOwnShift();
    }

    public function view(User $user, CashMovement $cashMovement): bool
    {
        if (! $user->canManageOwnShift() || ! $user->belongsToTenant($cashMovement->tenant_id)) {
            return false;
        }

        $shift = $this->resolveParentShift($cashMovement);

        if ($shift === null) {
            return false;
        }

        return $this->shiftPolicy->view($user, $shift);
    }

    public function create(User $user, ?Shift $shift = null): bool
    {
        if (! $user->canManageOwnShift()) {
            return false;
        }

        if ($shift !== null) {
            return $this->shiftPolicy->recordCashMovement($user, $shift);
        }

        return true;
    }

    public function update(User $user, CashMovement $cashMovement): bool
    {
        return false;
    }

    public function delete(User $user, CashMovement $cashMovement): bool
    {
        return false;
    }

    private function resolveParentShift(CashMovement $cashMovement): ?Shift
    {
        if ($cashMovement->relationLoaded('shift')) {
            $loaded = $cashMovement->getRelation('shift');

            if ($loaded instanceof Shift
                && (int) $loaded->tenant_id === (int) $cashMovement->tenant_id
                && (int) $loaded->getKey() === (int) $cashMovement->shift_id) {
                return $loaded;
            }
        }

        return Shift::withoutTenantScope()
            ->where('tenant_id', $cashMovement->tenant_id)
            ->whereKey($cashMovement->shift_id)
            ->first();
    }
}
