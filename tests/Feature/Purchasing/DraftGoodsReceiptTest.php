<?php

use App\Actions\Purchasing\CreateDraftGoodsReceipt;
use App\Actions\Purchasing\DeleteDraftGoodsReceipt;
use App\Actions\Purchasing\UpdateDraftGoodsReceipt;
use App\Enums\GoodsReceiptStatus;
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
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC2: creates a draft GRN with server-computed pack snapshots and totals, ignoring client-supplied status/totals', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $manager = User::factory()->manager($branch)->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();
    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $kgUnit = Unit::factory()->forTenant($tenant)->decimal()->create(['code' => 'kg']);

    $pencil = Product::factory()->forCategory($category)->create(['name' => 'Pencil', 'track_stock' => true]);
    $pencilVariant = ProductVariant::factory()->forProduct($pencil)->forUnit($pcsUnit)->create();
    $boxPack = VariantPack::factory()->forVariant($pencilVariant)->create([
        'name' => 'Box',
        'base_quantity' => '24.000',
        'price_paisa' => 36000,
    ]);

    $rice = Product::factory()->forCategory($category)->create(['name' => 'Basmati Rice', 'track_stock' => true]);
    $riceVariant = ProductVariant::factory()->forProduct($rice)->forUnit($kgUnit)->create();
    $quarterKgPack = VariantPack::factory()->forVariant($riceVariant)->create([
        'name' => '250 g',
        'base_quantity' => '0.250',
        'price_paisa' => 9500,
    ]);

    $receipt = app(CreateDraftGoodsReceipt::class)->execute($manager, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'vendor_invoice_no' => '  INV-2026-001  ',
        'received_on' => '2026-12-15',
        // Client-tampered header fields must be ignored
        'grn_no' => 'GRN-999999',
        'status' => GoodsReceiptStatus::Posted->value,
        'posted_by' => $manager->getKey(),
        'posted_at' => now()->toDateTimeString(),
        'items' => [
            [
                'variant_id' => $pencilVariant->getKey(),
                'variant_pack_id' => $boxPack->getKey(),
                'quantity' => 2,
                'unit_cost' => '288.0000',
                // Client-tampered item fields must be ignored
                'base_quantity_per_pack' => '999.000',
                'line_total_paisa' => 1,
            ],
            [
                'variant_id' => $riceVariant->getKey(),
                'variant_pack_id' => $quarterKgPack->getKey(),
                'quantity' => '3.000',
                'unit_cost' => '75.0050',
                'base_quantity_per_pack' => '10.000',
                'line_total_paisa' => 0,
            ],
        ],
    ]);

    expect($receipt->tenant_id)->toBe($tenant->getKey())
        ->and($receipt->branch_id)->toBe($branch->getKey())
        ->and($receipt->vendor_id)->toBe($vendor->getKey())
        ->and($receipt->vendor_invoice_no)->toBe('INV-2026-001')
        ->and($receipt->received_on->toDateString())->toBe('2026-12-15')
        ->and($receipt->status)->toBe(GoodsReceiptStatus::Draft)
        ->and($receipt->grn_no)->toBeNull()
        ->and($receipt->posted_by)->toBeNull()
        ->and($receipt->posted_at)->toBeNull()
        ->and($receipt->items)->toHaveCount(2);

    $firstLine = $receipt->items->firstWhere('variant_id', $pencilVariant->getKey());
    $secondLine = $receipt->items->firstWhere('variant_id', $riceVariant->getKey());

    expect((string) $firstLine->quantity)->toBe('2.000')
        ->and((string) $firstLine->base_quantity_per_pack)->toBe('24.000')
        ->and((string) $firstLine->unit_cost)->toBe('288.0000')
        ->and($firstLine->line_total_paisa)->toBe(57600)
        // 3 * 75.0050 = 225.015 PKR -> 22501.5 paisa -> 22502 paisa (half-up)
        ->and((string) $secondLine->quantity)->toBe('3.000')
        ->and((string) $secondLine->base_quantity_per_pack)->toBe('0.250')
        ->and((string) $secondLine->unit_cost)->toBe('75.0050')
        ->and($secondLine->line_total_paisa)->toBe(22502);

    expect(DocumentCounter::withoutTenantScope()->count())->toBe(0)
        ->and(BranchStock::withoutTenantScope()->count())->toBe(0)
        ->and(StockMovement::withoutTenantScope()->count())->toBe(0);
});

