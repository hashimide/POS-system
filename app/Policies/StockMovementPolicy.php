<?php

namespace App\Policies;

use App\Models\StockMovement;
use App\Models\User;

class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageStock();
    }

    public function view(User $user, StockMovement $stockMovement): bool
    {
        return $user->canManageStock()
            && $user->belongsToTenant($stockMovement->tenant_id)
            && $user->canAccessBranch((int) $stockMovement->branch_id);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, StockMovement $stockMovement): bool
    {
        return false;
    }

    public function delete(User $user, StockMovement $stockMovement): bool
    {
        return false;
    }
}
