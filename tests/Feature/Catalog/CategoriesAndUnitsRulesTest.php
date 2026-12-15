<?php

use App\Actions\Catalog\CreateCategory;
use App\Actions\Catalog\CreateProduct;
use App\Actions\Catalog\CreateProductVariant;
use App\Actions\Catalog\CreateUnit;
use App\Actions\Catalog\CreateVariantPack;
use App\Actions\Catalog\UpdateCategory;
use App\Actions\Catalog\UpdateProductVariant;
use App\Actions\Catalog\UpdateUnit;
use App\Actions\Catalog\UpdateVariantPack;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC4: nests same-tenant categories and rejects self-parenting, multi-level cycles, and cross-tenant parents', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $otherTenantCategory = Category::factory()->forTenant($tenantB)->create(['name' => 'External']);

    $categoryA = app(CreateCategory::class)->execute($ownerA, ['name' => 'Stationery']);
    $categoryB = app(CreateCategory::class)->execute($ownerA, [
        'name' => 'Writing',
        'parent_id' => $categoryA->getKey(),
    ]);
    $categoryC = app(CreateCategory::class)->execute($ownerA, [
        'name' => 'Pencils',
        'parent_id' => $categoryB->getKey(),
    ]);

    expect($categoryA->parent_id)->toBeNull()
        ->and($categoryB->parent_id)->toBe($categoryA->getKey())
        ->and($categoryC->parent_id)->toBe($categoryB->getKey());

    // Self-parenting rejected
    expect(fn () => app(UpdateCategory::class)->execute($ownerA, $categoryA, [
        'name' => 'Stationery',
        'parent_id' => $categoryA->getKey(),
    ]))->toThrow(ValidationException::class);

    // Direct 2-node cycle (A -> B -> A) rejected
    expect(fn () => app(UpdateCategory::class)->execute($ownerA, $categoryA, [
        'name' => 'Stationery',
        'parent_id' => $categoryB->getKey(),
    ]))->toThrow(ValidationException::class);

    // Multi-level cycle (A -> B -> C -> A) rejected
    expect(fn () => app(UpdateCategory::class)->execute($ownerA, $categoryA, [
        'name' => 'Stationery',
        'parent_id' => $categoryC->getKey(),
    ]))->toThrow(ValidationException::class);

    // Cross-tenant parent rejected on create and update
    expect(fn () => app(CreateCategory::class)->execute($ownerA, [
        'name' => 'Bad Sub',
        'parent_id' => $otherTenantCategory->getKey(),
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(UpdateCategory::class)->execute($ownerA, $categoryC, [
        'name' => 'Pencils',
        'parent_id' => $otherTenantCategory->getKey(),
    ]))->toThrow(ValidationException::class);

    // Valid reparenting to root succeeds, and sibling uniqueness is still enforced at destination
    $movedToRoot = app(UpdateCategory::class)->execute($ownerA, $categoryC, [
        'name' => 'Pencils',
        'parent_id' => null,
    ]);

    expect($movedToRoot->parent_id)->toBeNull();

    expect(fn () => app(UpdateCategory::class)->execute($ownerA, $movedToRoot, [
        'name' => 'stationery',
        'parent_id' => null,
    ]))->toThrow(ValidationException::class);
});

