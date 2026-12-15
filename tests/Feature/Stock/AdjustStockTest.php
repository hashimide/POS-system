<?php

use App\Actions\Purchasing\CreateDraftGoodsReceipt;
use App\Actions\Purchasing\PostGoodsReceipt;
use App\Actions\Stock\AdjustStock;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Models\Vendor;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC5: creates branch_stock with 0.0000 average_cost on first upward adjustment and appends ledger row with actor and note', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $manager = User::factory()->manager($branch)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create(['track_stock' => true]);
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($pcsUnit)->create();

    $movement = app(AdjustStock::class)->execute($manager, [
        'branch_id' => $branch->getKey(),
        'variant_id' => $variant->getKey(),
        'quantity' => 8,
        'note' => '  Found uncounted stock on shelf  ',
    ]);

    expect($movement->tenant_id)->toBe($tenant->getKey())
        ->and($movement->branch_id)->toBe($branch->getKey())
        ->and($movement->variant_id)->toBe($variant->getKey())
        ->and($movement->type)->toBe(StockMovementType::Adjustment)
        ->and((string) $movement->quantity)->toBe('8.000')
        ->and($movement->reference_type)->toBeNull()
        ->and($movement->reference_id)->toBeNull()
        ->and($movement->user_id)->toBe($manager->getKey())
        ->and($movement->note)->toBe('Found uncounted stock on shelf');

    $stock = BranchStock::withoutTenantScope()
        ->where('branch_id', $branch->getKey())
        ->where('variant_id', $variant->getKey())
        ->firstOrFail();

    expect((string) $stock->quantity)->toBe('8.000')
        ->and((string) $stock->average_cost)->toBe('0.0000');
});

it('AC5: preserves existing average_cost across upward and downward adjustments while maintaining ledger parity', function () {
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
            ['variant_id' => $variant->getKey(), 'variant_pack_id' => $pack->getKey(), 'quantity' => 20, 'unit_cost' => '12.5000'],
        ],
    ]);
    app(PostGoodsReceipt::class)->execute($owner, $draft);

    app(AdjustStock::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'variant_id' => $variant->getKey(),
        'quantity' => '+5',
        'note' => 'Cycle count surplus',
    ]);

    app(AdjustStock::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'variant_id' => $variant->getKey(),
        'quantity' => '-7',
        'note' => 'Damaged units removed',
    ]);

    $stock = BranchStock::withoutTenantScope()
        ->where('branch_id', $branch->getKey())
        ->where('variant_id', $variant->getKey())
        ->firstOrFail();

    $ledgerSum = DB::table('stock_movements')
        ->where('branch_id', $branch->getKey())
        ->where('variant_id', $variant->getKey())
        ->sum('quantity');

    expect((string) $stock->quantity)->toBe('18.000')
        ->and((string) $stock->average_cost)->toBe('12.5000')
        ->and((string) $ledgerSum)->toBe('18.000');
});

it('AC5: allows exact depletion to 0.000, blocks 0.001 below zero, and rejects downward adjustment when branch_stock is absent', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $kgUnit = Unit::factory()->forTenant($tenant)->decimal()->create(['code' => 'kg']);
    $product = Product::factory()->forCategory($category)->create();
    $stockedVariant = ProductVariant::factory()->forProduct($product)->forUnit($kgUnit)->create(['name' => 'Stocked']);
    $absentVariant = ProductVariant::factory()->forProduct($product)->forUnit($kgUnit)->create(['name' => 'Absent']);
    $kgPack = VariantPack::factory()->forVariant($stockedVariant)->create(['base_quantity' => '1.000']);

    // Downward adjustment on absent branch_stock fails without creating any row
    expect(fn () => app(AdjustStock::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'variant_id' => $absentVariant->getKey(),
        'quantity' => '-0.001',
        'note' => 'Should fail',
    ]))->toThrow(ValidationException::class);

    expect(BranchStock::withoutTenantScope()->where('variant_id', $absentVariant->getKey())->count())->toBe(0)
        ->and(StockMovement::withoutTenantScope()->where('variant_id', $absentVariant->getKey())->count())->toBe(0);

    // Establish 1.250 kg @ 300.0000
    $draft = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            ['variant_id' => $stockedVariant->getKey(), 'variant_pack_id' => $kgPack->getKey(), 'quantity' => '1.250', 'unit_cost' => '300.0000'],
        ],
    ]);
    app(PostGoodsReceipt::class)->execute($owner, $draft);

    // Adjusting down by 0.001 too much fails without mutating balance or ledger
    expect(fn () => app(AdjustStock::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'variant_id' => $stockedVariant->getKey(),
        'quantity' => '-1.251',
        'note' => 'Exceeds stock by 0.001',
    ]))->toThrow(ValidationException::class);

    $stock = BranchStock::withoutTenantScope()->where('branch_id', $branch->getKey())->where('variant_id', $stockedVariant->getKey())->firstOrFail();
    expect((string) $stock->quantity)->toBe('1.250')
        ->and(StockMovement::withoutTenantScope()->where('variant_id', $stockedVariant->getKey())->count())->toBe(1);

    // Adjusting down by exact remaining stock (-1.250) succeeds and leaves 0.000 with average_cost preserved
    $depletion = app(AdjustStock::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'variant_id' => $stockedVariant->getKey(),
        'quantity' => '-1.250',
        'note' => 'Full shrinkage write-off',
    ]);

    expect((string) $depletion->quantity)->toBe('-1.250')
        ->and((string) $stock->refresh()->quantity)->toBe('0.000')
        ->and((string) $stock->average_cost)->toBe('300.0000');

    $ledgerSum = DB::table('stock_movements')
        ->where('branch_id', $branch->getKey())
        ->where('variant_id', $stockedVariant->getKey())
        ->sum('quantity');

    expect((string) $ledgerSum)->toBe('0.000');
});

