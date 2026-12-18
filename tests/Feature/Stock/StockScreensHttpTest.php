<?php

use App\Actions\DocumentCounters\NextDocumentNumber;
use App\Actions\Purchasing\PostGoodsReceipt;
use App\Enums\DocumentCounterType;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\DocumentCounter;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Models\Vendor;
use Inertia\Testing\AssertableInertia as Assert;

function stockScreenSetup(): array
{
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $manager = User::factory()->manager($branch)->create();
    $cashier = User::factory()->cashier($branch)->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();
    $category = Category::factory()->forTenant($tenant)->create();
    $unit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create(['track_stock' => true]);
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($unit)->create(['reorder_level' => '10.000']);
    $pack = VariantPack::factory()->forVariant($variant)->create(['base_quantity' => '12.000']);

    return compact('tenant', 'branch', 'manager', 'cashier', 'vendor', 'variant', 'pack');
}

it('scopes stock and GRN screens to branch and denies cashiers and foreign tenant records', function () {
    $setup = stockScreenSetup();
    $otherBranch = Branch::factory()->forTenant($setup['tenant'])->create();
    $own = BranchStock::factory()->forTenant($setup['tenant'])->forBranch($setup['branch'])->forVariant($setup['variant'])->create(['quantity' => '5.000']);
    BranchStock::factory()->forTenant($setup['tenant'])->forBranch($otherBranch)->forVariant($setup['variant'])->create(['quantity' => '8.000']);

    $this->actingAs($setup['manager'])->get(route('stock.branch-stock.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('stock/branch-stock')->has('stocks.data', 1)->where('stocks.data.0.id', $own->id));
    $this->actingAs($setup['manager'])->get(route('stock.branch-stock.index', ['branch_id' => $otherBranch->id]))->assertNotFound();
    $this->actingAs($setup['manager'])->get(route('stock.movements.index'))->assertOk();
    $this->actingAs($setup['manager'])->get(route('stock.goods-receipts.index'))->assertOk();
    $this->actingAs($setup['manager'])->get(route('stock.goods-receipts.create'))->assertOk();

    $foreign = GoodsReceipt::factory()->forTenant(Tenant::factory()->active()->create())->create();
    $this->actingAs($setup['manager'])->get(route('stock.goods-receipts.show', $foreign->id))->assertNotFound();
    $this->actingAs($setup['cashier'])->get(route('stock.branch-stock.index'))->assertForbidden();
    $this->actingAs($setup['cashier'])->get(route('stock.movements.index'))->assertForbidden();
    $this->actingAs($setup['cashier'])->get(route('stock.goods-receipts.index'))->assertForbidden();
});

it('creates, edits, and posts an exact draft; rejects stale mutation and records stock once', function () {
    $s = stockScreenSetup();
    $url = route('stock.goods-receipts.index');
    $input = [
        'branch_id' => $s['branch']->id,
        'vendor_id' => $s['vendor']->id,
        'vendor_invoice_no' => 'INV-123',
        'received_on' => '2026-12-18',
        'items' => [[
            'variant_id' => $s['variant']->id,
            'variant_pack_id' => $s['pack']->id,
            'quantity' => '2',
            'unit_cost' => '60.1250',
        ]],
    ];

    $this->actingAs($s['manager'])->from($url)->post(route('stock.goods-receipts.store'), $input)
        ->assertRedirect();
    $receipt = GoodsReceipt::withoutTenantScope()->firstOrFail();
    expect($receipt->isDraft())->toBeTrue()
        ->and(BranchStock::withoutTenantScope()->count())->toBe(0);

    $this->actingAs($s['manager'])->get(route('stock.goods-receipts.show', $receipt))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('stock/goods-receipts/show')
        ->where('receipt.items.0.base_quantity_per_pack', '12.000')
        ->where('receipt.items.0.unit_cost', '60.1250'));

    $this->actingAs($s['manager'])->put(route('stock.goods-receipts.update', $receipt), [
        ...$input, 'items' => [[...$input['items'][0], 'quantity' => '3']],
    ])->assertRedirect(route('stock.goods-receipts.show', $receipt));

    $this->actingAs($s['manager'])->post(route('stock.goods-receipts.post', $receipt))
        ->assertRedirect(route('stock.goods-receipts.show', $receipt));
    expect($receipt->refresh()->isPosted())->toBeTrue()
        ->and((string) BranchStock::withoutTenantScope()->firstOrFail()->quantity)->toBe('36.000')
        ->and(StockMovement::withoutTenantScope()->count())->toBe(1);

    $this->actingAs($s['manager'])->post(route('stock.goods-receipts.post', $receipt))->assertForbidden();
    $this->actingAs($s['manager'])->put(route('stock.goods-receipts.update', $receipt), $input)->assertForbidden();
    $this->actingAs($s['manager'])->delete(route('stock.goods-receipts.destroy', $receipt))->assertForbidden();
    expect(StockMovement::withoutTenantScope()->count())->toBe(1);
});

it('rejects numeric JSON cost and negative stock adjustment without writing a movement', function () {
    $s = stockScreenSetup();
    $input = [
        'branch_id' => $s['branch']->id,
        'vendor_id' => $s['vendor']->id,
        'received_on' => '2026-12-18',
        'items' => [[
            'variant_id' => $s['variant']->id,
            'variant_pack_id' => $s['pack']->id,
            'quantity' => '1',
            'unit_cost' => 60.125,
        ]],
    ];
    $this->actingAs($s['manager'])->postJson(route('stock.goods-receipts.store'), $input)
        ->assertUnprocessable()->assertJsonValidationErrors('items.0.unit_cost');
    $this->actingAs($s['manager'])->from(route('stock.branch-stock.index'))
        ->post(route('stock.adjustments.store'), ['branch_id' => $s['branch']->id, 'variant_id' => $s['variant']->id, 'quantity' => '-1', 'note' => 'Count correction'])
        ->assertSessionHasErrors('quantity');
    expect(StockMovement::withoutTenantScope()->count())->toBe(0);
});

it('records signed adjustments, preserves average cost, and lists only accessible ledger entries', function () {
    $s = stockScreenSetup();
    $stock = BranchStock::factory()->forBranch($s['branch'])->forVariant($s['variant'])->create([
        'quantity' => '5.000', 'average_cost' => '7.1250',
    ]);
    $adjustment = [
        'branch_id' => $s['branch']->id,
        'variant_id' => $s['variant']->id,
        'quantity' => '2',
        'note' => 'Count correction',
    ];

    $this->actingAs($s['manager'])->post(route('stock.adjustments.store'), $adjustment)
        ->assertRedirect(route('stock.movements.index'));
    expect((string) $stock->refresh()->quantity)->toBe('7.000')
        ->and((string) $stock->average_cost)->toBe('7.1250')
        ->and(StockMovement::withoutTenantScope()->count())->toBe(1);

    $this->actingAs($s['manager'])->post(route('stock.adjustments.store'), [...$adjustment, 'quantity' => '-3'])
        ->assertRedirect(route('stock.movements.index'));
    expect((string) $stock->refresh()->quantity)->toBe('4.000')
        ->and((string) $stock->average_cost)->toBe('7.1250');

    $this->actingAs($s['manager'])->from(route('stock.branch-stock.index'))
        ->post(route('stock.adjustments.store'), [...$adjustment, 'quantity' => '-5'])
        ->assertSessionHasErrors('quantity');
    expect((string) $stock->refresh()->quantity)->toBe('4.000')
        ->and(StockMovement::withoutTenantScope()->count())->toBe(2);

    $this->actingAs($s['manager'])->get(route('stock.movements.index', ['type' => 'adjustment']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('stock/movements')
        ->has('movements.data', 2)
        ->where('movements.data.0.quantity', '-3'));

    $this->actingAs($s['cashier'])->post(route('stock.adjustments.store'), $adjustment)->assertForbidden();
    expect(StockMovement::withoutTenantScope()->count())->toBe(2);
});

it('lets owner inspect all tenant branches but denies manager foreign branch GRNs and mutations', function () {
    $s = stockScreenSetup();
    $otherBranch = Branch::factory()->forTenant($s['tenant'])->create();
    $owner = User::factory()->forTenant($s['tenant'])->owner()->create();
    $foreignBranchReceipt = GoodsReceipt::factory()->forBranch($otherBranch)->forVendor($s['vendor'])->create();

    $this->actingAs($owner)->get(route('stock.goods-receipts.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('receipts.data', 1));
    $this->actingAs($owner)->get(route('stock.goods-receipts.show', $foreignBranchReceipt))->assertOk();

    $this->actingAs($s['manager'])->get(route('stock.goods-receipts.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('receipts.data', 0));
    $this->actingAs($s['manager'])->get(route('stock.goods-receipts.show', $foreignBranchReceipt))->assertForbidden();
    $this->actingAs($s['manager'])->get(route('stock.goods-receipts.edit', $foreignBranchReceipt))->assertForbidden();
    $this->actingAs($s['manager'])->put(route('stock.goods-receipts.update', $foreignBranchReceipt), [
        'branch_id' => $otherBranch->id,
        'vendor_id' => $s['vendor']->id,
        'received_on' => '2026-12-18',
        'items' => [],
    ])->assertForbidden();
    $this->actingAs($s['manager'])->post(route('stock.goods-receipts.post', $foreignBranchReceipt))->assertForbidden();
    $this->actingAs($s['manager'])->delete(route('stock.goods-receipts.destroy', $foreignBranchReceipt))->assertForbidden();
    $this->actingAs($s['manager'])->get(route('stock.movements.index', ['branch_id' => $otherBranch->id]))->assertNotFound();
});

it('rejects invalid draft references and rolls back failed posting without a counter gap', function () {
    $s = stockScreenSetup();
    $otherPack = VariantPack::factory()->forTenant($s['tenant'])->create();
    $foreignVendor = Vendor::factory()->forTenant(Tenant::factory()->active()->create())->create();
    $input = [
        'branch_id' => $s['branch']->id,
        'vendor_id' => $s['vendor']->id,
        'received_on' => '2026-12-18',
        'items' => [[
            'variant_id' => $s['variant']->id,
            'variant_pack_id' => $s['pack']->id,
            'quantity' => '1',
            'unit_cost' => '10.0000',
        ]],
    ];
    $form = route('stock.goods-receipts.create');

    $this->actingAs($s['manager'])->from($form)->post(route('stock.goods-receipts.store'), [...$input, 'vendor_id' => $foreignVendor->id])
        ->assertSessionHasErrors('vendor_id');
    $this->actingAs($s['manager'])->from($form)->post(route('stock.goods-receipts.store'), [...$input, 'branch_id' => Branch::factory()->forTenant($s['tenant'])->create()->id])
        ->assertForbidden();
    $foreignBranch = Branch::factory()->forTenant(Tenant::factory()->active()->create())->create();
    $this->actingAs($s['manager'])->from($form)->post(route('stock.goods-receipts.store'), [...$input, 'branch_id' => $foreignBranch->id])
        ->assertSessionHasErrors('branch_id');
    $foreignVariant = ProductVariant::factory()->forTenant(Tenant::factory()->active()->create())->create();
    $this->actingAs($s['manager'])->from($form)->post(route('stock.goods-receipts.store'), [
        ...$input, 'items' => [[...$input['items'][0], 'variant_id' => $foreignVariant->id]],
    ])->assertSessionHasErrors('items.0.variant_id');
    $this->actingAs($s['manager'])->from($form)->post(route('stock.goods-receipts.store'), [
        ...$input, 'items' => [[...$input['items'][0], 'variant_pack_id' => $otherPack->id]],
    ])->assertSessionHasErrors('items.0.variant_pack_id');
    $this->actingAs($s['manager'])->from($form)->post(route('stock.goods-receipts.store'), [
        ...$input, 'items' => [[...$input['items'][0], 'quantity' => '0']],
    ])->assertSessionHasErrors('items.0.quantity');
    expect(GoodsReceipt::withoutTenantScope()->count())->toBe(0);

    $this->actingAs($s['manager'])->post(route('stock.goods-receipts.store'), $input)->assertRedirect();
    $receipt = GoodsReceipt::withoutTenantScope()->firstOrFail();
    $s['vendor']->update(['is_active' => false]);
    $this->actingAs($s['manager'])->from(route('stock.goods-receipts.show', $receipt))
        ->post(route('stock.goods-receipts.post', $receipt))->assertSessionHasErrors('vendor_id');
    expect($receipt->refresh()->isDraft())->toBeTrue()
        ->and(BranchStock::withoutTenantScope()->count())->toBe(0)
        ->and(StockMovement::withoutTenantScope()->count())->toBe(0);
    $s['vendor']->update(['is_active' => true]);
    $this->actingAs($s['manager'])->post(route('stock.goods-receipts.post', $receipt))->assertRedirect();
    expect($receipt->refresh()->grn_no)->toBe('GRN-000001');
});

it('rolls back stock, ledger, receipt, and counter when numbering fails after writes', function () {
    $s = stockScreenSetup();
    $input = [
        'branch_id' => $s['branch']->id,
        'vendor_id' => $s['vendor']->id,
        'received_on' => '2026-12-18',
        'items' => [[
            'variant_id' => $s['variant']->id,
            'variant_pack_id' => $s['pack']->id,
            'quantity' => '1',
            'unit_cost' => '10.0000',
        ]],
    ];
    $this->actingAs($s['manager'])->post(route('stock.goods-receipts.store'), $input)->assertRedirect();
    $receipt = GoodsReceipt::withoutTenantScope()->firstOrFail();

    app()->instance(PostGoodsReceipt::class, new PostGoodsReceipt(new class extends NextDocumentNumber
    {
        public function execute(int $tenantId, int $branchId, DocumentCounterType $type): string
        {
            parent::execute($tenantId, $branchId, $type);

            throw new RuntimeException('Injected failure after stock and counter writes');
        }
    }));
    $this->actingAs($s['manager'])->post(route('stock.goods-receipts.post', $receipt))->assertInternalServerError();

    expect($receipt->refresh()->isDraft())->toBeTrue()
        ->and(BranchStock::withoutTenantScope()->count())->toBe(0)
        ->and(StockMovement::withoutTenantScope()->count())->toBe(0)
        ->and(DocumentCounter::withoutTenantScope()->count())->toBe(0);

    app()->instance(PostGoodsReceipt::class, new PostGoodsReceipt);
    $this->actingAs($s['manager'])->post(route('stock.goods-receipts.post', $receipt))->assertRedirect();
    expect($receipt->refresh()->grn_no)->toBe('GRN-000001');
});

it('projects all ledger types with signed quantities and actor within branch scope', function () {
    $s = stockScreenSetup();
    $receipt = GoodsReceipt::factory()->forBranch($s['branch'])->forVendor($s['vendor'])->create();
    StockMovement::factory()->forBranch($s['branch'])->forVariant($s['variant'])->forUser($s['manager'])->grn($receipt)->create(['quantity' => '12.000']);
    StockMovement::factory()->forBranch($s['branch'])->forVariant($s['variant'])->forUser($s['manager'])->adjustment('-2.000', 'Breakage')->create();
    StockMovement::factory()->forBranch($s['branch'])->forVariant($s['variant'])->forUser($s['manager'])->create([
        'type' => StockMovementType::Sale,
        'quantity' => '-1.000',
        'reference_type' => 'sale',
        'reference_id' => 1,
        'note' => null,
    ]);

    $this->actingAs($s['manager'])->get(route('stock.movements.index'))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('stock/movements')
        ->has('movements.data', 3)
        ->where('movements.data.0.type', 'sale')
        ->where('movements.data.0.quantity', '-1')
        ->where('movements.data.0.actor_name', $s['manager']->name)
        ->where('movements.data.2.type', 'grn')
        ->where('movements.data.2.reference_id', $receipt->id));
});
