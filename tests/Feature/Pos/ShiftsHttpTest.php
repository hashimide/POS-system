<?php

use App\Actions\Sales\CompleteSale;
use App\Actions\Shifts\OpenShift;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use Inertia\Testing\AssertableInertia as Assert;

function shiftHttpSetup(): array
{
    $tenant = Tenant::factory()->active()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $otherBranch = Branch::factory()->forTenant($tenant)->create();

    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $manager = User::factory()->manager($branch)->create();
    $cashier = User::factory()->cashier($branch)->create();
    $otherCashier = User::factory()->cashier($branch)->create();

    return compact('tenant', 'branch', 'otherBranch', 'owner', 'manager', 'cashier', 'otherCashier');
}

it('opens shift, blocks second open shift, records cash movements, and reconciles on close', function () {
    $s = shiftHttpSetup();

    $this->actingAs($s['cashier'])
        ->get(route('pos.shifts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pos/shifts/index')
            ->where('openShift', null));

    // Reject float/invalid PKR
    $this->actingAs($s['cashier'])
        ->from(route('pos.shifts.index'))
        ->post(route('pos.shifts.store'), [
            'branch_id' => $s['branch']->id,
            'opening_cash_pkr' => 100.5,
        ])
        ->assertSessionHasErrors('opening_cash_pkr');

    // Open shift with 1000.00 PKR
    $this->actingAs($s['cashier'])
        ->post(route('pos.shifts.store'), [
            'branch_id' => $s['otherBranch']->id, // ignored for non-owner; assigned branch enforced
            'opening_cash_pkr' => '1000.00',
            'note' => 'Morning float',
        ])
        ->assertRedirect();

    $shift = Shift::withoutTenantScope()->where('user_id', $s['cashier']->id)->firstOrFail();
    expect($shift->branch_id)->toBe($s['branch']->id)
        ->and($shift->opening_cash_paisa)->toBe(100_000);

    // Second open shift blocked with 422
    $this->actingAs($s['cashier'])
        ->from(route('pos.shifts.index'))
        ->post(route('pos.shifts.store'), [
            'branch_id' => $s['branch']->id,
            'opening_cash_pkr' => '500',
        ])
        ->assertSessionHasErrors('shift');

    // Cash in +500.00 and cash out -150.25
    $this->actingAs($s['cashier'])
        ->post(route('pos.shifts.cash-movements.store', $shift), [
            'direction' => 'in',
            'amount_pkr' => '500.00',
            'reason' => 'Extra change',
        ])
        ->assertRedirect();

    $this->actingAs($s['cashier'])
        ->post(route('pos.shifts.cash-movements.store', $shift), [
            'direction' => 'out',
            'amount_pkr' => '150.25',
            'reason' => 'Tea expense',
        ])
        ->assertRedirect();

    // Add a cash sale on this shift so expected cash reflects live cash sales
    $category = Category::factory()->forTenant($s['tenant'])->create();
    $unit = Unit::factory()->forTenant($s['tenant'])->create(['code' => 'pcs', 'allows_decimal' => false]);
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($unit)->create();
    $pack = VariantPack::factory()->forVariant($variant)->create(['base_quantity' => '1.000', 'price_paisa' => 25_000]);
    BranchStock::factory()->forTenant($s['tenant'])->forBranch($s['branch'])->forVariant($variant)->create(['quantity' => '10.000']);

    app(CompleteSale::class)->execute($s['cashier'], [
        'shift_id' => $shift->id,
        'idempotency_key' => 'shift-http-sale-1',
        'items' => [['variant_pack_id' => $pack->id, 'quantity' => '1', 'discount_paisa' => 0]],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 25_000],
    ]);

    // Expected = 1000.00 + 250.00 + 500.00 - 150.25 = 1599.75 (159975 paisa)
    $this->actingAs($s['cashier'])
        ->get(route('pos.shifts.show', $shift))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pos/shifts/show')
            ->where('shift.expected_cash_paisa', 159_975)
            ->where('shift.cash_sales_paisa', 25_000)
            ->has('shift.cash_movements', 2));

    // Close shift with 1600.00 counted -> +0.25 variance (25 paisa)
    $this->actingAs($s['cashier'])
        ->post(route('pos.shifts.close', $shift), [
            'counted_cash_pkr' => '1600.00',
            'note' => 'End of day',
        ])
        ->assertRedirect(route('pos.shifts.show', $shift));

    $shift->refresh();
    expect($shift->isClosed())->toBeTrue()
        ->and($shift->expected_cash_paisa)->toBe(159_975)
        ->and($shift->counted_cash_paisa)->toBe(160_000);

    // Closed shift blocks further cash movements or re-closing (422)
    $this->actingAs($s['cashier'])
        ->from(route('pos.shifts.show', $shift))
        ->post(route('pos.shifts.cash-movements.store', $shift), [
            'direction' => 'in',
            'amount_pkr' => '10.00',
            'reason' => 'Late entry',
        ])
        ->assertSessionHasErrors('shift');

    $this->actingAs($s['cashier'])
        ->from(route('pos.shifts.show', $shift))
        ->post(route('pos.shifts.close', $shift), [
            'counted_cash_pkr' => '1600.00',
        ])
        ->assertSessionHasErrors('shift');
});

