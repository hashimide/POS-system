<?php

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;

it('AC9: grants shop_owner all role capabilities across all branches of their own tenant only', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create();
    $branchA2 = Branch::factory()->forTenant($tenantA)->create();
    $branchB1 = Branch::factory()->forTenant($tenantB)->create();

    $owner = User::factory()->forTenant($tenantA)->owner()->active()->create();

    expect(UserRole::ShopOwner->requiresBranch())->toBeFalse()
        ->and($owner->isOwner())->toBeTrue()
        ->and($owner->isManager())->toBeFalse()
        ->and($owner->isCashier())->toBeFalse()
        ->and($owner->canManageStaff())->toBeTrue()
        ->and($owner->canManageBranches())->toBeTrue()
        ->and($owner->canManageShopSettings())->toBeTrue()
        ->and($owner->canManageCatalog())->toBeTrue()
        ->and($owner->canManageVendors())->toBeTrue()
        ->and($owner->canManageStock())->toBeTrue()
        ->and($owner->canViewCostsAndProfit())->toBeTrue()
        ->and($owner->canOverrideCashierDiscount())->toBeTrue()
        ->and($owner->canViewAllBranchReports())->toBeTrue()
        ->and($owner->canViewBranchReports())->toBeTrue()
        ->and($owner->canSell())->toBeTrue()
        ->and($owner->canManageOwnShift())->toBeTrue()
        ->and($owner->canAccessBranch($branchA1))->toBeTrue()
        ->and($owner->canAccessBranch($branchA2))->toBeTrue()
        ->and($owner->canAccessBranch($branchA1->getKey()))->toBeTrue()
        ->and($owner->canAccessBranch($branchA2->getKey()))->toBeTrue()
        ->and($owner->canAccessBranch($branchB1))->toBeFalse()
        ->and($owner->canAccessBranch($branchB1->getKey()))->toBeFalse();
});

it('AC9: grants manager catalog, vendor, stock, discount override, cost/profit, and branch report capabilities scoped to assigned branch only', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create();
    $branchA2 = Branch::factory()->forTenant($tenantA)->create();
    $branchB1 = Branch::factory()->forTenant($tenantB)->create();

    $manager = User::factory()->manager($branchA1)->active()->create();

    expect(UserRole::Manager->requiresBranch())->toBeTrue()
        ->and($manager->isManager())->toBeTrue()
        ->and($manager->isOwner())->toBeFalse()
        ->and($manager->isCashier())->toBeFalse()
        ->and($manager->canManageCatalog())->toBeTrue()
        ->and($manager->canManageVendors())->toBeTrue()
        ->and($manager->canManageStock())->toBeTrue()
        ->and($manager->canViewCostsAndProfit())->toBeTrue()
        ->and($manager->canOverrideCashierDiscount())->toBeTrue()
        ->and($manager->canViewBranchReports())->toBeTrue()
        ->and($manager->canSell())->toBeTrue()
        ->and($manager->canManageOwnShift())->toBeTrue()
        ->and($manager->canManageStaff())->toBeFalse()
        ->and($manager->canManageBranches())->toBeFalse()
        ->and($manager->canManageShopSettings())->toBeFalse()
        ->and($manager->canViewAllBranchReports())->toBeFalse()
        ->and($manager->canAccessBranch($branchA1))->toBeTrue()
        ->and($manager->canAccessBranch($branchA1->getKey()))->toBeTrue()
        ->and($manager->canAccessBranch($branchA2))->toBeFalse()
        ->and($manager->canAccessBranch($branchA2->getKey()))->toBeFalse()
        ->and($manager->canAccessBranch($branchB1))->toBeFalse()
        ->and($manager->canAccessBranch($branchB1->getKey()))->toBeFalse();
});

it('AC9: restricts cashier to selling and own shift in assigned branch and denies management, cost/profit, override, and other branches', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create();
    $branchA2 = Branch::factory()->forTenant($tenantA)->create();
    $branchB1 = Branch::factory()->forTenant($tenantB)->create();

    $cashier = User::factory()->cashier($branchA1)->active()->create();

    expect(UserRole::Cashier->requiresBranch())->toBeTrue()
        ->and($cashier->isCashier())->toBeTrue()
        ->and($cashier->isOwner())->toBeFalse()
        ->and($cashier->isManager())->toBeFalse()
        ->and($cashier->canSell())->toBeTrue()
        ->and($cashier->canManageOwnShift())->toBeTrue()
        ->and($cashier->canManageStaff())->toBeFalse()
        ->and($cashier->canManageBranches())->toBeFalse()
        ->and($cashier->canManageShopSettings())->toBeFalse()
        ->and($cashier->canManageCatalog())->toBeFalse()
        ->and($cashier->canManageVendors())->toBeFalse()
        ->and($cashier->canManageStock())->toBeFalse()
        ->and($cashier->canViewCostsAndProfit())->toBeFalse()
        ->and($cashier->canOverrideCashierDiscount())->toBeFalse()
        ->and($cashier->canViewAllBranchReports())->toBeFalse()
        ->and($cashier->canViewBranchReports())->toBeFalse()
        ->and($cashier->canAccessBranch($branchA1))->toBeTrue()
        ->and($cashier->canAccessBranch($branchA1->getKey()))->toBeTrue()
        ->and($cashier->canAccessBranch($branchA2))->toBeFalse()
        ->and($cashier->canAccessBranch($branchA2->getKey()))->toBeFalse()
        ->and($cashier->canAccessBranch($branchB1))->toBeFalse()
        ->and($cashier->canAccessBranch($branchB1->getKey()))->toBeFalse();
});

it('AC9: denies all capabilities and branch access to inactive users regardless of role', function () {
    $tenantA = Tenant::factory()->create();
    $branchA1 = Branch::factory()->forTenant($tenantA)->create();

    $inactiveUsers = [
        User::factory()->forTenant($tenantA)->owner()->inactive()->create(),
        User::factory()->manager($branchA1)->inactive()->create(),
        User::factory()->cashier($branchA1)->inactive()->create(),
    ];

    foreach ($inactiveUsers as $user) {
        expect($user->isActive())->toBeFalse()
            ->and($user->canManageStaff())->toBeFalse()
            ->and($user->canManageBranches())->toBeFalse()
            ->and($user->canManageShopSettings())->toBeFalse()
            ->and($user->canManageCatalog())->toBeFalse()
            ->and($user->canManageVendors())->toBeFalse()
            ->and($user->canManageStock())->toBeFalse()
            ->and($user->canViewCostsAndProfit())->toBeFalse()
            ->and($user->canOverrideCashierDiscount())->toBeFalse()
            ->and($user->canViewAllBranchReports())->toBeFalse()
            ->and($user->canViewBranchReports())->toBeFalse()
            ->and($user->canSell())->toBeFalse()
            ->and($user->canManageOwnShift())->toBeFalse()
            ->and($user->canAccessBranch($branchA1))->toBeFalse()
            ->and($user->canAccessBranch($branchA1->getKey()))->toBeFalse();
    }
});
