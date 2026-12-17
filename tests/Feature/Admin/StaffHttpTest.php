<?php

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('AC7: lets shop owner list, filter, create, edit, deactivate, and activate staff without leaking credentials', function () {
    $tenant = Tenant::factory()->create();
    $branchMain = Branch::factory()->for($tenant)->create(['name' => 'Main Branch']);
    $branchAnnex = Branch::factory()->for($tenant)->create(['name' => 'Annex Branch']);

    $owner = User::factory()->for($tenant)->owner()->create([
        'name' => 'Amina Owner',
        'email' => 'amina@shop.local',
        'branch_id' => null,
    ]);
    $manager = User::factory()->for($tenant)->for($branchMain)->manager()->create([
        'name' => 'Bilal Manager',
        'email' => 'bilal@shop.local',
    ]);
    $cashier = User::factory()->for($tenant)->for($branchAnnex)->cashier()->create([
        'name' => 'Sana Cashier',
        'email' => 'sana@shop.local',
    ]);

    // Unfiltered index with explicit safe projection
    $this->actingAs($owner)
        ->get(route('admin.staff.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/staff/index')
            ->has('staff', 3)
            ->where('activeOwnerCount', 1)
            ->missing('staff.0.password')
            ->missing('staff.0.remember_token')
            ->where('staff.0.is_self', true)
            ->where('staff.0.is_sole_active_owner', true)
            ->where('staff.0.can_deactivate', false)
        );

    // Search + role + branch filter
    $this->actingAs($owner)
        ->get(route('admin.staff.index', [
            'search' => 'sana',
            'role' => 'cashier',
            'branch_id' => (string) $branchAnnex->id,
            'status' => 'active',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('staff', 1)
            ->where('staff.0.id', $cashier->id)
        );

    // Create new staff member
    $this->actingAs($owner)
        ->post(route('admin.staff.store'), [
            'name' => 'Zain Counter',
            'email' => 'ZAIN@SHOP.LOCAL',
            'password' => 'StrongPass#123',
            'role' => 'cashier',
            'branch_id' => $branchMain->id,
        ])
        ->assertRedirect(route('admin.staff.index'))
        ->assertSessionHas('success', __('messages.staff_created'));

    $created = User::withoutTenantScope()->where('email', 'zain@shop.local')->firstOrFail();
    expect($created->tenant_id)->toBe($tenant->id)
        ->and($created->branch_id)->toBe($branchMain->id)
        ->and($created->role)->toBe(UserRole::Cashier);

    // Update staff member without changing password
    $this->actingAs($owner)
        ->patch(route('admin.staff.update', $created), [
            'name' => 'Zain Lead',
            'email' => 'zain@shop.local',
            'role' => 'manager',
            'branch_id' => $branchAnnex->id,
            'password' => '',
        ])
        ->assertRedirect(route('admin.staff.index'))
        ->assertSessionHas('success', __('messages.staff_updated'));

    expect($created->refresh()->name)->toBe('Zain Lead')
        ->and($created->role)->toBe(UserRole::Manager)
        ->and($created->branch_id)->toBe($branchAnnex->id);

    // Deactivate purges active sessions and flips is_active
    DB::table((string) config('session.table', 'sessions'))->insert([
        'id' => 'staff-session-123',
        'user_id' => $created->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => base64_encode('test'),
        'last_activity' => time(),
    ]);

    $this->actingAs($owner)
        ->post(route('admin.staff.deactivate', $created))
        ->assertRedirect(route('admin.staff.index'))
        ->assertSessionHas('success', __('messages.staff_deactivated'));

    expect($created->refresh()->is_active)->toBeFalse()
        ->and(DB::table((string) config('session.table', 'sessions'))->where('user_id', $created->id)->count())->toBe(0);

    // Reactivate restores access
    $this->actingAs($owner)
        ->post(route('admin.staff.activate', $created))
        ->assertRedirect(route('admin.staff.index'))
        ->assertSessionHas('success', __('messages.staff_activated'));

    expect($created->refresh()->is_active)->toBeTrue();

    // Manager and cashier denied all staff routes
    foreach ([$manager, $cashier] as $nonOwner) {
        $this->actingAs($nonOwner)->get(route('admin.staff.index'))->assertForbidden();
        $this->actingAs($nonOwner)->post(route('admin.staff.store'), [])->assertForbidden();
        $this->actingAs($nonOwner)->patch(route('admin.staff.update', $created), [])->assertForbidden();
        $this->actingAs($nonOwner)->post(route('admin.staff.deactivate', $created))->assertForbidden();
        $this->actingAs($nonOwner)->post(route('admin.staff.activate', $created))->assertForbidden();
    }
});

it('AC7: blocks self-deactivation, sole-owner demotion, cross-tenant staff 404, and cross-tenant branch 422', function () {
    $tenantA = Tenant::factory()->create();
    $branchA = Branch::factory()->for($tenantA)->create();
    $ownerA = User::factory()->for($tenantA)->owner()->create(['branch_id' => null]);

    $tenantB = Tenant::factory()->create();
    $branchB = Branch::factory()->for($tenantB)->create();
    $staffB = User::factory()->for($tenantB)->for($branchB)->cashier()->create();

    // Self deactivation blocked with 403
    $this->actingAs($ownerA)
        ->post(route('admin.staff.deactivate', $ownerA))
        ->assertForbidden();

    // Sole active owner demotion blocked with 422
    $this->actingAs($ownerA)
        ->from(route('admin.staff.index'))
        ->patch(route('admin.staff.update', $ownerA), [
            'name' => $ownerA->name,
            'email' => $ownerA->email,
            'role' => 'manager',
            'branch_id' => $branchA->id,
        ])
        ->assertRedirect(route('admin.staff.index'))
        ->assertSessionHasErrors('role');

    // Cross-tenant branch rejected with 422
    $this->actingAs($ownerA)
        ->from(route('admin.staff.index'))
        ->post(route('admin.staff.store'), [
            'name' => 'Cross Tenant Attempt',
            'email' => 'cross@shop.local',
            'password' => 'StrongPass#123',
            'role' => 'cashier',
            'branch_id' => $branchB->id,
        ])
        ->assertRedirect(route('admin.staff.index'))
        ->assertSessionHasErrors('branch_id');

    // Cross-tenant staff route model binding fails closed with 404
    $this->actingAs($ownerA)
        ->patch(route('admin.staff.update', $staffB->id), [
            'name' => 'Hijack',
            'email' => $staffB->email,
            'role' => 'cashier',
            'branch_id' => $branchA->id,
        ])
        ->assertNotFound();

    $this->actingAs($ownerA)
        ->post(route('admin.staff.deactivate', $staffB->id))
        ->assertNotFound();

    $this->actingAs($ownerA)
        ->post(route('admin.staff.activate', $staffB->id))
        ->assertNotFound();
});
