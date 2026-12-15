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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC6: enforces the full catalog and vendor policy matrix across roles, tenants, inactive users, and suspended tenants', function () {
    $tenantA = Tenant::factory()->active()->create();
    $tenantB = Tenant::factory()->active()->create();
    $suspendedTenant = Tenant::factory()->suspended()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $managerA = User::factory()->manager($branchA)->create();
    $cashierA = User::factory()->cashier($branchA)->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();
    $inactiveManagerA = User::factory()->manager($branchA)->inactive()->create();
    $suspendedOwner = User::factory()->forTenant($suspendedTenant)->owner()->create();

    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $unitA = Unit::factory()->forTenant($tenantA)->create();
    $productA = Product::factory()->forCategory($categoryA)->create();
    $variantA = ProductVariant::factory()->forProduct($productA)->forUnit($unitA)->create();
    $packA = VariantPack::factory()->forVariant($variantA)->create(['barcode' => '8961009999001']);
    $vendorA = Vendor::factory()->forTenant($tenantA)->create();

    $categoryB = Category::factory()->forTenant($tenantB)->create();
    $unitB = Unit::factory()->forTenant($tenantB)->create();
    $productB = Product::factory()->forCategory($categoryB)->create();
    $variantB = ProductVariant::factory()->forProduct($productB)->forUnit($unitB)->create();
    $packB = VariantPack::factory()->forVariant($variantB)->create();
    $vendorB = Vendor::factory()->forTenant($tenantB)->create();

    $catalogClasses = [
        Category::class => [$categoryA, $categoryB],
        Unit::class => [$unitA, $unitB],
        Product::class => [$productA, $productB],
        ProductVariant::class => [$variantA, $variantB],
        VariantPack::class => [$packA, $packB],
    ];

    // Tenant A shop_owner and manager: full read/create/update on Tenant A catalog & vendors, denied Tenant B models, denied delete
    foreach ([$ownerA, $managerA] as $privilegedUser) {
        foreach ($catalogClasses as $modelClass => [$modelA, $modelB]) {
            expect(Gate::forUser($privilegedUser)->allows('viewAny', $modelClass))->toBeTrue()
                ->and(Gate::forUser($privilegedUser)->allows('create', $modelClass))->toBeTrue()
                ->and(Gate::forUser($privilegedUser)->allows('view', $modelA))->toBeTrue()
                ->and(Gate::forUser($privilegedUser)->allows('update', $modelA))->toBeTrue()
                ->and(Gate::forUser($privilegedUser)->allows('delete', $modelA))->toBeFalse()
                ->and(Gate::forUser($privilegedUser)->allows('view', $modelB))->toBeFalse()
                ->and(Gate::forUser($privilegedUser)->allows('update', $modelB))->toBeFalse()
                ->and(Gate::forUser($privilegedUser)->allows('delete', $modelB))->toBeFalse();
        }

        expect(Gate::forUser($privilegedUser)->allows('viewAny', Vendor::class))->toBeTrue()
            ->and(Gate::forUser($privilegedUser)->allows('create', Vendor::class))->toBeTrue()
            ->and(Gate::forUser($privilegedUser)->allows('view', $vendorA))->toBeTrue()
            ->and(Gate::forUser($privilegedUser)->allows('update', $vendorA))->toBeTrue()
            ->and(Gate::forUser($privilegedUser)->allows('delete', $vendorA))->toBeFalse()
            ->and(Gate::forUser($privilegedUser)->allows('view', $vendorB))->toBeFalse()
            ->and(Gate::forUser($privilegedUser)->allows('update', $vendorB))->toBeFalse()
            ->and(Gate::forUser($privilegedUser)->allows('delete', $vendorB))->toBeFalse();
    }

    // Tenant A cashier: read-only on Tenant A catalog, denied Tenant B catalog, denied catalog writes, denied ALL vendor abilities
    foreach ($catalogClasses as $modelClass => [$modelA, $modelB]) {
        expect(Gate::forUser($cashierA)->allows('viewAny', $modelClass))->toBeTrue()
            ->and(Gate::forUser($cashierA)->allows('view', $modelA))->toBeTrue()
            ->and(Gate::forUser($cashierA)->allows('create', $modelClass))->toBeFalse()
            ->and(Gate::forUser($cashierA)->allows('update', $modelA))->toBeFalse()
            ->and(Gate::forUser($cashierA)->allows('delete', $modelA))->toBeFalse()
            ->and(Gate::forUser($cashierA)->allows('view', $modelB))->toBeFalse()
            ->and(Gate::forUser($cashierA)->allows('update', $modelB))->toBeFalse();
    }

    expect(Gate::forUser($cashierA)->allows('viewAny', Vendor::class))->toBeFalse()
        ->and(Gate::forUser($cashierA)->allows('view', $vendorA))->toBeFalse()
        ->and(Gate::forUser($cashierA)->allows('create', Vendor::class))->toBeFalse()
        ->and(Gate::forUser($cashierA)->allows('update', $vendorA))->toBeFalse()
        ->and(Gate::forUser($cashierA)->allows('delete', $vendorA))->toBeFalse();

    // Tenant B shop_owner: denied all model-level access to Tenant A records
    foreach ([...array_column($catalogClasses, 0), $vendorA] as $modelA) {
        expect(Gate::forUser($ownerB)->allows('view', $modelA))->toBeFalse()
            ->and(Gate::forUser($ownerB)->allows('update', $modelA))->toBeFalse()
            ->and(Gate::forUser($ownerB)->allows('delete', $modelA))->toBeFalse();
    }

    // Inactive manager in Tenant A & shop_owner of suspended tenant: denied ALL catalog and vendor abilities
    foreach ([$inactiveManagerA, $suspendedOwner] as $blockedUser) {
        foreach ([...array_keys($catalogClasses), Vendor::class] as $modelClass) {
            expect(Gate::forUser($blockedUser)->allows('viewAny', $modelClass))->toBeFalse()
                ->and(Gate::forUser($blockedUser)->allows('create', $modelClass))->toBeFalse();
        }

        foreach ([$categoryA, $unitA, $productA, $variantA, $packA, $vendorA] as $modelA) {
            expect(Gate::forUser($blockedUser)->allows('view', $modelA))->toBeFalse()
                ->and(Gate::forUser($blockedUser)->allows('update', $modelA))->toBeFalse()
                ->and(Gate::forUser($blockedUser)->allows('delete', $modelA))->toBeFalse();
        }
    }
});

