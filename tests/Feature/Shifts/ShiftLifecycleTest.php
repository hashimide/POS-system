<?php

use App\Actions\Shifts\CalculateShiftCashSales;
use App\Actions\Shifts\CloseShift;
use App\Actions\Shifts\OpenShift;
use App\Actions\Shifts\RecordCashMovement;
use App\Enums\CashMovementDirection;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC3: opens a shift with server-assigned attributes, enforces one open shift per user, and allows reopening after close', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $cashier = User::factory()->cashier($branch)->create();

    $openShift = new OpenShift;
    $closeShift = new CloseShift;

    $shift = $openShift->execute($cashier, [
        'branch_id' => $branch->getKey(),
        'opening_cash_paisa' => '15000',
        'note' => '  Morning drawer float  ',
        // Untrusted client fields must be ignored
        'tenant_id' => 999999,
        'user_id' => 999999,
        'expected_cash_paisa' => 999999,
    ]);

    expect($shift->tenant_id)->toBe($tenant->getKey())
        ->and($shift->branch_id)->toBe($branch->getKey())
        ->and($shift->user_id)->toBe($cashier->getKey())
        ->and($shift->opening_cash_paisa)->toBe(15_000)
        ->and($shift->note)->toBe('Morning drawer float')
        ->and($shift->opened_at)->not->toBeNull()
        ->and($shift->isOpen())->toBeTrue()
        ->and($shift->expected_cash_paisa)->toBeNull();

    // Second open shift for the same cashier is rejected
    expect(fn () => $openShift->execute($cashier, [
        'branch_id' => $branch->getKey(),
        'opening_cash_paisa' => 0,
    ]))->toThrow(ValidationException::class, __('messages.shift_already_open'));

    // Closing allows opening a subsequent shift
    $closed = $closeShift->execute($cashier, $shift, ['counted_cash_paisa' => 15_000]);
    expect($closed->isClosed())->toBeTrue();

    $nextShift = $openShift->execute($cashier, [
        'branch_id' => $branch->getKey(),
        'opening_cash_paisa' => 0,
        'note' => '   ',
    ]);

    expect($nextShift->getKey())->not->toBe($shift->getKey())
        ->and($nextShift->opening_cash_paisa)->toBe(0)
        ->and($nextShift->note)->toBeNull();
});

it('AC3: rejects invalid opening_cash_paisa, inactive branches, cross-tenant/cross-branch, and inactive/suspended actors on OpenShift', function () {
    $tenantA = Tenant::factory()->active()->create();
    $tenantB = Tenant::factory()->active()->create();
    $suspendedTenant = Tenant::factory()->suspended()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create();
    $branchA2 = Branch::factory()->forTenant($tenantA)->create();
    $inactiveBranchA = Branch::factory()->forTenant($tenantA)->inactive()->create();
    $branchB1 = Branch::factory()->forTenant($tenantB)->create();
    $branchS1 = Branch::factory()->forTenant($suspendedTenant)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $cashierA1 = User::factory()->cashier($branchA1)->create();
    $inactiveCashierA1 = User::factory()->cashier($branchA1)->inactive()->create();
    $suspendedOwner = User::factory()->forTenant($suspendedTenant)->owner()->create();

    $openShift = new OpenShift;

    // Invalid branch_id inputs (booleans, whole/fractional floats, zero, negative, decimal string)
    foreach ([true, false, 1.0, 1.5, 0, -1, '1.0'] as $invalidBranchId) {
        expect(fn () => $openShift->execute($ownerA, [
            'branch_id' => $invalidBranchId,
            'opening_cash_paisa' => 0,
        ]))->toThrow(ValidationException::class);
    }

    // Invalid opening cash inputs (float, negative, decimal string, boolean)
    foreach ([15.5, -1, '10.00', true, null, 'abc'] as $invalidCash) {
        expect(fn () => $openShift->execute($cashierA1, [
            'branch_id' => $branchA1->getKey(),
            'opening_cash_paisa' => $invalidCash,
        ]))->toThrow(ValidationException::class);
    }

    // Inactive branch rejected
    expect(fn () => $openShift->execute($ownerA, [
        'branch_id' => $inactiveBranchA->getKey(),
        'opening_cash_paisa' => 5_000,
    ]))->toThrow(ValidationException::class, __('messages.branch_inactive'));

    // Cross-tenant branch rejected as invalid_branch_for_tenant (no ID enumeration)
    expect(fn () => $openShift->execute($ownerA, [
        'branch_id' => $branchB1->getKey(),
        'opening_cash_paisa' => 5_000,
    ]))->toThrow(ValidationException::class, __('messages.invalid_branch_for_tenant'));

    // Cashier cannot open a shift in another branch of the same tenant
    expect(fn () => $openShift->execute($cashierA1, [
        'branch_id' => $branchA2->getKey(),
        'opening_cash_paisa' => 5_000,
    ]))->toThrow(AuthorizationException::class);

    // Inactive user and suspended tenant are denied
    expect(fn () => $openShift->execute($inactiveCashierA1, [
        'branch_id' => $branchA1->getKey(),
        'opening_cash_paisa' => 5_000,
    ]))->toThrow(AuthorizationException::class);

    expect(fn () => $openShift->execute($suspendedOwner, [
        'branch_id' => $branchS1->getKey(),
        'opening_cash_paisa' => 5_000,
    ]))->toThrow(AuthorizationException::class);
});

