<?php

use App\Actions\DocumentCounters\NextDocumentNumber;
use App\Actions\Sales\CompleteSale;
use App\Actions\Shifts\CloseShift;
use App\Actions\Shifts\OpenShift;
use App\Actions\Shifts\RecordCashMovement;
use App\Enums\DocumentCounterType;
use App\Enums\PaymentMethod;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\DocumentCounter;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

function buildCheckoutFixture(): array
{
    $tenant = Tenant::factory()->active()->create(['name' => 'Checkout Shop']);
    $branch = Branch::factory()->forTenant($tenant)->create(['name' => 'Main Branch']);
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $manager = User::factory()->manager($branch)->create();
    $cashier = User::factory()->cashier($branch)->create();

    $category = Category::factory()->forTenant($tenant)->create(['name' => 'Stationery']);
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'name' => 'Pieces', 'allows_decimal' => false]);
    $kgUnit = Unit::factory()->forTenant($tenant)->decimal()->create(['code' => 'kg', 'name' => 'Kilogram']);

    // Pencil with 3 pack sizes sharing 1 variant stock pool (100 pcs @ Rs 10.6486)
    $pencil = Product::factory()->forCategory($category)->create(['code' => 'PRD-0001', 'name' => 'HB Pencil', 'track_stock' => true]);
    $pencilVariant = ProductVariant::factory()->forProduct($pencil)->forUnit($pcsUnit)->create(['name' => 'Default']);
    $singlePack = VariantPack::factory()->forVariant($pencilVariant)->create(['name' => 'Single', 'base_quantity' => '1.000', 'price_paisa' => 1_500]);
    $halfPack = VariantPack::factory()->forVariant($pencilVariant)->create(['name' => 'Half Pack', 'base_quantity' => '12.000', 'price_paisa' => 17_000]);
    $boxPack = VariantPack::factory()->forVariant($pencilVariant)->create(['name' => 'Box', 'base_quantity' => '24.000', 'price_paisa' => 32_000]);

    BranchStock::factory()->forBranch($branch)->forVariant($pencilVariant)->create([
        'quantity' => '100.000',
        'average_cost' => '10.6486',
    ]);

    // Loose Basmati Rice (decimal kg, 10.000 kg @ Rs 250.5000)
    $rice = Product::factory()->forCategory($category)->create(['code' => 'PRD-0002', 'name' => 'Basmati Rice', 'track_stock' => true]);
    $riceVariant = ProductVariant::factory()->forProduct($rice)->forUnit($kgUnit)->create(['name' => 'Super Kernel']);
    $ricePack = VariantPack::factory()->forVariant($riceVariant)->create(['name' => 'Per Kg', 'base_quantity' => '1.000', 'price_paisa' => 33_300]);

    BranchStock::factory()->forBranch($branch)->forVariant($riceVariant)->create([
        'quantity' => '10.000',
        'average_cost' => '250.5000',
    ]);

    // Non-stock-tracked service item (gift wrap)
    $service = Product::factory()->forCategory($category)->create(['code' => 'PRD-0003', 'name' => 'Gift Wrap', 'track_stock' => false]);
    $serviceVariant = ProductVariant::factory()->forProduct($service)->forUnit($pcsUnit)->create(['name' => 'Standard']);
    $servicePack = VariantPack::factory()->forVariant($serviceVariant)->create(['name' => 'Each', 'base_quantity' => '1.000', 'price_paisa' => 5_000]);

    return compact(
        'tenant',
        'branch',
        'owner',
        'manager',
        'cashier',
        'category',
        'pcsUnit',
        'kgUnit',
        'pencil',
        'pencilVariant',
        'singlePack',
        'halfPack',
        'boxPack',
        'rice',
        'riceVariant',
        'ricePack',
        'service',
        'serviceVariant',
        'servicePack',
    );
}

