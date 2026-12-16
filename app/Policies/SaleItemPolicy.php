<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;

class SaleItemPolicy
{
    public function __construct(
        private readonly SalePolicy $salePolicy = new SalePolicy,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->canSell();
    }

    public function view(User $user, SaleItem $saleItem): bool
    {
        if (! $user->canSell() || ! $user->belongsToTenant($saleItem->tenant_id)) {
            return false;
        }

        $sale = $this->resolveParentSale($saleItem);

        if ($sale === null) {
            return false;
        }

        return $this->salePolicy->view($user, $sale);
    }

    public function viewCost(User $user, SaleItem $saleItem): bool
    {
        return $user->canViewCostsAndProfit() && $this->view($user, $saleItem);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, SaleItem $saleItem): bool
    {
        return false;
    }

    public function delete(User $user, SaleItem $saleItem): bool
    {
        return false;
    }

    private function resolveParentSale(SaleItem $saleItem): ?Sale
    {
        if ($saleItem->relationLoaded('sale')) {
            $loaded = $saleItem->getRelation('sale');

            if ($loaded instanceof Sale
                && (int) $loaded->tenant_id === (int) $saleItem->tenant_id
                && (int) $loaded->getKey() === (int) $saleItem->sale_id) {
                return $loaded;
            }
        }

        return Sale::withoutTenantScope()
            ->where('tenant_id', $saleItem->tenant_id)
            ->whereKey($saleItem->sale_id)
            ->first();
    }
}
