<?php

use App\Models\Branch;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Gate;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('enforces SalePolicy::viewReport and viewProfitReport across roles, branches, shifts, tenants, and active status', function () {
    $tenantA = Tenant::factory()->active()->create();
    $tenantB = Tenant::factory()->active()->create();
    $suspendedTenant = Tenant::factory()->suspended()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Branch A1']);
    $branchA2 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Branch A2']);
    $inactiveBranchA = Branch::factory()->forTenant($tenantA)->inactive()->create(['name' => 'Old Branch']);
    $branchB1 = Branch::factory()->forTenant($tenantB)->create(['name' => 'Branch B1']);
    $branchS1 = Branch::factory()->forTenant($suspendedTenant)->create(['name' => 'Branch S1']);

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $managerA1 = User::factory()->manager($branchA1)->create();
    $cashierA1 = User::factory()->cashier($branchA1)->create();
    $otherCashierA1 = User::factory()->cashier($branchA1)->create();
    $cashierA2 = User::factory()->cashier($branchA2)->create();
    $inactiveOwnerA = User::factory()->forTenant($tenantA)->owner()->inactive()->create();
    $inactiveManagerA1 = User::factory()->manager($branchA1)->inactive()->create();
    $inactiveCashierA1 = User::factory()->cashier($branchA1)->inactive()->create();
    $suspendedOwner = User::factory()->forTenant($suspendedTenant)->owner()->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();

    $openShiftCashierA1 = Shift::factory()->forBranch($branchA1)->forUser($cashierA1)->create();
    $closedShiftCashierA1 = Shift::factory()->forBranch($branchA1)->forUser($cashierA1)->closed($cashierA1)->create();
    $otherShiftA1 = Shift::factory()->forBranch($branchA1)->forUser($otherCashierA1)->create();
    $shiftA2 = Shift::factory()->forBranch($branchA2)->forUser($cashierA2)->create();
    $shiftB1 = Shift::factory()->forBranch($branchB1)->forUser($ownerB)->create();
    $shiftS1 = Shift::factory()->forBranch($branchS1)->forUser($suspendedOwner)->create();

    app(TenantContext::class)->clear();

    // Shop owner: all own-tenant branches (including inactive) + profit visibility; denied cross-tenant and mismatched branch/shift
    expect(Gate::forUser($ownerA)->allows('viewReport', Sale::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('viewReport', [Sale::class, $branchA1]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('viewReport', [Sale::class, $branchA2]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('viewReport', [Sale::class, $inactiveBranchA]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('viewReport', [Sale::class, $branchA1, $openShiftCashierA1]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('viewReport', [Sale::class, $branchA2, $openShiftCashierA1]))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('viewReport', [Sale::class, $branchB1]))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('viewReport', [Sale::class, null, $shiftB1]))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('viewProfitReport', Sale::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('viewProfitReport', [Sale::class, $branchA1]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('viewProfitReport', [Sale::class, $branchA2]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('viewProfitReport', [Sale::class, $branchB1]))->toBeFalse();

    // Manager: assigned branch + profit visibility; denied other branch and cross-tenant
    expect(Gate::forUser($managerA1)->allows('viewReport', Sale::class))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('viewReport', [Sale::class, $branchA1]))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('viewReport', [Sale::class, $branchA1, $openShiftCashierA1]))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('viewReport', [Sale::class, null, $otherShiftA1]))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('viewReport', [Sale::class, $branchA2]))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('viewReport', [Sale::class, null, $shiftA2]))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('viewReport', [Sale::class, $branchB1]))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('viewProfitReport', Sale::class))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('viewProfitReport', [Sale::class, $branchA1]))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('viewProfitReport', [Sale::class, $branchA2]))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('viewProfitReport', [Sale::class, $branchB1]))->toBeFalse();

    // Cashier: strictly own shift (open or closed) in own branch; never allowed without shift or to view profit
    expect(Gate::forUser($cashierA1)->allows('viewReport', Sale::class))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('viewReport', [Sale::class, $branchA1]))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('viewReport', [Sale::class, $branchA1, $openShiftCashierA1]))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('viewReport', [Sale::class, null, $closedShiftCashierA1]))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('viewReport', [Sale::class, $branchA1, $otherShiftA1]))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('viewReport', [Sale::class, $branchA2, $shiftA2]))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('viewReport', [Sale::class, $branchA2, $openShiftCashierA1]))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('viewProfitReport', Sale::class))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('viewProfitReport', [Sale::class, $branchA1]))->toBeFalse();

    // Inactive users and suspended tenants are always denied
    expect(Gate::forUser($inactiveOwnerA)->allows('viewReport', Sale::class))->toBeFalse()
        ->and(Gate::forUser($inactiveOwnerA)->allows('viewProfitReport', Sale::class))->toBeFalse()
        ->and(Gate::forUser($inactiveManagerA1)->allows('viewReport', [Sale::class, $branchA1]))->toBeFalse()
        ->and(Gate::forUser($inactiveCashierA1)->allows('viewReport', [Sale::class, $branchA1, $openShiftCashierA1]))->toBeFalse()
        ->and(Gate::forUser($suspendedOwner)->allows('viewReport', Sale::class))->toBeFalse()
        ->and(Gate::forUser($suspendedOwner)->allows('viewReport', [Sale::class, $branchS1, $shiftS1]))->toBeFalse()
        ->and(Gate::forUser($suspendedOwner)->allows('viewProfitReport', Sale::class))->toBeFalse();
});
