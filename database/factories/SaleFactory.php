<?php

namespace Database\Factories;

use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $sequence = $this->faker->unique()->numberBetween(1, 999_999);

        return [
            'shift_id' => Shift::factory(),
            'tenant_id' => fn (array $attributes) => Shift::withoutTenantScope()->findOrFail($attributes['shift_id'])->tenant_id,
            'branch_id' => fn (array $attributes) => Shift::withoutTenantScope()->findOrFail($attributes['shift_id'])->branch_id,
            'user_id' => fn (array $attributes) => Shift::withoutTenantScope()->findOrFail($attributes['shift_id'])->user_id,
            'receipt_no' => 'RCP-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT),
            'subtotal_paisa' => 10_000,
            'discount_paisa' => 0,
            'tax_paisa' => 0,
            'rounding_paisa' => 0,
            'total_paisa' => 10_000,
            'idempotency_key' => 'sale-'.Str::uuid()->toString(),
            'request_fingerprint' => hash('sha256', Str::uuid()->toString()),
        ];
    }

    public function forShift(Shift $shift): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $shift->tenant_id,
            'branch_id' => $shift->branch_id,
            'shift_id' => $shift->getKey(),
            'user_id' => $shift->user_id,
        ]);
    }

    public function forUser(User $user): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->getKey(),
        ]);
    }
}
