<?php

use App\Enums\TenantStatus;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use Inertia\Testing\AssertableInertia as Assert;

it('AC1 & AC2: manages categories hierarchically with escaped search, cycle/duplicate guards, tenant isolation, and cashier read-only', function () {
    $tenantA = Tenant::factory()->create();
    $branchA = Branch::factory()->for($tenantA)->create();
    $manager = User::factory()->for($tenantA)->for($branchA)->manager()->create();
    $cashier = User::factory()->for($tenantA)->for($branchA)->cashier()->create();

    $root = Category::factory()->forTenant($tenantA)->create(['name' => 'Stationery']);
    $child = Category::factory()->forTenant($tenantA)->childOf($root)->create(['name' => 'Writing Instruments']);

    // Other tenant noise must never appear
    $tenantB = Tenant::factory()->create();
    $otherCategory = Category::factory()->forTenant($tenantB)->create(['name' => 'Stationery Secret']);

    $this->actingAs($manager)
        ->get(route('catalog.categories.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('catalog/categories/index')
            ->where('canManage', true)
            ->has('categories', 2)
            ->where('categories.0.id', $root->id)
            ->where('categories.0.depth', 0)
            ->where('categories.1.id', $child->id)
            ->where('categories.1.depth', 1)
            ->where('categories.1.path_label', 'Stationery / Writing Instruments')
        );

    // Escaped ILIKE search (% and _ must not act as wildcards)
    $this->actingAs($manager)
        ->get(route('catalog.categories.index', ['search' => '%']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('categories', 0));

    $this->actingAs($manager)
        ->get(route('catalog.categories.index', ['search' => 'writing']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('categories', 1)
            ->where('categories.0.id', $child->id)
        );

    // Create nested category
    $this->actingAs($manager)
        ->post(route('catalog.categories.store'), [
            'name' => 'Pencils',
            'parent_id' => $child->id,
        ])
        ->assertRedirect(route('catalog.categories.index'))
        ->assertSessionHas('success', __('messages.category_created'));

    $grandchild = Category::withoutTenantScope()->where('tenant_id', $tenantA->id)->where('name', 'Pencils')->firstOrFail();
    expect($grandchild->parent_id)->toBe($child->id);

    // Duplicate sibling name -> 422
    $this->actingAs($manager)
        ->from(route('catalog.categories.index'))
        ->post(route('catalog.categories.store'), [
            'name' => 'pencils',
            'parent_id' => $child->id,
        ])
        ->assertRedirect(route('catalog.categories.index'))
        ->assertSessionHasErrors('name');

    // Ancestor cycle -> 422
    $this->actingAs($manager)
        ->from(route('catalog.categories.index'))
        ->patch(route('catalog.categories.update', $root), [
            'name' => 'Stationery',
            'parent_id' => $grandchild->id,
        ])
        ->assertRedirect(route('catalog.categories.index'))
        ->assertSessionHasErrors('parent_id');

    // Cross-tenant parent_id -> 422, cross-tenant route binding -> 404
    $this->actingAs($manager)
        ->from(route('catalog.categories.index'))
        ->post(route('catalog.categories.store'), [
            'name' => 'Cross Parent',
            'parent_id' => $otherCategory->id,
        ])
        ->assertRedirect(route('catalog.categories.index'))
        ->assertSessionHasErrors('parent_id');

    $this->actingAs($manager)
        ->patch(route('catalog.categories.update', $otherCategory->id), [
            'name' => 'Hijack',
            'parent_id' => null,
        ])
        ->assertNotFound();

    // Cashier read-only on index, 403 on mutations
    $this->actingAs($cashier)
        ->get(route('catalog.categories.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    $this->actingAs($cashier)
        ->post(route('catalog.categories.store'), ['name' => 'Denied'])
        ->assertForbidden();

    $this->actingAs($cashier)
        ->patch(route('catalog.categories.update', $root), ['name' => 'Denied'])
        ->assertForbidden();
});

it('AC1 & AC3: manages units with mode filter, decimal integrity guard, tenant isolation, and cashier read-only', function () {
    $tenantA = Tenant::factory()->create();
    $branchA = Branch::factory()->for($tenantA)->create();
    $owner = User::factory()->for($tenantA)->owner()->create(['branch_id' => null]);
    $cashier = User::factory()->for($tenantA)->for($branchA)->cashier()->create();

    $pcs = Unit::factory()->forTenant($tenantA)->create(['code' => 'pcs', 'name' => 'Pieces', 'allows_decimal' => false]);
    $kg = Unit::factory()->forTenant($tenantA)->decimal()->create(['code' => 'kg', 'name' => 'Kilogram']);

    $category = Category::factory()->forTenant($tenantA)->create();
    $product = Product::factory()->forTenant($tenantA)->forCategory($category)->create();
    $variant = ProductVariant::factory()->forTenant($tenantA)->forProduct($product)->forUnit($kg)->create(['reorder_level' => '0.500']);
    VariantPack::factory()->forTenant($tenantA)->forVariant($variant)->create(['base_quantity' => '0.500', 'price_paisa' => 15_000]);

    $tenantB = Tenant::factory()->create();
    $otherUnit = Unit::factory()->forTenant($tenantB)->create(['code' => 'box', 'name' => 'Other Tenant Box']);

    $this->actingAs($owner)
        ->get(route('catalog.units.index', ['mode' => 'decimal']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('catalog/units/index')
            ->where('canManage', true)
            ->has('units', 1)
            ->where('units.0.code', 'kg')
            ->where('units.0.variants_count', 1)
        );

    $this->actingAs($owner)
        ->post(route('catalog.units.store'), [
            'code' => 'LTR',
            'name' => 'Liter',
            'allows_decimal' => true,
        ])
        ->assertRedirect(route('catalog.units.index'))
        ->assertSessionHas('success', __('messages.unit_created'));

    expect(Unit::withoutTenantScope()->where('tenant_id', $tenantA->id)->where('code', 'ltr')->exists())->toBeTrue();

    // Duplicate unit code -> 422
    $this->actingAs($owner)
        ->from(route('catalog.units.index'))
        ->post(route('catalog.units.store'), [
            'code' => 'pcs',
            'name' => 'Duplicate Pieces',
            'allows_decimal' => false,
        ])
        ->assertRedirect(route('catalog.units.index'))
        ->assertSessionHasErrors('code');

    // Disabling allows_decimal while fractional quantities exist -> 422
    $this->actingAs($owner)
        ->from(route('catalog.units.index'))
        ->patch(route('catalog.units.update', $kg), [
            'code' => 'kg',
            'name' => 'Kilogram',
            'allows_decimal' => false,
        ])
        ->assertRedirect(route('catalog.units.index'))
        ->assertSessionHasErrors('allows_decimal');

    // Cross-tenant unit -> 404
    $this->actingAs($owner)
        ->patch(route('catalog.units.update', $otherUnit->id), [
            'code' => 'box',
            'name' => 'Hijack',
            'allows_decimal' => false,
        ])
        ->assertNotFound();

    // Cashier read-only
    $this->actingAs($cashier)
        ->get(route('catalog.units.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    $this->actingAs($cashier)
        ->post(route('catalog.units.store'), ['code' => 'ml', 'name' => 'Milliliter'])
        ->assertForbidden();

    $this->actingAs($cashier)
        ->patch(route('catalog.units.update', $pcs), ['code' => 'pcs', 'name' => 'Changed'])
        ->assertForbidden();
});

it('AC1: logs out inactive users and suspended tenants attempting to open catalog or vendor routes', function () {
    $suspendedTenant = Tenant::factory()->create(['status' => TenantStatus::Suspended]);
    $suspendedBranch = Branch::factory()->for($suspendedTenant)->create();
    $suspendedManager = User::factory()->for($suspendedTenant)->for($suspendedBranch)->manager()->create();

    $activeTenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
    $activeBranch = Branch::factory()->for($activeTenant)->create();
    $inactiveManager = User::factory()->for($activeTenant)->for($activeBranch)->manager()->inactive()->create();

    foreach (['catalog.categories.index', 'catalog.products.index', 'vendors.index'] as $routeName) {
        $this->actingAs($suspendedManager)
            ->get(route($routeName))
            ->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($inactiveManager)
            ->get(route($routeName))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }
});
