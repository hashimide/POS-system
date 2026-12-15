<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\User;

class BranchStockPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageStock() && $user->canViewCostsAndProfit();
    }

    public function view(User $user, BranchStock $branchStock): bool
    {
        return $user->canManageStock()
            && $user->canViewCostsAndProfit()
            && $user->belongsToTenant($branchStock->tenant_id)
            && $user->canAccessBranch((int) $branchStock->branch_id);
    }

    public function adjust(User $user, Branch $branch): bool
    {
        return $user->canManageStock() && $user->canAccessBranch($branch);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, BranchStock $branchStock): bool
    {
        return false;
    }

    public function delete(User $user, BranchStock $branchStock): bool
    {
        return false;
    }
}
