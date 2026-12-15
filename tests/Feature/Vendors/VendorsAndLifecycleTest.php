<?php

use App\Actions\Catalog\UpdateProduct;
use App\Actions\Catalog\UpdateProductVariant;
use App\Actions\Catalog\UpdateVariantPack;
use App\Actions\Vendors\CreateVendor;
use App\Actions\Vendors\UpdateVendor;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Models\Vendor;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC3 & AC5: creates and updates vendors with auto-generated or custom codes, skipping claimed codes and isolating uniqueness per tenant', function (string $role) {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $actorA = $role === 'manager'
        ? User::factory()->manager($branchA)->create()
        : User::factory()->forTenant($tenantA)->owner()->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();

    // Auto-generated vendor codes when omitted or blank
    $v1 = app(CreateVendor::class)->execute($actorA, [
        'name' => '  Alpha Traders  ',
        'phone' => '  0300-1111111  ',
        'address' => '  Plot 1, Demo Street  ',
    ]);

    $v2 = app(CreateVendor::class)->execute($actorA, [
        'code' => '   ',
        'name' => 'Beta Distributors',
        'phone' => '   ',
        'address' => '',
    ]);

    expect($v1->code)->toBe('VND-0001')
        ->and($v1->name)->toBe('Alpha Traders')
        ->and($v1->phone)->toBe('0300-1111111')
        ->and($v1->address)->toBe('Plot 1, Demo Street')
        ->and($v1->is_active)->toBeTrue()
        ->and($v2->code)->toBe('VND-0002')
        ->and($v2->phone)->toBeNull()
        ->and($v2->address)->toBeNull();

    // Edit vendor code to a custom higher prefixed code -> next auto-gen skips it
    $v2 = app(UpdateVendor::class)->execute($actorA, $v2, [
        'code' => '  vnd-0005  ',
        'name' => 'Beta Wholesale',
        'phone' => '0321-2222222',
        'address' => 'Warehouse 9',
    ]);

    expect($v2->code)->toBe('VND-0005')
        ->and($v2->name)->toBe('Beta Wholesale')
        ->and($v2->phone)->toBe('0321-2222222')
        ->and($v2->address)->toBe('Warehouse 9')
        ->and($v2->is_active)->toBeTrue();

    $v3 = app(CreateVendor::class)->execute($actorA, [
        'name' => 'Gamma Supplies',
    ]);

    expect($v3->code)->toBe('VND-0006');

    // Custom non-prefixed code works and normalizes case/whitespace
    $custom = app(CreateVendor::class)->execute($actorA, [
        'code' => '  sup-local  ',
        'name' => 'Local Mill',
    ]);

    expect($custom->code)->toBe('SUP-LOCAL');

    // Duplicate vendor code within Tenant A (case/whitespace variation) rejected on create and update
    expect(fn () => app(CreateVendor::class)->execute($actorA, [
        'code' => ' vnd-0001 ',
        'name' => 'Duplicate Code Vendor',
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(UpdateVendor::class)->execute($actorA, $custom, [
        'code' => 'vnd-0001',
        'name' => 'Local Mill',
    ]))->toThrow(ValidationException::class);

    // Tenant B can independently register VND-0001
    $tenantBVendor = app(CreateVendor::class)->execute($ownerB, [
        'code' => 'VND-0001',
        'name' => 'Tenant B First Vendor',
    ]);

    expect($tenantBVendor->code)->toBe('VND-0001');
})->with(['shop_owner', 'manager']);

it('AC5: supports soft deactivation and reactivation via is_active for vendors, products, variants, and packs while preserving records', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $unit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($unit)->create();
    $pack = VariantPack::factory()->forVariant($variant)->create(['base_quantity' => '1.000', 'price_paisa' => 1500]);
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    // Vendor deactivate & reactivate
    $deactivatedVendor = app(UpdateVendor::class)->execute($owner, $vendor, [
        'code' => $vendor->code,
        'name' => $vendor->name,
        'is_active' => false,
    ]);

    expect($deactivatedVendor->getKey())->toBe($vendor->getKey())
        ->and($deactivatedVendor->is_active)->toBeFalse();

    $reactivatedVendor = app(UpdateVendor::class)->execute($owner, $deactivatedVendor, [
        'code' => $vendor->code,
        'name' => $vendor->name,
        'is_active' => true,
    ]);

    expect($reactivatedVendor->is_active)->toBeTrue();

    // Product deactivate preserves child variant & pack active flags, then reactivate
    $deactivatedProduct = app(UpdateProduct::class)->execute($owner, $product, [
        'category_id' => $category->getKey(),
        'code' => $product->code,
        'name' => $product->name,
        'is_active' => false,
    ]);

    expect($deactivatedProduct->is_active)->toBeFalse()
        ->and($variant->fresh()->is_active)->toBeTrue()
        ->and($pack->fresh()->is_active)->toBeTrue();

    $reactivatedProduct = app(UpdateProduct::class)->execute($owner, $deactivatedProduct, [
        'category_id' => $category->getKey(),
        'code' => $product->code,
        'name' => $product->name,
        'is_active' => true,
    ]);

    expect($reactivatedProduct->is_active)->toBeTrue();

    // Variant deactivate & reactivate
    $deactivatedVariant = app(UpdateProductVariant::class)->execute($owner, $variant, [
        'unit_id' => $unit->getKey(),
        'name' => $variant->name,
        'reorder_level' => 0,
        'is_active' => false,
    ]);

    expect($deactivatedVariant->is_active)->toBeFalse()
        ->and($pack->fresh()->is_active)->toBeTrue();

    $reactivatedVariant = app(UpdateProductVariant::class)->execute($owner, $deactivatedVariant, [
        'unit_id' => $unit->getKey(),
        'name' => $variant->name,
        'reorder_level' => 0,
        'is_active' => true,
    ]);

    expect($reactivatedVariant->is_active)->toBeTrue();

    // VariantPack deactivate & reactivate
    $deactivatedPack = app(UpdateVariantPack::class)->execute($owner, $pack, [
        'name' => $pack->name,
        'base_quantity' => 1,
        'price_paisa' => 1500,
        'is_active' => false,
    ]);

    expect($deactivatedPack->is_active)->toBeFalse();

    $reactivatedPack = app(UpdateVariantPack::class)->execute($owner, $deactivatedPack, [
        'name' => $pack->name,
        'base_quantity' => 1,
        'price_paisa' => 1500,
        'is_active' => true,
    ]);

    expect($reactivatedPack->is_active)->toBeTrue();
});

it('AC5: denies hard delete authorization for all roles across all six Phase 2 models', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();

    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $manager = User::factory()->manager($branch)->create();
    $cashier = User::factory()->cashier($branch)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $unit = Unit::factory()->forTenant($tenant)->create();
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($unit)->create();
    $pack = VariantPack::factory()->forVariant($variant)->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    $models = [$category, $unit, $product, $variant, $pack, $vendor];

    foreach ([$owner, $manager, $cashier] as $user) {
        foreach ($models as $model) {
            expect(Gate::forUser($user)->allows('delete', $model))->toBeFalse();
        }
    }
});
