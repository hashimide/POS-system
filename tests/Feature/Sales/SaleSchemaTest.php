<?php

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function insertRawSale(array $overrides): int
{
    $now = now()->toDateTimeString();

    return (int) DB::table('sales')->insertGetId(array_merge([
        'receipt_no' => 'RCP-000001',
        'subtotal_paisa' => 10_000,
        'discount_paisa' => 0,
        'tax_paisa' => 0,
        'rounding_paisa' => 0,
        'total_paisa' => 10_000,
        'idempotency_key' => 'idem-key-1',
        'request_fingerprint' => hash('sha256', 'default-sale'),
        'created_at' => $now,
        'updated_at' => $now,
    ], $overrides));
}

function insertRawSaleItem(array $overrides): int
{
    $now = now()->toDateTimeString();

    return (int) DB::table('sale_items')->insertGetId(array_merge([
        'product_name' => 'Pencil',
        'variant_name' => 'HB',
        'pack_name' => 'Single',
        'base_quantity_per_pack' => '1.000',
        'quantity' => '1.000',
        'unit_price_paisa' => 10_000,
        'unit_cost' => '7.5000',
        'discount_paisa' => 0,
        'tax_paisa' => 0,
        'line_total_paisa' => 10_000,
        'created_at' => $now,
        'updated_at' => $now,
    ], $overrides));
}

function insertRawPayment(array $overrides): int
{
    $now = now()->toDateTimeString();

    return (int) DB::table('payments')->insertGetId(array_merge([
        'method' => 'cash',
        'amount_paisa' => 10_000,
        'tendered_paisa' => 10_000,
        'change_paisa' => 0,
        'created_at' => $now,
        'updated_at' => $now,
    ], $overrides));
}

function expectSqlState(callable $callback, string $expectedCode): void
{
    try {
        DB::transaction($callback);
        test()->fail("Expected QueryException with SQLSTATE {$expectedCode}, but none was thrown.");
    } catch (QueryException $exception) {
        expect((string) $exception->getCode())->toBe($expectedCode);
    }
}

