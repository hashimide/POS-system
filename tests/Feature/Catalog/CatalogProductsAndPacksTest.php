<?php

use App\Actions\Catalog\CreateCategory;
use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateProductVariant;
use App\Actions\Catalog\CreateUnit;
use App\Actions\Catalog\CreateVariantPack;
use App\Actions\Catalog\FindVariantPackByBarcode;
use App\Actions\Catalog\UpdateProduct;
use App\Actions\Catalog\UpdateProductVariant;
use App\Actions\Catalog\UpdateVariantPack;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Support\TenantContext;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC2: supports the pencil pack-size workflow and tenant-scoped barcode lookup with active filtering', function (string $role) {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $actorA = $role === 'manager'
        ? User::factory()->manager($branchA)->create()
        : User::factory()->forTenant($tenantA)->owner()->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();

    $pcsUnit = app(CreateUnit::class)->execute($actorA, [
        'code' => 'pcs',
        'name' => 'Pieces',
        'allows_decimal' => false,
    ]);

    $stationery = app(CreateCategory::class)->execute($actorA, [
        'name' => 'Stationery',
    ]);

    $pencil = app(CreateProduct::class)->execute($actorA, [
        'category_id' => $stationery->getKey(),
        'name' => 'Pencil',
        'name_ur' => 'پنسل',
    ]);

    expect($pencil->name)->toBe('Pencil')
        ->and($pencil->name_ur)->toBe('پنسل')
        ->and($pencil->track_stock)->toBeTrue()
        ->and($pencil->is_active)->toBeTrue();

    $variant = app(CreateProductVariant::class)->execute($actorA, [
        'product_id' => $pencil->getKey(),
        'unit_id' => $pcsUnit->getKey(),
        'name' => 'Default',
        'reorder_level' => 24,
    ]);

    expect($variant->reorder_level)->toBe('24.000');

    $piecePack = app(CreateVariantPack::class)->execute($actorA, [
        'variant_id' => $variant->getKey(),
        'name' => 'Piece',
        'base_quantity' => 1,
        'price_paisa' => 1500,
        'barcode' => '8961000000011',
    ]);

    $halfPack = app(CreateVariantPack::class)->execute($actorA, [
        'variant_id' => $variant->getKey(),
        'name' => 'Half Pack',
        'base_quantity' => 12,
        'price_paisa' => 17000,
        'barcode' => '8961000000012',
    ]);

    $boxPack = app(CreateVariantPack::class)->execute($actorA, [
        'variant_id' => $variant->getKey(),
        'name' => 'Box',
        'base_quantity' => 24,
        'price_paisa' => 32000,
        'barcode' => '8961000000013',
    ]);

    $finder = app(FindVariantPackByBarcode::class);

    foreach ([
        ['8961000000011', $piecePack->getKey(), 'Piece', '1.000', 1500],
        ['  8961000000012  ', $halfPack->getKey(), 'Half Pack', '12.000', 17000],
        ['8961000000013', $boxPack->getKey(), 'Box', '24.000', 32000],
    ] as [$barcode, $expectedPackId, $expectedPackName, $expectedQty, $expectedPrice]) {
        $found = $finder->execute($actorA, $barcode);

        expect($found)->not->toBeNull()
            ->and($found->getKey())->toBe($expectedPackId)
            ->and($found->name)->toBe($expectedPackName)
            ->and($found->base_quantity)->toBe($expectedQty)
            ->and($found->price_paisa)->toBe($expectedPrice)
            ->and($found->relationLoaded('variant'))->toBeTrue()
            ->and($found->variant->getKey())->toBe($variant->getKey())
            ->and($found->variant->relationLoaded('product'))->toBeTrue()
            ->and($found->variant->product->getKey())->toBe($pencil->getKey())
            ->and($found->variant->relationLoaded('unit'))->toBeTrue()
            ->and($found->variant->unit->code)->toBe('pcs');

        expect($finder->execute($ownerB, $barcode))->toBeNull();
    }

    // Blank barcode lookup returns null
    expect($finder->execute($actorA, '   '))->toBeNull();

    // Case-insensitive barcode lookup
    $alphaPack = app(CreateVariantPack::class)->execute($actorA, [
        'variant_id' => $variant->getKey(),
        'name' => 'Promo Bundle',
        'base_quantity' => 6,
        'price_paisa' => 8500,
        'barcode' => 'PEN-ABC-01',
    ]);

    expect($finder->execute($actorA, 'pen-abc-01')?->getKey())->toBe($alphaPack->getKey());

    // Inactive pack hidden when onlyActive is true, visible when onlyActive is false
    app(UpdateVariantPack::class)->execute($actorA, $piecePack, [
        'name' => $piecePack->name,
        'base_quantity' => 1,
        'price_paisa' => 1500,
        'is_active' => false,
    ]);

    expect($finder->execute($actorA, '8961000000011', onlyActive: true))->toBeNull()
        ->and($finder->execute($actorA, '8961000000011', onlyActive: false)?->getKey())->toBe($piecePack->getKey());

    // Inactive variant hides active child pack when onlyActive is true
    app(UpdateProductVariant::class)->execute($actorA, $variant, [
        'unit_id' => $pcsUnit->getKey(),
        'name' => $variant->name,
        'reorder_level' => 24,
        'is_active' => false,
    ]);

    expect($finder->execute($actorA, '8961000000012', onlyActive: true))->toBeNull()
        ->and($finder->execute($actorA, '8961000000012', onlyActive: false)?->getKey())->toBe($halfPack->getKey());

    // Reactivate variant, then deactivate product: active child packs are hidden until product is reactivated
    app(UpdateProductVariant::class)->execute($actorA, $variant, [
        'unit_id' => $pcsUnit->getKey(),
        'name' => $variant->name,
        'reorder_level' => 24,
        'is_active' => true,
    ]);

    app(UpdateProduct::class)->execute($actorA, $pencil, [
        'category_id' => $stationery->getKey(),
        'code' => $pencil->code,
        'name' => $pencil->name,
        'is_active' => false,
    ]);

    expect($finder->execute($actorA, '8961000000013', onlyActive: true))->toBeNull()
        ->and($finder->execute($actorA, '8961000000013', onlyActive: false)?->getKey())->toBe($boxPack->getKey());

    app(UpdateProduct::class)->execute($actorA, $pencil, [
        'category_id' => $stationery->getKey(),
        'code' => $pencil->code,
        'name' => $pencil->name,
        'is_active' => true,
    ]);

    expect($finder->execute($actorA, '8961000000013', onlyActive: true)?->getKey())->toBe($boxPack->getKey())
        ->and($finder->execute($actorA, '8961000000011', onlyActive: true))->toBeNull();
})->with(['shop_owner', 'manager']);

