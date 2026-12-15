<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\Shift;
use App\Models\User;

class ShiftPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageOwnShift();
    }

    public function view(User $user, Shift $shift): bool
    {
        if (! $user->canManageOwnShift()
            || ! $user->belongsToTenant($shift->tenant_id)
            || ! $user->canAccessBranch((int) $shift->branch_id)) {
            return false;
        }

        if ($user->isOwner() || $user->isManager()) {
            return true;
        }

        return (int) $shift->user_id === (int) $user->getKey();
    }

    public function create(User $user, ?Branch $branch = null): bool
    {
        if (! $user->canManageOwnShift()) {
            return false;
        }

        if ($branch !== null) {
            return $user->canAccessBranch($branch);
        }

        return true;
    }

    public function recordCashMovement(User $user, Shift $shift): bool
    {
        return $shift->isOpen() && $this->view($user, $shift);
    }

    public function close(User $user, Shift $shift): bool
    {
        return $shift->isOpen() && $this->view($user, $shift);
    }

    public function update(User $user, Shift $shift): bool
    {
        return false;
    }

    public function delete(User $user, Shift $shift): bool
    {
        return false;
    }
}
