<?php

namespace App\Actions\Branches;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class UpdateBranch
{
    /**
     * Update an existing branch inside the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, Branch $branch, array $input): Branch
    {
        Gate::forUser($actor)->authorize('update', $branch);

        $validated = Validator::make($input, [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('branches', 'name')
                    ->where('tenant_id', $actor->tenant_id)
                    ->ignore($branch->getKey()),
            ],
            'address' => ['nullable', 'string'],
            'timezone' => ['nullable', 'string', 'max:64', 'timezone:all'],
            'receipt_header' => ['nullable', 'string'],
            'receipt_footer' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ])->validate();

        $branch->name = $validated['name'];

        if (array_key_exists('address', $validated)) {
            $branch->address = $validated['address'];
        }

        if (array_key_exists('timezone', $validated) && $validated['timezone'] !== null && $validated['timezone'] !== '') {
            $branch->timezone = $validated['timezone'];
        }

        if (array_key_exists('receipt_header', $validated)) {
            $branch->receipt_header = $validated['receipt_header'];
        }

        if (array_key_exists('receipt_footer', $validated)) {
            $branch->receipt_footer = $validated['receipt_footer'];
        }

        if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
            $branch->is_active = (bool) $validated['is_active'];
        }

        $branch->save();

        return $branch->refresh();
    }
}
