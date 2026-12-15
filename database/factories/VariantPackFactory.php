<?php

namespace Database\Factories;

use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\VariantPack;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VariantPack>
 */
class VariantPackFactory extends Factory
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
            'variant_id' => fn (array $attributes) => ProductVariant::factory()->forTenant($attributes['tenant_id']),
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'base_quantity' => '1.000',
            'price_paisa' => 1500,
            'barcode' => null,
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

    public function forVariant(ProductVariant $variant): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $variant->tenant_id,
            'variant_id' => $variant->getKey(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
