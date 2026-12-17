<?php

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('AC5: allows shop owner to view and update shop settings with exact float-free bps conversion and denies non-owners', function () {
    $tenant = Tenant::factory()->create([
        'name' => 'Old Mart',
        'cashier_max_discount_bps' => 500,
    ]);
    $branch = Branch::factory()->for($tenant)->create();
    $owner = User::factory()->for($tenant)->owner()->create(['branch_id' => null]);
    $manager = User::factory()->for($tenant)->for($branch)->manager()->create();
    $cashier = User::factory()->for($tenant)->for($branch)->cashier()->create();

    $this->actingAs($owner)
        ->get(route('admin.shop-settings.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/shop-settings')
            ->where('shop.name', 'Old Mart')
            ->where('shop.status', 'active')
            ->where('shop.cashier_max_discount_bps', 500)
            ->where('shop.cashier_max_discount_percent', '5.00')
        );

    $this->actingAs($owner)
        ->patch(route('admin.shop-settings.update'), [
            'name' => 'Emerald Mart',
            'cashier_max_discount_percent' => '12.75',
            'status' => 'suspended', // ignored
        ])
        ->assertRedirect(route('admin.shop-settings.edit'))
        ->assertSessionHas('success', __('messages.shop_settings_updated'));

    $tenant->refresh();
    expect($tenant->name)->toBe('Emerald Mart')
        ->and($tenant->cashier_max_discount_bps)->toBe(1_275)
        ->and($tenant->status->value)->toBe('active');

    $this->actingAs($owner)
        ->from(route('admin.shop-settings.edit'))
        ->patch(route('admin.shop-settings.update'), [
            'name' => 'Emerald Mart',
            'cashier_max_discount_percent' => '100.01',
        ])
        ->assertRedirect(route('admin.shop-settings.edit'))
        ->assertSessionHasErrors('cashier_max_discount_percent');

    // JSON float and boolean discount payloads must be rejected with 422
    foreach ([5.25, true] as $invalidTypeValue) {
        $this->actingAs($owner)
            ->patchJson(route('admin.shop-settings.update'), [
                'name' => 'Emerald Mart',
                'cashier_max_discount_percent' => $invalidTypeValue,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cashier_max_discount_percent');
    }

    foreach ([$manager, $cashier] as $nonOwner) {
        $this->actingAs($nonOwner)
            ->get(route('admin.shop-settings.edit'))
            ->assertForbidden();

        $this->actingAs($nonOwner)
            ->patch(route('admin.shop-settings.update'), [
                'name' => 'Hijack',
                'cashier_max_discount_percent' => '10',
            ])
            ->assertForbidden();
    }
});

it('AC6: lets shop owner create and update branches while scoping manager/cashier read-only and returning 404 cross-tenant', function () {
    $tenantA = Tenant::factory()->create();
    $branchA1 = Branch::factory()->for($tenantA)->create(['name' => 'Branch Alpha']);
    $branchA2 = Branch::factory()->for($tenantA)->create(['name' => 'Branch Beta']);
    $ownerA = User::factory()->for($tenantA)->owner()->create(['branch_id' => null]);
    $managerA = User::factory()->for($tenantA)->for($branchA1)->manager()->create();
    $cashierA = User::factory()->for($tenantA)->for($branchA1)->cashier()->create();

    $tenantB = Tenant::factory()->create();
    $branchB = Branch::factory()->for($tenantB)->create(['name' => 'Other Tenant Branch']);

    $this->actingAs($ownerA)
        ->get(route('admin.branches.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/branches/index')
            ->where('canCreate', true)
            ->where('canEdit', true)
            ->has('branches', 2)
        );

    $this->actingAs($ownerA)
        ->post(route('admin.branches.store'), [
            'name' => 'Branch Gamma',
            'address' => '14 Main Blvd',
            'timezone' => 'Asia/Karachi',
            'receipt_header' => 'Welcome',
            'receipt_footer' => 'Thank you',
            'is_active' => true,
        ])
        ->assertRedirect(route('admin.branches.index'))
        ->assertSessionHas('success', __('messages.branch_created'));

    $created = Branch::withoutTenantScope()->where('tenant_id', $tenantA->id)->where('name', 'Branch Gamma')->firstOrFail();

    $this->actingAs($ownerA)
        ->patch(route('admin.branches.update', $created), [
            'name' => 'Branch Gamma West',
            'timezone' => 'Asia/Dubai',
            'is_active' => false,
        ])
        ->assertRedirect(route('admin.branches.index'))
        ->assertSessionHas('success', __('messages.branch_updated'));

    expect($created->refresh()->name)->toBe('Branch Gamma West')
        ->and($created->timezone)->toBe('Asia/Dubai')
        ->and($created->is_active)->toBeFalse();

    // Duplicate branch name & invalid timezone rejected with 422 on create and update
    $this->actingAs($ownerA)
        ->from(route('admin.branches.index'))
        ->post(route('admin.branches.store'), [
            'name' => 'Branch Alpha',
            'timezone' => 'Asia/Karachi',
        ])
        ->assertRedirect(route('admin.branches.index'))
        ->assertSessionHasErrors('name');

    $this->actingAs($ownerA)
        ->from(route('admin.branches.index'))
        ->post(route('admin.branches.store'), [
            'name' => 'Branch Invalid TZ',
            'timezone' => 'Mars/Olympus',
        ])
        ->assertRedirect(route('admin.branches.index'))
        ->assertSessionHasErrors('timezone');

    $this->actingAs($ownerA)
        ->from(route('admin.branches.index'))
        ->patch(route('admin.branches.update', $created), [
            'name' => 'Branch Alpha',
            'timezone' => 'Not/A_Zone',
        ])
        ->assertRedirect(route('admin.branches.index'))
        ->assertSessionHasErrors(['name', 'timezone']);

    // Cross-tenant branch binding must fail closed with 404
    $this->actingAs($ownerA)
        ->patch(route('admin.branches.update', $branchB->id), [
            'name' => 'Hijacked',
            'timezone' => 'Asia/Karachi',
        ])
        ->assertNotFound();

    // Manager & cashier see only their own branch read-only and get 403 on mutations
    foreach ([$managerA, $cashierA] as $nonOwner) {
        $this->actingAs($nonOwner)
            ->get(route('admin.branches.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canCreate', false)
                ->where('canEdit', false)
                ->has('branches', 1)
                ->where('branches.0.id', $branchA1->id)
            );

        $this->actingAs($nonOwner)
            ->post(route('admin.branches.store'), ['name' => 'Unauthorized'])
            ->assertForbidden();

        $this->actingAs($nonOwner)
            ->patch(route('admin.branches.update', $branchA1), ['name' => 'Unauthorized'])
            ->assertForbidden();
    }
});
