<?php

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use Inertia\Testing\AssertableInertia as Assert;

it('AC4, AC5 & AC6: executes full 3-pack pencil HTTP workflow with exact PKR conversion, barcode search, and zero cost leakage', function () {
    $tenantA = Tenant::factory()->create();
    $branchA = Branch::factory()->for($tenantA)->create();
    $manager = User::factory()->for($tenantA)->for($branchA)->manager()->create();
    $cashier = User::factory()->for($tenantA)->for($branchA)->cashier()->create();

    $category = Category::factory()->forTenant($tenantA)->create(['name' => 'Writing Instruments']);
    $pcs = Unit::factory()->forTenant($tenantA)->create(['code' => 'pcs', 'name' => 'Pieces', 'allows_decimal' => false]);

    // Other tenant product + barcode must never appear
    $tenantB = Tenant::factory()->create();
    $catB = Category::factory()->forTenant($tenantB)->create();
    $unitB = Unit::factory()->forTenant($tenantB)->create(['code' => 'pcs']);
    $prodB = Product::factory()->forTenant($tenantB)->forCategory($catB)->create(['name' => 'HB Pencil Secret']);
    $varB = ProductVariant::factory()->forTenant($tenantB)->forProduct($prodB)->forUnit($unitB)->create();
    VariantPack::factory()->forTenant($tenantB)->forVariant($varB)->create(['barcode' => 'PENCIL-BOX-24']);

    // 1. Create product with blank code -> auto-generates PRD-0001 and redirects to show workspace
    $createResponse = $this->actingAs($manager)
        ->post(route('catalog.products.store'), [
            'category_id' => $category->id,
            'code' => '',
            'name' => 'HB Pencil',
            'name_ur' => 'پنسل',
            'track_stock' => true,
            'is_active' => true,
        ]);

    $pencil = Product::withoutTenantScope()->where('tenant_id', $tenantA->id)->where('name', 'HB Pencil')->firstOrFail();
    expect($pencil->code)->toBe('PRD-0001');

    $createResponse
        ->assertRedirect(route('catalog.products.show', $pencil))
        ->assertSessionHas('success', __('messages.product_created'));

    // 2. Add Default variant
    $this->actingAs($manager)
        ->post(route('catalog.products.variants.store', $pencil), [
            'unit_id' => $pcs->id,
            'name' => 'Default',
            'reorder_level' => '24',
            'is_active' => true,
        ])
        ->assertRedirect(route('catalog.products.show', $pencil))
        ->assertSessionHas('success', __('messages.variant_created'));

    $variant = ProductVariant::withoutTenantScope()->where('product_id', $pencil->id)->firstOrFail();

    // 3. Add 3 pack sizes (Single 1 @ Rs 15, Half Pack 12 @ Rs 170, Box 24 @ Rs 320.50)
    $packsInput = [
        ['name' => '1 Pencil', 'base_quantity' => '1', 'price_pkr' => '15.00', 'barcode' => 'PENCIL-1'],
        ['name' => 'Half Pack', 'base_quantity' => '12', 'price_pkr' => '170', 'barcode' => 'PENCIL-12'],
        ['name' => 'Box', 'base_quantity' => '24', 'price_pkr' => '320.50', 'barcode' => 'PENCIL-BOX-24'],
    ];

    foreach ($packsInput as $packInput) {
        $this->actingAs($manager)
            ->post(route('catalog.products.variants.packs.store', [$pencil, $variant]), [
                ...$packInput,
                'is_active' => true,
            ])
            ->assertRedirect(route('catalog.products.show', $pencil))
            ->assertSessionHas('success', __('messages.pack_created'));
    }

    // Verify show page props: exact paisa, formatted PKR, clean display quantities, zero cost/stock keys
    $this->actingAs($manager)
        ->get(route('catalog.products.show', $pencil))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('catalog/products/show')
            ->where('product.code', 'PRD-0001')
            ->where('product.name_ur', 'پنسل')
            ->has('variants', 1)
            ->where('variants.0.reorder_level_display', '24')
            ->has('variants.0.packs', 3)
            ->where('variants.0.packs.0.base_quantity_display', '1')
            ->where('variants.0.packs.0.price_paisa', 1_500)
            ->where('variants.0.packs.0.price_formatted', 'Rs 15.00')
            ->where('variants.0.packs.1.base_quantity_display', '12')
            ->where('variants.0.packs.1.price_paisa', 17_000)
            ->where('variants.0.packs.2.base_quantity_display', '24')
            ->where('variants.0.packs.2.price_paisa', 32_050)
            ->where('variants.0.packs.2.price_formatted', 'Rs 320.50')
            ->missing('variants.0.average_cost')
            ->missing('variants.0.stock_quantity')
        );

    // Search index by barcode, Urdu name, and escaped wildcards (and exclude Tenant B)
    $this->actingAs($manager)
        ->get(route('catalog.products.index', ['search' => 'PENCIL-BOX-24']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('catalog/products/index')
            ->has('products.data', 1)
            ->where('products.data.0.id', $pencil->id)
            ->where('products.data.0.variants_count', 1)
            ->where('products.data.0.packs_count', 3)
        );

    $this->actingAs($manager)
        ->get(route('catalog.products.index', ['search' => 'پنسل']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 1));

    $this->actingAs($manager)
        ->get(route('catalog.products.index', ['search' => '%']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('products.data', 0));

    // Update variant including clearing reorder_level to empty string -> resets to 0.000
    $this->actingAs($manager)
        ->patch(route('catalog.products.variants.update', [$pencil, $variant]), [
            'unit_id' => $pcs->id,
            'name' => 'HB Standard',
            'reorder_level' => '',
            'is_active' => true,
        ])
        ->assertRedirect(route('catalog.products.show', $pencil))
        ->assertSessionHas('success', __('messages.variant_updated'));

    expect($variant->refresh()->name)->toBe('HB Standard')
        ->and((string) $variant->reorder_level)->toBe('0.000');

    // Update pack happy path with decimal PKR price and status toggle
    $boxPack = VariantPack::withoutTenantScope()
        ->where('variant_id', $variant->id)
        ->where('name', 'Box')
        ->firstOrFail();

    $this->actingAs($manager)
        ->patch(route('catalog.products.variants.packs.update', [$pencil, $variant, $boxPack]), [
            'name' => 'Box (24)',
            'base_quantity' => '24',
            'price_pkr' => '325.75',
            'barcode' => 'PENCIL-BOX-24',
            'is_active' => false,
        ])
        ->assertRedirect(route('catalog.products.show', $pencil))
        ->assertSessionHas('success', __('messages.pack_updated'));

    expect($boxPack->refresh()->name)->toBe('Box (24)')
        ->and($boxPack->price_paisa)->toBe(32_575)
        ->and($boxPack->is_active)->toBeFalse();

    // Update product from show page honors allowlisted redirect_to=show
    $this->actingAs($manager)
        ->patch(route('catalog.products.update', $pencil), [
            'category_id' => $category->id,
            'code' => 'PRD-0001',
            'name' => 'HB Pencil Gold',
            'name_ur' => 'پنسل',
            'track_stock' => true,
            'is_active' => true,
            'redirect_to' => 'show',
        ])
        ->assertRedirect(route('catalog.products.show', $pencil));

    // Cashier read-only on index/show, 403 on all mutations
    $this->actingAs($cashier)
        ->get(route('catalog.products.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    $this->actingAs($cashier)
        ->get(route('catalog.products.show', $pencil))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    $firstPack = VariantPack::withoutTenantScope()->where('variant_id', $variant->id)->firstOrFail();

    $this->actingAs($cashier)->post(route('catalog.products.store'), [])->assertForbidden();
    $this->actingAs($cashier)->patch(route('catalog.products.update', $pencil), [])->assertForbidden();
    $this->actingAs($cashier)->post(route('catalog.products.variants.store', $pencil), [])->assertForbidden();
    $this->actingAs($cashier)->patch(route('catalog.products.variants.update', [$pencil, $variant]), [])->assertForbidden();
    $this->actingAs($cashier)->post(route('catalog.products.variants.packs.store', [$pencil, $variant]), [])->assertForbidden();
    $this->actingAs($cashier)->patch(route('catalog.products.variants.packs.update', [$pencil, $variant, $firstPack]), [])->assertForbidden();
});

it('AC5 & AC6: enforces float/negative price rejection, whole-unit quantity rules, duplicate barcode/name 422, and nested scopeBindings 404', function () {
    $tenantA = Tenant::factory()->create();
    $owner = User::factory()->for($tenantA)->owner()->create(['branch_id' => null]);

    $category = Category::factory()->forTenant($tenantA)->create();
    $pcs = Unit::factory()->forTenant($tenantA)->create(['code' => 'pcs', 'allows_decimal' => false]);

    $prod1 = Product::factory()->forTenant($tenantA)->forCategory($category)->create();
    $prod2 = Product::factory()->forTenant($tenantA)->forCategory($category)->create();
    $var1 = ProductVariant::factory()->forTenant($tenantA)->forProduct($prod1)->forUnit($pcs)->create(['name' => 'V1']);
    $var2 = ProductVariant::factory()->forTenant($tenantA)->forProduct($prod2)->forUnit($pcs)->create(['name' => 'V2']);
    $pack1 = VariantPack::factory()->forTenant($tenantA)->forVariant($var1)->create([
        'name' => 'Single',
        'base_quantity' => '1.000',
        'price_paisa' => 1_500,
        'barcode' => 'DUP-BARCODE-1',
    ]);
    $pack2 = VariantPack::factory()->forTenant($tenantA)->forVariant($var2)->create([
        'name' => 'Single',
        'base_quantity' => '1.000',
        'price_paisa' => 2_000,
    ]);

    // JSON float, boolean, negative, and >2 decimals on price_pkr rejected with 422 on price_pkr
    foreach ([15.5, true, '-5.00', '15.125'] as $invalidPrice) {
        $this->actingAs($owner)
            ->postJson(route('catalog.products.variants.packs.store', [$prod1, $var1]), [
                'name' => 'Bad Price Pack',
                'base_quantity' => '2',
                'price_pkr' => $invalidPrice,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price_pkr');
    }

    // Fractional base_quantity and JSON float rejected on whole-only unit
    $this->actingAs($owner)
        ->postJson(route('catalog.products.variants.packs.store', [$prod1, $var1]), [
            'name' => 'Half Piece',
            'base_quantity' => '0.5',
            'price_pkr' => '10.00',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('base_quantity');

    // Fractional string reorder_level and JSON float rejected on whole-only unit
    $this->actingAs($owner)
        ->postJson(route('catalog.products.variants.store', $prod1), [
            'unit_id' => $pcs->id,
            'name' => 'Fractional String Reorder',
            'reorder_level' => '0.5',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reorder_level');

    $this->actingAs($owner)
        ->postJson(route('catalog.products.variants.store', $prod1), [
            'unit_id' => $pcs->id,
            'name' => 'Float Reorder',
            'reorder_level' => 1.5,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reorder_level');

    // Switching a variant with fractional packs from decimal unit to whole-only unit -> 422
    $kg = Unit::factory()->forTenant($tenantA)->decimal()->create(['code' => 'kg', 'name' => 'Kilogram']);
    $looseVariant = ProductVariant::factory()->forTenant($tenantA)->forProduct($prod1)->forUnit($kg)->create([
        'name' => 'Loose',
        'reorder_level' => '1.000',
    ]);
    VariantPack::factory()->forTenant($tenantA)->forVariant($looseVariant)->create([
        'name' => 'Half Kg',
        'base_quantity' => '0.500',
        'price_paisa' => 18_000,
    ]);

    $this->actingAs($owner)
        ->patchJson(route('catalog.products.variants.update', [$prod1, $looseVariant]), [
            'unit_id' => $pcs->id,
            'name' => 'Loose',
            'reorder_level' => '1',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('unit_id');

    // Pack update rejects float/negative price_pkr and duplicate barcode -> 422
    foreach ([20.5, '-1.00'] as $badUpdatePrice) {
        $this->actingAs($owner)
            ->patchJson(route('catalog.products.variants.packs.update', [$prod1, $var1, $pack1]), [
                'name' => 'Single',
                'base_quantity' => '1',
                'price_pkr' => $badUpdatePrice,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price_pkr');
    }

    $this->actingAs($owner)
        ->patchJson(route('catalog.products.variants.packs.update', [$prod2, $var2, $pack2]), [
            'name' => 'Single',
            'base_quantity' => '1',
            'price_pkr' => '20.00',
            'barcode' => 'DUP-BARCODE-1',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('barcode');

    // Duplicate pack name & duplicate barcode -> 422
    $this->actingAs($owner)
        ->postJson(route('catalog.products.variants.packs.store', [$prod1, $var1]), [
            'name' => 'single',
            'base_quantity' => '2',
            'price_pkr' => '30.00',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');

    $this->actingAs($owner)
        ->postJson(route('catalog.products.variants.packs.store', [$prod2, $var2]), [
            'name' => 'Box',
            'base_quantity' => '12',
            'price_pkr' => '120.00',
            'barcode' => 'dup-barcode-1',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('barcode');

    // Mismatched nested route bindings -> 404 (scopeBindings on both POST and PATCH)
    $this->actingAs($owner)
        ->post(route('catalog.products.variants.packs.store', [$prod1, $var2]), [
            'name' => 'Mismatch Create Pack',
            'base_quantity' => '1',
            'price_pkr' => '10.00',
        ])
        ->assertNotFound();

    $this->actingAs($owner)
        ->patch(route('catalog.products.variants.update', [$prod1, $var2]), [
            'unit_id' => $pcs->id,
            'name' => 'Mismatch',
        ])
        ->assertNotFound();

    $this->actingAs($owner)
        ->patch(route('catalog.products.variants.packs.update', [$prod1, $var1, $pack2]), [
            'name' => 'Mismatch Pack',
            'base_quantity' => '1',
            'price_pkr' => '10.00',
        ])
        ->assertNotFound();

    // Cross-tenant product -> 404; cross-tenant unit_id -> 422
    $tenantB = Tenant::factory()->create();
    $catB = Category::factory()->forTenant($tenantB)->create();
    $unitB = Unit::factory()->forTenant($tenantB)->create(['code' => 'pcs']);
    $prodB = Product::factory()->forTenant($tenantB)->forCategory($catB)->create();

    $this->actingAs($owner)
        ->get(route('catalog.products.show', $prodB->id))
        ->assertNotFound();

    $this->actingAs($owner)
        ->postJson(route('catalog.products.variants.store', $prod1), [
            'unit_id' => $unitB->id,
            'name' => 'Cross Unit',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('unit_id');

    // Cross-tenant category_id -> 422
    $this->actingAs($owner)
        ->postJson(route('catalog.products.store'), [
            'category_id' => $catB->id,
            'name' => 'Cross Cat',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category_id');

    expect($pack1->refresh()->price_paisa)->toBe(1_500);
});
