<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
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
            'user_id' => fn (array $attributes) => User::factory()
                ->forTenant($attributes['tenant_id'])
                ->cashier(Branch::withoutTenantScope()->findOrFail($attributes['branch_id'])),
            'closed_by' => null,
            'opened_at' => now(),
            'closed_at' => null,
            'opening_cash_paisa' => 10_000,
            'expected_cash_paisa' => null,
            'counted_cash_paisa' => null,
            'note' => null,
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

    public function forUser(User $user): static
    {
        return $this->state(function (array $attributes) use ($user): array {
            $state = [
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->getKey(),
            ];

            if ($user->branch_id !== null) {
                $state['branch_id'] = $user->branch_id;
            }

            return $state;
        });
    }

    public function closed(
        User $closedBy,
        int $expectedCashPaisa = 10_000,
        int $countedCashPaisa = 10_000,
        ?CarbonInterface $closedAt = null,
    ): static {
        return $this->state(fn (array $attributes): array => [
            'tenant_id' => $closedBy->tenant_id,
            'closed_by' => $closedBy->getKey(),
            'closed_at' => $closedAt ?? now(),
            'expected_cash_paisa' => $expectedCashPaisa,
            'counted_cash_paisa' => $countedCashPaisa,
        ]);
    }
}
