<?php

namespace App\Actions\Staff;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ActivateStaffUser
{
    /**
     * Reactivate a previously deactivated staff account within the actor's tenant.
     */
    public function execute(User $actor, User $target): User
    {
        Gate::forUser($actor)->authorize('activate', $target);

        $target->is_active = true;
        $target->save();

        return $target->refresh();
    }
}
