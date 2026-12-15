<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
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
            'product_id' => fn (array $attributes) => Product::factory()->forTenant($attributes['tenant_id']),
            'unit_id' => fn (array $attributes) => Unit::factory()->forTenant($attributes['tenant_id']),
            'name' => 'Default',
            'reorder_level' => '0.000',
            'is_active' => true,
        ];
    }

    public function forTenant(Tenant|int $tenant): static
    {
        $tenantId = $tenant instanceof Tenant ? $tenant->getKey() : $tenant;

        return $this->state(fn (): array => [
            'tenant_id' => $tenantId,
        ]);
    }

    public function forProduct(Product $product): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $product->tenant_id,
            'product_id' => $product->getKey(),
        ]);
    }

    public function forUnit(Unit $unit): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $unit->tenant_id,
            'unit_id' => $unit->getKey(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
