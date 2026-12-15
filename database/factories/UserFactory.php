<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'branch_id' => null,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::ShopOwner,
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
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

    public function owner(): static
    {
        return $this->state(fn (): array => [
            'role' => UserRole::ShopOwner,
            'branch_id' => null,
        ]);
    }

    public function manager(?Branch $branch = null): static
    {
        return $this->branchScopedRole(UserRole::Manager, $branch);
    }

    public function cashier(?Branch $branch = null): static
    {
        return $this->branchScopedRole(UserRole::Cashier, $branch);
    }

    public function active(): static
    {
        return $this->state(fn (): array => [
            'is_active' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }

    private function branchScopedRole(UserRole $role, ?Branch $branch): static
    {
        return $this->state(function (array $attributes) use ($role, $branch): array {
            if ($branch !== null) {
                return [
                    'tenant_id' => $branch->tenant_id,
                    'branch_id' => $branch->getKey(),
                    'role' => $role,
                ];
            }

            if (! empty($attributes['branch_id'])) {
                return [
                    'role' => $role,
                ];
            }

            $tenantId = $attributes['tenant_id'] instanceof Factory
                ? $attributes['tenant_id']->create()->getKey()
                : $attributes['tenant_id'];

            $createdBranch = Branch::factory()->forTenant($tenantId)->create();

            return [
                'tenant_id' => $tenantId,
                'branch_id' => $createdBranch->getKey(),
                'role' => $role,
            ];
        });
    }
}
