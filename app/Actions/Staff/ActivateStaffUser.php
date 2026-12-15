<?php

namespace App\Actions\Staff;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ActivateStaffUser
{
    /**
     * Reactivate a previously deactivated staff account within the actor's tenant.
     */
    public function execute(User $actor, User $target): User
    {
        Gate::forUser($actor)->authorize('activate', $target);

        return DB::transaction(function () use ($actor, $target): User {
            /** @var User $freshTarget */
            $freshTarget = User::withoutTenantScope()
                ->where('tenant_id', $actor->tenant_id)
                ->whereKey($target->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $freshTarget->is_active = true;
            $freshTarget->save();

            return $freshTarget->refresh();
        });
    }
}
