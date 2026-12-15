<?php

namespace App\Actions\Staff;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeactivateStaffUser
{
    /**
     * Deactivate a staff account, clear its remember token, and purge active sessions and reset tokens.
     */
    public function execute(User $actor, User $target): User
    {
        Gate::forUser($actor)->authorize('deactivate', $target);

        return DB::transaction(function () use ($actor, $target): User {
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

            $lockedActiveOwners = $lockedUsers->filter(
                fn (User $user): bool => $user->role === UserRole::ShopOwner && $user->isActive()
            );

            $targetIsActiveOwner = $lockedActiveOwners->contains('id', $freshTarget->getKey());

            if ($targetIsActiveOwner && $lockedActiveOwners->count() < 2) {
                throw ValidationException::withMessages([
                    'user' => __('messages.cannot_remove_last_owner'),
                ]);
            }

            $freshTarget->is_active = false;
            $freshTarget->setRememberToken(null);
            $freshTarget->save();

            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $freshTarget->getKey())
                ->delete();

            DB::table((string) config('auth.passwords.users.table', 'password_reset_tokens'))
                ->where('email', $freshTarget->email)
                ->delete();

            return $freshTarget->refresh();
        });
    }
}
