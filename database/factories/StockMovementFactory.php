<?php

namespace Database\Factories;

use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\GoodsReceipt;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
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
            'type' => StockMovementType::Adjustment,
            'quantity' => '1.000',
            'reference_type' => null,
            'reference_id' => null,
            'user_id' => fn (array $attributes) => User::factory()->state([
                'tenant_id' => $attributes['tenant_id'],
                'branch_id' => null,
            ]),
            'note' => 'Initial stock adjustment',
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

    public function forUser(User $user): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->getKey(),
        ]);
    }

    public function grn(GoodsReceipt $goodsReceipt): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $goodsReceipt->tenant_id,
            'branch_id' => $goodsReceipt->branch_id,
            'type' => StockMovementType::Grn,
            'reference_type' => 'goods_receipt',
            'reference_id' => $goodsReceipt->getKey(),
            'note' => null,
        ]);
    }

    public function adjustment(string $quantity, string $note): static
    {
        return $this->state(fn (): array => [
            'type' => StockMovementType::Adjustment,
            'quantity' => $quantity,
            'reference_type' => null,
            'reference_id' => null,
            'note' => $note,
        ]);
    }
}