it('AC4: enforces whole vs decimal unit quantity rules and rejects invalid scales, zero base quantities, and negative reorder levels', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();

    $wholeUnit = app(CreateUnit::class)->execute($owner, [
        'code' => 'pcs',
        'name' => 'Pieces',
        'allows_decimal' => false,
    ]);

    $decimalUnit = app(CreateUnit::class)->execute($owner, [
        'code' => 'kg',
        'name' => 'Kilogram',
        'allows_decimal' => true,
    ]);

    $category = Category::factory()->forTenant($tenant)->create();
    $wholeProduct = Product::factory()->forCategory($category)->create();
    $decimalProduct = Product::factory()->forCategory($category)->create();

    // Whole unit accepts whole reorder_level and base_quantity
    $wholeVariant = app(CreateProductVariant::class)->execute($owner, [
        'product_id' => $wholeProduct->getKey(),
        'unit_id' => $wholeUnit->getKey(),
        'name' => 'Default',
        'reorder_level' => '24.000',
    ]);

    expect($wholeVariant->reorder_level)->toBe('24.000');

    $wholePack = app(CreateVariantPack::class)->execute($owner, [
        'variant_id' => $wholeVariant->getKey(),
        'name' => 'Pack',
        'base_quantity' => '12.000',
        'price_paisa' => 12000,
    ]);

    expect($wholePack->base_quantity)->toBe('12.000');

    // Whole unit rejects fractional reorder_level and base_quantity on create and update
    foreach (['0.500', '2.500', '1.001'] as $fractional) {
        expect(fn () => app(CreateProductVariant::class)->execute($owner, [
            'product_id' => $wholeProduct->getKey(),
            'unit_id' => $wholeUnit->getKey(),
            'name' => "Bad Variant {$fractional}",
            'reorder_level' => $fractional,
        ]))->toThrow(ValidationException::class);

        expect(fn () => app(UpdateProductVariant::class)->execute($owner, $wholeVariant, [
            'unit_id' => $wholeUnit->getKey(),
            'name' => $wholeVariant->name,
            'reorder_level' => $fractional,
        ]))->toThrow(ValidationException::class);

        expect(fn () => app(CreateVariantPack::class)->execute($owner, [
            'variant_id' => $wholeVariant->getKey(),
            'name' => "Bad Pack {$fractional}",
            'base_quantity' => $fractional,
            'price_paisa' => 1000,
        ]))->toThrow(ValidationException::class);

        expect(fn () => app(UpdateVariantPack::class)->execute($owner, $wholePack, [
            'name' => $wholePack->name,
            'base_quantity' => $fractional,
            'price_paisa' => 12000,
        ]))->toThrow(ValidationException::class);
    }

    // Decimal unit accepts up to 3 decimal places
    $decimalVariant = app(CreateProductVariant::class)->execute($owner, [
        'product_id' => $decimalProduct->getKey(),
        'unit_id' => $decimalUnit->getKey(),
        'name' => 'Loose',
        'reorder_level' => '1.500',
    ]);

    $quarterKgPack = app(CreateVariantPack::class)->execute($owner, [
        'variant_id' => $decimalVariant->getKey(),
        'name' => '250 g',
        'base_quantity' => '0.250',
        'price_paisa' => 9500,
    ]);

    $tinyPack = app(CreateVariantPack::class)->execute($owner, [
        'variant_id' => $decimalVariant->getKey(),
        'name' => '1 g sample',
        'base_quantity' => '0.001',
        'price_paisa' => 50,
    ]);

    expect($decimalVariant->reorder_level)->toBe('1.500')
        ->and($quarterKgPack->base_quantity)->toBe('0.250')
        ->and($tinyPack->base_quantity)->toBe('0.001');

    // >3 decimal places, negative reorder_level, float inputs always rejected
    foreach (['0.1234', '-1', '-0.001', 1.5, 'abc'] as $invalidReorder) {
        expect(fn () => app(CreateProductVariant::class)->execute($owner, [
            'product_id' => $decimalProduct->getKey(),
            'unit_id' => $decimalUnit->getKey(),
            'name' => 'Invalid Reorder',
            'reorder_level' => $invalidReorder,
        ]))->toThrow(ValidationException::class);
    }

    // >3 decimal places, base_quantity <= 0, float inputs always rejected
    foreach (['0.1234', 0, '0', '0.000', '-1', '-0.250', 0.25, 'abc'] as $invalidBaseQty) {
        expect(fn () => app(CreateVariantPack::class)->execute($owner, [
            'variant_id' => $decimalVariant->getKey(),
            'name' => 'Invalid Qty Pack',
            'base_quantity' => $invalidBaseQty,
            'price_paisa' => 1000,
        ]))->toThrow(ValidationException::class);

        expect(fn () => app(UpdateVariantPack::class)->execute($owner, $quarterKgPack, [
            'name' => $quarterKgPack->name,
            'base_quantity' => $invalidBaseQty,
            'price_paisa' => 9500,
        ]))->toThrow(ValidationException::class);
    }
});

