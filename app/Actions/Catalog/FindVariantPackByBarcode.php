<?php

namespace App\Actions\Catalog;

use App\Models\User;
use App\Models\VariantPack;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Gate;

class FindVariantPackByBarcode
{
    /**
     * Find a variant pack by barcode inside the actor's tenant.
     */
    public function execute(User $actor, string $barcode, bool $onlyActive = true): ?VariantPack
    {
        Gate::forUser($actor)->authorize('viewAny', VariantPack::class);

        $trimmed = trim($barcode);

        if ($trimmed === '') {
            return null;
        }

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use ($actor, $trimmed, $onlyActive): ?VariantPack {
            $query = VariantPack::query()
                ->where('tenant_id', $actor->tenant_id)
                ->whereNotNull('barcode')
                ->whereRaw('lower(barcode) = ?', [mb_strtolower($trimmed, 'UTF-8')])
                ->with(['variant.product', 'variant.unit']);

            if ($onlyActive) {
                $query
                    ->where('is_active', true)
                    ->whereHas('variant', function ($variantQuery): void {
                        $variantQuery
                            ->where('is_active', true)
                            ->whereHas('product', function ($productQuery): void {
                                $productQuery->where('is_active', true);
                            });
                    });
            }

            return $query->first();
        });
    }
}
