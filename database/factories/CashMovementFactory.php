<?php

namespace Database\Factories;

use App\Enums\CashMovementDirection;
use App\Models\CashMovement;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashMovement>
 */
class CashMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shift_id' => Shift::factory(),
            'tenant_id' => fn (array $attributes) => Shift::withoutTenantScope()->findOrFail($attributes['shift_id'])->tenant_id,
            'user_id' => fn (array $attributes) => Shift::withoutTenantScope()->findOrFail($attributes['shift_id'])->user_id,
            'direction' => CashMovementDirection::In,
            'amount_paisa' => 5_000,
            'reason' => 'Drawer float top-up',
        ];
    }

    public function forShift(Shift $shift): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $shift->tenant_id,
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

    public function cashIn(int $amountPaisa, string $reason = 'Cash in'): static
    {
        return $this->state(fn (): array => [
            'direction' => CashMovementDirection::In,
            'amount_paisa' => $amountPaisa,
            'reason' => $reason,
        ]);
    }

    public function cashOut(int $amountPaisa, string $reason = 'Cash out'): static
    {
        return $this->state(fn (): array => [
            'direction' => CashMovementDirection::Out,
            'amount_paisa' => $amountPaisa,
            'reason' => $reason,
        ]);
    }
}
