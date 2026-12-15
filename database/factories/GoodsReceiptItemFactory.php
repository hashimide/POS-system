<?php

namespace Database\Factories;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\VariantPack;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GoodsReceiptItem>
 */
class GoodsReceiptItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'goods_receipt_id' => fn (array $attributes) => GoodsReceipt::factory()->forTenant($attributes['tenant_id']),
            'variant_id' => fn (array $attributes) => ProductVariant::factory()->forTenant($attributes['tenant_id']),
            'variant_pack_id' => fn (array $attributes) => VariantPack::factory()->state([
                'tenant_id' => $attributes['tenant_id'],
                'variant_id' => $attributes['variant_id'],
            ]),
            'quantity' => '1.000',
            'base_quantity_per_pack' => '1.000',
            'unit_cost' => '10.0000',
            'line_total_paisa' => 1000,
        ];
    }

    public function forTenant(Tenant|int $tenant): static
    {
        $tenantId = $tenant instanceof Tenant ? $tenant->getKey() : $tenant;

        return $this->state(fn (): array => [
            'tenant_id' => $tenantId,
        ]);
    }

    public function forGoodsReceipt(GoodsReceipt $goodsReceipt): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $goodsReceipt->tenant_id,
            'goods_receipt_id' => $goodsReceipt->getKey(),
        ]);
    }

    public function forPack(VariantPack $pack): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $pack->tenant_id,
            'variant_id' => $pack->variant_id,
            'variant_pack_id' => $pack->getKey(),
            'base_quantity_per_pack' => (string) $pack->base_quantity,
        ]);
    }
}
