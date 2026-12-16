<?php

namespace App\Actions\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class UpdateShopSettings
{
    /**
     * Update the shop's editable settings (name and optional cashier discount cap; tenant status is never modified here).
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, Tenant $tenant, array $input): Tenant
    {
        Gate::forUser($actor)->authorize('update', $tenant);

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'cashier_max_discount_bps' => [
                'sometimes',
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_bool($value) || is_float($value)) {
                        $fail(__('validation.integer', ['attribute' => $attribute]));
                    }
                },
                'integer',
                'min:0',
                'max:10000',
            ],
        ])->validate();

        $tenant->name = $validated['name'];

        if (array_key_exists('cashier_max_discount_bps', $validated)) {
            $tenant->cashier_max_discount_bps = (int) $validated['cashier_max_discount_bps'];
        }

        $tenant->save();

        return $tenant->refresh();
    }
}
