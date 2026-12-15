<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\GoodsReceipt;
use App\Models\User;

class GoodsReceiptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageStock();
    }

    public function view(User $user, GoodsReceipt $goodsReceipt): bool
    {
        return $user->canManageStock()
            && $user->belongsToTenant($goodsReceipt->tenant_id)
            && $user->canAccessBranch((int) $goodsReceipt->branch_id);
    }

    public function create(User $user, ?Branch $branch = null): bool
    {
        if (! $user->canManageStock()) {
            return false;
        }

        if ($branch !== null) {
            return $user->canAccessBranch($branch);
        }

        return true;
    }

    public function update(User $user, GoodsReceipt $goodsReceipt): bool
    {
        return $goodsReceipt->isDraft()
            && $user->canManageStock()
            && $user->belongsToTenant($goodsReceipt->tenant_id)
            && $user->canAccessBranch((int) $goodsReceipt->branch_id);
    }

    public function delete(User $user, GoodsReceipt $goodsReceipt): bool
    {
        return $goodsReceipt->isDraft()
            && $user->canManageStock()
            && $user->belongsToTenant($goodsReceipt->tenant_id)
            && $user->canAccessBranch((int) $goodsReceipt->branch_id);
    }

    public function post(User $user, GoodsReceipt $goodsReceipt): bool
    {
        return $goodsReceipt->isDraft()
            && $user->canManageStock()
            && $user->belongsToTenant($goodsReceipt->tenant_id)
            && $user->canAccessBranch((int) $goodsReceipt->branch_id);
    }
}
