<?php

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Gate;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC6: enforces the full ShiftPolicy and CashMovementPolicy access matrix across roles, branches, tenants, and active status', function () {
    $tenantA = Tenant::factory()->active()->create();
    $tenantB = Tenant::factory()->active()->create();
    $suspendedTenant = Tenant::factory()->suspended()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Branch A1']);
    $branchA2 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Branch A2']);
    $branchB1 = Branch::factory()->forTenant($tenantB)->create(['name' => 'Branch B1']);
    $branchS1 = Branch::factory()->forTenant($suspendedTenant)->create(['name' => 'Branch S1']);

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $managerA1 = User::factory()->manager($branchA1)->create();
    $cashierA1 = User::factory()->cashier($branchA1)->create();
    $otherCashierA1 = User::factory()->cashier($branchA1)->create();
    $cashierA2 = User::factory()->cashier($branchA2)->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();
    $inactiveCashierA1 = User::factory()->cashier($branchA1)->inactive()->create();
    $suspendedOwner = User::factory()->forTenant($suspendedTenant)->owner()->create();

    $openShiftA1 = Shift::factory()->forBranch($branchA1)->forUser($cashierA1)->create();
    $closedShiftA1 = Shift::factory()->forBranch($branchA1)->forUser($otherCashierA1)->closed($managerA1)->create();
    $openShiftA2 = Shift::factory()->forBranch($branchA2)->forUser($cashierA2)->create();
    $openShiftB1 = Shift::factory()->forBranch($branchB1)->forUser($ownerB)->create();
    $openShiftS1 = Shift::factory()->forBranch($branchS1)->forUser($suspendedOwner)->create();

    $movementA1 = CashMovement::factory()->forShift($openShiftA1)->cashIn(2_000, 'Float A1')->create();
    $movementA2 = CashMovement::factory()->forShift($openShiftA2)->cashIn(2_000, 'Float A2')->create();
    $movementB1 = CashMovement::factory()->forShift($openShiftB1)->cashIn(2_000, 'Float B1')->create();

    // Ensure TenantContext is unbound to prove CashMovementPolicy::view resolves parent shift safely
    app(TenantContext::class)->clear();

    // 1. Shop Owner A: all branches in Tenant A, denied Tenant B, denied closed shift mutations, denied update/delete
    expect(Gate::forUser($ownerA)->allows('viewAny', Shift::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', Shift::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', [Shift::class, $branchA1]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', [Shift::class, $branchA2]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', [Shift::class, $branchB1]))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('view', $openShiftA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $closedShiftA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $openShiftA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $openShiftB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('recordCashMovement', $openShiftA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('recordCashMovement', $openShiftA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('recordCashMovement', $closedShiftA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('recordCashMovement', $openShiftB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('close', $openShiftA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('close', $openShiftA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('close', $closedShiftA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('close', $openShiftB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('update', $openShiftA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('delete', $openShiftA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('viewAny', CashMovement::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $movementA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $movementA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $movementB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('create', CashMovement::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', [CashMovement::class, $openShiftA1]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', [CashMovement::class, $closedShiftA1]))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('create', [CashMovement::class, $openShiftB1]))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('update', $movementA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('delete', $movementA1))->toBeFalse();

    // 2. Manager A1: assigned Branch A1 only (can view/record/close staff shifts in A1), denied A2 and Tenant B
    expect(Gate::forUser($managerA1)->allows('viewAny', Shift::class))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('create', [Shift::class, $branchA1]))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('create', [Shift::class, $branchA2]))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('view', $openShiftA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('view', $closedShiftA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('view', $openShiftA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('recordCashMovement', $openShiftA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('recordCashMovement', $openShiftA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('recordCashMovement', $closedShiftA1))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('close', $openShiftA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('close', $openShiftA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('view', $movementA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('view', $movementA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('create', [CashMovement::class, $openShiftA1]))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('create', [CashMovement::class, $openShiftA2]))->toBeFalse();

    // 3. Cashier A1: own shift in Branch A1 only; denied other cashier's shift in same branch & other branches
    $otherOpenShiftA1 = Shift::factory()->forBranch($branchA1)->forUser($otherCashierA1)->create();
    $otherMovementA1 = CashMovement::factory()->forShift($otherOpenShiftA1)->cashOut(500, 'Drop')->create();

    expect(Gate::forUser($cashierA1)->allows('viewAny', Shift::class))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('create', [Shift::class, $branchA1]))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('create', [Shift::class, $branchA2]))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('view', $openShiftA1))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('view', $otherOpenShiftA1))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('view', $closedShiftA1))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('recordCashMovement', $openShiftA1))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('recordCashMovement', $otherOpenShiftA1))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('close', $openShiftA1))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('close', $otherOpenShiftA1))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('view', $movementA1))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('view', $otherMovementA1))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('create', [CashMovement::class, $openShiftA1]))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('create', [CashMovement::class, $otherOpenShiftA1]))->toBeFalse();

    // 4. Inactive user and suspended tenant are denied everywhere
    $inactiveOwnShift = Shift::factory()->forBranch($branchA1)->forUser($inactiveCashierA1)->create();
    $inactiveMovement = CashMovement::factory()->forShift($inactiveOwnShift)->cashIn(500, 'Float')->create();

    foreach ([$inactiveCashierA1, $suspendedOwner] as $blockedActor) {
        $targetBranch = $blockedActor->is($suspendedOwner) ? $branchS1 : $branchA1;
        $targetShift = $blockedActor->is($suspendedOwner) ? $openShiftS1 : $inactiveOwnShift;

        expect(Gate::forUser($blockedActor)->allows('viewAny', Shift::class))->toBeFalse()
            ->and(Gate::forUser($blockedActor)->allows('create', Shift::class))->toBeFalse()
            ->and(Gate::forUser($blockedActor)->allows('create', [Shift::class, $targetBranch]))->toBeFalse()
            ->and(Gate::forUser($blockedActor)->allows('view', $targetShift))->toBeFalse()
            ->and(Gate::forUser($blockedActor)->allows('recordCashMovement', $targetShift))->toBeFalse()
            ->and(Gate::forUser($blockedActor)->allows('close', $targetShift))->toBeFalse()
            ->and(Gate::forUser($blockedActor)->allows('viewAny', CashMovement::class))->toBeFalse()
            ->and(Gate::forUser($blockedActor)->allows('create', CashMovement::class))->toBeFalse()
            ->and(Gate::forUser($blockedActor)->allows('create', [CashMovement::class, $targetShift]))->toBeFalse();
    }

    expect(Gate::forUser($inactiveCashierA1)->allows('view', $inactiveMovement))->toBeFalse();
});
