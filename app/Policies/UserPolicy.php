<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageStaff();
    }

    public function view(User $user, User $target): bool
    {
        return $user->hasActiveAccess()
            && $user->belongsToTenant($target->tenant_id)
            && ($user->isOwner() || (int) $user->getKey() === (int) $target->getKey());
    }

    public function create(User $user): bool
    {
        return $user->canManageStaff();
    }

    public function update(User $user, User $target): bool
    {
        return $user->canManageStaff() && $user->belongsToTenant($target->tenant_id);
    }

    public function deactivate(User $user, User $target): bool
    {
        return $user->canManageStaff()
            && $user->belongsToTenant($target->tenant_id)
            && (int) $user->getKey() !== (int) $target->getKey();
    }

    public function activate(User $user, User $target): bool
    {
        return $user->canManageStaff() && $user->belongsToTenant($target->tenant_id);
    }

    public function delete(User $user, User $target): bool
    {
        return false;
    }
}
