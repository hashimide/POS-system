<?php

use App\Actions\DocumentCounters\NextDocumentNumber;
use App\Actions\Purchasing\CreateDraftGoodsReceipt;
use App\Actions\Purchasing\DeleteDraftGoodsReceipt;
use App\Actions\Purchasing\PostGoodsReceipt;
use App\Actions\Purchasing\UpdateDraftGoodsReceipt;
use App\Actions\Stock\AdjustStock;
use App\Enums\DocumentCounterType;
use App\Enums\GoodsReceiptStatus;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\DocumentCounter;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Models\Vendor;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC3: posts GRN with roadmap weighted average cost (100 @ 10 + 2 Boxes of 24 @ 288 -> 148.000 @ 10.6486) and ledger parity', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $pencil = Product::factory()->forCategory($category)->create(['name' => 'Pencil', 'track_stock' => true]);
    $variant = ProductVariant::factory()->forProduct($pencil)->forUnit($pcsUnit)->create();
    $piecePack = VariantPack::factory()->forVariant($variant)->create(['name' => 'Piece', 'base_quantity' => '1.000']);
    $boxPack = VariantPack::factory()->forVariant($variant)->create(['name' => 'Box', 'base_quantity' => '24.000']);

    $draft1 = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'vendor_invoice_no' => 'INV-001',
        'received_on' => '2026-12-10',
        'items' => [
            [
                'variant_id' => $variant->getKey(),
                'variant_pack_id' => $piecePack->getKey(),
                'quantity' => 100,
                'unit_cost' => '10.0000',
            ],
        ],
    ]);

    $posted1 = app(PostGoodsReceipt::class)->execute($owner, $draft1);
    expect($posted1->grn_no)->toBe('GRN-000001');

    $draft2 = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'vendor_invoice_no' => 'INV-002',
        'received_on' => '2026-12-15',
        'items' => [
            [
                'variant_id' => $variant->getKey(),
                'variant_pack_id' => $boxPack->getKey(),
                'quantity' => 2,
                'unit_cost' => '288.0000',
            ],
        ],
    ]);

    $posted2 = app(PostGoodsReceipt::class)->execute($owner, $draft2);

    expect($posted2->status)->toBe(GoodsReceiptStatus::Posted)
        ->and($posted2->grn_no)->toBe('GRN-000002')
        ->and($posted2->posted_by)->toBe($owner->getKey())
        ->and($posted2->posted_at)->not->toBeNull()
        ->and($posted2->items)->toHaveCount(1)
        ->and((string) $posted2->items->first()->base_quantity_per_pack)->toBe('24.000')
        ->and($posted2->items->first()->line_total_paisa)->toBe(57600);

    $stock = BranchStock::withoutTenantScope()
        ->where('tenant_id', $tenant->getKey())
        ->where('branch_id', $branch->getKey())
        ->where('variant_id', $variant->getKey())
        ->firstOrFail();

    expect((string) $stock->quantity)->toBe('148.000')
        ->and((string) $stock->average_cost)->toBe('10.6486');

    $movement2 = StockMovement::withoutTenantScope()
        ->where('reference_type', 'goods_receipt')
        ->where('reference_id', $posted2->getKey())
        ->firstOrFail();

    expect($movement2->type)->toBe(StockMovementType::Grn)
        ->and((string) $movement2->quantity)->toBe('48.000')
        ->and($movement2->user_id)->toBe($owner->getKey())
        ->and($movement2->note)->toBeNull();

    $ledgerSum = DB::table('stock_movements')
        ->where('tenant_id', $tenant->getKey())
        ->where('branch_id', $branch->getKey())
        ->where('variant_id', $variant->getKey())
        ->sum('quantity');

    expect((string) $ledgerSum)->toBe('148.000');
});

