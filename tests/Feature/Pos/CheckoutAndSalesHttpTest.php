<?php

use App\Actions\Shifts\OpenShift;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use Inertia\Testing\AssertableInertia as Assert;

function checkoutHttpSetup(): array
{
    $tenant = Tenant::factory()->active()->create(['cashier_max_discount_bps' => 500]);
    $branch = Branch::factory()->forTenant($tenant)->create([
        'name' => 'Main Counter',
        'address' => '123 Mall Road, Lahore',
        'receipt_header' => 'Welcome to Demo Store',
        'receipt_footer' => 'No returns after 7 days',
    ]);
    $otherBranch = Branch::factory()->forTenant($tenant)->create(['name' => 'Second Branch']);

    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $manager = User::factory()->manager($branch)->create();
    $cashier = User::factory()->cashier($branch)->create();
    $otherCashier = User::factory()->cashier($branch)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $unit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create([
        'code' => 'PRD-0001',
        'name' => 'Blue Pencil',
        'name_ur' => 'نیلی پنسل',
        'track_stock' => true,
    ]);
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($unit)->create(['name' => 'Default']);

    $singlePack = VariantPack::factory()->forVariant($variant)->create([
        'name' => 'Single',
        'base_quantity' => '1.000',
        'price_paisa' => 2_000, // Rs 20.00
        'barcode' => 'PENCIL-1',
    ]);

    $boxPack = VariantPack::factory()->forVariant($variant)->create([
        'name' => 'Box',
        'base_quantity' => '12.000',
        'price_paisa' => 20_000, // Rs 200.00
        'barcode' => 'PENCIL-12',
    ]);

    $inactivePack = VariantPack::factory()->forVariant($variant)->inactive()->create([
        'name' => 'Old Pack',
        'base_quantity' => '6.000',
        'price_paisa' => 11_000,
        'barcode' => 'PENCIL-OLD',
    ]);

    BranchStock::factory()->forTenant($tenant)->forBranch($branch)->forVariant($variant)->create([
        'quantity' => '15.000',
        'average_cost' => '10.0000',
    ]);

    return compact(
        'tenant',
        'branch',
        'otherBranch',
        'owner',
        'manager',
        'cashier',
        'otherCashier',
        'variant',
        'singlePack',
        'boxPack',
        'inactivePack',
    );
}

it('requires an open shift for checkout lookups and finds active barcodes case-insensitively without exposing cost', function () {
    $s = checkoutHttpSetup();

    // Without open shift: checkout renders openShift = null, lookups return 422
    $this->actingAs($s['cashier'])
        ->get(route('pos.checkout.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pos/checkout')
            ->where('openShift', null)
            ->where('quickPacks', []));

    $this->actingAs($s['cashier'])
        ->getJson(route('pos.checkout.barcode', ['barcode' => 'pencil-1']))
        ->assertUnprocessable();

    $this->actingAs($s['cashier'])
        ->getJson(route('pos.checkout.search', ['q' => 'Pencil']))
        ->assertUnprocessable();

    // Open shift for cashier
    $shift = app(OpenShift::class)->execute($s['cashier'], [
        'branch_id' => $s['branch']->id,
        'opening_cash_paisa' => 50_000,
    ]);

    $this->actingAs($s['cashier'])
        ->get(route('pos.checkout.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pos/checkout')
            ->where('openShift.id', $shift->id)
            ->has('quickPacks', 2)
            ->missing('quickPacks.0.average_cost')
            ->missing('quickPacks.0.unit_cost'));

    // Case-insensitive barcode lookup returns active pack with stock and zero cost fields
    $barcodeResponse = $this->actingAs($s['cashier'])
        ->getJson(route('pos.checkout.barcode', ['barcode' => 'pencil-12']))
        ->assertOk()
        ->assertJsonPath('pack.id', $s['boxPack']->id)
        ->assertJsonPath('pack.available_stock', '15.000');

    expect($barcodeResponse->json('pack'))->not->toHaveKeys(['average_cost', 'unit_cost', 'cogs_paisa', 'gross_profit_paisa']);

    // Inactive or missing barcode returns 404
    $this->actingAs($s['cashier'])
        ->getJson(route('pos.checkout.barcode', ['barcode' => 'PENCIL-OLD']))
        ->assertNotFound();
    $this->actingAs($s['cashier'])
        ->getJson(route('pos.checkout.barcode', ['barcode' => 'DOES-NOT-EXIST']))
        ->assertNotFound();

    // Search supports Urdu name, omits cost fields, and escapes ILIKE wildcards safely
    $searchResponse = $this->actingAs($s['cashier'])
        ->getJson(route('pos.checkout.search', ['q' => 'نیلی']))
        ->assertOk()
        ->assertJsonCount(2, 'packs');

    expect($searchResponse->json('packs.0'))->not->toHaveKeys(['average_cost', 'unit_cost', 'cogs_paisa', 'gross_profit_paisa']);

    $this->actingAs($s['cashier'])
        ->getJson(route('pos.checkout.search', ['q' => '%']))
        ->assertOk()
        ->assertJsonCount(0, 'packs');
});

