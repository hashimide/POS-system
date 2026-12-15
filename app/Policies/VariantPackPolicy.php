<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VariantPack;

class VariantPackPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasActiveAccess();
    }

    public function view(User $user, VariantPack $pack): bool
    {
        return $user->hasActiveAccess() && $user->belongsToTenant($pack->tenant_id);
    }

    public function create(User $user): bool
    {
        return $user->canManageCatalog();
    }

    public function update(User $user, VariantPack $pack): bool
    {
        return $user->canManageCatalog() && $user->belongsToTenant($pack->tenant_id);
    }

    public function delete(User $user, VariantPack $pack): bool
    {
        return false;
    }
}
