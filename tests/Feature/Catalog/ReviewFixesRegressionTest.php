<?php

use App\Actions\Catalog\CreateCategory;
use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateProductVariant;
use App\Actions\Catalog\CreateUnit;
use App\Actions\Catalog\CreateVariantPack;
use App\Actions\Catalog\FindVariantPackByBarcode;
use App\Actions\Catalog\UpdateCategory;
use App\Actions\Catalog\UpdateProduct;
use App\Actions\Catalog\UpdateProductVariant;
use App\Actions\Catalog\UpdateUnit;
use App\Actions\Catalog\UpdateVariantPack;
use App\Actions\Vendors\CreateVendor;
use App\Actions\Vendors\UpdateVendor;
use App\Models\Category;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

test('blank string parent_id and nullable booleans normalize to null across actions', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();

    $root = app(CreateCategory::class)->execute($owner, [
        'name' => 'Beverages',
        'parent_id' => '',
    ]);
    expect($root->parent_id)->toBeNull();

    $child = app(CreateCategory::class)->execute($owner, [
        'name' => 'Tea',
        'parent_id' => $root->getKey(),
    ]);
    $promoted = app(UpdateCategory::class)->execute($owner, $child, [
        'name' => 'Tea',
        'parent_id' => '   ',
    ]);
    expect($promoted->parent_id)->toBeNull();

    $unit = app(CreateUnit::class)->execute($owner, [
        'code' => 'kg',
        'name' => 'Kilogram',
        'allows_decimal' => true,
    ]);
    $updatedUnit = app(UpdateUnit::class)->execute($owner, $unit, [
        'code' => 'kg',
        'name' => 'Kilogram',
        'allows_decimal' => '',
    ]);
    expect($updatedUnit->allows_decimal)->toBeTrue();

    $product = app(CreateProduct::class)->execute($owner, [
        'category_id' => $root->getKey(),
        'name' => 'Green Tea',
        'track_stock' => '',
        'is_active' => '   ',
    ]);
    expect($product->track_stock)->toBeTrue()
        ->and($product->is_active)->toBeTrue();

    $updatedProduct = app(UpdateProduct::class)->execute($owner, $product, [
        'category_id' => $root->getKey(),
        'code' => $product->code,
        'name' => 'Green Tea',
        'track_stock' => '',
        'is_active' => '',
    ]);
    expect($updatedProduct->track_stock)->toBeTrue()
        ->and($updatedProduct->is_active)->toBeTrue();

    $variant = app(CreateProductVariant::class)->execute($owner, [
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'name' => 'Default',
        'is_active' => '',
    ]);
    expect($variant->is_active)->toBeTrue();

    $updatedVariant = app(UpdateProductVariant::class)->execute($owner, $variant, [
        'unit_id' => $unit->getKey(),
        'name' => 'Default',
        'is_active' => '  ',
    ]);
    expect($updatedVariant->is_active)->toBeTrue();

    $pack = app(CreateVariantPack::class)->execute($owner, [
        'variant_id' => $variant->getKey(),
        'name' => '1 kg',
        'base_quantity' => '1',
        'price_paisa' => 10000,
        'is_active' => '',
    ]);
    expect($pack->is_active)->toBeTrue();

    $updatedPack = app(UpdateVariantPack::class)->execute($owner, $pack, [
        'name' => '1 kg',
        'base_quantity' => '1',
        'price_paisa' => 10000,
        'is_active' => '',
    ]);
    expect($updatedPack->is_active)->toBeTrue();

    $vendor = app(CreateVendor::class)->execute($owner, [
        'name' => 'Demo Tea Traders',
        'is_active' => '',
    ]);
    expect($vendor->is_active)->toBeTrue();

    $updatedVendor = app(UpdateVendor::class)->execute($owner, $vendor, [
        'code' => $vendor->code,
        'name' => 'Demo Tea Traders',
        'is_active' => '',
    ]);
    expect($updatedVendor->is_active)->toBeTrue();
});