it('AC3: resets average_cost cleanly on initial zero-stock receipt and after full stock depletion to 0.000', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($pcsUnit)->create();
    $piecePack = VariantPack::factory()->forVariant($variant)->create(['name' => 'Piece', 'base_quantity' => '1.000']);

    // Initial receipt from absent branch_stock
    $draft1 = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-10',
        'items' => [
            ['variant_id' => $variant->getKey(), 'variant_pack_id' => $piecePack->getKey(), 'quantity' => 10, 'unit_cost' => '10.0000'],
        ],
    ]);
    app(PostGoodsReceipt::class)->execute($owner, $draft1);

    // Deplete stock completely to 0.000 via AdjustStock (average_cost stays 10.0000)
    app(AdjustStock::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'variant_id' => $variant->getKey(),
        'quantity' => -10,
        'note' => 'Damaged batch write-off',
    ]);

    $depletedStock = BranchStock::withoutTenantScope()
        ->where('branch_id', $branch->getKey())
        ->where('variant_id', $variant->getKey())
        ->firstOrFail();

    expect((string) $depletedStock->quantity)->toBe('0.000')
        ->and((string) $depletedStock->average_cost)->toBe('10.0000');

    // New GRN after depletion resets average_cost cleanly to 15.0000
    $draft2 = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            ['variant_id' => $variant->getKey(), 'variant_pack_id' => $piecePack->getKey(), 'quantity' => 20, 'unit_cost' => '15.0000'],
        ],
    ]);
    app(PostGoodsReceipt::class)->execute($owner, $draft2);

    $restocked = $depletedStock->refresh();
    expect((string) $restocked->quantity)->toBe('20.000')
        ->and((string) $restocked->average_cost)->toBe('15.0000');

    $ledgerSum = DB::table('stock_movements')
        ->where('branch_id', $branch->getKey())
        ->where('variant_id', $variant->getKey())
        ->sum('quantity');

    expect((string) $ledgerSum)->toBe('20.000');
});

it('AC3: handles non-divisible pack cost, loose decimal kg items, and zero-cost bonus lines accurately', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $kgUnit = Unit::factory()->forTenant($tenant)->decimal()->create(['code' => 'kg']);

    // Variant 1: Non-divisible 1 Box of 24 @ 250.0000 -> 10.4167
    $boxProduct = Product::factory()->forCategory($category)->create(['name' => 'Marker']);
    $boxVariant = ProductVariant::factory()->forProduct($boxProduct)->forUnit($pcsUnit)->create();
    $boxPack = VariantPack::factory()->forVariant($boxVariant)->create(['name' => 'Box', 'base_quantity' => '24.000']);

    // Variant 2: Loose decimal kg item
    $riceProduct = Product::factory()->forCategory($category)->create(['name' => 'Rice']);
    $riceVariant = ProductVariant::factory()->forProduct($riceProduct)->forUnit($kgUnit)->create();
    $oneKgPack = VariantPack::factory()->forVariant($riceVariant)->create(['name' => '1 kg', 'base_quantity' => '1.000']);
    $quarterKgPack = VariantPack::factory()->forVariant($riceVariant)->create(['name' => '250 g', 'base_quantity' => '0.250']);

    // Variant 3: Zero-cost bonus line dilution (100 @ 10.0000 + 10 @ 0.0000 -> 9.0909)
    $bonusProduct = Product::factory()->forCategory($category)->create(['name' => 'Notebook']);
    $bonusVariant = ProductVariant::factory()->forProduct($bonusProduct)->forUnit($pcsUnit)->create();
    $bonusPiecePack = VariantPack::factory()->forVariant($bonusVariant)->create(['name' => 'Piece', 'base_quantity' => '1.000']);

    $draft1 = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            ['variant_id' => $boxVariant->getKey(), 'variant_pack_id' => $boxPack->getKey(), 'quantity' => 1, 'unit_cost' => '250.0000'],
            ['variant_id' => $riceVariant->getKey(), 'variant_pack_id' => $oneKgPack->getKey(), 'quantity' => '2.500', 'unit_cost' => '300.0000'],
            ['variant_id' => $riceVariant->getKey(), 'variant_pack_id' => $quarterKgPack->getKey(), 'quantity' => '3.000', 'unit_cost' => '80.0000'],
            ['variant_id' => $bonusVariant->getKey(), 'variant_pack_id' => $bonusPiecePack->getKey(), 'quantity' => 100, 'unit_cost' => '10.0000'],
        ],
    ]);

    $posted1 = app(PostGoodsReceipt::class)->execute($owner, $draft1);
    $boxLine = $posted1->items->firstWhere('variant_id', $boxVariant->getKey());
    expect($boxLine->line_total_paisa)->toBe(25000);

    // Second GRN adds 10 free bonus pieces at 0.0000
    $draft2 = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            ['variant_id' => $bonusVariant->getKey(), 'variant_pack_id' => $bonusPiecePack->getKey(), 'quantity' => 10, 'unit_cost' => '0.0000'],
        ],
    ]);

    $posted2 = app(PostGoodsReceipt::class)->execute($owner, $draft2);
    expect($posted2->items->first()->line_total_paisa)->toBe(0);

    $boxStock = BranchStock::withoutTenantScope()->where('branch_id', $branch->getKey())->where('variant_id', $boxVariant->getKey())->firstOrFail();
    $riceStock = BranchStock::withoutTenantScope()->where('branch_id', $branch->getKey())->where('variant_id', $riceVariant->getKey())->firstOrFail();
    $bonusStock = BranchStock::withoutTenantScope()->where('branch_id', $branch->getKey())->where('variant_id', $bonusVariant->getKey())->firstOrFail();

    expect((string) $boxStock->quantity)->toBe('24.000')
        ->and((string) $boxStock->average_cost)->toBe('10.4167')
        // Rice: 2.500 kg @ 750 PKR + 0.750 kg @ 240 PKR = 3.250 kg @ 990 PKR -> 990 / 3.25 = 304.6153846... -> 304.6154
        ->and((string) $riceStock->quantity)->toBe('3.250')
        ->and((string) $riceStock->average_cost)->toBe('304.6154')
        // Bonus: 100 @ 10 + 10 @ 0 = 1000 / 110 = 9.0909
        ->and((string) $bonusStock->quantity)->toBe('110.000')
        ->and((string) $bonusStock->average_cost)->toBe('9.0909');
});

