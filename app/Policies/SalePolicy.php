<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canSell();
    }

    public function view(User $user, Sale $sale): bool
    {
        if (! $user->canSell()
            || $sale->branch_id === null
            || $sale->user_id === null
            || ! $user->belongsToTenant($sale->tenant_id)
            || ! $user->canAccessBranch((int) $sale->branch_id)) {
            return false;
        }

        if ($user->isOwner() || $user->isManager()) {
            return true;
        }

        return (int) $sale->user_id === (int) $user->getKey();
    }

    public function create(User $user, ?Shift $shift = null): bool
    {
        if (! $user->canSell()) {
            return false;
        }

        if ($shift !== null) {
            return $shift->isOpen()
                && $shift->branch_id !== null
                && $shift->user_id !== null
                && $user->belongsToTenant($shift->tenant_id)
                && $user->canAccessBranch((int) $shift->branch_id)
                && (int) $shift->user_id === (int) $user->getKey();
        }

        return true;
    }

    public function viewCost(User $user, Sale $sale): bool
    {
        return $user->canViewCostsAndProfit() && $this->view($user, $sale);
    }

    public function viewReport(User $user, ?Branch $branch = null, ?Shift $shift = null): bool
    {
        if (! $user->canSell()) {
            return false;
        }

        if ($branch !== null) {
            if (! $user->belongsToTenant($branch->tenant_id)
                || ! $user->canAccessBranch((int) $branch->getKey())) {
                return false;
            }
        }

        if ($shift !== null) {
            if ($shift->branch_id === null
                || $shift->user_id === null
                || ! $user->belongsToTenant($shift->tenant_id)
                || ! $user->canAccessBranch((int) $shift->branch_id)) {
                return false;
            }

            if ($branch !== null && (int) $shift->branch_id !== (int) $branch->getKey()) {
                return false;
            }
        }

        if ($user->canViewAllBranchReports()) {
            return true;
        }

        if ($user->canViewBranchReports()) {
            return $user->branch_id !== null;
        }

        return $shift !== null
            && $user->branch_id !== null
            && (int) $shift->user_id === (int) $user->getKey();
    }

    public function viewProfitReport(User $user, ?Branch $branch = null): bool
    {
        if (! $user->canViewCostsAndProfit()) {
            return false;
        }

        if ($branch !== null) {
            return $user->belongsToTenant($branch->tenant_id)
                && $user->canAccessBranch((int) $branch->getKey());
        }

        return $user->canViewAllBranchReports() || $user->branch_id !== null;
    }

    public function update(User $user, Sale $sale): bool
    {
        return false;
    }

    public function delete(User $user, Sale $sale): bool
    {
        return false;
    }
}