it('AC4: blocks flipping a unit to whole-only or switching a variant to a whole unit when fractional quantities exist, and allows it once whole', function () {
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();

    $wholeUnit = Unit::factory()->forTenant($tenant)->create([
        'code' => 'pcs',
        'name' => 'Pieces',
        'allows_decimal' => false,
    ]);

    $decimalUnit = Unit::factory()->forTenant($tenant)->decimal()->create([
        'code' => 'kg',
        'name' => 'Kilogram',
    ]);

    $category = Category::factory()->forTenant($tenant)->create();
    $product = app(CreateProduct::class)->execute($owner, [
        'category_id' => $category->getKey(),
        'name' => 'Sugar',
    ]);

    $variant = app(CreateProductVariant::class)->execute($owner, [
        'product_id' => $product->getKey(),
        'unit_id' => $decimalUnit->getKey(),
        'name' => 'Loose',
        'reorder_level' => '2.500',
    ]);

    $pack = app(CreateVariantPack::class)->execute($owner, [
        'variant_id' => $variant->getKey(),
        'name' => 'Half Kilo',
        'base_quantity' => '0.500',
        'price_paisa' => 8000,
    ]);

    // Flipping kg from decimal -> whole blocked because variant reorder_level & pack base_quantity are fractional
    expect(fn () => app(UpdateUnit::class)->execute($owner, $decimalUnit, [
        'code' => 'kg',
        'name' => 'Kilogram',
        'allows_decimal' => false,
    ]))->toThrow(ValidationException::class);

    // Switching variant to whole unit blocked when reorder_level is fractional
    expect(fn () => app(UpdateProductVariant::class)->execute($owner, $variant, [
        'unit_id' => $wholeUnit->getKey(),
        'name' => $variant->name,
        'reorder_level' => '2.500',
    ]))->toThrow(ValidationException::class);

    // Make variant reorder_level whole, keep pack base_quantity fractional (0.500)
    $variant = app(UpdateProductVariant::class)->execute($owner, $variant, [
        'unit_id' => $decimalUnit->getKey(),
        'name' => $variant->name,
        'reorder_level' => '3.000',
    ]);

    // Flipping unit true -> false still blocked because child pack has fractional base_quantity
    expect(fn () => app(UpdateUnit::class)->execute($owner, $decimalUnit, [
        'code' => 'kg',
        'name' => 'Kilogram',
        'allows_decimal' => false,
    ]))->toThrow(ValidationException::class);

    // Switching variant to whole unit still blocked because child pack has fractional base_quantity
    expect(fn () => app(UpdateProductVariant::class)->execute($owner, $variant, [
        'unit_id' => $wholeUnit->getKey(),
        'name' => $variant->name,
        'reorder_level' => '3.000',
    ]))->toThrow(ValidationException::class);

    // Update pack base_quantity to a whole number
    $pack = app(UpdateVariantPack::class)->execute($owner, $pack, [
        'name' => '1 Kilo',
        'base_quantity' => '1.000',
        'price_paisa' => 16000,
    ]);

    expect($pack->base_quantity)->toBe('1.000');

    // Now flipping kg true -> false succeeds
    $updatedDecimalUnit = app(UpdateUnit::class)->execute($owner, $decimalUnit, [
        'code' => 'kg',
        'name' => 'Kilogram',
        'allows_decimal' => false,
    ]);

    expect($updatedDecimalUnit->allows_decimal)->toBeFalse();

    // Flipping false -> true is permitted
    $reEnabledDecimal = app(UpdateUnit::class)->execute($owner, $updatedDecimalUnit, [
        'code' => 'kg',
        'name' => 'Kilogram',
        'allows_decimal' => true,
    ]);

    expect($reEnabledDecimal->allows_decimal)->toBeTrue();

    // Switching variant to whole unit now succeeds because all quantities are whole
    $switchedVariant = app(UpdateProductVariant::class)->execute($owner, $variant, [
        'unit_id' => $wholeUnit->getKey(),
        'name' => $variant->name,
        'reorder_level' => '3.000',
    ]);

    expect($switchedVariant->unit_id)->toBe($wholeUnit->getKey());
});