it('AC5: allows manual stock adjustments on deactivated tracked products and variants for write-offs', function () {
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create(['track_stock' => true, 'is_active' => true]);
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($pcsUnit)->create(['is_active' => true]);
    $pack = VariantPack::factory()->forVariant($variant)->create(['base_quantity' => '1.000']);

    $draft = app(CreateDraftGoodsReceipt::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'vendor_id' => $vendor->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            ['variant_id' => $variant->getKey(), 'variant_pack_id' => $pack->getKey(), 'quantity' => 10, 'unit_cost' => '25.0000'],
        ],
    ]);
    app(PostGoodsReceipt::class)->execute($owner, $draft);

    // Deactivate both product and variant
    $product->is_active = false;
    $product->save();
    $variant->is_active = false;
    $variant->save();

    $movement = app(AdjustStock::class)->execute($owner, [
        'branch_id' => $branch->getKey(),
        'variant_id' => $variant->getKey(),
        'quantity' => -4,
        'note' => 'Obsolete discontinued item write-off',
    ]);

    $stock = BranchStock::withoutTenantScope()->where('branch_id', $branch->getKey())->where('variant_id', $variant->getKey())->firstOrFail();

    expect((string) $movement->quantity)->toBe('-4.000')
        ->and((string) $stock->quantity)->toBe('6.000')
        ->and((string) $stock->average_cost)->toBe('25.0000');
});

it('AC5: rejects blank note, zero or float quantity, fractional whole units, track_stock=false, inactive branch, and cross-tenant refs', function () {
    $tenantA = Tenant::factory()->active()->create();
    $tenantB = Tenant::factory()->active()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $inactiveBranch = Branch::factory()->forTenant($tenantA)->inactive()->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();

    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $categoryB = Category::factory()->forTenant($tenantB)->create();
    $pcsUnit = Unit::factory()->forTenant($tenantA)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $kgUnit = Unit::factory()->forTenant($tenantA)->decimal()->create(['code' => 'kg']);
    $unitB = Unit::factory()->forTenant($tenantB)->create();

    $trackedProduct = Product::factory()->forCategory($categoryA)->create(['track_stock' => true]);
    $nonTrackedProduct = Product::factory()->forCategory($categoryA)->create(['track_stock' => false]);
    $productB = Product::factory()->forCategory($categoryB)->create(['track_stock' => true]);

    $wholeVariant = ProductVariant::factory()->forProduct($trackedProduct)->forUnit($pcsUnit)->create(['name' => 'Whole']);
    $decimalVariant = ProductVariant::factory()->forProduct($trackedProduct)->forUnit($kgUnit)->create(['name' => 'Decimal']);
    $nonTrackedVariant = ProductVariant::factory()->forProduct($nonTrackedProduct)->forUnit($pcsUnit)->create();
    $variantB = ProductVariant::factory()->forProduct($productB)->forUnit($unitB)->create();

    $invalidInputs = [
        ['branch_id' => $branchA->getKey(), 'variant_id' => $wholeVariant->getKey(), 'quantity' => 5, 'note' => ''],
        ['branch_id' => $branchA->getKey(), 'variant_id' => $wholeVariant->getKey(), 'quantity' => 5, 'note' => '    '],
        ['branch_id' => $branchA->getKey(), 'variant_id' => $wholeVariant->getKey(), 'quantity' => 5],
        ['branch_id' => $branchA->getKey(), 'variant_id' => $wholeVariant->getKey(), 'quantity' => 0, 'note' => 'Zero int'],
        ['branch_id' => $branchA->getKey(), 'variant_id' => $wholeVariant->getKey(), 'quantity' => '0.000', 'note' => 'Zero str'],
        ['branch_id' => $branchA->getKey(), 'variant_id' => $wholeVariant->getKey(), 'quantity' => '-0.000', 'note' => 'Neg zero'],
        ['branch_id' => $branchA->getKey(), 'variant_id' => $decimalVariant->getKey(), 'quantity' => 1.5, 'note' => 'Float positive'],
        ['branch_id' => $branchA->getKey(), 'variant_id' => $decimalVariant->getKey(), 'quantity' => -0.5, 'note' => 'Float negative'],
        ['branch_id' => $branchA->getKey(), 'variant_id' => $wholeVariant->getKey(), 'quantity' => '0.500', 'note' => 'Fractional on whole unit'],
        ['branch_id' => $branchA->getKey(), 'variant_id' => $decimalVariant->getKey(), 'quantity' => '0.1234', 'note' => 'Too many decimals'],
        ['branch_id' => $branchA->getKey(), 'variant_id' => $nonTrackedVariant->getKey(), 'quantity' => 5, 'note' => 'Not tracked'],
        ['branch_id' => $inactiveBranch->getKey(), 'variant_id' => $wholeVariant->getKey(), 'quantity' => 5, 'note' => 'Inactive branch'],
        ['branch_id' => $branchB->getKey(), 'variant_id' => $wholeVariant->getKey(), 'quantity' => 5, 'note' => 'Cross-tenant branch'],
        ['branch_id' => $branchA->getKey(), 'variant_id' => $variantB->getKey(), 'quantity' => 5, 'note' => 'Cross-tenant variant'],
    ];

    $adjustStock = app(AdjustStock::class);

    foreach ($invalidInputs as $input) {
        expect(fn () => $adjustStock->execute($ownerA, $input))
            ->toThrow(ValidationException::class);
    }

    expect(BranchStock::withoutTenantScope()->count())->toBe(0)
        ->and(StockMovement::withoutTenantScope()->count())->toBe(0);
});
