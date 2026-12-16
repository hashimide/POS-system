<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canSell();
    }

    public function view(User $user, Sale $sale): bool
    {
        if (! $user->canSell()
            || $sale->branch_id === null
            || $sale->user_id === null
            || ! $user->belongsToTenant($sale->tenant_id)
            || ! $user->canAccessBranch((int) $sale->branch_id)) {
            return false;
        }

        if ($user->isOwner() || $user->isManager()) {
            return true;
        }

        return (int) $sale->user_id === (int) $user->getKey();
    }

    public function create(User $user, ?Shift $shift = null): bool
    {
        if (! $user->canSell()) {
            return false;
        }

        if ($shift !== null) {
            return $shift->isOpen()
                && $shift->branch_id !== null
                && $shift->user_id !== null
                && $user->belongsToTenant($shift->tenant_id)
                && $user->canAccessBranch((int) $shift->branch_id)
                && (int) $shift->user_id === (int) $user->getKey();
        }

        return true;
    }

    public function viewCost(User $user, Sale $sale): bool
    {
        return $user->canViewCostsAndProfit() && $this->view($user, $sale);
    }

    public function update(User $user, Sale $sale): bool
    {
        return false;
    }

    public function delete(User $user, Sale $sale): bool
    {
        return false;
    }
}
