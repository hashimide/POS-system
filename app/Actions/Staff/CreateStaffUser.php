<?php

namespace App\Actions\Staff;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class CreateStaffUser
{
    /**
     * Create a new staff user within the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, array $input): User
    {
        Gate::forUser($actor)->authorize('create', User::class);

        $normalized = $input;

        if (isset($normalized['email']) && is_string($normalized['email'])) {
            $normalized['email'] = Str::lower(trim($normalized['email']));
        }

        if (($normalized['role'] ?? null) instanceof UserRole) {
            $normalized['role'] = $normalized['role']->value;
        }

        if (array_key_exists('branch_id', $normalized) && $normalized['branch_id'] === '') {
            $normalized['branch_id'] = null;
        }

        $validated = Validator::make($normalized, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::defaults()],
            'role' => ['required', Rule::enum(UserRole::class)],
            'branch_id' => ['nullable', 'integer'],
        ])->validate();

        $role = UserRole::from($validated['role']);
        $branchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;

        if ($role->requiresBranch() && $branchId === null) {
            throw ValidationException::withMessages([
                'branch_id' => __('messages.branch_required_for_role'),
            ]);
        }

        if ($branchId !== null) {
            $branchExists = Branch::withoutTenantScope()
                ->where('id', $branchId)
                ->where('tenant_id', $actor->tenant_id)
                ->exists();

            if (! $branchExists) {
                throw ValidationException::withMessages([
                    'branch_id' => __('messages.invalid_branch_for_tenant'),
                ]);
            }
        }

        $user = new User;
        $user->tenant_id = $actor->tenant_id;
        $user->branch_id = $branchId;
        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->password = $validated['password'];
        $user->role = $role;
        $user->is_active = true;
        $user->save();

        return $user->refresh();
    }
}
