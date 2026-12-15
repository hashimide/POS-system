<?php

namespace App\Actions\Staff;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UpdateStaffUser
{
    /**
     * Update an existing staff user within the actor's tenant.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, User $target, array $input): User
    {
        Gate::forUser($actor)->authorize('update', $target);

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
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($target->getKey()),
            ],
            'role' => ['required', Rule::enum(UserRole::class)],
            'branch_id' => ['nullable', 'integer'],
            'password' => ['nullable', 'string', Password::defaults()],
        ])->validate();

        $newRole = UserRole::from($validated['role']);
        $branchProvided = array_key_exists('branch_id', $validated);
        $providedBranchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;

        return DB::transaction(function () use ($actor, $target, $validated, $newRole, $branchProvided, $providedBranchId): User {
            $lockedUsers = User::withoutTenantScope()
                ->where('tenant_id', $actor->tenant_id)
                ->where(function (Builder $query) use ($target): void {
                    $query->whereKey($target->getKey())
                        ->orWhere(function (Builder $ownerQuery): void {
                            $ownerQuery
                                ->where('role', UserRole::ShopOwner->value)
                                ->where('is_active', true);
                        });
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /** @var User $freshTarget */
            $freshTarget = $lockedUsers->firstWhere('id', $target->getKey()) ?? abort(404);

            $branchId = $branchProvided ? $providedBranchId : $freshTarget->branch_id;

            if ($newRole->requiresBranch() && $branchId === null) {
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

            $lockedActiveOwners = $lockedUsers->filter(
                fn (User $user): bool => $user->role === UserRole::ShopOwner && $user->isActive()
            );

            $targetIsActiveOwner = $lockedActiveOwners->contains('id', $freshTarget->getKey());

            if ($targetIsActiveOwner && $newRole !== UserRole::ShopOwner && $lockedActiveOwners->count() < 2) {
                throw ValidationException::withMessages([
                    'role' => __('messages.cannot_remove_last_owner'),
                ]);
            }

            $freshTarget->name = $validated['name'];
            $freshTarget->email = $validated['email'];
            $freshTarget->role = $newRole;
            $freshTarget->branch_id = $branchId;

            if (isset($validated['password']) && $validated['password'] !== '') {
                $freshTarget->password = $validated['password'];
            }

            $freshTarget->save();

            return $freshTarget->refresh();
        });
    }
}
