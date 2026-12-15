<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasActiveAccess();
    }

    public function view(User $user, Category $category): bool
    {
        return $user->hasActiveAccess() && $user->belongsToTenant($category->tenant_id);
    }

    public function create(User $user): bool
    {
        return $user->canManageCatalog();
    }

    public function update(User $user, Category $category): bool
    {
        return $user->canManageCatalog() && $user->belongsToTenant($category->tenant_id);
    }

    public function delete(User $user, Category $category): bool
    {
        return false;
    }
}