it('AC6: enforces Action authorization for cashiers, wrong-tenant owners, inactive users, and suspended tenants', function () {
    $tenantA = Tenant::factory()->active()->create();
    $tenantB = Tenant::factory()->active()->create();
    $suspendedTenant = Tenant::factory()->suspended()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();

    $cashierA = User::factory()->cashier($branchA)->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();
    $inactiveManagerA = User::factory()->manager($branchA)->inactive()->create();
    $suspendedOwner = User::factory()->forTenant($suspendedTenant)->owner()->create();

    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $unitA = Unit::factory()->forTenant($tenantA)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $productA = Product::factory()->forCategory($categoryA)->create();
    $variantA = ProductVariant::factory()->forProduct($productA)->forUnit($unitA)->create();
    $packA = VariantPack::factory()->forVariant($variantA)->create([
        'base_quantity' => '1.000',
        'price_paisa' => 1500,
        'barcode' => '8961009999002',
    ]);
    $vendorA = Vendor::factory()->forTenant($tenantA)->create();

    // Cashier in Tenant A can look up barcodes in Tenant A
    $found = app(FindVariantPackByBarcode::class)->execute($cashierA, '8961009999002');
    expect($found)->not->toBeNull()
        ->and($found->getKey())->toBe($packA->getKey());

    // Tenant B shop_owner barcode lookup for Tenant A barcode returns null
    expect(app(FindVariantPackByBarcode::class)->execute($ownerB, '8961009999002'))->toBeNull();

    // Inactive user and suspended tenant owner cannot even run barcode lookup
    expect(fn () => app(FindVariantPackByBarcode::class)->execute($inactiveManagerA, '8961009999002'))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(FindVariantPackByBarcode::class)->execute($suspendedOwner, '8961009999002'))
        ->toThrow(AuthorizationException::class);

    // Cashier, inactive manager, and suspended tenant owner are denied every create and update Action
    foreach ([$cashierA, $inactiveManagerA, $suspendedOwner] as $unauthorizedActor) {
        expect(fn () => app(CreateCategory::class)->execute($unauthorizedActor, ['name' => 'Blocked']))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(UpdateCategory::class)->execute($unauthorizedActor, $categoryA, ['name' => 'Blocked']))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(CreateUnit::class)->execute($unauthorizedActor, ['code' => 'box', 'name' => 'Box']))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(UpdateUnit::class)->execute($unauthorizedActor, $unitA, ['code' => 'pcs', 'name' => 'Blocked']))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(CreateProduct::class)->execute($unauthorizedActor, ['category_id' => $categoryA->getKey(), 'name' => 'Blocked']))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(UpdateProduct::class)->execute($unauthorizedActor, $productA, ['category_id' => $categoryA->getKey(), 'code' => $productA->code, 'name' => 'Blocked']))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(CreateProductVariant::class)->execute($unauthorizedActor, ['product_id' => $productA->getKey(), 'unit_id' => $unitA->getKey(), 'name' => 'Blocked']))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(UpdateProductVariant::class)->execute($unauthorizedActor, $variantA, ['unit_id' => $unitA->getKey(), 'name' => 'Blocked', 'reorder_level' => 0]))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(CreateVariantPack::class)->execute($unauthorizedActor, ['variant_id' => $variantA->getKey(), 'name' => 'Blocked', 'base_quantity' => 1, 'price_paisa' => 100]))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(UpdateVariantPack::class)->execute($unauthorizedActor, $packA, ['name' => 'Blocked', 'base_quantity' => 1, 'price_paisa' => 100]))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(CreateVendor::class)->execute($unauthorizedActor, ['name' => 'Blocked Vendor']))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(UpdateVendor::class)->execute($unauthorizedActor, $vendorA, ['code' => $vendorA->code, 'name' => 'Blocked Vendor']))
            ->toThrow(AuthorizationException::class);
    }

    // Tenant B shop_owner is denied updating any Tenant A record
    expect(fn () => app(UpdateCategory::class)->execute($ownerB, $categoryA, ['name' => 'Hijack']))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(UpdateUnit::class)->execute($ownerB, $unitA, ['code' => 'pcs', 'name' => 'Hijack']))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(UpdateProduct::class)->execute($ownerB, $productA, ['category_id' => $categoryA->getKey(), 'code' => $productA->code, 'name' => 'Hijack']))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(UpdateProductVariant::class)->execute($ownerB, $variantA, ['unit_id' => $unitA->getKey(), 'name' => 'Hijack', 'reorder_level' => 0]))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(UpdateVariantPack::class)->execute($ownerB, $packA, ['name' => 'Hijack', 'base_quantity' => 1, 'price_paisa' => 100]))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(UpdateVendor::class)->execute($ownerB, $vendorA, ['code' => $vendorA->code, 'name' => 'Hijack']))
        ->toThrow(AuthorizationException::class);
});
