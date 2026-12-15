<?php

namespace App\Policies;

use App\Models\ProductVariant;
use App\Models\User;

class ProductVariantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasActiveAccess();
    }

    public function view(User $user, ProductVariant $variant): bool
    {
        return $user->hasActiveAccess() && $user->belongsToTenant($variant->tenant_id);
    }

    public function create(User $user): bool
    {
        return $user->canManageCatalog();
    }

    public function update(User $user, ProductVariant $variant): bool
    {
        return $user->canManageCatalog() && $user->belongsToTenant($variant->tenant_id);
    }

    public function delete(User $user, ProductVariant $variant): bool
    {
        return false;
    }
}