it('AC3: aggregates multi-line same-variant GRN lines into one order-independent weighted average cost and ledger delta', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch1 = Branch::factory()->forTenant($tenant)->create();
    $branch2 = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $pencil = Product::factory()->forCategory($category)->create(['name' => 'Pencil']);
    $variant = ProductVariant::factory()->forProduct($pencil)->forUnit($pcsUnit)->create();
    $piecePack = VariantPack::factory()->forVariant($variant)->create(['name' => 'Piece', 'base_quantity' => '1.000']);
    $boxPack = VariantPack::factory()->forVariant($variant)->create(['name' => 'Box', 'base_quantity' => '24.000']);

    $boxLine = ['variant_id' => $variant->getKey(), 'variant_pack_id' => $boxPack->getKey(), 'quantity' => 2, 'unit_cost' => '288.0000'];
    $pieceLine = ['variant_id' => $variant->getKey(), 'variant_pack_id' => $piecePack->getKey(), 'quantity' => 6, 'unit_cost' => '10.0000'];

    $draftBranch1 = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch1->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-15',
        'items' => [$boxLine, $pieceLine],
    ]);

    $draftBranch2 = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch2->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-15',
        'items' => [$pieceLine, $boxLine],
    ]);

    app(PostGoodsReceipt::class)->execute($owner, $draftBranch1);
    app(PostGoodsReceipt::class)->execute($owner, $draftBranch2);

    $stock1 = BranchStock::withoutTenantScope()->where('branch_id', $branch1->getKey())->where('variant_id', $variant->getKey())->firstOrFail();
    $stock2 = BranchStock::withoutTenantScope()->where('branch_id', $branch2->getKey())->where('variant_id', $variant->getKey())->firstOrFail();

    // (2 * 288 + 6 * 10) / (48 + 6) = 636 / 54 = 11.777777... -> 11.7778
    expect((string) $stock1->quantity)->toBe('54.000')
        ->and((string) $stock1->average_cost)->toBe('11.7778')
        ->and((string) $stock2->quantity)->toBe((string) $stock1->quantity)
        ->and((string) $stock2->average_cost)->toBe((string) $stock1->average_cost);

    $sum1 = DB::table('stock_movements')->where('branch_id', $branch1->getKey())->where('variant_id', $variant->getKey())->sum('quantity');
    $sum2 = DB::table('stock_movements')->where('branch_id', $branch2->getKey())->where('variant_id', $variant->getKey())->sum('quantity');

    expect((string) $sum1)->toBe('54.000')
        ->and((string) $sum2)->toBe('54.000');
});

