<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasActiveAccess();
    }

    public function view(User $user, Product $product): bool
    {
        return $user->hasActiveAccess() && $user->belongsToTenant($product->tenant_id);
    }

    public function create(User $user): bool
    {
        return $user->canManageCatalog();
    }

    public function update(User $user, Product $product): bool
    {
        return $user->canManageCatalog() && $user->belongsToTenant($product->tenant_id);
    }

    public function delete(User $user, Product $product): bool
    {
        return false;
    }
}
