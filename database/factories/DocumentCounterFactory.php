<?php

namespace Database\Factories;

use App\Enums\DocumentCounterType;
use App\Models\Branch;
use App\Models\DocumentCounter;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentCounter>
 */
class DocumentCounterFactory extends Factory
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
            'type' => DocumentCounterType::Grn,
            'last_number' => 0,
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

    public function forType(DocumentCounterType $type): static
    {
        return $this->state(fn (): array => [
            'type' => $type,
        ]);
    }
}