it('AC2: updates a draft GRN header and replaces its items atomically, and deletes unposted drafts without touching counters', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch1 = Branch::factory()->forTenant($tenant)->create();
    $branch2 = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor1 = Vendor::factory()->forTenant($tenant)->create();
    $vendor2 = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($pcsUnit)->create();
    $piecePack = VariantPack::factory()->forVariant($variant)->create(['name' => 'Piece', 'base_quantity' => '1.000']);
    $boxPack = VariantPack::factory()->forVariant($variant)->create(['name' => 'Box', 'base_quantity' => '24.000']);

    $draft = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch1->getKey(),
        'vendor_id' => $vendor1->getKey(),
        'vendor_invoice_no' => 'INV-OLD',
        'received_on' => '2026-12-10',
        'items' => [
            [
                'variant_id' => $variant->getKey(),
                'variant_pack_id' => $piecePack->getKey(),
                'quantity' => 10,
                'unit_cost' => '10.0000',
            ],
        ],
    ]);

    $oldItemId = $draft->items->first()->getKey();

    // Update header + replace items atomically (whitespace invoice becomes null)
    $updated = app(UpdateDraftGoodsReceipt::class)->execute($owner, $draft, [
        'branch_id' => $branch2->getKey(),
        'vendor_id' => $vendor2->getKey(),
        'vendor_invoice_no' => '   ',
        'received_on' => '2026-12-14',
        'items' => [
            [
                'variant_id' => $variant->getKey(),
                'variant_pack_id' => $boxPack->getKey(),
                'quantity' => 3,
                'unit_cost' => '250.0000',
                'line_total_paisa' => 1,
            ],
        ],
    ]);

    expect($updated->branch_id)->toBe($branch2->getKey())
        ->and($updated->vendor_id)->toBe($vendor2->getKey())
        ->and($updated->vendor_invoice_no)->toBeNull()
        ->and($updated->received_on->toDateString())->toBe('2026-12-14')
        ->and($updated->status)->toBe(GoodsReceiptStatus::Draft)
        ->and($updated->grn_no)->toBeNull()
        ->and($updated->items)->toHaveCount(1)
        ->and(GoodsReceiptItem::withoutTenantScope()->find($oldItemId))->toBeNull();

    $newLine = $updated->items->first();
    expect($newLine->variant_pack_id)->toBe($boxPack->getKey())
        ->and((string) $newLine->base_quantity_per_pack)->toBe('24.000')
        ->and($newLine->line_total_paisa)->toBe(75000);

    // Failed update rolls back completely without losing existing items
    expect(fn () => app(UpdateDraftGoodsReceipt::class)->execute($owner, $updated, [
        'branch_id' => $branch2->getKey(),
        'vendor_id' => $vendor2->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            [
                'variant_id' => $variant->getKey(),
                'variant_pack_id' => $boxPack->getKey(),
                'quantity' => 0,
                'unit_cost' => '250.0000',
            ],
        ],
    ]))->toThrow(ValidationException::class);

    $afterFailedUpdate = app(TenantContext::class)->runFor(
        $tenant,
        fn () => GoodsReceipt::query()->with('items')->findOrFail($updated->getKey())
    );
    expect($afterFailedUpdate->received_on->toDateString())->toBe('2026-12-14')
        ->and($afterFailedUpdate->items)->toHaveCount(1)
        ->and($afterFailedUpdate->items->first()->getKey())->toBe($newLine->getKey());

    // Delete unposted draft cascades its items without touching document_counters
    app(DeleteDraftGoodsReceipt::class)->execute($owner, $updated);

    expect(GoodsReceipt::withoutTenantScope()->find($updated->getKey()))->toBeNull()
        ->and(GoodsReceiptItem::withoutTenantScope()->where('goods_receipt_id', $updated->getKey())->count())->toBe(0)
        ->and(DocumentCounter::withoutTenantScope()->count())->toBe(0);
});