it('AC3 & AC4: assigns gap-free per-branch GRN numbers independently across branches without consuming numbers on drafts', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch1 = Branch::factory()->forTenant($tenant)->create();
    $branch2 = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($pcsUnit)->create();
    $pack = VariantPack::factory()->forVariant($variant)->create(['base_quantity' => '1.000']);

    $line = [['variant_id' => $variant->getKey(), 'variant_pack_id' => $pack->getKey(), 'quantity' => 5, 'unit_cost' => '10.0000']];

    // Create and discard a draft on Branch 1 first -> zero counter consumption
    $discarded = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch1->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-10',
        'items' => $line,
    ]);
    app(DeleteDraftGoodsReceipt::class)->execute($owner, $discarded);

    $b1Draft1 = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch1->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-11',
        'items' => $line,
    ]);
    $b1Draft2 = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch1->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-12',
        'items' => $line,
    ]);
    $b2Draft1 = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch2->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-12',
        'items' => $line,
    ]);

    $b1Posted1 = app(PostGoodsReceipt::class)->execute($owner, $b1Draft1);
    $b2Posted1 = app(PostGoodsReceipt::class)->execute($owner, $b2Draft1);
    $b1Posted2 = app(PostGoodsReceipt::class)->execute($owner, $b1Draft2);

    expect($b1Posted1->grn_no)->toBe('GRN-000001')
        ->and($b1Posted2->grn_no)->toBe('GRN-000002')
        ->and($b2Posted1->grn_no)->toBe('GRN-000001');
});

it('AC4: rolls back completely with zero counter gap when post-time validation fails or a mid-transaction error occurs', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor1 = Vendor::factory()->forTenant($tenant)->create();
    $vendor2 = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product1 = Product::factory()->forCategory($category)->create(['track_stock' => true]);
    $product2 = Product::factory()->forCategory($category)->create(['track_stock' => true]);
    $variant1 = ProductVariant::factory()->forProduct($product1)->forUnit($pcsUnit)->create();
    $variant2 = ProductVariant::factory()->forProduct($product2)->forUnit($pcsUnit)->create();
    $pack1 = VariantPack::factory()->forVariant($variant1)->create(['name' => 'Piece', 'base_quantity' => '1.000']);
    $pack1Deactivated = VariantPack::factory()->forVariant($variant1)->create(['name' => 'Box', 'base_quantity' => '12.000']);
    $pack2 = VariantPack::factory()->forVariant($variant2)->create(['base_quantity' => '1.000']);

    // Post #1 succeeds -> GRN-000001
    $draft1 = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor1->getKey(),
        'received_on' => '2026-12-10',
        'items' => [
            ['variant_id' => $variant1->getKey(), 'variant_pack_id' => $pack1->getKey(), 'quantity' => 10, 'unit_cost' => '10.0000'],
        ],
    ]);
    $posted1 = app(PostGoodsReceipt::class)->execute($owner, $draft1);
    expect($posted1->grn_no)->toBe('GRN-000001');

    // Draft #2: vendor deactivated after draft saved
    $draftVendorDisabled = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor2->getKey(),
        'received_on' => '2026-12-11',
        'items' => [
            ['variant_id' => $variant1->getKey(), 'variant_pack_id' => $pack1->getKey(), 'quantity' => 5, 'unit_cost' => '12.0000'],
        ],
    ]);
    $vendor2->is_active = false;
    $vendor2->save();

    expect(fn () => app(PostGoodsReceipt::class)->execute($owner, $draftVendorDisabled))
        ->toThrow(ValidationException::class);

    // Draft #2b: pack deactivated after draft saved
    $draftPackDisabled = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor1->getKey(),
        'received_on' => '2026-12-11',
        'items' => [
            ['variant_id' => $variant1->getKey(), 'variant_pack_id' => $pack1Deactivated->getKey(), 'quantity' => 2, 'unit_cost' => '120.0000'],
        ],
    ]);
    $pack1Deactivated->is_active = false;
    $pack1Deactivated->save();

    expect(fn () => app(PostGoodsReceipt::class)->execute($owner, $draftPackDisabled))
        ->toThrow(ValidationException::class);

    // Draft #3: product track_stock disabled after draft saved
    $draftUntracked = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor1->getKey(),
        'received_on' => '2026-12-11',
        'items' => [
            ['variant_id' => $variant2->getKey(), 'variant_pack_id' => $pack2->getKey(), 'quantity' => 5, 'unit_cost' => '12.0000'],
        ],
    ]);
    $product2->track_stock = false;
    $product2->save();

    expect(fn () => app(PostGoodsReceipt::class)->execute($owner, $draftUntracked))
        ->toThrow(ValidationException::class);

    // Draft #4: mid-transaction failure after branch_stock & stock_movements writes must roll back completely
    $draftMidTxFail = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor1->getKey(),
        'received_on' => '2026-12-12',
        'items' => [
            ['variant_id' => $variant1->getKey(), 'variant_pack_id' => $pack1->getKey(), 'quantity' => 7, 'unit_cost' => '20.0000'],
        ],
    ]);

    $failingCounter = new class extends NextDocumentNumber
    {
        public function execute(int $tenantId, int $branchId, DocumentCounterType $type): string
        {
            throw new RuntimeException('Simulated mid-transaction failure');
        }
    };

    expect(fn () => (new PostGoodsReceipt($failingCounter))->execute($owner, $draftMidTxFail))
        ->toThrow(RuntimeException::class);

    // Verify all failed drafts stayed draft with null grn_no, stock unchanged, zero extra movements, counter still 1
    foreach ([$draftVendorDisabled, $draftPackDisabled, $draftUntracked, $draftMidTxFail] as $failedDraft) {
        $fresh = GoodsReceipt::withoutTenantScope()->findOrFail($failedDraft->getKey());
        expect($fresh->status)->toBe(GoodsReceiptStatus::Draft)
            ->and($fresh->grn_no)->toBeNull()
            ->and($fresh->posted_by)->toBeNull()
            ->and($fresh->posted_at)->toBeNull();
    }

    $stock1 = BranchStock::withoutTenantScope()->where('branch_id', $branch->getKey())->where('variant_id', $variant1->getKey())->firstOrFail();
    $counter = DocumentCounter::withoutTenantScope()->where('branch_id', $branch->getKey())->where('type', DocumentCounterType::Grn->value)->firstOrFail();

    expect((string) $stock1->quantity)->toBe('10.000')
        ->and((string) $stock1->average_cost)->toBe('10.0000')
        ->and(StockMovement::withoutTenantScope()->where('branch_id', $branch->getKey())->count())->toBe(1)
        ->and($counter->last_number)->toBe(1);

    // Next valid post gets exact consecutive number GRN-000002 with zero gaps
    $posted2 = app(PostGoodsReceipt::class)->execute($owner, $draftMidTxFail);
    expect($posted2->grn_no)->toBe('GRN-000002');
});