it('AC4: records immutable drawer cash movements with actor attribution and blocks invalid inputs, closed shifts, inactive branches, and unauthorized actors', function () {
    $tenantA = Tenant::factory()->active()->create();
    $tenantB = Tenant::factory()->active()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create();
    $branchA2 = Branch::factory()->forTenant($tenantA)->create();
    $branchB1 = Branch::factory()->forTenant($tenantB)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $managerA1 = User::factory()->manager($branchA1)->create();
    $managerA2 = User::factory()->manager($branchA2)->create();
    $cashierA1 = User::factory()->cashier($branchA1)->create();
    $otherCashierA1 = User::factory()->cashier($branchA1)->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();

    $openShift = new OpenShift;
    $recordMovement = new RecordCashMovement;
    $closeShift = new CloseShift;

    $shift = $openShift->execute($cashierA1, [
        'branch_id' => $branchA1->getKey(),
        'opening_cash_paisa' => 10_000,
    ]);

    // Cashier records cash-in
    $inMovement = $recordMovement->execute($cashierA1, $shift, [
        'direction' => 'in',
        'amount_paisa' => '5000',
        'reason' => '  Change float top-up  ',
    ]);

    expect($inMovement->tenant_id)->toBe($tenantA->getKey())
        ->and($inMovement->shift_id)->toBe($shift->getKey())
        ->and($inMovement->user_id)->toBe($cashierA1->getKey())
        ->and($inMovement->direction)->toBe(CashMovementDirection::In)
        ->and($inMovement->amount_paisa)->toBe(5_000)
        ->and($inMovement->reason)->toBe('Change float top-up');

    // Same-branch manager and shop owner can record movements on cashier's shift with actor attribution
    $managerOut = $recordMovement->execute($managerA1, $shift, [
        'direction' => CashMovementDirection::Out,
        'amount_paisa' => 2_500,
        'reason' => 'Safe drop',
    ]);
    $ownerIn = $recordMovement->execute($ownerA, $shift, [
        'direction' => 'in',
        'amount_paisa' => 1_000,
        'reason' => 'Owner petty cash',
    ]);

    expect($managerOut->user_id)->toBe($managerA1->getKey())
        ->and($ownerIn->user_id)->toBe($ownerA->getKey());

    // Unauthorized actors receive 403
    foreach ([$otherCashierA1, $managerA2, $ownerB] as $unauthorized) {
        expect(fn () => $recordMovement->execute($unauthorized, $shift, [
            'direction' => 'in',
            'amount_paisa' => 1_000,
            'reason' => 'Unauthorized',
        ]))->toThrow(AuthorizationException::class);
    }

    // Invalid direction, amount (0, negative, float, decimal), blank reason
    expect(fn () => $recordMovement->execute($cashierA1, $shift, [
        'direction' => 'transfer',
        'amount_paisa' => 1_000,
        'reason' => 'Bad direction',
    ]))->toThrow(ValidationException::class);

    foreach ([0, -100, 12.5, '10.00', '0', false] as $invalidAmount) {
        expect(fn () => $recordMovement->execute($cashierA1, $shift, [
            'direction' => 'in',
            'amount_paisa' => $invalidAmount,
            'reason' => 'Bad amount',
        ]))->toThrow(ValidationException::class);
    }

    expect(fn () => $recordMovement->execute($cashierA1, $shift, [
        'direction' => 'out',
        'amount_paisa' => 1_000,
        'reason' => '   ',
    ]))->toThrow(ValidationException::class, __('messages.cash_movement_reason_required'));

    // Deactivated branch blocks new cash movements, but still allows closing the open shift
    $branchA1->is_active = false;
    $branchA1->save();

    expect(fn () => $recordMovement->execute($cashierA1, $shift, [
        'direction' => 'in',
        'amount_paisa' => 500,
        'reason' => 'During inactive branch',
    ]))->toThrow(ValidationException::class, __('messages.branch_inactive'));

    $closedShift = $closeShift->execute($managerA1, $shift, [
        'counted_cash_paisa' => 13_500,
    ]);
    expect($closedShift->isClosed())->toBeTrue()
        ->and($closedShift->closed_by)->toBe($managerA1->getKey());

    // Closed shift rejects further cash movements (ValidationException for authorized actor, 403 for unauthorized)
    $branchA1->is_active = true;
    $branchA1->save();

    expect(fn () => $recordMovement->execute($cashierA1, $closedShift, [
        'direction' => 'in',
        'amount_paisa' => 500,
        'reason' => 'After close',
    ]))->toThrow(ValidationException::class, __('messages.shift_already_closed'));

    expect(fn () => $recordMovement->execute($otherCashierA1, $closedShift, [
        'direction' => 'in',
        'amount_paisa' => 500,
        'reason' => 'Unauthorized after close',
    ]))->toThrow(AuthorizationException::class);
});