it('AC2: rejects invalid draft GRN inputs across empty items, inactive entities, track_stock=false, bad math, bad dates, and cross-tenant refs', function () {
    $tenantA = Tenant::factory()->active()->create();
    $tenantB = Tenant::factory()->active()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $inactiveBranch = Branch::factory()->forTenant($tenantA)->inactive()->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();

    $vendorA = Vendor::factory()->forTenant($tenantA)->create();
    $inactiveVendor = Vendor::factory()->forTenant($tenantA)->inactive()->create();
    $vendorB = Vendor::factory()->forTenant($tenantB)->create();

    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $categoryB = Category::factory()->forTenant($tenantB)->create();
    $pcsUnit = Unit::factory()->forTenant($tenantA)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $kgUnit = Unit::factory()->forTenant($tenantA)->decimal()->create(['code' => 'kg']);
    $unitB = Unit::factory()->forTenant($tenantB)->create();

    $activeProduct = Product::factory()->forCategory($categoryA)->create(['track_stock' => true, 'is_active' => true]);
    $inactiveProduct = Product::factory()->forCategory($categoryA)->inactive()->create(['track_stock' => true]);
    $nonTrackedProduct = Product::factory()->forCategory($categoryA)->create(['track_stock' => false, 'is_active' => true]);
    $productB = Product::factory()->forCategory($categoryB)->create();

    $wholeVariant = ProductVariant::factory()->forProduct($activeProduct)->forUnit($pcsUnit)->create(['name' => 'Whole']);
    $otherWholeVariant = ProductVariant::factory()->forProduct($activeProduct)->forUnit($pcsUnit)->create(['name' => 'Other']);
    $decimalVariant = ProductVariant::factory()->forProduct($activeProduct)->forUnit($kgUnit)->create(['name' => 'Decimal']);
    $inactiveVariant = ProductVariant::factory()->forProduct($activeProduct)->forUnit($pcsUnit)->inactive()->create(['name' => 'Inactive']);
    $inactiveProductVariant = ProductVariant::factory()->forProduct($inactiveProduct)->forUnit($pcsUnit)->create();
    $nonTrackedVariant = ProductVariant::factory()->forProduct($nonTrackedProduct)->forUnit($pcsUnit)->create();
    $variantB = ProductVariant::factory()->forProduct($productB)->forUnit($unitB)->create();

    $wholePack = VariantPack::factory()->forVariant($wholeVariant)->create(['name' => 'Piece', 'base_quantity' => '1.000']);
    $otherVariantPack = VariantPack::factory()->forVariant($otherWholeVariant)->create(['name' => 'Other Piece', 'base_quantity' => '1.000']);
    $inactivePack = VariantPack::factory()->forVariant($wholeVariant)->inactive()->create(['name' => 'Inactive Pack', 'base_quantity' => '1.000']);
    $quarterKgPack = VariantPack::factory()->forVariant($decimalVariant)->create(['name' => '250g', 'base_quantity' => '0.250']);
    $inactiveVariantPack = VariantPack::factory()->forVariant($inactiveVariant)->create(['base_quantity' => '1.000']);
    $inactiveProductPack = VariantPack::factory()->forVariant($inactiveProductVariant)->create(['base_quantity' => '1.000']);
    $nonTrackedPack = VariantPack::factory()->forVariant($nonTrackedVariant)->create(['base_quantity' => '1.000']);
    $packB = VariantPack::factory()->forVariant($variantB)->create(['base_quantity' => '1.000']);

    $basePayload = [
        'branch_id' => $branchA->getKey(),
        'vendor_id' => $vendorA->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            [
                'variant_id' => $wholeVariant->getKey(),
                'variant_pack_id' => $wholePack->getKey(),
                'quantity' => 5,
                'unit_cost' => '10.0000',
            ],
        ],
    ];

    $invalidPayloads = [
        'empty items' => [...$basePayload, 'items' => []],
        'pack belongs to different variant' => [...$basePayload, 'items' => [['variant_id' => $wholeVariant->getKey(), 'variant_pack_id' => $otherVariantPack->getKey(), 'quantity' => 1, 'unit_cost' => '10.0000']]],
        'inactive branch' => [...$basePayload, 'branch_id' => $inactiveBranch->getKey()],
        'inactive vendor' => [...$basePayload, 'vendor_id' => $inactiveVendor->getKey()],
        'inactive product' => [...$basePayload, 'items' => [['variant_id' => $inactiveProductVariant->getKey(), 'variant_pack_id' => $inactiveProductPack->getKey(), 'quantity' => 1, 'unit_cost' => '10.0000']]],
        'inactive variant' => [...$basePayload, 'items' => [['variant_id' => $inactiveVariant->getKey(), 'variant_pack_id' => $inactiveVariantPack->getKey(), 'quantity' => 1, 'unit_cost' => '10.0000']]],
        'inactive pack' => [...$basePayload, 'items' => [['variant_id' => $wholeVariant->getKey(), 'variant_pack_id' => $inactivePack->getKey(), 'quantity' => 1, 'unit_cost' => '10.0000']]],
        'track_stock false' => [...$basePayload, 'items' => [['variant_id' => $nonTrackedVariant->getKey(), 'variant_pack_id' => $nonTrackedPack->getKey(), 'quantity' => 1, 'unit_cost' => '10.0000']]],
        'negative unit_cost' => [...$basePayload, 'items' => [['variant_id' => $wholeVariant->getKey(), 'variant_pack_id' => $wholePack->getKey(), 'quantity' => 1, 'unit_cost' => '-1.0000']]],
        'float unit_cost' => [...$basePayload, 'items' => [['variant_id' => $wholeVariant->getKey(), 'variant_pack_id' => $wholePack->getKey(), 'quantity' => 1, 'unit_cost' => 10.5]]],
        'unit_cost 5 decimals' => [...$basePayload, 'items' => [['variant_id' => $wholeVariant->getKey(), 'variant_pack_id' => $wholePack->getKey(), 'quantity' => 1, 'unit_cost' => '10.12345']]],
        'quantity zero' => [...$basePayload, 'items' => [['variant_id' => $wholeVariant->getKey(), 'variant_pack_id' => $wholePack->getKey(), 'quantity' => '0.000', 'unit_cost' => '10.0000']]],
        'quantity negative' => [...$basePayload, 'items' => [['variant_id' => $wholeVariant->getKey(), 'variant_pack_id' => $wholePack->getKey(), 'quantity' => '-1', 'unit_cost' => '10.0000']]],
        'float quantity' => [...$basePayload, 'items' => [['variant_id' => $decimalVariant->getKey(), 'variant_pack_id' => $quarterKgPack->getKey(), 'quantity' => 2.5, 'unit_cost' => '80.0000']]],
        'fractional quantity on whole unit' => [...$basePayload, 'items' => [['variant_id' => $wholeVariant->getKey(), 'variant_pack_id' => $wholePack->getKey(), 'quantity' => '1.500', 'unit_cost' => '10.0000']]],
        'resulting base quantity exceeds 3 decimals (0.250 * 0.250 = 0.0625)' => [...$basePayload, 'items' => [['variant_id' => $decimalVariant->getKey(), 'variant_pack_id' => $quarterKgPack->getKey(), 'quantity' => '0.250', 'unit_cost' => '80.0000']]],
        'invalid calendar date Feb 30' => [...$basePayload, 'received_on' => '2026-02-30'],
        'invalid date format' => [...$basePayload, 'received_on' => '15-12-2026'],
        'cross-tenant branch' => [...$basePayload, 'branch_id' => $branchB->getKey()],
        'cross-tenant vendor' => [...$basePayload, 'vendor_id' => $vendorB->getKey()],
        'cross-tenant variant and pack' => [...$basePayload, 'items' => [['variant_id' => $variantB->getKey(), 'variant_pack_id' => $packB->getKey(), 'quantity' => 1, 'unit_cost' => '10.0000']]],
        'cross-tenant pack on own variant' => [...$basePayload, 'items' => [['variant_id' => $wholeVariant->getKey(), 'variant_pack_id' => $packB->getKey(), 'quantity' => 1, 'unit_cost' => '10.0000']]],
    ];

    $createAction = app(CreateDraftGoodsReceipt::class);

    foreach ($invalidPayloads as $payload) {
        expect(fn () => $createAction->execute($ownerA, $payload))
            ->toThrow(ValidationException::class);
    }

    expect(GoodsReceipt::withoutTenantScope()->count())->toBe(0);
});

