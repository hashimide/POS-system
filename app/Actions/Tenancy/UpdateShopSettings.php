<?php

namespace App\Actions\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class UpdateShopSettings
{
    /**
     * Update the shop's editable settings (name only; tenant status is never modified here).
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, Tenant $tenant, array $input): Tenant
    {
        Gate::forUser($actor)->authorize('update', $tenant);

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
        ])->validate();

        $tenant->name = $validated['name'];
        $tenant->save();

        return $tenant->refresh();
    }
}
