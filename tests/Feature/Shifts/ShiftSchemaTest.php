<?php

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function insertRawShift(array $overrides): int
{
    $now = now()->toDateTimeString();

    return (int) DB::table('shifts')->insertGetId(array_merge([
        'opened_at' => $now,
        'closed_at' => null,
        'closed_by' => null,
        'opening_cash_paisa' => 10_000,
        'expected_cash_paisa' => null,
        'counted_cash_paisa' => null,
        'note' => null,
        'created_at' => $now,
        'updated_at' => $now,
    ], $overrides));
}

function insertRawCashMovement(array $overrides): int
{
    $now = now()->toDateTimeString();

    return (int) DB::table('cash_movements')->insertGetId(array_merge([
        'direction' => 'in',
        'amount_paisa' => 5_000,
        'reason' => 'Float top-up',
        'created_at' => $now,
        'updated_at' => $now,
    ], $overrides));
}

it('AC1: creates shifts and cash_movements tables with required columns and unique constraints in PostgreSQL', function () {
    expect(Schema::hasTable('shifts'))->toBeTrue()
        ->and(Schema::hasColumns('shifts', [
            'id', 'tenant_id', 'branch_id', 'user_id', 'closed_by',
            'opened_at', 'closed_at', 'opening_cash_paisa',
            'expected_cash_paisa', 'counted_cash_paisa', 'note',
            'created_at', 'updated_at',
        ]))->toBeTrue()
        ->and(Schema::hasTable('cash_movements'))->toBeTrue()
        ->and(Schema::hasColumns('cash_movements', [
            'id', 'tenant_id', 'shift_id', 'direction', 'amount_paisa',
            'reason', 'user_id', 'created_at', 'updated_at',
        ]))->toBeTrue();

    $indexes = collect(DB::select("
        SELECT indexname
        FROM pg_indexes
        WHERE schemaname = 'public'
          AND tablename IN ('shifts', 'cash_movements')
    "))->pluck('indexname')->all();

    expect($indexes)->toContain('shifts_tenant_branch_id_unique')
        ->and($indexes)->toContain('shifts_one_open_per_user_unique')
        ->and($indexes)->toContain('shifts_tenant_branch_opened_at_index')
        ->and($indexes)->toContain('shifts_tenant_user_opened_at_index')
        ->and($indexes)->toContain('cash_movements_tenant_shift_created_at_index');
});

it('AC1: rejects cross-tenant foreign keys on shifts and cash_movements at the database level', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $userA = User::factory()->forTenant($tenantA)->cashier($branchA)->create();
    $userB = User::factory()->forTenant($tenantB)->cashier($branchB)->create();

    // Cross-tenant branch on shift
    expect(fn () => DB::transaction(fn () => insertRawShift([
        'tenant_id' => $tenantA->getKey(),
        'branch_id' => $branchB->getKey(),
        'user_id' => $userA->getKey(),
    ])))->toThrow(QueryException::class);

    // Cross-tenant user on shift
    expect(fn () => DB::transaction(fn () => insertRawShift([
        'tenant_id' => $tenantA->getKey(),
        'branch_id' => $branchA->getKey(),
        'user_id' => $userB->getKey(),
    ])))->toThrow(QueryException::class);

    // Cross-tenant closed_by on shift
    $now = now()->toDateTimeString();
    expect(fn () => DB::transaction(fn () => insertRawShift([
        'tenant_id' => $tenantA->getKey(),
        'branch_id' => $branchA->getKey(),
        'user_id' => $userA->getKey(),
        'opened_at' => $now,
        'closed_at' => $now,
        'closed_by' => $userB->getKey(),
        'expected_cash_paisa' => 10_000,
        'counted_cash_paisa' => 10_000,
    ])))->toThrow(QueryException::class);

    $shiftAId = insertRawShift([
        'tenant_id' => $tenantA->getKey(),
        'branch_id' => $branchA->getKey(),
        'user_id' => $userA->getKey(),
    ]);

    // Cross-tenant shift_id on cash_movements
    expect(fn () => DB::transaction(fn () => insertRawCashMovement([
        'tenant_id' => $tenantB->getKey(),
        'shift_id' => $shiftAId,
        'user_id' => $userB->getKey(),
    ])))->toThrow(QueryException::class);

    // Cross-tenant user_id on cash_movements
    expect(fn () => DB::transaction(fn () => insertRawCashMovement([
        'tenant_id' => $tenantA->getKey(),
        'shift_id' => $shiftAId,
        'user_id' => $userB->getKey(),
    ])))->toThrow(QueryException::class);
});

it('AC1: enforces partial unique one-open-shift-per-user and allows reopening after close', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $cashier = User::factory()->forTenant($tenant)->cashier($branch)->create();

    $firstShiftId = insertRawShift([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
    ]);

    // Second open shift for same user rejected by partial unique index
    expect(fn () => DB::transaction(fn () => insertRawShift([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
    ])))->toThrow(QueryException::class);

    // Close the first shift (allowed transition)
    DB::table('shifts')->where('id', $firstShiftId)->update([
        'closed_at' => now()->addMinute()->toDateTimeString(),
        'closed_by' => $cashier->getKey(),
        'expected_cash_paisa' => 10_000,
        'counted_cash_paisa' => 10_000,
        'updated_at' => now()->addMinute()->toDateTimeString(),
    ]);

    // Opening a new shift after closing succeeds
    $secondShiftId = insertRawShift([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
    ]);

    expect($secondShiftId)->toBeGreaterThan($firstShiftId);
});

