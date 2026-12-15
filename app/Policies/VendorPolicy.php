<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vendor;

class VendorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageVendors();
    }

    public function view(User $user, Vendor $vendor): bool
    {
        return $user->canManageVendors() && $user->belongsToTenant($vendor->tenant_id);
    }

    public function create(User $user): bool
    {
        return $user->canManageVendors();
    }

    public function update(User $user, Vendor $vendor): bool
    {
        return $user->canManageVendors() && $user->belongsToTenant($vendor->tenant_id);
    }

    public function delete(User $user, Vendor $vendor): bool
    {
        return false;
    }
}
