<?php

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vendor;
use Inertia\Testing\AssertableInertia as Assert;

it('AC1 & AC7: lets owner and manager manage vendors with auto-codes, filters, tenant isolation, and denies cashiers with 403', function () {
    $tenantA = Tenant::factory()->create();
    $branchA = Branch::factory()->for($tenantA)->create();
    $manager = User::factory()->for($tenantA)->for($branchA)->manager()->create();
    $cashier = User::factory()->for($tenantA)->for($branchA)->cashier()->create();

    $existing = Vendor::factory()->forTenant($tenantA)->create([
        'code' => 'VND-0001',
        'name' => 'Alpha Traders',
        'phone' => '0300-1112222',
        'is_active' => true,
    ]);

    // Other tenant vendor must never appear
    $tenantB = Tenant::factory()->create();
    $otherVendor = Vendor::factory()->forTenant($tenantB)->create([
        'code' => 'VND-0001',
        'name' => 'Alpha Secret Tenant B',
    ]);

    $this->actingAs($manager)
        ->get(route('vendors.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('vendors/index')
            ->where('canManage', true)
            ->has('vendors.data', 1)
            ->where('vendors.data.0.id', $existing->id)
        );

    // Escaped ILIKE search (% and _)
    $this->actingAs($manager)
        ->get(route('vendors.index', ['search' => '%']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('vendors.data', 0));

    $this->actingAs($manager)
        ->get(route('vendors.index', ['search' => '1112222']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('vendors.data', 1));

    // Create vendor with blank code -> auto-generates VND-0002
    $this->actingAs($manager)
        ->post(route('vendors.store'), [
            'code' => '',
            'name' => 'Beta Distributors',
            'phone' => '0321-9998888',
            'address' => 'Plot 44, Wholesale Market',
            'is_active' => true,
        ])
        ->assertRedirect(route('vendors.index'))
        ->assertSessionHas('success', __('messages.vendor_created'));

    $created = Vendor::withoutTenantScope()->where('tenant_id', $tenantA->id)->where('name', 'Beta Distributors')->firstOrFail();
    expect($created->code)->toBe('VND-0002');

    // Update vendor and toggle inactive
    $this->actingAs($manager)
        ->patch(route('vendors.update', $created), [
            'code' => 'VND-BETA',
            'name' => 'Beta Supply Co',
            'phone' => '0321-9998888',
            'address' => 'Updated Address',
            'is_active' => false,
        ])
        ->assertRedirect(route('vendors.index'))
        ->assertSessionHas('success', __('messages.vendor_updated'));

    expect($created->refresh()->code)->toBe('VND-BETA')
        ->and($created->is_active)->toBeFalse();

    // Filter inactive status
    $this->actingAs($manager)
        ->get(route('vendors.index', ['status' => 'inactive']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('vendors.data', 1)
            ->where('vendors.data.0.id', $created->id)
        );

    // Duplicate vendor code -> 422
    $this->actingAs($manager)
        ->from(route('vendors.index'))
        ->post(route('vendors.store'), [
            'code' => 'vnd-0001',
            'name' => 'Duplicate Code Vendor',
        ])
        ->assertRedirect(route('vendors.index'))
        ->assertSessionHasErrors('code');

    // Cross-tenant vendor -> 404
    $this->actingAs($manager)
        ->patch(route('vendors.update', $otherVendor->id), [
            'code' => 'VND-HIJACK',
            'name' => 'Hijack',
        ])
        ->assertNotFound();

    // Cashier denied all vendor routes with 403
    $this->actingAs($cashier)->get(route('vendors.index'))->assertForbidden();
    $this->actingAs($cashier)->post(route('vendors.store'), ['name' => 'Denied'])->assertForbidden();
    $this->actingAs($cashier)->patch(route('vendors.update', $existing), ['code' => 'VND-0001', 'name' => 'Denied'])->assertForbidden();
});