it('AC1: enforces CHECK constraints on shifts and cash_movements', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $cashier = User::factory()->forTenant($tenant)->cashier($branch)->create();

    $openedAt = now();

    // Negative opening_cash_paisa
    expect(fn () => DB::transaction(fn () => insertRawShift([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
        'opening_cash_paisa' => -1,
    ])))->toThrow(QueryException::class);

    // Blank / untrimmed shift note
    expect(fn () => DB::transaction(fn () => insertRawShift([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
        'note' => '   ',
    ])))->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => insertRawShift([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
        'note' => ' padded ',
    ])))->toThrow(QueryException::class);

    // Partial close columns (missing expected_cash_paisa)
    expect(fn () => DB::transaction(fn () => insertRawShift([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
        'opened_at' => $openedAt->toDateTimeString(),
        'closed_at' => $openedAt->copy()->addMinute()->toDateTimeString(),
        'closed_by' => $cashier->getKey(),
        'counted_cash_paisa' => 10_000,
    ])))->toThrow(QueryException::class);

    // closed_at earlier than opened_at
    expect(fn () => DB::transaction(fn () => insertRawShift([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
        'opened_at' => $openedAt->toDateTimeString(),
        'closed_at' => $openedAt->copy()->subSecond()->toDateTimeString(),
        'closed_by' => $cashier->getKey(),
        'expected_cash_paisa' => 10_000,
        'counted_cash_paisa' => 10_000,
    ])))->toThrow(QueryException::class);

    // Negative counted_cash_paisa
    expect(fn () => DB::transaction(fn () => insertRawShift([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
        'opened_at' => $openedAt->toDateTimeString(),
        'closed_at' => $openedAt->copy()->addMinute()->toDateTimeString(),
        'closed_by' => $cashier->getKey(),
        'expected_cash_paisa' => 10_000,
        'counted_cash_paisa' => -1,
    ])))->toThrow(QueryException::class);

    // Negative expected_cash_paisa IS allowed on closed shift
    $signedShiftId = insertRawShift([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
        'opened_at' => $openedAt->toDateTimeString(),
        'closed_at' => $openedAt->copy()->addMinute()->toDateTimeString(),
        'closed_by' => $cashier->getKey(),
        'expected_cash_paisa' => -5_000,
        'counted_cash_paisa' => 0,
    ]);
    expect($signedShiftId)->toBeGreaterThan(0);

    $openShiftId = insertRawShift([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
    ]);

    // Invalid cash movement direction
    expect(fn () => DB::transaction(fn () => insertRawCashMovement([
        'tenant_id' => $tenant->getKey(),
        'shift_id' => $openShiftId,
        'user_id' => $cashier->getKey(),
        'direction' => 'refund',
    ])))->toThrow(QueryException::class);

    // Zero or negative cash movement amount
    expect(fn () => DB::transaction(fn () => insertRawCashMovement([
        'tenant_id' => $tenant->getKey(),
        'shift_id' => $openShiftId,
        'user_id' => $cashier->getKey(),
        'amount_paisa' => 0,
    ])))->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => insertRawCashMovement([
        'tenant_id' => $tenant->getKey(),
        'shift_id' => $openShiftId,
        'user_id' => $cashier->getKey(),
        'amount_paisa' => -100,
    ])))->toThrow(QueryException::class);

    // Blank or untrimmed reason
    expect(fn () => DB::transaction(fn () => insertRawCashMovement([
        'tenant_id' => $tenant->getKey(),
        'shift_id' => $openShiftId,
        'user_id' => $cashier->getKey(),
        'reason' => '   ',
    ])))->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => insertRawCashMovement([
        'tenant_id' => $tenant->getKey(),
        'shift_id' => $openShiftId,
        'user_id' => $cashier->getKey(),
        'reason' => ' Safe drop ',
    ])))->toThrow(QueryException::class);
});

