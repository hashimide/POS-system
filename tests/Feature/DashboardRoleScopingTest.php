<?php

use App\Enums\TenantStatus;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vendor;
use Inertia\Testing\AssertableInertia as Assert;

it('AC4: scopes dashboard metrics strictly by role and tenant with zero cost or profit leakage', function () {
    $tenantA = Tenant::factory()->create([
        'name' => 'Shop Alpha',
        'cashier_max_discount_bps' => 625,
    ]);
    $branchA1 = Branch::factory()->for($tenantA)->create(['name' => 'Branch 1', 'timezone' => 'Asia/Karachi']);
    $branchA2 = Branch::factory()->for($tenantA)->create(['name' => 'Branch 2', 'timezone' => 'Asia/Karachi']);

    $owner = User::factory()->for($tenantA)->owner()->create(['branch_id' => null]);
    $manager = User::factory()->for($tenantA)->for($branchA1)->manager()->create();
    $cashier1 = User::factory()->for($tenantA)->for($branchA1)->cashier()->create();
    $cashier1Sibling = User::factory()->for($tenantA)->for($branchA1)->cashier()->create();
    $cashier2 = User::factory()->for($tenantA)->for($branchA2)->cashier()->create();

    $category = Category::factory()->forTenant($tenantA)->create();
    Product::factory()->forTenant($tenantA)->forCategory($category)->create(['is_active' => true]);
    Product::factory()->forTenant($tenantA)->forCategory($category)->inactive()->create();
    Vendor::factory()->forTenant($tenantA)->create(['is_active' => true]);

    $shift1 = Shift::factory()->for($tenantA)->for($branchA1)->for($cashier1)->create(['closed_at' => null]);
    $shift1Sibling = Shift::factory()->for($tenantA)->for($branchA1)->for($cashier1Sibling)->create(['closed_at' => null]);
    $shift2 = Shift::factory()->for($tenantA)->for($branchA2)->for($cashier2)->create(['closed_at' => null]);

    // Today's sales in tenant A (including a sibling cashier in the same branchA1)
    Sale::factory()->for($tenantA)->for($branchA1)->for($shift1)->for($cashier1)->create([
        'subtotal_paisa' => 15_000,
        'discount_paisa' => 0,
        'total_paisa' => 15_000,
        'created_at' => now(),
    ]);
    Sale::factory()->for($tenantA)->for($branchA1)->for($shift1Sibling)->for($cashier1Sibling)->create([
        'subtotal_paisa' => 12_500,
        'discount_paisa' => 0,
        'total_paisa' => 12_500,
        'created_at' => now(),
    ]);
    Sale::factory()->for($tenantA)->for($branchA2)->for($shift2)->for($cashier2)->create([
        'subtotal_paisa' => 25_000,
        'discount_paisa' => 0,
        'total_paisa' => 25_000,
        'created_at' => now(),
    ]);

    // Yesterday's sale (must be excluded from today's total)
    Sale::factory()->for($tenantA)->for($branchA1)->for($shift1)->for($cashier1)->create([
        'subtotal_paisa' => 99_000,
        'discount_paisa' => 0,
        'total_paisa' => 99_000,
        'created_at' => now()->subDays(2),
    ]);

    // Other tenant noise (must never leak)
    $tenantB = Tenant::factory()->create();
    $branchB = Branch::factory()->for($tenantB)->create();
    $cashierB = User::factory()->for($tenantB)->for($branchB)->cashier()->create();
    $shiftB = Shift::factory()->for($tenantB)->for($branchB)->for($cashierB)->create(['closed_at' => null]);
    Sale::factory()->for($tenantB)->for($branchB)->for($shiftB)->for($cashierB)->create([
        'subtotal_paisa' => 500_000,
        'discount_paisa' => 0,
        'total_paisa' => 500_000,
        'created_at' => now(),
    ]);

    // Owner sees tenant-wide totals across both branches
    $this->actingAs($owner)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('metrics.scope', 'shop_owner')
            ->where('metrics.todaySalesPaisa', 52_500)
            ->where('metrics.todaySalesFormatted', 'Rs 525.00')
            ->where('metrics.todayReceiptsCount', 3)
            ->where('metrics.activeBranchesCount', 2)
            ->where('metrics.activeStaffCount', 5)
            ->where('metrics.openShiftsCount', 3)
            ->where('metrics.activeProductsCount', 1)
            ->where('metrics.activeVendorsCount', 1)
        );

    // Manager sees strictly own branch sales (both cashiers in branchA1) & open shifts plus catalog/vendor counts
    $this->actingAs($manager)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('metrics.scope', 'manager')
            ->where('metrics.todaySalesPaisa', 27_500)
            ->where('metrics.todayReceiptsCount', 2)
            ->where('metrics.openShiftsCount', 2)
            ->where('metrics.activeProductsCount', 1)
            ->where('metrics.activeVendorsCount', 1)
            ->missing('metrics.activeStaffCount')
            ->missing('metrics.activeBranchesCount')
        );

    // Cashier sees strictly own shift & own sales (excluding same-branch sibling cashier1Sibling)
    $this->actingAs($cashier1)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('metrics.scope', 'cashier')
            ->where('metrics.todaySalesPaisa', 15_000)
            ->where('metrics.todayReceiptsCount', 1)
            ->where('metrics.openShift.id', $shift1->id)
            ->where('metrics.discountCapPercent', '6.25')
            ->missing('metrics.activeStaffCount')
            ->missing('metrics.activeBranchesCount')
            ->missing('metrics.activeVendorsCount')
            ->missing('metrics.cogsPaisa')
            ->missing('metrics.grossProfitPaisa')
        );
});

it('AC4: logs out inactive users and suspended tenants attempting to open admin or dashboard routes', function () {
    $tenant = Tenant::factory()->create(['status' => TenantStatus::Suspended]);
    $owner = User::factory()->for($tenant)->owner()->create(['branch_id' => null]);

    $this->actingAs($owner)
        ->get(route('admin.shop-settings.edit'))
        ->assertRedirect(route('login'));

    $this->assertGuest();

    $activeTenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
    $inactiveOwner = User::factory()->for($activeTenant)->owner()->inactive()->create(['branch_id' => null]);

    $this->actingAs($inactiveOwner)
        ->get(route('admin.staff.index'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});
