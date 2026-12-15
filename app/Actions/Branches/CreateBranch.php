<?php

namespace App\Actions\Branches;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreateBranch
{
    /**
     * Create a new branch inside the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, array $input): Branch
    {
        Gate::forUser($actor)->authorize('create', Branch::class);

        $validated = Validator::make($input, [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('branches', 'name')->where('tenant_id', $actor->tenant_id),
            ],
            'address' => ['nullable', 'string'],
            'timezone' => ['nullable', 'string', 'max:64', 'timezone:all'],
            'receipt_header' => ['nullable', 'string'],
            'receipt_footer' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ])->validate();

        $branch = new Branch;
        $branch->tenant_id = $actor->tenant_id;
        $branch->name = $validated['name'];
        $branch->address = $validated['address'] ?? null;
        $branch->timezone = ($validated['timezone'] ?? null) ?: 'Asia/Karachi';
        $branch->receipt_header = $validated['receipt_header'] ?? null;
        $branch->receipt_footer = $validated['receipt_footer'] ?? null;
        $branch->is_active = (bool) ($validated['is_active'] ?? true);
        $branch->save();

        return $branch->refresh();
    }
}
