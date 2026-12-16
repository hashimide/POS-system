<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\Sale;
use App\Models\User;

class PaymentPolicy
{
    public function __construct(
        private readonly SalePolicy $salePolicy = new SalePolicy,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->canSell();
    }

    public function view(User $user, Payment $payment): bool
    {
        if (! $user->canSell() || ! $user->belongsToTenant($payment->tenant_id)) {
            return false;
        }

        $sale = $this->resolveParentSale($payment);

        if ($sale === null) {
            return false;
        }

        return $this->salePolicy->view($user, $sale);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Payment $payment): bool
    {
        return false;
    }

    public function delete(User $user, Payment $payment): bool
    {
        return false;
    }

    private function resolveParentSale(Payment $payment): ?Sale
    {
        if ($payment->relationLoaded('sale')) {
            $loaded = $payment->getRelation('sale');

            if ($loaded instanceof Sale
                && (int) $loaded->tenant_id === (int) $payment->tenant_id
                && (int) $loaded->getKey() === (int) $payment->sale_id) {
                return $loaded;
            }
        }

        return Sale::withoutTenantScope()
            ->where('tenant_id', $payment->tenant_id)
            ->whereKey($payment->sale_id)
            ->first();
    }
}