it('AC1: creates Phase 4b columns, tables, and indexes in PostgreSQL', function () {
    expect(Schema::hasColumn('tenants', 'cashier_max_discount_bps'))->toBeTrue()
        ->and(Schema::hasTable('sales'))->toBeTrue()
        ->and(Schema::hasColumns('sales', [
            'id', 'tenant_id', 'branch_id', 'shift_id', 'user_id',
            'receipt_no', 'subtotal_paisa', 'discount_paisa', 'tax_paisa',
            'rounding_paisa', 'total_paisa', 'idempotency_key',
            'request_fingerprint', 'created_at', 'updated_at',
        ]))->toBeTrue()
        ->and(Schema::hasTable('sale_items'))->toBeTrue()
        ->and(Schema::hasColumns('sale_items', [
            'id', 'tenant_id', 'sale_id', 'variant_id', 'variant_pack_id',
            'product_name', 'variant_name', 'pack_name',
            'base_quantity_per_pack', 'quantity', 'unit_price_paisa',
            'unit_cost', 'discount_paisa', 'tax_paisa', 'line_total_paisa',
            'created_at', 'updated_at',
        ]))->toBeTrue()
        ->and(Schema::hasTable('payments'))->toBeTrue()
        ->and(Schema::hasColumns('payments', [
            'id', 'tenant_id', 'sale_id', 'method', 'amount_paisa',
            'tendered_paisa', 'change_paisa', 'created_at', 'updated_at',
        ]))->toBeTrue();

    $indexes = collect(DB::select("
        SELECT indexname
        FROM pg_indexes
        WHERE schemaname = 'public'
          AND tablename IN ('sales', 'sale_items', 'payments')
    "))->pluck('indexname')->all();

    expect($indexes)->toContain('sales_tenant_branch_receipt_no_unique')
        ->and($indexes)->toContain('sales_tenant_idempotency_key_unique')
        ->and($indexes)->toContain('sales_tenant_branch_created_at_index')
        ->and($indexes)->toContain('sales_tenant_shift_created_at_index')
        ->and($indexes)->toContain('sales_tenant_user_created_at_index')
        ->and($indexes)->toContain('sale_items_tenant_sale_id_index')
        ->and($indexes)->toContain('payments_tenant_sale_method_index');
});

it('AC1: enforces tenants.cashier_max_discount_bps bounds and composite cross-tenant/cross-branch/pack-mismatch foreign keys', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    expect((int) DB::table('tenants')->where('id', $tenantA->getKey())->value('cashier_max_discount_bps'))->toBe(500);

    // Out-of-range cashier_max_discount_bps rejected (23514 CHECK violation)
    expectSqlState(fn () => DB::table('tenants')->where('id', $tenantA->getKey())->update(['cashier_max_discount_bps' => -1]), '23514');
    expectSqlState(fn () => DB::table('tenants')->where('id', $tenantA->getKey())->update(['cashier_max_discount_bps' => 10_001]), '23514');

    $branchA1 = Branch::factory()->forTenant($tenantA)->create();
    $branchA2 = Branch::factory()->forTenant($tenantA)->create();
    $branchB1 = Branch::factory()->forTenant($tenantB)->create();

    $cashierA1 = User::factory()->cashier($branchA1)->create();
    $cashierB1 = User::factory()->cashier($branchB1)->create();

    $shiftA1 = Shift::factory()->forBranch($branchA1)->forUser($cashierA1)->create();
    $shiftB1 = Shift::factory()->forBranch($branchB1)->forUser($cashierB1)->create();

    // Cross-branch shift_id on sales (3-col FK)
    expectSqlState(fn () => insertRawSale([
        'tenant_id' => $tenantA->getKey(),
        'branch_id' => $branchA2->getKey(),
        'shift_id' => $shiftA1->getKey(),
        'user_id' => $cashierA1->getKey(),
    ]), '23503');

    // Cross-tenant shift_id on sales
    expectSqlState(fn () => insertRawSale([
        'tenant_id' => $tenantA->getKey(),
        'branch_id' => $branchA1->getKey(),
        'shift_id' => $shiftB1->getKey(),
        'user_id' => $cashierA1->getKey(),
    ]), '23503');

    // Cross-tenant user_id on sales
    expectSqlState(fn () => insertRawSale([
        'tenant_id' => $tenantA->getKey(),
        'branch_id' => $branchA1->getKey(),
        'shift_id' => $shiftA1->getKey(),
        'user_id' => $cashierB1->getKey(),
    ]), '23503');

    $saleAId = insertRawSale([
        'tenant_id' => $tenantA->getKey(),
        'branch_id' => $branchA1->getKey(),
        'shift_id' => $shiftA1->getKey(),
        'user_id' => $cashierA1->getKey(),
    ]);

    // Duplicate per-branch receipt_no or per-tenant idempotency_key rejected (23505)
    expectSqlState(fn () => insertRawSale([
        'tenant_id' => $tenantA->getKey(),
        'branch_id' => $branchA1->getKey(),
        'shift_id' => $shiftA1->getKey(),
        'user_id' => $cashierA1->getKey(),
        'receipt_no' => 'RCP-000001',
        'idempotency_key' => 'idem-key-2',
    ]), '23505');

    expectSqlState(fn () => insertRawSale([
        'tenant_id' => $tenantA->getKey(),
        'branch_id' => $branchA1->getKey(),
        'shift_id' => $shiftA1->getKey(),
        'user_id' => $cashierA1->getKey(),
        'receipt_no' => 'RCP-000002',
        'idempotency_key' => 'idem-key-1',
    ]), '23505');

    // Same receipt_no and idempotency_key ARE allowed in Tenant B
    $saleBId = insertRawSale([
        'tenant_id' => $tenantB->getKey(),
        'branch_id' => $branchB1->getKey(),
        'shift_id' => $shiftB1->getKey(),
        'user_id' => $cashierB1->getKey(),
        'receipt_no' => 'RCP-000001',
        'idempotency_key' => 'idem-key-1',
    ]);
    expect($saleBId)->toBeGreaterThan(0);

    // Pack-variant mismatch and cross-tenant FKs on sale_items
    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $unitA = Unit::factory()->forTenant($tenantA)->create();
    $productA = Product::factory()->forCategory($categoryA)->create();
    $variantA1 = ProductVariant::factory()->forProduct($productA)->forUnit($unitA)->create(['name' => 'V1']);
    $variantA2 = ProductVariant::factory()->forProduct($productA)->forUnit($unitA)->create(['name' => 'V2']);
    $packA2 = VariantPack::factory()->forVariant($variantA2)->create();

    expectSqlState(fn () => insertRawSaleItem([
        'tenant_id' => $tenantA->getKey(),
        'sale_id' => $saleAId,
        'variant_id' => $variantA1->getKey(),
        'variant_pack_id' => $packA2->getKey(),
    ]), '23503');

    // Cross-tenant sale_id on payments
    expectSqlState(fn () => insertRawPayment([
        'tenant_id' => $tenantB->getKey(),
        'sale_id' => $saleAId,
    ]), '23503');
});

it('AC1: enforces CHECK constraints, stock_movements sale rules, and immutability / open-shift triggers', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $cashier = User::factory()->cashier($branch)->create();
    $shift = Shift::factory()->forBranch($branch)->forUser($cashier)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $unit = Unit::factory()->forTenant($tenant)->create();
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($unit)->create();
    $pack = VariantPack::factory()->forVariant($variant)->create();

    // Bad totals CHECK on sales
    expectSqlState(fn () => insertRawSale([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'shift_id' => $shift->getKey(),
        'user_id' => $cashier->getKey(),
        'subtotal_paisa' => 10_000,
        'discount_paisa' => 1_000,
        'total_paisa' => 9_500,
    ]), '23514');

    // Bad fingerprint hex CHECK on sales
    expectSqlState(fn () => insertRawSale([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'shift_id' => $shift->getKey(),
        'user_id' => $cashier->getKey(),
        'request_fingerprint' => 'not-a-sha256',
    ]), '23514');

    $saleId = insertRawSale([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'shift_id' => $shift->getKey(),
        'user_id' => $cashier->getKey(),
    ]);

    // Bad payment method and mismatched change CHECK on payments
    expectSqlState(fn () => insertRawPayment([
        'tenant_id' => $tenant->getKey(),
        'sale_id' => $saleId,
        'method' => 'card',
    ]), '23514');

    expectSqlState(fn () => insertRawPayment([
        'tenant_id' => $tenant->getKey(),
        'sale_id' => $saleId,
        'amount_paisa' => 10_000,
        'tendered_paisa' => 9_000,
        'change_paisa' => 0,
    ]), '23514');

    expectSqlState(fn () => insertRawPayment([
        'tenant_id' => $tenant->getKey(),
        'sale_id' => $saleId,
        'amount_paisa' => 10_000,
        'tendered_paisa' => 15_000,
        'change_paisa' => 4_000,
    ]), '23514');

    // stock_movements sale CHECK: positive quantity or wrong reference_type rejected
    expectSqlState(fn () => DB::table('stock_movements')->insert([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'variant_id' => $variant->getKey(),
        'type' => 'sale',
        'quantity' => '1.000',
        'reference_type' => 'sale',
        'reference_id' => $saleId,
        'user_id' => $cashier->getKey(),
        'created_at' => now(),
        'updated_at' => now(),
    ]), '23514');

    expectSqlState(fn () => DB::table('stock_movements')->insert([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'variant_id' => $variant->getKey(),
        'type' => 'sale',
        'quantity' => '-1.000',
        'reference_type' => 'goods_receipt',
        'reference_id' => $saleId,
        'user_id' => $cashier->getKey(),
        'created_at' => now(),
        'updated_at' => now(),
    ]), '23514');

    $itemId = insertRawSaleItem([
        'tenant_id' => $tenant->getKey(),
        'sale_id' => $saleId,
        'variant_id' => $variant->getKey(),
        'variant_pack_id' => $pack->getKey(),
    ]);

    $paymentId = insertRawPayment([
        'tenant_id' => $tenant->getKey(),
        'sale_id' => $saleId,
    ]);

    // Immutability triggers on sales, sale_items, payments (SQLSTATE 55000)
    expectSqlState(fn () => DB::table('sales')->where('id', $saleId)->update(['receipt_no' => 'RCP-999999']), '55000');
    expectSqlState(fn () => DB::table('sales')->where('id', $saleId)->delete(), '55000');
    expectSqlState(fn () => DB::table('sale_items')->where('id', $itemId)->update(['pack_name' => 'Tampered']), '55000');
    expectSqlState(fn () => DB::table('sale_items')->where('id', $itemId)->delete(), '55000');
    expectSqlState(fn () => DB::table('payments')->where('id', $paymentId)->update(['amount_paisa' => 0]), '55000');
    expectSqlState(fn () => DB::table('payments')->where('id', $paymentId)->delete(), '55000');

    // Close the shift -> BEFORE INSERT open-shift triggers block new sales, sale_items, and payments (55000)
    DB::table('shifts')->where('id', $shift->getKey())->update([
        'closed_at' => now()->addMinute()->toDateTimeString(),
        'closed_by' => $cashier->getKey(),
        'expected_cash_paisa' => 20_000,
        'counted_cash_paisa' => 20_000,
        'updated_at' => now()->addMinute()->toDateTimeString(),
    ]);

    expectSqlState(fn () => insertRawSale([
        'tenant_id' => $tenant->getKey(),
        'branch_id' => $branch->getKey(),
        'shift_id' => $shift->getKey(),
        'user_id' => $cashier->getKey(),
        'receipt_no' => 'RCP-000002',
        'idempotency_key' => 'idem-closed-shift',
    ]), '55000');

    expectSqlState(fn () => insertRawSaleItem([
        'tenant_id' => $tenant->getKey(),
        'sale_id' => $saleId,
        'variant_id' => $variant->getKey(),
        'variant_pack_id' => $pack->getKey(),
    ]), '55000');

    expectSqlState(fn () => insertRawPayment([
        'tenant_id' => $tenant->getKey(),
        'sale_id' => $saleId,
    ]), '55000');
});

