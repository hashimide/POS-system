<?php

use App\Enums\CashMovementDirection;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC6: enforces fail-closed tenant scoping on Shift and CashMovement and wires inverse relations', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $cashierA = User::factory()->forTenant($tenantA)->cashier($branchA)->create();
    $cashierB = User::factory()->forTenant($tenantB)->cashier($branchB)->create();

    $shiftA = Shift::factory()->forBranch($branchA)->forUser($cashierA)->create();
    $shiftB = Shift::factory()->forBranch($branchB)->forUser($cashierB)->create();

    $movementA = CashMovement::factory()->forShift($shiftA)->cashIn(2_500, 'Float A')->create();
    $movementB = CashMovement::factory()->forShift($shiftB)->cashOut(1_000, 'Drop B')->create();

    $context = app(TenantContext::class);
    $context->set($tenantA);

    expect(Shift::all()->pluck('id')->all())->toBe([$shiftA->getKey()])
        ->and(Shift::find($shiftB->getKey()))->toBeNull()
        ->and(CashMovement::all()->pluck('id')->all())->toBe([$movementA->getKey()])
        ->and(CashMovement::find($movementB->getKey()))->toBeNull()
        ->and($shiftA->branch->is($branchA))->toBeTrue()
        ->and($shiftA->user->is($cashierA))->toBeTrue()
        ->and($shiftA->cashMovements->pluck('id')->all())->toBe([$movementA->getKey()])
        ->and($movementA->shift->is($shiftA))->toBeTrue()
        ->and($movementA->user->is($cashierA))->toBeTrue()
        ->and($movementA->direction)->toBe(CashMovementDirection::In)
        ->and($tenantA->shifts->pluck('id')->all())->toBe([$shiftA->getKey()])
        ->and($tenantA->cashMovements->pluck('id')->all())->toBe([$movementA->getKey()])
        ->and($branchA->shifts->pluck('id')->all())->toBe([$shiftA->getKey()])
        ->and($cashierA->shifts->pluck('id')->all())->toBe([$shiftA->getKey()])
        ->and($cashierA->cashMovements->pluck('id')->all())->toBe([$movementA->getKey()]);

    $context->clear();

    expect(Shift::query()->get())->toBeEmpty()
        ->and(Shift::find($shiftA->getKey()))->toBeNull()
        ->and(CashMovement::query()->get())->toBeEmpty()
        ->and(CashMovement::find($movementA->getKey()))->toBeNull()
        ->and(Shift::withoutTenantScope()->count())->toBe(2)
        ->and(CashMovement::withoutTenantScope()->count())->toBe(2);
});

it('AC1: enforces model immutability hooks, strict fillable attributes, and variance calculation', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $cashier = User::factory()->forTenant($tenant)->cashier($branch)->create();
    $manager = User::factory()->forTenant($tenant)->manager($branch)->create();

    $shift = Shift::factory()->forBranch($branch)->forUser($cashier)->create([
        'opening_cash_paisa' => 10_000,
    ]);
    $movement = CashMovement::factory()->forShift($shift)->cashIn(3_000, 'Float top-up')->create();

    app(TenantContext::class)->set($tenant);

    // Strict $fillable protects server-assigned columns
    $fillableProbe = new Shift;
    $fillableProbe->fill([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
        'closed_by' => $manager->getKey(),
        'opened_at' => now(),
        'closed_at' => now(),
        'opening_cash_paisa' => 1_000,
        'expected_cash_paisa' => 1_000,
        'counted_cash_paisa' => 1_000,
        'note' => 'Probe',
    ]);

    expect($fillableProbe->getAttributes())->toHaveKeys(['branch_id', 'opening_cash_paisa', 'counted_cash_paisa', 'note'])
        ->and($fillableProbe->getAttributes())->not->toHaveKeys(['tenant_id', 'user_id', 'closed_by', 'opened_at', 'closed_at', 'expected_cash_paisa']);

    expect($shift->isOpen())->toBeTrue()
        ->and($shift->isClosed())->toBeFalse()
        ->and($shift->variancePaisa())->toBeNull();

    // Open shift cannot be deleted or updated without closing
    expect(fn () => $shift->delete())->toThrow(LogicException::class);

    expect(function () use ($shift): void {
        $shift->note = 'Tampered open note';
        $shift->save();
    })->toThrow(LogicException::class);

    $shift->refresh();

    // Core shift fields cannot be mutated even while closing
    expect(function () use ($shift, $manager): void {
        $shift->opening_cash_paisa = 50_000;
        $shift->closed_by = $manager->getKey();
        $shift->closed_at = now();
        $shift->expected_cash_paisa = 50_000;
        $shift->counted_cash_paisa = 50_000;
        $shift->save();
    })->toThrow(LogicException::class);

    $shift->refresh();

    // CashMovement cannot be updated or deleted
    expect(function () use ($movement): void {
        $movement->reason = 'Edited reason';
        $movement->save();
    })->toThrow(LogicException::class);

    expect(fn () => $movement->delete())->toThrow(LogicException::class);

    // Valid close transition succeeds and locks shift permanently
    $shift->closed_by = $manager->getKey();
    $shift->closed_at = now();
    $shift->expected_cash_paisa = 13_000;
    $shift->counted_cash_paisa = 12_500;
    $shift->save();
    $shift->refresh();

    expect($shift->isClosed())->toBeTrue()
        ->and($shift->isOpen())->toBeFalse()
        ->and($shift->variancePaisa())->toBe(-500)
        ->and($shift->closedBy->is($manager))->toBeTrue()
        ->and($manager->closedShifts->pluck('id')->all())->toBe([$shift->getKey()]);

    expect(function () use ($shift): void {
        $shift->note = 'Post-close tamper';
        $shift->save();
    })->toThrow(LogicException::class);

    expect(fn () => $shift->delete())->toThrow(LogicException::class);
});