it('AC3 & AC4: completes multi-pack, decimal, and non-tracked sales atomically with server totals, snapshots, preserved average_cost, and gap-free receipt_no', function () {
    $fx = buildCheckoutFixture();
    $shift = (new OpenShift)->execute($fx['cashier'], [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 10_000,
    ]);

    $completeSale = new CompleteSale;

    // Sell 1 Box (24) + 3 Singles (3) = 27 pencils + 0.335 kg rice (half-up: 0.335 * 33300 = 11155.5 -> 11156) + 1 Gift Wrap (5000)
    // Untrusted client prices/totals must be ignored!
    $sale = $completeSale->execute($fx['cashier'], [
        'shift_id' => $shift->getKey(),
        'idempotency_key' => 'checkout-001',
        'subtotal_paisa' => 1,
        'total_paisa' => 1,
        'items' => [
            ['variant_pack_id' => $fx['boxPack']->getKey(), 'quantity' => '1', 'discount_paisa' => 1_600, 'unit_price_paisa' => 1], // 5% of 32000 = 1600 exact cap
            ['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 3],
            ['variant_pack_id' => $fx['ricePack']->getKey(), 'quantity' => '0.335'],
            ['variant_pack_id' => $fx['servicePack']->getKey(), 'quantity' => '1'],
        ],
        'payment' => [
            'method' => 'cash',
            'tendered_paisa' => 60_000,
        ],
    ]);

    // Subtotal: 32000 + 4500 + 11156 + 5000 = 52656; Discount: 1600; Total: 51056; Change: 60000 - 51056 = 8944
    expect($sale->receipt_no)->toBe('RCP-000001')
        ->and($sale->subtotal_paisa)->toBe(52_656)
        ->and($sale->discount_paisa)->toBe(1_600)
        ->and($sale->tax_paisa)->toBe(0)
        ->and($sale->rounding_paisa)->toBe(0)
        ->and($sale->total_paisa)->toBe(51_056)
        ->and($sale->items)->toHaveCount(4)
        ->and($sale->payments)->toHaveCount(1);

    $payment = $sale->payments->first();
    expect($payment->method)->toBe(PaymentMethod::Cash)
        ->and($payment->amount_paisa)->toBe(51_056)
        ->and($payment->tendered_paisa)->toBe(60_000)
        ->and($payment->change_paisa)->toBe(8_944);

    // Branch stock deducted accurately (100 - 27 = 73, 10 - 0.335 = 9.665), average_cost preserved, no row created for non-tracked service
    $pencilStock = BranchStock::withoutTenantScope()
        ->where('branch_id', $fx['branch']->getKey())
        ->where('variant_id', $fx['pencilVariant']->getKey())
        ->firstOrFail();
    $riceStock = BranchStock::withoutTenantScope()
        ->where('branch_id', $fx['branch']->getKey())
        ->where('variant_id', $fx['riceVariant']->getKey())
        ->firstOrFail();

    expect((string) $pencilStock->quantity)->toBe('73.000')
        ->and((string) $pencilStock->average_cost)->toBe('10.6486')
        ->and((string) $riceStock->quantity)->toBe('9.665')
        ->and((string) $riceStock->average_cost)->toBe('250.5000')
        ->and(BranchStock::withoutTenantScope()->where('variant_id', $fx['serviceVariant']->getKey())->exists())->toBeFalse();

    // Negative stock movements written only for tracked variants (aggregated per variant)
    $movements = StockMovement::withoutTenantScope()
        ->where('reference_type', 'sale')
        ->where('reference_id', $sale->getKey())
        ->orderBy('variant_id')
        ->get();

    expect($movements)->toHaveCount(2)
        ->and($movements[0]->type)->toBe(StockMovementType::Sale)
        ->and((string) $movements[0]->quantity)->toBe('-27.000')
        ->and((string) $movements[1]->quantity)->toBe('-0.335');

    // Verify per-base-unit unit_cost snapshots (0.0000 for non-tracked) and immunity to later catalog edits
    $boxItem = $sale->items->firstWhere('variant_pack_id', $fx['boxPack']->getKey());
    $serviceItem = $sale->items->firstWhere('variant_pack_id', $fx['servicePack']->getKey());

    expect($boxItem->product_name)->toBe('HB Pencil')
        ->and($boxItem->variant_name)->toBe('Default')
        ->and($boxItem->pack_name)->toBe('Box')
        ->and((string) $boxItem->base_quantity_per_pack)->toBe('24.000')
        ->and($boxItem->unit_price_paisa)->toBe(32_000)
        ->and((string) $boxItem->unit_cost)->toBe('10.6486')
        ->and($boxItem->line_total_paisa)->toBe(30_400)
        ->and((string) $serviceItem->unit_cost)->toBe('0.0000');

    // Mutate catalog after sale -> snapshots remain intact
    $fx['pencil']->name = 'Renamed Pencil';
    $fx['pencil']->save();
    $fx['boxPack']->name = 'Mega Box';
    $fx['boxPack']->price_paisa = 99_999;
    $fx['boxPack']->save();

    $reloadedBoxItem = SaleItem::withoutTenantScope()->findOrFail($boxItem->getKey());
    expect($reloadedBoxItem->product_name)->toBe('HB Pencil')
        ->and($reloadedBoxItem->pack_name)->toBe('Box')
        ->and($reloadedBoxItem->unit_price_paisa)->toBe(32_000);
});

it('AC3: enforces cashier discount cap vs manager/owner override, Rs 0 discounted sales, tendered checks, and active catalog/branch checks', function () {
    $fx = buildCheckoutFixture();
    $openShift = new OpenShift;
    $completeSale = new CompleteSale;

    $cashierShift = $openShift->execute($fx['cashier'], [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);
    $managerShift = $openShift->execute($fx['manager'], [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);

    // Cashier exceeds 5% cap (5% of 1500 = 75 allowed; 76 rejected)
    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'cap-exceeded',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1, 'discount_paisa' => 76]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 1_500],
    ]))->toThrow(ValidationException::class, __('messages.discount_exceeds_cashier_limit'));

    // Manager overrides cap up to 100% discount (Rs 0 total with 0 tendered succeeds!)
    $freeSale = $completeSale->execute($fx['manager'], [
        'shift_id' => $managerShift->getKey(),
        'idempotency_key' => 'manager-100-pct',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1, 'discount_paisa' => 1_500]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 0],
    ]);

    expect($freeSale->total_paisa)->toBe(0)
        ->and($freeSale->discount_paisa)->toBe(1_500)
        ->and($freeSale->payments->first()->change_paisa)->toBe(0);

    // Discount exceeding line gross rejected even for manager
    expect(fn () => $completeSale->execute($fx['manager'], [
        'shift_id' => $managerShift->getKey(),
        'idempotency_key' => 'discount-over-gross',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1, 'discount_paisa' => 1_501]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 0],
    ]))->toThrow(ValidationException::class, __('messages.discount_exceeds_line_total'));

    // Insufficient tendered cash rejected
    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'underpaid',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 1_499],
    ]))->toThrow(ValidationException::class, __('messages.tendered_insufficient'));

    // Non-cash method, fractional qty on whole unit, invalid shift_id bool/float rejected
    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'card-rejected',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'card', 'tendered_paisa' => 1_500],
    ]))->toThrow(ValidationException::class, __('messages.payment_method_invalid'));

    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'whole-unit-fraction',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => '1.500']],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 5_000],
    ]))->toThrow(ValidationException::class, __('messages.quantity_must_be_whole'));

    foreach ([true, 1.0] as $badShiftId) {
        expect(fn () => $completeSale->execute($fx['cashier'], [
            'shift_id' => $badShiftId,
            'idempotency_key' => 'bad-shift-id',
            'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1]],
            'payment' => ['method' => 'cash', 'tendered_paisa' => 1_500],
        ]))->toThrow(ValidationException::class);
    }

    // Inactive pack, variant, product, and branch all rejected cleanly
    $fx['singlePack']->is_active = false;
    $fx['singlePack']->save();
    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'inactive-pack',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 1_500],
    ]))->toThrow(ValidationException::class, __('messages.pack_inactive'));

    $fx['singlePack']->is_active = true;
    $fx['singlePack']->save();
    $fx['pencilVariant']->is_active = false;
    $fx['pencilVariant']->save();
    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'inactive-variant',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 1_500],
    ]))->toThrow(ValidationException::class, __('messages.variant_inactive'));

    $fx['pencilVariant']->is_active = true;
    $fx['pencilVariant']->save();
    $fx['pencil']->is_active = false;
    $fx['pencil']->save();
    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'inactive-product',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 1_500],
    ]))->toThrow(ValidationException::class, __('messages.product_inactive'));

    $fx['pencil']->is_active = true;
    $fx['pencil']->save();
    $fx['branch']->is_active = false;
    $fx['branch']->save();
    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'inactive-branch',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 1_500],
    ]))->toThrow(ValidationException::class, __('messages.branch_inactive'));

    // Empty items, blank idempotency_key, and invalid discount/tendered inputs rejected
    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'empty-items',
        'items' => [],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 0],
    ]))->toThrow(ValidationException::class, __('messages.sale_items_required'));

    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => '   ',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 1_500],
    ]))->toThrow(ValidationException::class, __('messages.idempotency_key_required'));

    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'bad-discount',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1, 'discount_paisa' => -1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 1_500],
    ]))->toThrow(ValidationException::class, __('messages.discount_paisa_invalid'));

    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'bad-tendered',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 15.5],
    ]))->toThrow(ValidationException::class, __('messages.tendered_paisa_invalid'));
});