test('PostgreSQL lower() parity handles Unicode case-folding for duplicates and barcode lookup', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $unit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);

    $cat = app(CreateCategory::class)->execute($owner, ['name' => 'i']);

    expect(fn () => app(CreateCategory::class)->execute($owner, ['name' => 'İ']))
        ->toThrow(ValidationException::class);

    $product = app(CreateProduct::class)->execute($owner, [
        'category_id' => $cat->getKey(),
        'name' => 'Sample Item',
    ]);
    $variant = app(CreateProductVariant::class)->execute($owner, [
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'name' => 'Default',
    ]);
    $pack = app(CreateVariantPack::class)->execute($owner, [
        'variant_id' => $variant->getKey(),
        'name' => 'Single',
        'base_quantity' => 1,
        'price_paisa' => 1500,
        'barcode' => 'İ-100',
    ]);

    $found = app(FindVariantPackByBarcode::class)->execute($owner, 'İ-100');
    expect($found?->getKey())->toBe($pack->getKey());

    expect(fn () => app(CreateVariantPack::class)->execute($owner, [
        'variant_id' => $variant->getKey(),
        'name' => 'Other Pack',
        'base_quantity' => 2,
        'price_paisa' => 3000,
        'barcode' => 'i-100',
    ]))->toThrow(ValidationException::class);
});

test('create actions succeed even when TenantContext is currently bound to another tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();

    app(TenantContext::class)->set($tenantB);

    try {
        $category = app(CreateCategory::class)->execute($ownerA, ['name' => 'Snacks']);
        $unit = app(CreateUnit::class)->execute($ownerA, ['code' => 'pcs', 'name' => 'Pieces']);
        $product = app(CreateProduct::class)->execute($ownerA, [
            'category_id' => $category->getKey(),
            'name' => 'Biscuits',
        ]);
        $variant = app(CreateProductVariant::class)->execute($ownerA, [
            'product_id' => $product->getKey(),
            'unit_id' => $unit->getKey(),
            'name' => 'Default',
        ]);
        $pack = app(CreateVariantPack::class)->execute($ownerA, [
            'variant_id' => $variant->getKey(),
            'name' => 'Pack',
            'base_quantity' => 1,
            'price_paisa' => 5000,
        ]);
        $vendor = app(CreateVendor::class)->execute($ownerA, ['name' => 'Snack Supply']);

        expect($category->tenant_id)->toBe($tenantA->getKey())
            ->and($unit->tenant_id)->toBe($tenantA->getKey())
            ->and($product->tenant_id)->toBe($tenantA->getKey())
            ->and($variant->tenant_id)->toBe($tenantA->getKey())
            ->and($pack->tenant_id)->toBe($tenantA->getKey())
            ->and($vendor->tenant_id)->toBe($tenantA->getKey())
            ->and(app(TenantContext::class)->id())->toBe($tenantB->getKey());
    } finally {
        app(TenantContext::class)->clear();
    }
});

test('auto-generated product and vendor codes handle large manual numeric suffixes without cliff', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $category = Category::factory()->forTenant($tenant)->create();

    app(CreateProduct::class)->execute($owner, [
        'category_id' => $category->getKey(),
        'code' => 'PRD-999999999999999',
        'name' => 'Large Manual Code Product',
    ]);
    app(CreateProduct::class)->execute($owner, [
        'category_id' => $category->getKey(),
        'code' => 'PRD-999999999999999999',
        'name' => 'Huge Manual Code Product',
    ]);

    $nextProduct1 = app(CreateProduct::class)->execute($owner, [
        'category_id' => $category->getKey(),
        'name' => 'Auto Product 1',
    ]);
    $nextProduct2 = app(CreateProduct::class)->execute($owner, [
        'category_id' => $category->getKey(),
        'name' => 'Auto Product 2',
    ]);

    expect($nextProduct1->code)->toBe('PRD-1000000000000000')
        ->and($nextProduct2->code)->toBe('PRD-1000000000000001');

    app(CreateVendor::class)->execute($owner, [
        'code' => 'VND-999999999999999',
        'name' => 'Large Manual Code Vendor',
    ]);
    $nextVendor1 = app(CreateVendor::class)->execute($owner, ['name' => 'Auto Vendor 1']);
    $nextVendor2 = app(CreateVendor::class)->execute($owner, ['name' => 'Auto Vendor 2']);

    expect($nextVendor1->code)->toBe('VND-1000000000000000')
        ->and($nextVendor2->code)->toBe('VND-1000000000000001');
});