it('AC1: rolls back and re-applies Phase 4b migrations cleanly', function () {
    $steps = DB::table('migrations')
        ->where('migration', '>=', '2026_12_16_000018_add_cashier_max_discount_bps_to_tenants_table')
        ->count();

    Artisan::call('migrate:rollback', ['--step' => $steps]);

    expect(Schema::hasTable('payments'))->toBeFalse()
        ->and(Schema::hasTable('sale_items'))->toBeFalse()
        ->and(Schema::hasTable('sales'))->toBeFalse()
        ->and(Schema::hasColumn('tenants', 'cashier_max_discount_bps'))->toBeFalse();

    $remainingFunctions = collect(DB::select("
        SELECT proname
        FROM pg_proc
        WHERE proname IN (
            'prevent_sale_mutation',
            'ensure_sale_shift_open',
            'prevent_sale_item_mutation',
            'ensure_sale_item_shift_open',
            'prevent_payment_mutation',
            'ensure_payment_shift_open'
        )
    "))->pluck('proname')->all();

    expect($remainingFunctions)->toBeEmpty();

    Artisan::call('migrate');

    expect(Schema::hasTable('sales'))->toBeTrue()
        ->and(Schema::hasTable('sale_items'))->toBeTrue()
        ->and(Schema::hasTable('payments'))->toBeTrue()
        ->and(Schema::hasColumn('tenants', 'cashier_max_discount_bps'))->toBeTrue();
});