it('AC4: blocks multi-pack overselling and zero-stock sales without creating branch_stock rows or leaving receipt_no gaps', function () {
    $fx = buildCheckoutFixture();
    $shift = (new OpenShift)->execute($fx['cashier'], [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);

    // Unstocked tracked product (no branch_stock row exists)
    $unstocked = Product::factory()->forCategory($fx['category'])->create(['code' => 'PRD-0099', 'name' => 'Marker', 'track_stock' => true]);
    $unstockedVariant = ProductVariant::factory()->forProduct($unstocked)->forUnit($fx['pcsUnit'])->create(['name' => 'Black']);
    $unstockedPack = VariantPack::factory()->forVariant($unstockedVariant)->create(['name' => 'Single', 'base_quantity' => '1.000', 'price_paisa' => 5_000]);

    $completeSale = new CompleteSale;

    // 4 Boxes (96) + 5 Singles (5) = 101 > 100 available -> must block cleanly!
    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $shift->getKey(),
        'idempotency_key' => 'oversell-multipack',
        'items' => [
            ['variant_pack_id' => $fx['boxPack']->getKey(), 'quantity' => 4],
            ['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 5],
        ],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 200_000],
    ]))->toThrow(ValidationException::class, __('messages.insufficient_stock'));

    // Zero-stock item with no branch_stock row -> must block without creating a branch_stock row!
    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $shift->getKey(),
        'idempotency_key' => 'zero-stock',
        'items' => [['variant_pack_id' => $unstockedPack->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 5_000],
    ]))->toThrow(ValidationException::class, __('messages.insufficient_stock'));

    expect(BranchStock::withoutTenantScope()->where('variant_id', $unstockedVariant->getKey())->exists())->toBeFalse()
        ->and(DocumentCounter::withoutTenantScope()->where('branch_id', $fx['branch']->getKey())->where('type', 'receipt')->exists())->toBeFalse();

    // Subsequent valid sale gets RCP-000001 (zero counter gap!) and drains exact 100 pcs to 0.000
    $validSale = $completeSale->execute($fx['cashier'], [
        'shift_id' => $shift->getKey(),
        'idempotency_key' => 'exact-100',
        'items' => [
            ['variant_pack_id' => $fx['boxPack']->getKey(), 'quantity' => 4],
            ['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 4],
        ],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 140_000],
    ]);

    expect($validSale->receipt_no)->toBe('RCP-000001')
        ->and((string) BranchStock::withoutTenantScope()->where('variant_id', $fx['pencilVariant']->getKey())->firstOrFail()->quantity)->toBe('0.000');
});

