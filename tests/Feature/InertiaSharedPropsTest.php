<?php

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('AC2: shares safe null auth props on guest routes without leaking quote or tenant data', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->missing('quote')
            ->where('auth.user', null)
            ->where('tenant', null)
            ->where('activeBranch', null)
            ->where('capabilities', null)
            ->where('locale', 'en')
            ->has('translations.dashboard')
        );
});

it('AC2: shares explicit allowlisted user, tenant, branch, and capabilities per role without sensitive keys', function () {
    $tenant = Tenant::factory()->create([
        'name' => 'Emerald Mart',
        'cashier_max_discount_bps' => 750,
    ]);
    $branch = Branch::factory()->for($tenant)->create([
        'name' => 'Main Counter',
        'timezone' => 'Asia/Karachi',
    ]);

    $owner = User::factory()->for($tenant)->owner()->create([
        'branch_id' => null,
        'remember_token' => 'secret-remember-token',
    ]);
    $cashier = User::factory()->for($tenant)->for($branch)->cashier()->create();

    $this->actingAs($owner)
        ->withSession(['success' => 'Saved cleanly'])
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('quote')
            ->where('auth.user.id', $owner->id)
            ->where('auth.user.role', 'shop_owner')
            ->where('auth.user.branch_id', null)
            ->where('auth.user.is_active', true)
            ->missing('auth.user.password')
            ->missing('auth.user.remember_token')
            ->missing('auth.user.tenant')
            ->where('tenant.id', $tenant->id)
            ->where('tenant.name', 'Emerald Mart')
            ->where('tenant.status', 'active')
            ->where('tenant.cashier_max_discount_bps', 750)
            ->where('tenant.cashier_max_discount_percent', '7.50')
            ->where('activeBranch', null)
            ->where('capabilities.canManageShopSettings', true)
            ->where('capabilities.canManageBranches', true)
            ->where('capabilities.canManageStaff', true)
            ->where('capabilities.canViewCostsAndProfit', true)
            ->where('flash.success', 'Saved cleanly')
            ->where('flash.error', null)
        );

    $this->actingAs($cashier)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.role', 'cashier')
            ->where('activeBranch.id', $branch->id)
            ->where('activeBranch.name', 'Main Counter')
            ->where('capabilities.canManageShopSettings', false)
            ->where('capabilities.canManageBranches', false)
            ->where('capabilities.canManageStaff', false)
            ->where('capabilities.canViewCostsAndProfit', false)
            ->where('capabilities.canSell', true)
            ->where('capabilities.canManageOwnShift', true)
        );
});
