<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasActiveAccess();
    }

    public function view(User $user, Branch $branch): bool
    {
        return $user->canAccessBranch($branch);
    }

    public function create(User $user): bool
    {
        return $user->canManageBranches();
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->canManageBranches() && $user->belongsToTenant($branch->tenant_id);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return false;
    }
}
