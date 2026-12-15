<?php

namespace App\Actions\Staff;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeactivateStaffUser
{
    /**
     * Deactivate a staff account, clear its remember token, and purge active sessions.
     */
    public function execute(User $actor, User $target): User
    {
        Gate::forUser($actor)->authorize('deactivate', $target);

        return DB::transaction(function () use ($actor, $target): User {
            $lockedActiveOwners = User::withoutTenantScope()
                ->where('tenant_id', $actor->tenant_id)
                ->where('role', UserRole::ShopOwner->value)
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $targetIsActiveOwner = $lockedActiveOwners->contains('id', $target->getKey());

            if ($targetIsActiveOwner && $lockedActiveOwners->count() < 2) {
                throw ValidationException::withMessages([
                    'user' => __('messages.cannot_remove_last_owner'),
                ]);
            }

            $target->is_active = false;
            $target->setRememberToken(null);
            $target->save();

            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $target->getKey())
                ->delete();

            return $target->refresh();
        });
    }
}
