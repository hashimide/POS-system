<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\ProductVariant;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BranchStock>
 */
class BranchStockFactory extends Factory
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
            'branch_id' => fn (array $attributes) => Branch::factory()->forTenant($attributes['tenant_id']),
            'variant_id' => fn (array $attributes) => ProductVariant::factory()->forTenant($attributes['tenant_id']),
            'quantity' => '0.000',
            'average_cost' => '0.0000',
        ];
    }

    public function forTenant(Tenant|int $tenant): static
    {
        $tenantId = $tenant instanceof Tenant ? $tenant->getKey() : $tenant;

        return $this->state(fn (): array => [
            'tenant_id' => $tenantId,
        ]);
    }

    public function forBranch(Branch $branch): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $branch->tenant_id,
            'branch_id' => $branch->getKey(),
        ]);
    }

    public function forVariant(ProductVariant $variant): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $variant->tenant_id,
            'variant_id' => $variant->getKey(),
        ]);
    }
}
