<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;

class TenantPolicy
{
    public function view(User $user, Tenant $tenant): bool
    {
        return $user->isActive() && $user->belongsToTenant($tenant);
    }

    public function update(User $user, Tenant $tenant): bool
    {
        return $user->canManageShopSettings() && $user->belongsToTenant($tenant);
    }

    public function delete(User $user, Tenant $tenant): bool
    {
        return false;
    }
}