it('AC2: allows multiple variants per product and rejects duplicate variant or pack names', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $unit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $category = Category::factory()->forTenant($tenant)->create(['name' => 'Groceries']);
    $oil = Product::factory()->forCategory($category)->create(['name' => 'Cooking Oil']);

    $bottle = app(CreateProductVariant::class)->execute($owner, [
        'product_id' => $oil->getKey(),
        'unit_id' => $unit->getKey(),
        'name' => '1 L Bottle',
    ]);

    $tin = app(CreateProductVariant::class)->execute($owner, [
        'product_id' => $oil->getKey(),
        'unit_id' => $unit->getKey(),
        'name' => '5 L Tin',
    ]);

    expect($bottle->name)->toBe('1 L Bottle')
        ->and($tin->name)->toBe('5 L Tin');

    // Duplicate variant name on same product (case/whitespace variation) rejected on create and update
    expect(fn () => app(CreateProductVariant::class)->execute($owner, [
        'product_id' => $oil->getKey(),
        'unit_id' => $unit->getKey(),
        'name' => '  1 l bottle  ',
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(UpdateProductVariant::class)->execute($owner, $tin, [
        'unit_id' => $unit->getKey(),
        'name' => '1 L BOTTLE',
    ]))->toThrow(ValidationException::class);

    // Identical pack names on different variants of the same product are allowed
    $bottlePack = app(CreateVariantPack::class)->execute($owner, [
        'variant_id' => $bottle->getKey(),
        'name' => 'Single',
        'base_quantity' => 1,
        'price_paisa' => 55000,
    ]);

    $tinPack = app(CreateVariantPack::class)->execute($owner, [
        'variant_id' => $tin->getKey(),
        'name' => 'Single',
        'base_quantity' => 1,
        'price_paisa' => 260000,
    ]);

    expect($bottlePack->name)->toBe('Single')
        ->and($tinPack->name)->toBe('Single');

    // Duplicate pack name on same variant rejected on create and update
    expect(fn () => app(CreateVariantPack::class)->execute($owner, [
        'variant_id' => $bottle->getKey(),
        'name' => ' single ',
        'base_quantity' => 2,
        'price_paisa' => 108000,
    ]))->toThrow(ValidationException::class);

    $bottleCarton = app(CreateVariantPack::class)->execute($owner, [
        'variant_id' => $bottle->getKey(),
        'name' => 'Carton',
        'base_quantity' => 12,
        'price_paisa' => 640000,
    ]);

    expect(fn () => app(UpdateVariantPack::class)->execute($owner, $bottleCarton, [
        'name' => 'SINGLE',
        'base_quantity' => 12,
        'price_paisa' => 640000,
    ]))->toThrow(ValidationException::class);
});

it('AC2: accepts zero price_paisa and rejects negative, float, or non-integer pack prices', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $unit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $category = Category::factory()->forTenant($tenant)->create();
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($unit)->create();

    $freeSample = app(CreateVariantPack::class)->execute($owner, [
        'variant_id' => $variant->getKey(),
        'name' => 'Free Sample',
        'base_quantity' => 1,
        'price_paisa' => 0,
    ]);

    expect($freeSample->price_paisa)->toBe(0);

    foreach ([-1, -1500, 15.50, 0.0, '15.50', '-50', 'abc', null] as $invalidPrice) {
        expect(fn () => app(CreateVariantPack::class)->execute($owner, [
            'variant_id' => $variant->getKey(),
            'name' => 'Bad Price Pack',
            'base_quantity' => 1,
            'price_paisa' => $invalidPrice,
        ]))->toThrow(ValidationException::class);

        expect(fn () => app(UpdateVariantPack::class)->execute($owner, $freeSample, [
            'name' => $freeSample->name,
            'base_quantity' => 1,
            'price_paisa' => $invalidPrice,
        ]))->toThrow(ValidationException::class);
    }
});

