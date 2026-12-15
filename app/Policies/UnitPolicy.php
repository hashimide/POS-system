<?php

namespace App\Policies;

use App\Models\Unit;
use App\Models\User;

class UnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasActiveAccess();
    }

    public function view(User $user, Unit $unit): bool
    {
        return $user->hasActiveAccess() && $user->belongsToTenant($unit->tenant_id);
    }

    public function create(User $user): bool
    {
        return $user->canManageCatalog();
    }

    public function update(User $user, Unit $unit): bool
    {
        return $user->canManageCatalog() && $user->belongsToTenant($unit->tenant_id);
    }

    public function delete(User $user, Unit $unit): bool
    {
        return false;
    }
}