it('AC2: reports row-indexed item validation error keys for invalid item variant_id and variant_pack_id', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($pcsUnit)->create();
    $pack = VariantPack::factory()->forVariant($variant)->create(['base_quantity' => '1.000']);

    $validLine = [
        'variant_id' => $variant->getKey(),
        'variant_pack_id' => $pack->getKey(),
        'quantity' => 1,
        'unit_cost' => '10.0000',
    ];

    $invalidRowPayload = [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            $validLine,
            [
                'variant_id' => 'not-an-int',
                'variant_pack_id' => null,
                'quantity' => 1,
                'unit_cost' => '10.0000',
            ],
        ],
    ];

    try {
        app(CreateDraftGoodsReceipt::class)->execute($owner, $invalidRowPayload);
        $this->fail('Expected ValidationException for CreateDraftGoodsReceipt.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKeys(['items.1.variant_id', 'items.1.variant_pack_id'])
            ->not->toHaveKeys(['variant_id', 'variant_pack_id']);
    }

    $draft = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-15',
        'items' => [$validLine],
    ]);

    try {
        app(UpdateDraftGoodsReceipt::class)->execute($owner, $draft, $invalidRowPayload);
        $this->fail('Expected ValidationException for UpdateDraftGoodsReceipt.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKeys(['items.1.variant_id', 'items.1.variant_pack_id'])
            ->not->toHaveKeys(['variant_id', 'variant_pack_id']);
    }
});
