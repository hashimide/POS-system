<?php

namespace Database\Factories;

use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Scopes\TenantScope;
use App\Models\VariantPack;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SaleItem>
 */
class SaleItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sale_id' => Sale::factory(),
            'tenant_id' => fn (array $attributes) => Sale::withoutTenantScope()->findOrFail($attributes['sale_id'])->tenant_id,
            'variant_pack_id' => fn (array $attributes) => VariantPack::factory()->forTenant($attributes['tenant_id']),
            'variant_id' => fn (array $attributes) => VariantPack::withoutTenantScope()->findOrFail($attributes['variant_pack_id'])->variant_id,
            'product_name' => 'Pencil',
            'variant_name' => 'HB',
            'pack_name' => 'Single',
            'base_quantity_per_pack' => '1.000',
            'quantity' => '1.000',
            'unit_price_paisa' => 10_000,
            'unit_cost' => '7.5000',
            'discount_paisa' => 0,
            'tax_paisa' => 0,
            'line_total_paisa' => 10_000,
        ];
    }

    public function forSale(Sale $sale): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $sale->tenant_id,
            'sale_id' => $sale->getKey(),
        ]);
    }

    public function forPack(VariantPack $pack): static
    {
        return $this->state(function () use ($pack): array {
            $variant = ProductVariant::withoutTenantScope()
                ->with(['product' => fn ($query) => $query->withoutGlobalScope(TenantScope::class)])
                ->where('tenant_id', $pack->tenant_id)
                ->whereKey($pack->variant_id)
                ->firstOrFail();

            return [
                'tenant_id' => $pack->tenant_id,
                'variant_id' => $pack->variant_id,
                'variant_pack_id' => $pack->getKey(),
                'product_name' => $variant->product->name,
                'variant_name' => $variant->name,
                'pack_name' => $pack->name,
                'base_quantity_per_pack' => $pack->base_quantity,
                'unit_price_paisa' => $pack->price_paisa,
                'line_total_paisa' => $pack->price_paisa,
            ];
        });
    }
}