it('AC4 & AC6: rejects re-posting an already-posted GRN on both fresh and stale instances without duplicate movements or counter gaps', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($pcsUnit)->create();
    $pack = VariantPack::factory()->forVariant($variant)->create(['base_quantity' => '1.000']);

    $draft = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            ['variant_id' => $variant->getKey(), 'variant_pack_id' => $pack->getKey(), 'quantity' => 5, 'unit_cost' => '10.0000'],
        ],
    ]);

    // Keep a stale in-memory copy simulating a concurrent second post request
    $staleDraftCopy = clone $draft;

    $posted = app(PostGoodsReceipt::class)->execute($owner, $draft);
    expect($posted->grn_no)->toBe('GRN-000001');

    // Fresh posted model is denied by policy
    expect(fn () => app(PostGoodsReceipt::class)->execute($owner, $posted))
        ->toThrow(AuthorizationException::class);

    // Stale draft copy fails inside locked transaction with ValidationException
    expect(fn () => app(PostGoodsReceipt::class)->execute($owner, $staleDraftCopy))
        ->toThrow(ValidationException::class);

    $stock = BranchStock::withoutTenantScope()->where('branch_id', $branch->getKey())->where('variant_id', $variant->getKey())->firstOrFail();
    $counter = DocumentCounter::withoutTenantScope()->where('branch_id', $branch->getKey())->where('type', DocumentCounterType::Grn->value)->firstOrFail();

    expect((string) $stock->quantity)->toBe('5.000')
        ->and(StockMovement::withoutTenantScope()->where('branch_id', $branch->getKey())->count())->toBe(1)
        ->and($counter->last_number)->toBe(1);
});