it('enforces branch, role, and cross-tenant boundaries on shifts', function () {
    $s = shiftHttpSetup();
    $cashierShift = app(OpenShift::class)->execute($s['cashier'], [
        'branch_id' => $s['branch']->id,
        'opening_cash_paisa' => 10_000,
    ]);
    $otherBranchManager = User::factory()->manager($s['otherBranch'])->create();
    $otherBranchShift = app(OpenShift::class)->execute($otherBranchManager, [
        'branch_id' => $s['otherBranch']->id,
        'opening_cash_paisa' => 20_000,
    ]);

    // Cashier cannot view or mutate another cashier's shift
    $this->actingAs($s['otherCashier'])->get(route('pos.shifts.show', $cashierShift))->assertForbidden();
    $this->actingAs($s['otherCashier'])
        ->post(route('pos.shifts.cash-movements.store', $cashierShift), [
            'direction' => 'in',
            'amount_pkr' => '10',
            'reason' => 'Nope',
        ])->assertForbidden();
    $this->actingAs($s['otherCashier'])
        ->post(route('pos.shifts.close', $cashierShift), ['counted_cash_pkr' => '100'])
        ->assertForbidden();

    // Manager sees own branch only and cannot access other branch shift or filter
    $this->actingAs($s['manager'])->get(route('pos.shifts.show', $cashierShift))->assertOk();
    $this->actingAs($s['manager'])->get(route('pos.shifts.show', $otherBranchShift))->assertForbidden();
    $this->actingAs($s['manager'])->get(route('pos.shifts.index', ['branch_id' => $s['otherBranch']->id]))->assertNotFound();

    // Owner sees all tenant branches and can filter by branch
    $this->actingAs($s['owner'])
        ->get(route('pos.shifts.index', ['branch_id' => $s['otherBranch']->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pos/shifts/index')
            ->has('shifts.data', 1)
            ->where('shifts.data.0.id', $otherBranchShift->id));

    // Foreign tenant shift returns 404
    $foreignTenant = Tenant::factory()->active()->create();
    $foreignBranch = Branch::factory()->forTenant($foreignTenant)->create();
    $foreignCashier = User::factory()->cashier($foreignBranch)->create();
    $foreignShift = app(OpenShift::class)->execute($foreignCashier, [
        'branch_id' => $foreignBranch->id,
        'opening_cash_paisa' => 5_000,
    ]);

    $this->actingAs($s['owner'])->get(route('pos.shifts.show', $foreignShift->id))->assertNotFound();
});

it('rejects invalid shift inputs, prevents stale branch open-shift leak after reassignment, and blocks inactive or suspended access', function () {
    $s = shiftHttpSetup();
    $inactiveBranch = Branch::factory()->forTenant($s['tenant'])->inactive()->create();

    // Negative opening cash & inactive branch rejected
    $this->actingAs($s['cashier'])
        ->from(route('pos.shifts.index'))
        ->post(route('pos.shifts.store'), ['branch_id' => $s['branch']->id, 'opening_cash_pkr' => '-10.00'])
        ->assertSessionHasErrors('opening_cash_pkr');

    $this->actingAs($s['owner'])
        ->from(route('pos.shifts.index'))
        ->post(route('pos.shifts.store'), ['branch_id' => $inactiveBranch->id, 'opening_cash_pkr' => '100.00'])
        ->assertSessionHasErrors('branch_id');

    $shift = app(OpenShift::class)->execute($s['cashier'], [
        'branch_id' => $s['branch']->id,
        'opening_cash_paisa' => 10_000,
    ]);

    // Cash movement validation: blank reason, zero/negative amount_pkr
    $this->actingAs($s['cashier'])
        ->from(route('pos.shifts.show', $shift))
        ->post(route('pos.shifts.cash-movements.store', $shift), [
            'direction' => 'in',
            'amount_pkr' => '10.00',
            'reason' => '   ',
        ])
        ->assertSessionHasErrors('reason');

    $this->actingAs($s['cashier'])
        ->from(route('pos.shifts.show', $shift))
        ->post(route('pos.shifts.cash-movements.store', $shift), [
            'direction' => 'out',
            'amount_pkr' => '0',
            'reason' => 'Zero test',
        ])
        ->assertSessionHasErrors('amount_pkr');

    $this->actingAs($s['cashier'])
        ->from(route('pos.shifts.show', $shift))
        ->post(route('pos.shifts.cash-movements.store', $shift), [
            'direction' => 'out',
            'amount_pkr' => '-5.00',
            'reason' => 'Negative test',
        ])
        ->assertSessionHasErrors('amount_pkr');

    // Negative counted cash rejected
    $this->actingAs($s['cashier'])
        ->from(route('pos.shifts.show', $shift))
        ->post(route('pos.shifts.close', $shift), ['counted_cash_pkr' => '-1.00'])
        ->assertSessionHasErrors('counted_cash_pkr');

    // Branch reassignment does NOT leak old branch's open shift or stock
    $s['cashier']->forceFill(['branch_id' => $s['otherBranch']->id])->save();
    $s['cashier']->refresh();

    $this->actingAs($s['cashier'])
        ->get(route('pos.shifts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('openShift', null));

    $this->actingAs($s['cashier'])
        ->get(route('pos.checkout.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('openShift', null)->where('quickPacks', []));

    $this->actingAs($s['cashier'])->getJson(route('pos.checkout.barcode', ['barcode' => 'ANY']))->assertUnprocessable();
    $this->actingAs($s['cashier'])->getJson(route('pos.checkout.search', ['q' => 'a']))->assertUnprocessable();

    // Inactive user redirected to login
    $inactiveUser = User::factory()->cashier($s['branch'])->inactive()->create();
    $this->actingAs($inactiveUser)->get(route('pos.shifts.index'))->assertRedirect(route('login'));

    // Suspended tenant redirected to login
    $suspendedTenant = Tenant::factory()->suspended()->create();
    $suspendedBranch = Branch::factory()->forTenant($suspendedTenant)->create();
    $suspendedUser = User::factory()->cashier($suspendedBranch)->create();
    $this->actingAs($suspendedUser)->get(route('pos.shifts.index'))->assertRedirect(route('login'));
});
