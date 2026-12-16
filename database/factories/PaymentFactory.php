<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sale_id' => Sale::factory(),
            'tenant_id' => fn (array $attributes) => Sale::withoutTenantScope()->findOrFail($attributes['sale_id'])->tenant_id,
            'method' => PaymentMethod::Cash,
            'amount_paisa' => fn (array $attributes) => Sale::withoutTenantScope()->findOrFail($attributes['sale_id'])->total_paisa,
            'tendered_paisa' => fn (array $attributes) => $attributes['amount_paisa'],
            'change_paisa' => 0,
        ];
    }

    public function forSale(Sale $sale): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $sale->tenant_id,
            'sale_id' => $sale->getKey(),
            'amount_paisa' => $sale->total_paisa,
            'tendered_paisa' => $sale->total_paisa,
            'change_paisa' => 0,
        ]);
    }
}