it('AC5: reconciles expected cash with default zero and injected CalculateShiftCashSales seam, handles signed expected cash, notes, variance, and overflow', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $cashier1 = User::factory()->cashier($branch)->create();
    $cashier2 = User::factory()->cashier($branch)->create();
    $cashier3 = User::factory()->cashier($branch)->create();

    $openShift = new OpenShift;
    $recordMovement = new RecordCashMovement;

    // Case 1: Full 4-term reconciliation with injected CalculateShiftCashSales seam + overage + preserved opening note
    $shift1 = $openShift->execute($cashier1, [
        'branch_id' => $branch->getKey(),
        'opening_cash_paisa' => 10_000,
        'note' => 'Opening note',
    ]);
    $recordMovement->execute($cashier1, $shift1, ['direction' => 'in', 'amount_paisa' => 4_000, 'reason' => 'Float top-up']);
    $recordMovement->execute($cashier1, $shift1, ['direction' => 'out', 'amount_paisa' => 1_500, 'reason' => 'Courier fee']);

    $stubCashSales = new class extends CalculateShiftCashSales
    {
        public function execute(Shift $shift): string
        {
            return '27500';
        }
    };

    $closed1 = (new CloseShift($stubCashSales))->execute($cashier1, $shift1, [
        'counted_cash_paisa' => 40_300,
    ]);

    // 10_000 + 27_500 + 4_000 - 1_500 = 40_000; counted 40_300 -> variance +300 (overage)
    expect($closed1->expected_cash_paisa)->toBe(40_000)
        ->and($closed1->counted_cash_paisa)->toBe(40_300)
        ->and($closed1->variancePaisa())->toBe(300)
        ->and($closed1->closed_by)->toBe($cashier1->getKey())
        ->and($closed1->note)->toBe('Opening note')
        ->and($closed1->relationLoaded('cashMovements'))->toBeTrue()
        ->and($closed1->cashMovements)->toHaveCount(2);

    // Double-close rejected
    expect(fn () => (new CloseShift)->execute($cashier1, $closed1, [
        'counted_cash_paisa' => 40_300,
    ]))->toThrow(ValidationException::class, __('messages.shift_already_closed'));

    // Closed shift remains immutable
    expect(function () use ($closed1): void {
        $closed1->note = 'Tampered';
        $closed1->save();
    })->toThrow(LogicException::class);

    // Case 2: Signed/negative expected cash (payout exceeds opening cash) + supervisor close + explicit note clear
    $shift2 = $openShift->execute($cashier2, [
        'branch_id' => $branch->getKey(),
        'opening_cash_paisa' => 2_000,
        'note' => 'Will be cleared',
    ]);
    $recordMovement->execute($cashier2, $shift2, ['direction' => 'out', 'amount_paisa' => 5_000, 'reason' => 'Urgent supplier payout']);

    $closed2 = (new CloseShift)->execute($owner, $shift2, [
        'counted_cash_paisa' => 0,
        'note' => '   ',
    ]);

    // 2_000 + 0 + 0 - 5_000 = -3_000; counted 0 -> variance +3_000
    expect($closed2->expected_cash_paisa)->toBe(-3_000)
        ->and($closed2->counted_cash_paisa)->toBe(0)
        ->and($closed2->variancePaisa())->toBe(3_000)
        ->and($closed2->closed_by)->toBe($owner->getKey())
        ->and($closed2->note)->toBeNull();

    // Case 3: Overflow protection on expected_cash_paisa
    $shift3 = $openShift->execute($cashier3, [
        'branch_id' => $branch->getKey(),
        'opening_cash_paisa' => PHP_INT_MAX,
    ]);

    $overflowSales = new class extends CalculateShiftCashSales
    {
        public function execute(Shift $shift): string
        {
            return '1';
        }
    };

    expect(fn () => (new CloseShift($overflowSales))->execute($cashier3, $shift3, [
        'counted_cash_paisa' => 0,
    ]))->toThrow(ValidationException::class, __('messages.expected_cash_overflow'));

    // Shift remains open after rolled-back overflow error
    expect(Shift::withoutTenantScope()->findOrFail($shift3->getKey())->isOpen())->toBeTrue();

    // Invalid counted_cash_paisa rejected
    foreach ([-1, 10.5, '10.00', null, true] as $invalidCounted) {
        expect(fn () => (new CloseShift)->execute($cashier3, $shift3, [
            'counted_cash_paisa' => $invalidCounted,
        ]))->toThrow(ValidationException::class);
    }

    // Supervisor can close deactivated cashier's abandoned open shift
    $cashier3->is_active = false;
    $cashier3->save();

    $closed3 = (new CloseShift)->execute($owner, $shift3, [
        'counted_cash_paisa' => PHP_INT_MAX,
        'note' => 'Closed after cashier deactivation',
    ]);

    expect($closed3->isClosed())->toBeTrue()
        ->and($closed3->closed_by)->toBe($owner->getKey())
        ->and($closed3->variancePaisa())->toBe(0)
        ->and($closed3->note)->toBe('Closed after cashier deactivation');

    // Case 4: Shortage variance (counted < expected) with default CalculateShiftCashSales (0) and multiple in/out movements
    $cashier4 = User::factory()->cashier($branch)->create();
    $shift4 = $openShift->execute($cashier4, [
        'branch_id' => $branch->getKey(),
        'opening_cash_paisa' => 20_000,
    ]);
    $recordMovement->execute($cashier4, $shift4, ['direction' => 'in', 'amount_paisa' => 5_000, 'reason' => 'Float top-up 1']);
    $recordMovement->execute($cashier4, $shift4, ['direction' => 'in', 'amount_paisa' => 2_500, 'reason' => 'Float top-up 2']);
    $recordMovement->execute($cashier4, $shift4, ['direction' => 'out', 'amount_paisa' => 3_000, 'reason' => 'Safe drop 1']);
    $recordMovement->execute($cashier4, $shift4, ['direction' => 'out', 'amount_paisa' => 1_500, 'reason' => 'Tea expense']);

    // Expected: 20_000 + 0 + (5_000 + 2_500) - (3_000 + 1_500) = 23_000; counted 22_250 -> shortage -750
    $closed4 = (new CloseShift)->execute($cashier4, $shift4, [
        'counted_cash_paisa' => 22_250,
    ]);

    expect($closed4->expected_cash_paisa)->toBe(23_000)
        ->and($closed4->counted_cash_paisa)->toBe(22_250)
        ->and($closed4->variancePaisa())->toBe(-750);

    expect(CashMovement::withoutTenantScope()->count())->toBe(7);
});