it('AC5: enforces idempotency replay (including at zero stock and after shift close), tenant isolation, conflict rejection, and 403 unauthorized replay', function () {
    $fx = buildCheckoutFixture();
    $openShift = new OpenShift;
    $closeShift = new CloseShift;
    $completeSale = new CompleteSale;

    $otherCashier = User::factory()->cashier($fx['branch'])->create();

    $cashierShift = $openShift->execute($fx['cashier'], [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);
    $otherCashierShift = $openShift->execute($otherCashier, [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);
    $ownerShift = $openShift->execute($fx['owner'], [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);

    // Drain all 100 pencils in one sale
    $payload = [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'shared-key-001',
        'items' => [
            ['variant_pack_id' => $fx['boxPack']->getKey(), 'quantity' => 4],
            ['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 4],
        ],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 140_000],
    ];

    $first = $completeSale->execute($fx['cashier'], $payload);

    // Exact replay when remaining stock is 0 returns original receipt without duplicating sale/movement/counter
    $replayAtZeroStock = $completeSale->execute($fx['cashier'], $payload);

    expect($replayAtZeroStock->getKey())->toBe($first->getKey())
        ->and($replayAtZeroStock->receipt_no)->toBe('RCP-000001')
        ->and(Sale::withoutTenantScope()->count())->toBe(1)
        ->and(Payment::withoutTenantScope()->count())->toBe(1);

    // Mismatched payload with same idempotency_key by same cashier throws ValidationException
    expect(fn () => $completeSale->execute($fx['cashier'], array_merge($payload, [
        'payment' => ['method' => 'cash', 'tendered_paisa' => 150_000],
    ])))->toThrow(ValidationException::class, __('messages.idempotency_key_conflict'));

    // Another cashier reusing the same idempotency_key on their own shift receives 403 (cannot view original sale)
    expect(fn () => $completeSale->execute($otherCashier, [
        'shift_id' => $otherCashierShift->getKey(),
        'idempotency_key' => 'shared-key-001',
        'items' => [['variant_pack_id' => $fx['servicePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 5_000],
    ]))->toThrow(AuthorizationException::class);

    // Shop owner (who CAN view cashier's sale) reusing the same key on owner's shift gets 422 idempotency_key_conflict
    expect(fn () => $completeSale->execute($fx['owner'], [
        'shift_id' => $ownerShift->getKey(),
        'idempotency_key' => 'shared-key-001',
        'items' => [['variant_pack_id' => $fx['servicePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 5_000],
    ]))->toThrow(ValidationException::class, __('messages.idempotency_key_conflict'));

    // Close the shift -> exact replay still returns original receipt, while a NEW sale on the closed shift is rejected!
    $closeShift->execute($fx['cashier'], $cashierShift, ['counted_cash_paisa' => $first->total_paisa]);

    $replayAfterClose = $completeSale->execute($fx['cashier'], $payload);
    expect($replayAfterClose->getKey())->toBe($first->getKey());

    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'new-sale-after-close',
        'items' => [['variant_pack_id' => $fx['servicePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 5_000],
    ]))->toThrow(ValidationException::class, __('messages.shift_already_closed'));

    // Tenant B can freely use the exact same idempotency_key!
    $fxB = buildCheckoutFixture();
    $shiftB = $openShift->execute($fxB['cashier'], [
        'branch_id' => $fxB['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);

    $saleB = $completeSale->execute($fxB['cashier'], [
        'shift_id' => $shiftB->getKey(),
        'idempotency_key' => 'shared-key-001',
        'items' => [['variant_pack_id' => $fxB['servicePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 5_000],
    ]);

    expect($saleB->tenant_id)->toBe($fxB['tenant']->getKey())
        ->and($saleB->receipt_no)->toBe('RCP-000001');
});

it('AC4 & AC5: rolls back branch_stock and document_counters atomically on mid-transaction crash and recovers cleanly on 23505 idempotency races', function () {
    $fx = buildCheckoutFixture();
    $openShift = new OpenShift;

    $cashierShift = $openShift->execute($fx['cashier'], [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);
    $otherCashier = User::factory()->cashier($fx['branch'])->create();
    $otherCashierShift = $openShift->execute($otherCashier, [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);
    $ownerShift = $openShift->execute($fx['owner'], [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);

    // 1. Mid-transaction crash AFTER branch_stock deduction and document_counters increment
    $crashingCounter = new class extends NextDocumentNumber
    {
        public function execute(int $tenantId, int $branchId, DocumentCounterType $type): string
        {
            parent::execute($tenantId, $branchId, $type);

            throw new RuntimeException('Simulated crash after counter allocation');
        }
    };

    expect(fn () => (new CompleteSale($crashingCounter))->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'crash-rollback-key',
        'items' => [['variant_pack_id' => $fx['boxPack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 32_000],
    ]))->toThrow(RuntimeException::class, 'Simulated crash after counter allocation');

    // Stock, counter, sales, sale_items, payments, and stock_movements all rolled back cleanly
    expect((string) BranchStock::withoutTenantScope()->where('variant_id', $fx['pencilVariant']->getKey())->firstOrFail()->quantity)->toBe('100.000')
        ->and(DocumentCounter::withoutTenantScope()->where('branch_id', $fx['branch']->getKey())->where('type', 'receipt')->exists())->toBeFalse()
        ->and(Sale::withoutTenantScope()->count())->toBe(0)
        ->and(SaleItem::withoutTenantScope()->count())->toBe(0)
        ->and(Payment::withoutTenantScope()->count())->toBe(0)
        ->and(StockMovement::withoutTenantScope()->count())->toBe(0);

    // 2. Real PostgreSQL 23505 sales_tenant_idempotency_key_unique race:
    // Simulate a competing transaction committing the same key right after pre-check & counter increment.
    $insertCompetingSale = function (string $idempotencyKey, string $receiptNo) use ($cashierShift): void {
        Sale::factory()->forShift($cashierShift)->create([
            'receipt_no' => $receiptNo,
            'idempotency_key' => $idempotencyKey,
            'subtotal_paisa' => 1_500,
            'discount_paisa' => 0,
            'total_paisa' => 1_500,
        ]);
    };

    // 2a. Unauthorized other cashier hits 23505 -> stock/counter roll back and resolveIdempotentReplay throws 403
    $reseedAfterRollback = false;
    Event::listen(TransactionRolledBack::class, function () use (&$reseedAfterRollback, $insertCompetingSale): void {
        if ($reseedAfterRollback) {
            $reseedAfterRollback = false;
            $insertCompetingSale('race-key-403', 'RCP-900001');
        }
    });

    $racingCounter403 = new class($insertCompetingSale, $reseedAfterRollback) extends NextDocumentNumber
    {
        public function __construct(
            private readonly Closure $insertCompetingSale,
            private bool &$reseedAfterRollback,
        ) {}

        public function execute(int $tenantId, int $branchId, DocumentCounterType $type): string
        {
            $number = parent::execute($tenantId, $branchId, $type);
            $this->reseedAfterRollback = true;
            ($this->insertCompetingSale)('race-key-403', 'RCP-900001');

            return $number;
        }
    };

    expect(fn () => (new CompleteSale($racingCounter403))->execute($otherCashier, [
        'shift_id' => $otherCashierShift->getKey(),
        'idempotency_key' => 'race-key-403',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 1_500],
    ]))->toThrow(AuthorizationException::class);

    // Losing transaction rolled back branch_stock and document_counters completely
    expect((string) BranchStock::withoutTenantScope()->where('variant_id', $fx['pencilVariant']->getKey())->firstOrFail()->quantity)->toBe('100.000')
        ->and(DocumentCounter::withoutTenantScope()->where('branch_id', $fx['branch']->getKey())->where('type', 'receipt')->exists())->toBeFalse();

    // 2b. Shop owner (authorized viewer, different actor) hits 23505 -> stock/counter roll back and throws 422 idempotency_key_conflict
    $reseedOwnerConflict = false;
    Event::listen(TransactionRolledBack::class, function () use (&$reseedOwnerConflict, $insertCompetingSale): void {
        if ($reseedOwnerConflict) {
            $reseedOwnerConflict = false;
            $insertCompetingSale('race-key-422', 'RCP-900002');
        }
    });

    $racingCounter422 = new class($insertCompetingSale, $reseedOwnerConflict) extends NextDocumentNumber
    {
        public function __construct(
            private readonly Closure $insertCompetingSale,
            private bool &$reseedOwnerConflict,
        ) {}

        public function execute(int $tenantId, int $branchId, DocumentCounterType $type): string
        {
            $number = parent::execute($tenantId, $branchId, $type);
            $this->reseedOwnerConflict = true;
            ($this->insertCompetingSale)('race-key-422', 'RCP-900002');

            return $number;
        }
    };

    expect(fn () => (new CompleteSale($racingCounter422))->execute($fx['owner'], [
        'shift_id' => $ownerShift->getKey(),
        'idempotency_key' => 'race-key-422',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 1_500],
    ]))->toThrow(ValidationException::class, __('messages.idempotency_key_conflict'));

    expect((string) BranchStock::withoutTenantScope()->where('variant_id', $fx['pencilVariant']->getKey())->firstOrFail()->quantity)->toBe('100.000')
        ->and(DocumentCounter::withoutTenantScope()->where('branch_id', $fx['branch']->getKey())->where('type', 'receipt')->exists())->toBeFalse();

    // Next normal sale still receives RCP-000001 with zero counter gap
    $validSale = (new CompleteSale)->execute($fx['cashier'], [
        'shift_id' => $cashierShift->getKey(),
        'idempotency_key' => 'post-crash-valid',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 1_500],
    ]);

    expect($validSale->receipt_no)->toBe('RCP-000001')
        ->and((string) BranchStock::withoutTenantScope()->where('variant_id', $fx['pencilVariant']->getKey())->firstOrFail()->quantity)->toBe('99.000');
});

it('AC6 & AC7: wires live cash sales (net of change) into CloseShift reconciliation and blocks unauthorized/stale-actor checkouts', function () {
    $fx = buildCheckoutFixture();
    $openShift = new OpenShift;
    $recordMovement = new RecordCashMovement;
    $completeSale = new CompleteSale;
    $closeShift = new CloseShift;

    $shift = $openShift->execute($fx['cashier'], [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 10_000,
    ]);

    // Sale 1: total 32,000, tendered 50,000, change 18,000 -> net cash in drawer = 32,000
    $completeSale->execute($fx['cashier'], [
        'shift_id' => $shift->getKey(),
        'idempotency_key' => 'recon-1',
        'items' => [['variant_pack_id' => $fx['boxPack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 50_000],
    ]);

    // Sale 2: 2 singles = 3,000 - 150 (5%) = 2,850, tendered 3,000, change 150 -> net cash = 2,850
    $completeSale->execute($fx['cashier'], [
        'shift_id' => $shift->getKey(),
        'idempotency_key' => 'recon-2',
        'items' => [['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 2, 'discount_paisa' => 150]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 3_000],
    ]);

    // Drawer movements: +4,000 in, -7,500 out
    $recordMovement->execute($fx['cashier'], $shift, ['direction' => 'in', 'amount_paisa' => 4_000, 'reason' => 'Float top-up']);
    $recordMovement->execute($fx['manager'], $shift, ['direction' => 'out', 'amount_paisa' => 7_500, 'reason' => 'Safe drop']);

    // Complete competing cash sales on (a) another shift in the same branch, (b) a second branch in the same tenant,
    // and (c) another tenant BEFORE closing $shift to prove strict shift/branch/tenant isolation in CalculateShiftCashSales.
    $otherShift = $openShift->execute($fx['manager'], [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);
    $completeSale->execute($fx['manager'], [
        'shift_id' => $otherShift->getKey(),
        'idempotency_key' => 'other-shift-same-branch',
        'items' => [['variant_pack_id' => $fx['servicePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 5_000],
    ]);

    $branchA2 = Branch::factory()->forTenant($fx['tenant'])->create(['name' => 'Second Branch']);
    $ownerShiftA2 = $openShift->execute($fx['owner'], [
        'branch_id' => $branchA2->getKey(),
        'opening_cash_paisa' => 0,
    ]);
    $completeSale->execute($fx['owner'], [
        'shift_id' => $ownerShiftA2->getKey(),
        'idempotency_key' => 'second-branch-sale',
        'items' => [['variant_pack_id' => $fx['servicePack']->getKey(), 'quantity' => 2]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 10_000],
    ]);

    $fxB = buildCheckoutFixture();
    $shiftB = $openShift->execute($fxB['cashier'], [
        'branch_id' => $fxB['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);
    $completeSale->execute($fxB['cashier'], [
        'shift_id' => $shiftB->getKey(),
        'idempotency_key' => 'other-tenant-sale',
        'items' => [['variant_pack_id' => $fxB['servicePack']->getKey(), 'quantity' => 3]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 15_000],
    ]);

    // Expected cash for $shift only: 10,000 + (32,000 + 2,850) + 4,000 - 7,500 = 41,350
    $closed = $closeShift->execute($fx['cashier'], $shift, ['counted_cash_paisa' => 41_350]);

    expect($closed->expected_cash_paisa)->toBe(41_350)
        ->and($closed->variancePaisa())->toBe(0);

    // Another user cannot sell on someone else's shift (403)
    expect(fn () => $completeSale->execute($fx['cashier'], [
        'shift_id' => $otherShift->getKey(),
        'idempotency_key' => 'wrong-shift-owner',
        'items' => [['variant_pack_id' => $fx['servicePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 5_000],
    ]))->toThrow(AuthorizationException::class);

    // Stale active user deactivated in DB is blocked inside locked transaction
    $staleCashier = User::factory()->cashier($fx['branch'])->create();
    $staleCashier->load('tenant');
    $staleShift = $openShift->execute($staleCashier, [
        'branch_id' => $fx['branch']->getKey(),
        'opening_cash_paisa' => 0,
    ]);

    DB::table('users')->where('id', $staleCashier->getKey())->update(['is_active' => false]);

    expect(fn () => $completeSale->execute($staleCashier, [
        'shift_id' => $staleShift->getKey(),
        'idempotency_key' => 'stale-actor-sale',
        'items' => [['variant_pack_id' => $fx['servicePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 5_000],
    ]))->toThrow(AuthorizationException::class);

    // Cross-tenant shift_id and cross-tenant variant_pack_id rejected without leaking foreign records
    expect(fn () => $completeSale->execute($fx['manager'], [
        'shift_id' => $shiftB->getKey(),
        'idempotency_key' => 'cross-tenant-shift',
        'items' => [['variant_pack_id' => $fx['servicePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 5_000],
    ]))->toThrow(ValidationException::class, __('messages.invalid_shift_for_tenant'));

    expect(fn () => $completeSale->execute($fx['manager'], [
        'shift_id' => $otherShift->getKey(),
        'idempotency_key' => 'cross-tenant-pack',
        'items' => [['variant_pack_id' => $fxB['servicePack']->getKey(), 'quantity' => 1]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 5_000],
    ]))->toThrow(ValidationException::class, __('messages.invalid_pack_for_tenant'));

    // Deterministic branch_stock lock query uses variant_id ASC FOR UPDATE even when items are submitted in reverse variant order
    $stockLockQueries = [];
    DB::listen(function ($query) use (&$stockLockQueries): void {
        if (str_contains($query->sql, '"branch_stock"') && str_contains(strtolower($query->sql), 'for update')) {
            $stockLockQueries[] = $query->sql;
        }
    });

    $completeSale->execute($fx['manager'], [
        'shift_id' => $otherShift->getKey(),
        'idempotency_key' => 'deterministic-lock-order',
        'items' => [
            ['variant_pack_id' => $fx['ricePack']->getKey(), 'quantity' => '1.000'],
            ['variant_pack_id' => $fx['singlePack']->getKey(), 'quantity' => 1],
        ],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 50_000],
    ]);

    expect($stockLockQueries)->toHaveCount(1)
        ->and(strtolower($stockLockQueries[0]))->toContain('order by "variant_id" asc for update');
});