it('completes multi-pack cash sales, enforces cashier discount cap and zero-stock blocks, and replays idempotency cleanly', function () {
    $s = checkoutHttpSetup();

    $shift = app(OpenShift::class)->execute($s['cashier'], [
        'branch_id' => $s['branch']->id,
        'opening_cash_paisa' => 10_000,
    ]);

    // Reject float inputs at HTTP boundary
    $this->actingAs($s['cashier'])
        ->from(route('pos.checkout.index'))
        ->post(route('pos.checkout.store'), [
            'shift_id' => $shift->id,
            'idempotency_key' => 'float-check-1',
            'items' => [[
                'variant_pack_id' => $s['singlePack']->id,
                'quantity' => '1',
                'discount_pkr' => 1.5,
            ]],
            'payment' => ['method' => 'cash', 'tendered_pkr' => '20.00'],
        ])
        ->assertSessionHasErrors('items.0.discount_pkr');

    // Enforce cashier max discount cap (5% of Rs 200 = Rs 10 max; Rs 15 rejected)
    $this->actingAs($s['cashier'])
        ->from(route('pos.checkout.index'))
        ->post(route('pos.checkout.store'), [
            'shift_id' => $shift->id,
            'idempotency_key' => 'discount-cap-check-1',
            'items' => [[
                'variant_pack_id' => $s['boxPack']->id,
                'quantity' => '1',
                'discount_pkr' => '15.00',
            ]],
            'payment' => ['method' => 'cash', 'tendered_pkr' => '200.00'],
        ])
        ->assertSessionHasErrors('items.0.discount_pkr');

    // Block multi-pack combined quantity exceeding stock (1 box = 12 + 4 singles = 16 > 15 stock)
    $this->actingAs($s['cashier'])
        ->from(route('pos.checkout.index'))
        ->post(route('pos.checkout.store'), [
            'shift_id' => $shift->id,
            'idempotency_key' => 'oversell-check-1',
            'items' => [
                ['variant_pack_id' => $s['boxPack']->id, 'quantity' => '1', 'discount_pkr' => '0'],
                ['variant_pack_id' => $s['singlePack']->id, 'quantity' => '4', 'discount_pkr' => '0'],
            ],
            'payment' => ['method' => 'cash', 'tendered_pkr' => '300.00'],
        ])
        ->assertSessionHasErrors('items');

    // Valid multi-pack checkout: 1 box (Rs 200, discount Rs 10 = Rs 190) + 3 singles (Rs 60) = Rs 250 total, tendered Rs 300, change Rs 50
    $payload = [
        'shift_id' => $shift->id,
        'idempotency_key' => 'sale-idem-uuid-001',
        'items' => [
            ['variant_pack_id' => $s['boxPack']->id, 'quantity' => '1', 'discount_pkr' => '10.00'],
            ['variant_pack_id' => $s['singlePack']->id, 'quantity' => '3', 'discount_pkr' => '0.00'],
        ],
        'payment' => ['method' => 'cash', 'tendered_pkr' => '300.00'],
    ];

    $response = $this->actingAs($s['cashier'])->post(route('pos.checkout.store'), $payload);
    $sale = Sale::withoutTenantScope()->firstOrFail();

    $response->assertRedirect(route('pos.sales.show', ['sale' => $sale, 'print' => 1]));

    expect($sale->receipt_no)->toBe('RCP-000001')
        ->and($sale->total_paisa)->toBe(25_000)
        ->and((string) BranchStock::withoutTenantScope()->where('variant_id', $s['variant']->id)->value('quantity'))->toBe('0.000');

    // Exact idempotency replay redirects to the SAME sale without duplicating rows or stock deductions
    $this->actingAs($s['cashier'])
        ->post(route('pos.checkout.store'), $payload)
        ->assertRedirect(route('pos.sales.show', ['sale' => $sale, 'print' => 1]));

    expect(Sale::withoutTenantScope()->count())->toBe(1)
        ->and(StockMovement::withoutTenantScope()->where('reference_type', 'sale')->count())->toBe(1);

    // Same idempotency_key with modified payload returns 422 conflict
    $modified = $payload;
    $modified['payment']['tendered_pkr'] = '500.00';

    $this->actingAs($s['cashier'])
        ->from(route('pos.checkout.index'))
        ->post(route('pos.checkout.store'), $modified)
        ->assertSessionHasErrors('idempotency_key');

    // Receipt page renders 80mm details without exposing cost/profit fields
    $this->actingAs($s['cashier'])
        ->get(route('pos.sales.show', ['sale' => $sale, 'print' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pos/sales/show')
            ->where('autoPrint', true)
            ->where('receipt.receipt_no', 'RCP-000001')
            ->where('receipt.branch.receipt_header', 'Welcome to Demo Store')
            ->where('receipt.branch.receipt_footer', 'No returns after 7 days')
            ->where('receipt.total_paisa', 25_000)
            ->where('receipt.payment.tendered_paisa', 30_000)
            ->where('receipt.payment.change_paisa', 5_000)
            ->has('receipt.items', 2)
            ->missing('receipt.items.0.unit_cost')
            ->missing('receipt.items.1.unit_cost'));
});

it('scopes sales and receipts by role, branch, and tenant and allows manager discount override', function () {
    $s = checkoutHttpSetup();

    // Manager opens shift and overrides cashier discount limit (50% discount = Rs 100 off Rs 200)
    $managerShift = app(OpenShift::class)->execute($s['manager'], [
        'branch_id' => $s['branch']->id,
        'opening_cash_paisa' => 0,
    ]);

    $this->actingAs($s['manager'])
        ->post(route('pos.checkout.store'), [
            'shift_id' => $managerShift->id,
            'idempotency_key' => 'mgr-override-001',
            'items' => [[
                'variant_pack_id' => $s['boxPack']->id,
                'quantity' => '1',
                'discount_pkr' => '100.00',
            ]],
            'payment' => ['method' => 'cash', 'tendered_pkr' => '100.00'],
        ])
        ->assertRedirect();

    $managerSale = Sale::withoutTenantScope()->where('user_id', $s['manager']->id)->firstOrFail();

    // Cashier cannot view manager's sale in sales list or receipt detail
    $this->actingAs($s['cashier'])
        ->get(route('pos.sales.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pos/sales/index')
            ->has('sales.data', 0));

    $this->actingAs($s['cashier'])->get(route('pos.sales.show', $managerSale))->assertForbidden();

    // Other branch manager cannot view main branch sale or filter by main branch
    $otherManager = User::factory()->manager($s['otherBranch'])->create();
    $this->actingAs($otherManager)->get(route('pos.sales.show', $managerSale))->assertForbidden();
    $this->actingAs($otherManager)->get(route('pos.sales.index', ['branch_id' => $s['branch']->id]))->assertNotFound();

    // Owner sees sale, can search by receipt_no, and sees no cost fields
    $this->actingAs($s['owner'])
        ->get(route('pos.sales.index', ['search' => $managerSale->receipt_no]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pos/sales/index')
            ->has('sales.data', 1)
            ->where('sales.data.0.receipt_no', $managerSale->receipt_no)
            ->missing('sales.data.0.cogs_paisa')
            ->missing('sales.data.0.gross_profit_paisa'));

    // Cross-tenant sale returns 404
    $foreignTenant = Tenant::factory()->active()->create();
    $foreignBranch = Branch::factory()->forTenant($foreignTenant)->create();
    $foreignUser = User::factory()->cashier($foreignBranch)->create();
    $foreignShift = app(OpenShift::class)->execute($foreignUser, [
        'branch_id' => $foreignBranch->id,
        'opening_cash_paisa' => 0,
    ]);
    $foreignSale = Sale::factory()->forShift($foreignShift)->create();

    $this->actingAs($s['owner'])->get(route('pos.sales.show', $foreignSale->id))->assertNotFound();
});

it('enforces closed-shift, wrong-user shift, tender, quantity precision, sales date/shift filters, and active-account guards', function () {
    $s = checkoutHttpSetup();

    $cashierShift = app(OpenShift::class)->execute($s['cashier'], [
        'branch_id' => $s['branch']->id,
        'opening_cash_paisa' => 0,
    ]);
    $otherShift = app(OpenShift::class)->execute($s['otherCashier'], [
        'branch_id' => $s['branch']->id,
        'opening_cash_paisa' => 0,
    ]);

    // Wrong user's shift_id returns 403
    $this->actingAs($s['cashier'])
        ->post(route('pos.checkout.store'), [
            'shift_id' => $otherShift->id,
            'idempotency_key' => 'wrong-shift-001',
            'items' => [['variant_pack_id' => $s['singlePack']->id, 'quantity' => '1', 'discount_pkr' => '0']],
            'payment' => ['method' => 'cash', 'tendered_pkr' => '20.00'],
        ])
        ->assertForbidden();

    // Float quantity rejected
    $this->actingAs($s['cashier'])
        ->from(route('pos.checkout.index'))
        ->post(route('pos.checkout.store'), [
            'shift_id' => $cashierShift->id,
            'idempotency_key' => 'float-qty-001',
            'items' => [['variant_pack_id' => $s['singlePack']->id, 'quantity' => 1.5, 'discount_pkr' => '0']],
            'payment' => ['method' => 'cash', 'tendered_pkr' => '30.00'],
        ])
        ->assertSessionHasErrors('items.0.quantity');

    // Fractional quantity on non-decimal unit (pcs) rejected
    $this->actingAs($s['cashier'])
        ->from(route('pos.checkout.index'))
        ->post(route('pos.checkout.store'), [
            'shift_id' => $cashierShift->id,
            'idempotency_key' => 'frac-qty-001',
            'items' => [['variant_pack_id' => $s['singlePack']->id, 'quantity' => '1.5', 'discount_pkr' => '0']],
            'payment' => ['method' => 'cash', 'tendered_pkr' => '30.00'],
        ])
        ->assertSessionHasErrors('items.0.quantity');

    // Insufficient tendered_pkr remapped to payment.tendered_pkr
    $this->actingAs($s['cashier'])
        ->from(route('pos.checkout.index'))
        ->post(route('pos.checkout.store'), [
            'shift_id' => $cashierShift->id,
            'idempotency_key' => 'short-tender-001',
            'items' => [['variant_pack_id' => $s['singlePack']->id, 'quantity' => '1', 'discount_pkr' => '0']],
            'payment' => ['method' => 'cash', 'tendered_pkr' => '10.00'],
        ])
        ->assertSessionHasErrors('payment.tendered_pkr');

    // Complete valid sale, then close shift and test closed-shift checkout block
    $this->actingAs($s['cashier'])
        ->post(route('pos.checkout.store'), [
            'shift_id' => $cashierShift->id,
            'idempotency_key' => 'valid-before-close-001',
            'items' => [['variant_pack_id' => $s['singlePack']->id, 'quantity' => '1', 'discount_pkr' => '0']],
            'payment' => ['method' => 'cash', 'tendered_pkr' => '20.00'],
        ])
        ->assertRedirect();

    $sale = Sale::withoutTenantScope()->where('shift_id', $cashierShift->id)->firstOrFail();

    $this->actingAs($s['cashier'])
        ->post(route('pos.shifts.close', $cashierShift), ['counted_cash_pkr' => '20.00'])
        ->assertRedirect();

    $this->actingAs($s['cashier'])
        ->from(route('pos.checkout.index'))
        ->post(route('pos.checkout.store'), [
            'shift_id' => $cashierShift->id,
            'idempotency_key' => 'closed-shift-001',
            'items' => [['variant_pack_id' => $s['singlePack']->id, 'quantity' => '1', 'discount_pkr' => '0']],
            'payment' => ['method' => 'cash', 'tendered_pkr' => '20.00'],
        ])
        ->assertSessionHasErrors('shift_id');

    // Sales shift_id and date filters (branch-timezone aware)
    $saleDate = $sale->created_at->setTimezone($s['branch']->timezone)->format('Y-m-d');
    $wrongDate = $sale->created_at->setTimezone($s['branch']->timezone)->subDay()->format('Y-m-d');

    $this->actingAs($s['owner'])
        ->get(route('pos.sales.index', ['shift_id' => $cashierShift->id, 'date' => $saleDate]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('sales.data', 1)->where('sales.data.0.id', $sale->id));

    $this->actingAs($s['owner'])
        ->get(route('pos.sales.index', ['date' => $wrongDate]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('sales.data', 0));

    $this->actingAs($s['owner'])
        ->get(route('pos.sales.index', ['date' => '2026-02-30']))
        ->assertUnprocessable();

    $this->actingAs($s['owner'])
        ->get(route('pos.sales.index', ['shift_id' => $otherShift->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('sales.data', 0));

    // Inactive user & suspended tenant blocked on checkout and sales
    $inactiveUser = User::factory()->cashier($s['branch'])->inactive()->create();
    $this->actingAs($inactiveUser)->get(route('pos.checkout.index'))->assertRedirect(route('login'));
    $this->actingAs($inactiveUser)->get(route('pos.sales.index'))->assertRedirect(route('login'));

    $suspendedTenant = Tenant::factory()->suspended()->create();
    $suspendedBranch = Branch::factory()->forTenant($suspendedTenant)->create();
    $suspendedUser = User::factory()->cashier($suspendedBranch)->create();
    $this->actingAs($suspendedUser)->get(route('pos.checkout.index'))->assertRedirect(route('login'));
    $this->actingAs($suspendedUser)->get(route('pos.sales.index'))->assertRedirect(route('login'));
});
