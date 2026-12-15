<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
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
            'category_id' => fn (array $attributes) => Category::factory()->forTenant($attributes['tenant_id']),
            'code' => strtoupper(fake()->unique()->bothify('PRD-####')),
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'name_ur' => null,
            'track_stock' => true,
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

    public function forCategory(Category $category): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $category->tenant_id,
            'category_id' => $category->getKey(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
