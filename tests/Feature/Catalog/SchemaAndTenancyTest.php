<?php

use App\Actions\Catalog\CreateCategory;
use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateProductVariant;
use App\Actions\Catalog\CreateVariantPack;
use App\Actions\Catalog\UpdateCategory;
use App\Actions\Catalog\UpdateProduct;
use App\Actions\Catalog\UpdateProductVariant;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Models\Vendor;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC1: creates all six Phase 2 catalog and vendor tables with required columns in PostgreSQL', function () {
    expect(Schema::hasTable('categories'))->toBeTrue()
        ->and(Schema::hasColumns('categories', ['id', 'tenant_id', 'parent_id', 'name', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasTable('units'))->toBeTrue()
        ->and(Schema::hasColumns('units', ['id', 'tenant_id', 'code', 'name', 'allows_decimal', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasTable('products'))->toBeTrue()
        ->and(Schema::hasColumns('products', ['id', 'tenant_id', 'category_id', 'code', 'name', 'name_ur', 'track_stock', 'is_active', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasTable('product_variants'))->toBeTrue()
        ->and(Schema::hasColumns('product_variants', ['id', 'tenant_id', 'product_id', 'unit_id', 'name', 'reorder_level', 'is_active', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasTable('variant_packs'))->toBeTrue()
        ->and(Schema::hasColumns('variant_packs', ['id', 'tenant_id', 'variant_id', 'name', 'base_quantity', 'price_paisa', 'barcode', 'is_active', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasTable('vendors'))->toBeTrue()
        ->and(Schema::hasColumns('vendors', ['id', 'tenant_id', 'code', 'name', 'phone', 'address', 'is_active', 'created_at', 'updated_at']))->toBeTrue();
});

it('AC1: enforces fail-closed tenant scoping on all six Phase 2 models and prevents tenant_id mutation', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $categoryB = Category::factory()->forTenant($tenantB)->create();

    $unitA = Unit::factory()->forTenant($tenantA)->create();
    $unitB = Unit::factory()->forTenant($tenantB)->create();

    $productA = Product::factory()->forCategory($categoryA)->create();
    $productB = Product::factory()->forCategory($categoryB)->create();

    $variantA = ProductVariant::factory()->forProduct($productA)->forUnit($unitA)->create();
    $variantB = ProductVariant::factory()->forProduct($productB)->forUnit($unitB)->create();

    $packA = VariantPack::factory()->forVariant($variantA)->create();
    $packB = VariantPack::factory()->forVariant($variantB)->create();

    $vendorA = Vendor::factory()->forTenant($tenantA)->create();
    $vendorB = Vendor::factory()->forTenant($tenantB)->create();

    $context = app(TenantContext::class);
    $context->set($tenantA);

    expect(Category::all()->pluck('id')->all())->toBe([$categoryA->getKey()])
        ->and(Category::find($categoryB->getKey()))->toBeNull()
        ->and(Unit::all()->pluck('id')->all())->toBe([$unitA->getKey()])
        ->and(Unit::find($unitB->getKey()))->toBeNull()
        ->and(Product::all()->pluck('id')->all())->toBe([$productA->getKey()])
        ->and(Product::find($productB->getKey()))->toBeNull()
        ->and(ProductVariant::all()->pluck('id')->all())->toBe([$variantA->getKey()])
        ->and(ProductVariant::find($variantB->getKey()))->toBeNull()
        ->and(VariantPack::all()->pluck('id')->all())->toBe([$packA->getKey()])
        ->and(VariantPack::find($packB->getKey()))->toBeNull()
        ->and(Vendor::all()->pluck('id')->all())->toBe([$vendorA->getKey()])
        ->and(Vendor::find($vendorB->getKey()))->toBeNull();

    $context->clear();

    expect(Category::query()->get())->toBeEmpty()
        ->and(Category::find($categoryA->getKey()))->toBeNull()
        ->and(Unit::query()->get())->toBeEmpty()
        ->and(Unit::find($unitA->getKey()))->toBeNull()
        ->and(Product::query()->get())->toBeEmpty()
        ->and(Product::find($productA->getKey()))->toBeNull()
        ->and(ProductVariant::query()->get())->toBeEmpty()
        ->and(ProductVariant::find($variantA->getKey()))->toBeNull()
        ->and(VariantPack::query()->get())->toBeEmpty()
        ->and(VariantPack::find($packA->getKey()))->toBeNull()
        ->and(Vendor::query()->get())->toBeEmpty()
        ->and(Vendor::find($vendorA->getKey()))->toBeNull();

    expect(Category::withoutTenantScope()->count())->toBe(2)
        ->and(Unit::withoutTenantScope()->count())->toBe(2)
        ->and(Product::withoutTenantScope()->count())->toBe(2)
        ->and(ProductVariant::withoutTenantScope()->count())->toBe(2)
        ->and(VariantPack::withoutTenantScope()->count())->toBe(2)
        ->and(Vendor::withoutTenantScope()->count())->toBe(2);

    $context->set($tenantA);

    expect(function () use ($vendorA, $tenantB): void {
        $vendorA->tenant_id = $tenantB->getKey();
        $vendorA->save();
    })->toThrow(LogicException::class);
});

it('AC1: rejects cross-tenant foreign key links at the PostgreSQL database level', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $categoryB = Category::factory()->forTenant($tenantB)->create();

    $unitA = Unit::factory()->forTenant($tenantA)->create();
    $unitB = Unit::factory()->forTenant($tenantB)->create();

    $productA = Product::factory()->forCategory($categoryA)->create();
    $productB = Product::factory()->forCategory($categoryB)->create();

    $variantB = ProductVariant::factory()->forProduct($productB)->forUnit($unitB)->create();

    // Category -> cross-tenant parent_id
    expect(function () use ($tenantA, $categoryB): void {
        DB::transaction(function () use ($tenantA, $categoryB): void {
            DB::table('categories')->insert([
                'tenant_id' => $tenantA->getKey(),
                'parent_id' => $categoryB->getKey(),
                'name' => 'Cross-Tenant Child',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // Product -> cross-tenant category_id
    expect(function () use ($tenantA, $categoryB): void {
        DB::transaction(function () use ($tenantA, $categoryB): void {
            DB::table('products')->insert([
                'tenant_id' => $tenantA->getKey(),
                'category_id' => $categoryB->getKey(),
                'code' => 'PRD-9001',
                'name' => 'Cross-Tenant Product',
                'track_stock' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // ProductVariant -> cross-tenant product_id
    expect(function () use ($tenantA, $productB, $unitA): void {
        DB::transaction(function () use ($tenantA, $productB, $unitA): void {
            DB::table('product_variants')->insert([
                'tenant_id' => $tenantA->getKey(),
                'product_id' => $productB->getKey(),
                'unit_id' => $unitA->getKey(),
                'name' => 'Cross-Tenant Product Variant',
                'reorder_level' => '0.000',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // ProductVariant -> cross-tenant unit_id
    expect(function () use ($tenantA, $productA, $unitB): void {
        DB::transaction(function () use ($tenantA, $productA, $unitB): void {
            DB::table('product_variants')->insert([
                'tenant_id' => $tenantA->getKey(),
                'product_id' => $productA->getKey(),
                'unit_id' => $unitB->getKey(),
                'name' => 'Cross-Tenant Unit Variant',
                'reorder_level' => '0.000',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // VariantPack -> cross-tenant variant_id
    expect(function () use ($tenantA, $variantB): void {
        DB::transaction(function () use ($tenantA, $variantB): void {
            DB::table('variant_packs')->insert([
                'tenant_id' => $tenantA->getKey(),
                'variant_id' => $variantB->getKey(),
                'name' => 'Cross-Tenant Pack',
                'base_quantity' => '1.000',
                'price_paisa' => 1000,
                'barcode' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);
});

it('AC1: enforces PostgreSQL check constraints for self-parenting, quantities, prices, and normalized codes', function () {
    $tenant = Tenant::factory()->create();
    $category = Category::factory()->forTenant($tenant)->create();
    $unit = Unit::factory()->forTenant($tenant)->create();
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($unit)->create();

    // Category self-parent check
    expect(function () use ($category): void {
        DB::transaction(function () use ($category): void {
            DB::table('categories')
                ->where('id', $category->getKey())
                ->update(['parent_id' => $category->getKey()]);
        });
    })->toThrow(QueryException::class);

    // ProductVariant reorder_level < 0
    expect(function () use ($tenant, $product, $unit): void {
        DB::transaction(function () use ($tenant, $product, $unit): void {
            DB::table('product_variants')->insert([
                'tenant_id' => $tenant->getKey(),
                'product_id' => $product->getKey(),
                'unit_id' => $unit->getKey(),
                'name' => 'Negative Reorder',
                'reorder_level' => '-0.001',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // VariantPack base_quantity = 0 and negative
    foreach (['0.000', '-1.000'] as $invalidQty) {
        expect(function () use ($tenant, $variant, $invalidQty): void {
            DB::transaction(function () use ($tenant, $variant, $invalidQty): void {
                DB::table('variant_packs')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'variant_id' => $variant->getKey(),
                    'name' => "Bad Qty {$invalidQty}",
                    'base_quantity' => $invalidQty,
                    'price_paisa' => 100,
                    'barcode' => null,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        })->toThrow(QueryException::class);
    }

    // VariantPack price_paisa < 0
    expect(function () use ($tenant, $variant): void {
        DB::transaction(function () use ($tenant, $variant): void {
            DB::table('variant_packs')->insert([
                'tenant_id' => $tenant->getKey(),
                'variant_id' => $variant->getKey(),
                'name' => 'Negative Price Pack',
                'base_quantity' => '1.000',
                'price_paisa' => -1,
                'barcode' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // Non-normalized unit code (uppercase)
    expect(function () use ($tenant): void {
        DB::transaction(function () use ($tenant): void {
            DB::table('units')->insert([
                'tenant_id' => $tenant->getKey(),
                'code' => 'PCS',
                'name' => 'Pieces',
                'allows_decimal' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // Non-normalized product code (lowercase)
    expect(function () use ($tenant, $category): void {
        DB::transaction(function () use ($tenant, $category): void {
            DB::table('products')->insert([
                'tenant_id' => $tenant->getKey(),
                'category_id' => $category->getKey(),
                'code' => 'prd-1234',
                'name' => 'Lowercase Code',
                'track_stock' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // Non-normalized vendor code (lowercase)
    expect(function () use ($tenant): void {
        DB::transaction(function () use ($tenant): void {
            DB::table('vendors')->insert([
                'tenant_id' => $tenant->getKey(),
                'code' => 'vnd-1234',
                'name' => 'Lowercase Vendor',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // Blank barcode string rejected by check constraint
    expect(function () use ($tenant, $variant): void {
        DB::transaction(function () use ($tenant, $variant): void {
            DB::table('variant_packs')->insert([
                'tenant_id' => $tenant->getKey(),
                'variant_id' => $variant->getKey(),
                'name' => 'Blank Barcode Pack',
                'base_quantity' => '1.000',
                'price_paisa' => 100,
                'barcode' => '   ',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);
});

it('AC1: enforces PostgreSQL per-tenant case-insensitive unique indexes and allows multiple NULL barcodes', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $rootA = Category::factory()->forTenant($tenantA)->create(['name' => 'Stationery']);
    $childA = Category::factory()->childOf($rootA)->create(['name' => 'Pens']);
    $rootB = Category::factory()->forTenant($tenantB)->create(['name' => 'stationery']);

    expect($rootB->name)->toBe('stationery');

    // Duplicate root category name (case-insensitive) in Tenant A fails
    expect(function () use ($tenantA): void {
        DB::transaction(function () use ($tenantA): void {
            DB::table('categories')->insert([
                'tenant_id' => $tenantA->getKey(),
                'parent_id' => null,
                'name' => 'STATIONERY',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // Duplicate child category name (case-insensitive) under same parent fails
    expect(function () use ($tenantA, $rootA): void {
        DB::transaction(function () use ($tenantA, $rootA): void {
            DB::table('categories')->insert([
                'tenant_id' => $tenantA->getKey(),
                'parent_id' => $rootA->getKey(),
                'name' => 'pens',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // Same name under a different parent succeeds
    $otherRootA = Category::factory()->forTenant($tenantA)->create(['name' => 'Office']);
    $sameChildUnderOtherParent = Category::factory()->childOf($otherRootA)->create(['name' => 'Pens']);
    expect($sameChildUnderOtherParent->parent_id)->toBe($otherRootA->getKey())
        ->and($childA->parent_id)->toBe($rootA->getKey());

    // Units, Products, Vendors: duplicate within Tenant A fails, same value in Tenant B succeeds
    $unitA = Unit::factory()->forTenant($tenantA)->create(['code' => 'pcs', 'name' => 'Pieces']);
    $unitB = Unit::factory()->forTenant($tenantB)->create(['code' => 'pcs', 'name' => 'Pieces']);
    expect($unitB->code)->toBe('pcs');

    expect(function () use ($tenantA): void {
        DB::transaction(function () use ($tenantA): void {
            DB::table('units')->insert([
                'tenant_id' => $tenantA->getKey(),
                'code' => 'pcs',
                'name' => 'Dup',
                'allows_decimal' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    $productA = Product::factory()->forCategory($rootA)->create(['code' => 'PRD-0001']);
    $productB = Product::factory()->forCategory($rootB)->create(['code' => 'PRD-0001']);
    expect($productB->code)->toBe('PRD-0001');

    expect(function () use ($tenantA, $rootA): void {
        DB::transaction(function () use ($tenantA, $rootA): void {
            DB::table('products')->insert([
                'tenant_id' => $tenantA->getKey(),
                'category_id' => $rootA->getKey(),
                'code' => 'PRD-0001',
                'name' => 'Dup Product',
                'track_stock' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    $vendorA = Vendor::factory()->forTenant($tenantA)->create(['code' => 'VND-0001']);
    $vendorB = Vendor::factory()->forTenant($tenantB)->create(['code' => 'VND-0001']);
    expect($vendorA->code)->toBe('VND-0001')
        ->and($vendorB->code)->toBe('VND-0001');

    expect(function () use ($tenantA): void {
        DB::transaction(function () use ($tenantA): void {
            DB::table('vendors')->insert([
                'tenant_id' => $tenantA->getKey(),
                'code' => 'VND-0001',
                'name' => 'Dup Vendor',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // ProductVariant case-insensitive unique per product
    $variantA = ProductVariant::factory()->forProduct($productA)->forUnit($unitA)->create(['name' => 'Default']);
    $variantB = ProductVariant::factory()->forProduct($productB)->forUnit($unitB)->create(['name' => 'Default']);

    expect(function () use ($tenantA, $productA, $unitA): void {
        DB::transaction(function () use ($tenantA, $productA, $unitA): void {
            DB::table('product_variants')->insert([
                'tenant_id' => $tenantA->getKey(),
                'product_id' => $productA->getKey(),
                'unit_id' => $unitA->getKey(),
                'name' => 'default',
                'reorder_level' => '0.000',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // VariantPack: case-insensitive unique pack name per variant, case-insensitive unique non-null barcode per tenant, multiple NULL barcodes allowed
    VariantPack::factory()->forVariant($variantA)->create(['name' => 'Piece', 'barcode' => 'ABC-100']);
    $packB = VariantPack::factory()->forVariant($variantB)->create(['name' => 'Piece', 'barcode' => 'abc-100']);
    expect($packB->barcode)->toBe('abc-100');

    expect(function () use ($tenantA, $variantA): void {
        DB::transaction(function () use ($tenantA, $variantA): void {
            DB::table('variant_packs')->insert([
                'tenant_id' => $tenantA->getKey(),
                'variant_id' => $variantA->getKey(),
                'name' => 'piece',
                'base_quantity' => '1.000',
                'price_paisa' => 100,
                'barcode' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($tenantA, $variantA): void {
        DB::transaction(function () use ($tenantA, $variantA): void {
            DB::table('variant_packs')->insert([
                'tenant_id' => $tenantA->getKey(),
                'variant_id' => $variantA->getKey(),
                'name' => 'Box',
                'base_quantity' => '12.000',
                'price_paisa' => 1000,
                'barcode' => 'abc-100',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // Multiple NULL barcodes in Tenant A succeed
    DB::table('variant_packs')->insert([
        [
            'tenant_id' => $tenantA->getKey(),
            'variant_id' => $variantA->getKey(),
            'name' => 'No Barcode 1',
            'base_quantity' => '2.000',
            'price_paisa' => 200,
            'barcode' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'tenant_id' => $tenantA->getKey(),
            'variant_id' => $variantA->getKey(),
            'name' => 'No Barcode 2',
            'base_quantity' => '4.000',
            'price_paisa' => 400,
            'barcode' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    expect(VariantPack::withoutTenantScope()->where('tenant_id', $tenantA->getKey())->whereNull('barcode')->count())->toBe(2);
});

it('AC1: rejects cross-tenant foreign references in catalog Actions with ValidationException', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();

    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $categoryB = Category::factory()->forTenant($tenantB)->create();

    $unitA = Unit::factory()->forTenant($tenantA)->create();
    $unitB = Unit::factory()->forTenant($tenantB)->create();

    $productA = Product::factory()->forCategory($categoryA)->create();
    $productB = Product::factory()->forCategory($categoryB)->create();

    $variantA = ProductVariant::factory()->forProduct($productA)->forUnit($unitA)->create();
    $variantB = ProductVariant::factory()->forProduct($productB)->forUnit($unitB)->create();

    expect(fn () => app(CreateCategory::class)->execute($ownerA, [
        'name' => 'Sub',
        'parent_id' => $categoryB->getKey(),
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(UpdateCategory::class)->execute($ownerA, $categoryA, [
        'name' => $categoryA->name,
        'parent_id' => $categoryB->getKey(),
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(CreateProduct::class)->execute($ownerA, [
        'category_id' => $categoryB->getKey(),
        'name' => 'Bad Category Product',
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(UpdateProduct::class)->execute($ownerA, $productA, [
        'category_id' => $categoryB->getKey(),
        'code' => $productA->code,
        'name' => $productA->name,
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(CreateProductVariant::class)->execute($ownerA, [
        'product_id' => $productB->getKey(),
        'unit_id' => $unitA->getKey(),
        'name' => 'Default',
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(CreateProductVariant::class)->execute($ownerA, [
        'product_id' => $productA->getKey(),
        'unit_id' => $unitB->getKey(),
        'name' => 'Second Variant',
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(UpdateProductVariant::class)->execute($ownerA, $variantA, [
        'unit_id' => $unitB->getKey(),
        'name' => $variantA->name,
        'reorder_level' => 0,
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(CreateVariantPack::class)->execute($ownerA, [
        'variant_id' => $variantB->getKey(),
        'name' => 'Piece',
        'base_quantity' => 1,
        'price_paisa' => 1500,
    ]))->toThrow(ValidationException::class);
});