it('AC3: auto-generates readable product codes, skips manually claimed codes, normalizes case/whitespace, and isolates uniqueness per tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();

    $catA = app(CreateCategory::class)->execute($ownerA, ['name' => 'Stationery']);
    $catB = app(CreateCategory::class)->execute($ownerB, ['name' => 'Stationery']);

    $unitA = app(CreateUnit::class)->execute($ownerA, ['code' => ' PCS ', 'name' => 'Pieces']);
    $unitB = app(CreateUnit::class)->execute($ownerB, ['code' => 'pcs', 'name' => 'Pieces']);

    expect($unitA->code)->toBe('pcs')
        ->and($unitB->code)->toBe('pcs');

    // Duplicate unit code with case/whitespace variation rejected in Tenant A
    expect(fn () => app(CreateUnit::class)->execute($ownerA, ['code' => '  Pcs  ', 'name' => 'Duplicate']))
        ->toThrow(ValidationException::class);

    // Duplicate sibling category name with case/whitespace variation rejected in Tenant A
    expect(fn () => app(CreateCategory::class)->execute($ownerA, ['name' => '  stationery  ']))
        ->toThrow(ValidationException::class);

    // Auto-generated product codes when omitted or blank
    $p1 = app(CreateProduct::class)->execute($ownerA, [
        'category_id' => $catA->getKey(),
        'name' => 'Notebook',
    ]);

    $p2 = app(CreateProduct::class)->execute($ownerA, [
        'category_id' => $catA->getKey(),
        'code' => '   ',
        'name' => 'Eraser',
    ]);

    expect($p1->code)->toBe('PRD-0001')
        ->and($p2->code)->toBe('PRD-0002');

    // Editing product code to a custom unique value succeeds and normalizes case/whitespace
    $p2 = app(UpdateProduct::class)->execute($ownerA, $p2, [
        'category_id' => $catA->getKey(),
        'code' => '  prd-0005  ',
        'name' => 'Eraser',
    ]);

    expect($p2->code)->toBe('PRD-0005');

    // Subsequent auto-generation skips claimed code PRD-0005
    $p3 = app(CreateProduct::class)->execute($ownerA, [
        'category_id' => $catA->getKey(),
        'name' => 'Sharpener',
    ]);

    expect($p3->code)->toBe('PRD-0006');

    // Manual custom code also works and rejects case/whitespace collisions in Tenant A
    $custom = app(CreateProduct::class)->execute($ownerA, [
        'category_id' => $catA->getKey(),
        'code' => '  pen-blue  ',
        'name' => 'Blue Pen',
    ]);

    expect($custom->code)->toBe('PEN-BLUE');

    expect(fn () => app(CreateProduct::class)->execute($ownerA, [
        'category_id' => $catA->getKey(),
        'code' => ' prd-0001 ',
        'name' => 'Colliding Product',
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(UpdateProduct::class)->execute($ownerA, $custom, [
        'category_id' => $catA->getKey(),
        'code' => 'PRD-0001',
        'name' => 'Blue Pen',
    ]))->toThrow(ValidationException::class);

    // Tenant B can register the exact same codes, names, and barcodes
    $p1B = app(CreateProduct::class)->execute($ownerB, [
        'category_id' => $catB->getKey(),
        'code' => 'PRD-0001',
        'name' => 'Notebook',
    ]);

    expect($p1B->code)->toBe('PRD-0001');

    // Barcodes: trimmed, case-insensitive uniqueness in Tenant A, reusable in Tenant B, multiple blank/null barcodes allowed
    $variantA = app(CreateProductVariant::class)->execute($ownerA, [
        'product_id' => $p1->getKey(),
        'unit_id' => $unitA->getKey(),
        'name' => 'Default',
    ]);

    $variantB = app(CreateProductVariant::class)->execute($ownerB, [
        'product_id' => $p1B->getKey(),
        'unit_id' => $unitB->getKey(),
        'name' => 'Default',
    ]);

    $packWithBarcodeA = app(CreateVariantPack::class)->execute($ownerA, [
        'variant_id' => $variantA->getKey(),
        'name' => 'Single',
        'base_quantity' => 1,
        'price_paisa' => 5000,
        'barcode' => ' 89610001 ',
    ]);

    expect($packWithBarcodeA->barcode)->toBe('89610001');

    expect(fn () => app(CreateVariantPack::class)->execute($ownerA, [
        'variant_id' => $variantA->getKey(),
        'name' => 'Duplicate Barcode Pack',
        'base_quantity' => 2,
        'price_paisa' => 9500,
        'barcode' => '89610001',
    ]))->toThrow(ValidationException::class);

    $packWithBarcodeB = app(CreateVariantPack::class)->execute($ownerB, [
        'variant_id' => $variantB->getKey(),
        'name' => 'Single',
        'base_quantity' => 1,
        'price_paisa' => 5000,
        'barcode' => '89610001',
    ]);

    expect($packWithBarcodeB->barcode)->toBe('89610001');

    // Multiple null / blank-normalized-to-null barcodes allowed in Tenant A
    $nullPack1 = app(CreateVariantPack::class)->execute($ownerA, [
        'variant_id' => $variantA->getKey(),
        'name' => 'Loose Pack 1',
        'base_quantity' => 3,
        'price_paisa' => 14000,
        'barcode' => null,
    ]);

    $nullPack2 = app(CreateVariantPack::class)->execute($ownerA, [
        'variant_id' => $variantA->getKey(),
        'name' => 'Loose Pack 2',
        'base_quantity' => 6,
        'price_paisa' => 27000,
        'barcode' => '   ',
    ]);

    $clearedPack = app(UpdateVariantPack::class)->execute($ownerA, $packWithBarcodeA, [
        'name' => $packWithBarcodeA->name,
        'base_quantity' => 1,
        'price_paisa' => 5000,
        'barcode' => '',
    ]);

    expect($nullPack1->barcode)->toBeNull()
        ->and($nullPack2->barcode)->toBeNull()
        ->and($clearedPack->barcode)->toBeNull()
        ->and(VariantPack::withoutTenantScope()->where('tenant_id', $tenantA->getKey())->whereNull('barcode')->count())->toBe(3);
});