it('AC6: preserves posted pack snapshot after VariantPack edits and blocks update/delete Actions on posted GRNs', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($pcsUnit)->create();
    $boxPack = VariantPack::factory()->forVariant($variant)->create(['name' => 'Box', 'base_quantity' => '24.000']);

    $draft = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            ['variant_id' => $variant->getKey(), 'variant_pack_id' => $boxPack->getKey(), 'quantity' => 2, 'unit_cost' => '288.0000'],
        ],
    ]);

    $staleDraftCopy = clone $draft;
    $posted = app(PostGoodsReceipt::class)->execute($owner, $draft);

    // Edit VariantPack.base_quantity after posting
    $boxPack->base_quantity = '30.000';
    $boxPack->save();

    $postedItem = GoodsReceiptItem::withoutTenantScope()->where('goods_receipt_id', $posted->getKey())->firstOrFail();
    $stock = BranchStock::withoutTenantScope()->where('branch_id', $branch->getKey())->where('variant_id', $variant->getKey())->firstOrFail();

    expect((string) $postedItem->base_quantity_per_pack)->toBe('24.000')
        ->and((string) $stock->quantity)->toBe('48.000');

    // UpdateDraftGoodsReceipt and DeleteDraftGoodsReceipt fail on both fresh posted and stale draft copy
    $updatePayload = [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-16',
        'items' => [
            ['variant_id' => $variant->getKey(), 'variant_pack_id' => $boxPack->getKey(), 'quantity' => 1, 'unit_cost' => '100.0000'],
        ],
    ];

    expect(fn () => app(UpdateDraftGoodsReceipt::class)->execute($owner, $posted, $updatePayload))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(UpdateDraftGoodsReceipt::class)->execute($owner, $staleDraftCopy, $updatePayload))
        ->toThrow(ValidationException::class);

    expect(fn () => app(DeleteDraftGoodsReceipt::class)->execute($owner, $posted))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(DeleteDraftGoodsReceipt::class)->execute($owner, $staleDraftCopy))
        ->toThrow(ValidationException::class);

    expect(GoodsReceipt::withoutTenantScope()->find($posted->getKey()))->not->toBeNull();
});

it('AC4: locks branch_stock deterministically in variant_id ASC order when posting multi-variant GRNs', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create();

    $variant1 = ProductVariant::factory()->forProduct($product)->forUnit($pcsUnit)->create(['name' => 'V1']);
    $variant2 = ProductVariant::factory()->forProduct($product)->forUnit($pcsUnit)->create(['name' => 'V2']);
    $variant3 = ProductVariant::factory()->forProduct($product)->forUnit($pcsUnit)->create(['name' => 'V3']);

    $pack1 = VariantPack::factory()->forVariant($variant1)->create(['name' => 'Piece', 'base_quantity' => '1.000']);
    $pack2 = VariantPack::factory()->forVariant($variant2)->create(['base_quantity' => '1.000']);
    $pack3 = VariantPack::factory()->forVariant($variant3)->create(['base_quantity' => '1.000']);

    // Submit lines intentionally in non-ascending variant_id order (V3, V1, V2)
    $draft = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            ['variant_id' => $variant3->getKey(), 'variant_pack_id' => $pack3->getKey(), 'quantity' => 3, 'unit_cost' => '30.0000'],
            ['variant_id' => $variant1->getKey(), 'variant_pack_id' => $pack1->getKey(), 'quantity' => 1, 'unit_cost' => '10.0000'],
            ['variant_id' => $variant2->getKey(), 'variant_pack_id' => $pack2->getKey(), 'quantity' => 2, 'unit_cost' => '20.0000'],
        ],
    ]);

    $capturedSql = [];
    $capturing = true;

    DB::listen(function (QueryExecuted $query) use (&$capturedSql, &$capturing): void {
        if ($capturing) {
            $capturedSql[] = $query->sql;
        }
    });

    try {
        app(PostGoodsReceipt::class)->execute($owner, $draft);
    } finally {
        $capturing = false;
    }

    $matchedItemsLock = collect($capturedSql)->contains(
        fn (string $sql): bool => (bool) preg_match('/select \* from "goods_receipt_items".*order by "id" asc for update/i', $sql)
    );

    $matchedBranchStockLock = collect($capturedSql)->contains(
        fn (string $sql): bool => (bool) preg_match('/select \* from "branch_stock".*order by "variant_id" asc for update/i', $sql)
    );

    $triggerDefinition = DB::selectOne("SELECT pg_get_functiondef('prevent_posted_goods_receipt_item_mutation()'::regprocedure) AS def")->def;

    expect($matchedItemsLock)->toBeTrue()
        ->and($matchedBranchStockLock)->toBeTrue()
        ->and($triggerDefinition)->toContain('FOR SHARE')
        ->and(BranchStock::withoutTenantScope()->where('branch_id', $branch->getKey())->count())->toBe(3)
        ->and(StockMovement::withoutTenantScope()->where('branch_id', $branch->getKey())->count())->toBe(3);
});