it('AC6: blocks unauthorized CloseShift and RecordCashMovement actors and enforces stale-model transactional re-checks', function () {
    $tenantA = Tenant::factory()->active()->create();
    $tenantB = Tenant::factory()->active()->create();
    $suspendedTenant = Tenant::factory()->suspended()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create();
    $branchA2 = Branch::factory()->forTenant($tenantA)->create();
    $branchS1 = Branch::factory()->forTenant($suspendedTenant)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $managerA1 = User::factory()->manager($branchA1)->create();
    $managerA2 = User::factory()->manager($branchA2)->create();
    $cashierA1 = User::factory()->cashier($branchA1)->create();
    $otherCashierA1 = User::factory()->cashier($branchA1)->create();
    $inactiveCashierA1 = User::factory()->cashier($branchA1)->inactive()->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();
    $suspendedOwner = User::factory()->forTenant($suspendedTenant)->owner()->create();

    $openShift = new OpenShift;
    $recordMovement = new RecordCashMovement;
    $closeShift = new CloseShift;

    $openShiftA1 = $openShift->execute($cashierA1, [
        'branch_id' => $branchA1->getKey(),
        'opening_cash_paisa' => 10_000,
    ]);
    $suspendedShift = Shift::factory()->forBranch($branchS1)->forUser($suspendedOwner)->create();

    // Unauthorized actors denied on CloseShift
    foreach ([$otherCashierA1, $managerA2, $ownerB, $inactiveCashierA1] as $unauthorized) {
        expect(fn () => $closeShift->execute($unauthorized, $openShiftA1, [
            'counted_cash_paisa' => 10_000,
        ]))->toThrow(AuthorizationException::class);
    }

    expect(fn () => $closeShift->execute($suspendedOwner, $suspendedShift, [
        'counted_cash_paisa' => 10_000,
    ]))->toThrow(AuthorizationException::class);

    // Inactive user and suspended tenant denied on RecordCashMovement
    expect(fn () => $recordMovement->execute($inactiveCashierA1, $openShiftA1, [
        'direction' => 'in',
        'amount_paisa' => 1_000,
        'reason' => 'Inactive actor attempt',
    ]))->toThrow(AuthorizationException::class);

    expect(fn () => $recordMovement->execute($suspendedOwner, $suspendedShift, [
        'direction' => 'in',
        'amount_paisa' => 1_000,
        'reason' => 'Suspended tenant attempt',
    ]))->toThrow(AuthorizationException::class);

    // Stale open $shift in memory after manager closes it concurrently
    $staleOpenShift = Shift::withoutTenantScope()->findOrFail($openShiftA1->getKey());
    $closeShift->execute($managerA1, $openShiftA1, ['counted_cash_paisa' => 10_000]);

    expect($staleOpenShift->isOpen())->toBeTrue();

    expect(fn () => $recordMovement->execute($cashierA1, $staleOpenShift, [
        'direction' => 'in',
        'amount_paisa' => 500,
        'reason' => 'Stale shift movement',
    ]))->toThrow(ValidationException::class, __('messages.shift_already_closed'));

    expect(fn () => $closeShift->execute($cashierA1, $staleOpenShift, [
        'counted_cash_paisa' => 10_000,
    ]))->toThrow(ValidationException::class, __('messages.shift_already_closed'));

    // Stale active $actor in memory after DB deactivation is rejected inside locked transaction
    $staleCashier = User::factory()->cashier($branchA1)->create();
    $staleCashier->load('tenant');
    $staleActorShift = $openShift->execute($staleCashier, [
        'branch_id' => $branchA1->getKey(),
        'opening_cash_paisa' => 5_000,
    ]);

    DB::table('users')->where('id', $staleCashier->getKey())->update(['is_active' => false]);

    expect($staleCashier->isActive())->toBeTrue();

    expect(fn () => $recordMovement->execute($staleCashier, $staleActorShift, [
        'direction' => 'in',
        'amount_paisa' => 500,
        'reason' => 'Stale deactivated actor movement',
    ]))->toThrow(AuthorizationException::class);

    expect(fn () => $closeShift->execute($staleCashier, $staleActorShift, [
        'counted_cash_paisa' => 5_000,
    ]))->toThrow(AuthorizationException::class);

    // Close via owner so staleCashier has no open shift, then prove stale actor cannot open a new shift either
    $closeShift->execute($ownerA, $staleActorShift, ['counted_cash_paisa' => 5_000]);

    expect(fn () => $openShift->execute($staleCashier, [
        'branch_id' => $branchA1->getKey(),
        'opening_cash_paisa' => 0,
    ]))->toThrow(AuthorizationException::class);
});