it('AC1: enforces immutability and transition triggers on shifts and cash_movements', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $cashier = User::factory()->forTenant($tenant)->cashier($branch)->create();

    $shiftId = insertRawShift([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'user_id' => $cashier->getKey(),
    ]);

    $movementId = insertRawCashMovement([
        'tenant_id' => $tenant->getKey(),
        'shift_id' => $shiftId,
        'user_id' => $cashier->getKey(),
        'direction' => 'out',
        'amount_paisa' => 2_500,
        'reason' => 'Tea & snacks',
    ]);

    // Deleting an open shift is blocked
    expect(fn () => DB::transaction(fn () => DB::table('shifts')->where('id', $shiftId)->delete()))
        ->toThrow(QueryException::class);

    // Updating an open shift without closing is blocked
    expect(fn () => DB::transaction(fn () => DB::table('shifts')->where('id', $shiftId)->update(['note' => 'Updated'])))
        ->toThrow(QueryException::class);

    // Updating core shift fields while closing is blocked
    expect(fn () => DB::transaction(fn () => DB::table('shifts')->where('id', $shiftId)->update([
        'opening_cash_paisa' => 99_999,
        'closed_at' => now()->addMinute()->toDateTimeString(),
        'closed_by' => $cashier->getKey(),
        'expected_cash_paisa' => 97_499,
        'counted_cash_paisa' => 97_499,
    ])))->toThrow(QueryException::class);

    // Cash movements are append-only (no update, no delete)
    expect(fn () => DB::transaction(fn () => DB::table('cash_movements')->where('id', $movementId)->update(['reason' => 'Tampered'])))
        ->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => DB::table('cash_movements')->where('id', $movementId)->delete()))
        ->toThrow(QueryException::class);

    // Close the shift properly
    DB::table('shifts')->where('id', $shiftId)->update([
        'closed_at' => now()->addMinute()->toDateTimeString(),
        'closed_by' => $cashier->getKey(),
        'expected_cash_paisa' => 7_500,
        'counted_cash_paisa' => 7_500,
        'updated_at' => now()->addMinute()->toDateTimeString(),
    ]);

    // Closed shift cannot be updated or deleted
    expect(fn () => DB::transaction(fn () => DB::table('shifts')->where('id', $shiftId)->update(['note' => 'Post-close tamper'])))
        ->toThrow(QueryException::class);

    expect(fn () => DB::transaction(fn () => DB::table('shifts')->where('id', $shiftId)->delete()))
        ->toThrow(QueryException::class);

    // Inserting cash movement on a closed shift is blocked by BEFORE INSERT trigger
    expect(fn () => DB::transaction(fn () => insertRawCashMovement([
        'tenant_id' => $tenant->getKey(),
        'shift_id' => $shiftId,
        'user_id' => $cashier->getKey(),
        'direction' => 'in',
        'amount_paisa' => 1_000,
        'reason' => 'Late entry',
    ])))->toThrow(QueryException::class);
});

it('AC1: rolls back and re-applies Phase 4a migrations cleanly', function () {
    $steps = DB::table('migrations')
        ->where('migration', '>=', '2026_12_16_000016_create_shifts_table')
        ->count();

    Artisan::call('migrate:rollback', ['--step' => $steps]);

    expect(Schema::hasTable('cash_movements'))->toBeFalse()
        ->and(Schema::hasTable('shifts'))->toBeFalse();

    $remainingFunctions = collect(DB::select("
        SELECT proname
        FROM pg_proc
        WHERE proname IN (
            'prevent_invalid_shift_mutation',
            'prevent_cash_movement_mutation',
            'ensure_cash_movement_shift_open'
        )
    "))->pluck('proname')->all();

    expect($remainingFunctions)->toBeEmpty();

    Artisan::call('migrate');

    expect(Schema::hasTable('shifts'))->toBeTrue()
        ->and(Schema::hasTable('cash_movements'))->toBeTrue();
});
