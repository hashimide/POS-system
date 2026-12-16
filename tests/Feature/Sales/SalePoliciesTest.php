<?php

use App\Models\Branch;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Gate;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC7: enforces SalePolicy, SaleItemPolicy, and PaymentPolicy across roles, branches, tenants, cost visibility, shift ownership, and active status', function () {
    $tenantA = Tenant::factory()->active()->create();
    $tenantB = Tenant::factory()->active()->create();
    $suspendedTenant = Tenant::factory()->suspended()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Branch A1']);
    $branchA2 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Branch A2']);
    $branchB1 = Branch::factory()->forTenant($tenantB)->create(['name' => 'Branch B1']);
    $branchS1 = Branch::factory()->forTenant($suspendedTenant)->create(['name' => 'Branch S1']);

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $managerA1 = User::factory()->manager($branchA1)->create();
    $cashierA1 = User::factory()->cashier($branchA1)->create();
    $otherCashierA1 = User::factory()->cashier($branchA1)->create();
    $cashierA2 = User::factory()->cashier($branchA2)->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();
    $inactiveCashierA1 = User::factory()->cashier($branchA1)->inactive()->create();
    $suspendedOwner = User::factory()->forTenant($suspendedTenant)->owner()->create();

    $ownerShiftA1 = Shift::factory()->forBranch($branchA1)->forUser($ownerA)->create();
    $cashierShiftA1 = Shift::factory()->forBranch($branchA1)->forUser($cashierA1)->create();
    $otherShiftA1 = Shift::factory()->forBranch($branchA1)->forUser($otherCashierA1)->create();
    $closedCashierShiftA1 = Shift::factory()->forBranch($branchA1)->forUser($cashierA1)->closed($cashierA1)->create();
    $shiftA2 = Shift::factory()->forBranch($branchA2)->forUser($cashierA2)->create();
    $shiftB1 = Shift::factory()->forBranch($branchB1)->forUser($ownerB)->create();
    $shiftS1 = Shift::factory()->forBranch($branchS1)->forUser($suspendedOwner)->create();

    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $unitA = Unit::factory()->forTenant($tenantA)->create();
    $productA = Product::factory()->forCategory($categoryA)->create();
    $variantA = ProductVariant::factory()->forProduct($productA)->forUnit($unitA)->create();
    $packA = VariantPack::factory()->forVariant($variantA)->create();

    $categoryB = Category::factory()->forTenant($tenantB)->create();
    $unitB = Unit::factory()->forTenant($tenantB)->create();
    $productB = Product::factory()->forCategory($categoryB)->create();
    $variantB = ProductVariant::factory()->forProduct($productB)->forUnit($unitB)->create();
    $packB = VariantPack::factory()->forVariant($variantB)->create();

    $saleA1 = Sale::factory()->forShift($cashierShiftA1)->create();
    $otherSaleA1 = Sale::factory()->forShift($otherShiftA1)->create();
    $saleA2 = Sale::factory()->forShift($shiftA2)->create();
    $saleB1 = Sale::factory()->forShift($shiftB1)->create();
    $saleS1 = Sale::factory()->forShift($shiftS1)->create();

    $itemA1 = SaleItem::factory()->forSale($saleA1)->forPack($packA)->create();
    $otherItemA1 = SaleItem::factory()->forSale($otherSaleA1)->forPack($packA)->create();
    $itemA2 = SaleItem::factory()->forSale($saleA2)->forPack($packA)->create();
    $itemB1 = SaleItem::factory()->forSale($saleB1)->forPack($packB)->create();

    $paymentA1 = Payment::factory()->forSale($saleA1)->create();
    $otherPaymentA1 = Payment::factory()->forSale($otherSaleA1)->create();
    $paymentA2 = Payment::factory()->forSale($saleA2)->create();
    $paymentB1 = Payment::factory()->forSale($saleB1)->create();

    // Unbound TenantContext proves SaleItemPolicy/PaymentPolicy resolve parent Sale safely
    app(TenantContext::class)->clear();

    // 1. Shop Owner A: views sales & costs across all tenant branches; can only sell on own open shift; update/delete/direct child create denied
    expect(Gate::forUser($ownerA)->allows('viewAny', Sale::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', Sale::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', [Sale::class, $ownerShiftA1]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', [Sale::class, $cashierShiftA1]))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('view', $saleA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $saleA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $saleB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('viewCost', $saleA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('viewCost', $saleA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('viewCost', $saleB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('update', $saleA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('delete', $saleA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('viewAny', SaleItem::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $itemA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $itemA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $itemB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('viewCost', $itemA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('viewCost', $itemB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('create', SaleItem::class))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('update', $itemA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('delete', $itemA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('viewAny', Payment::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $paymentA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $paymentA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $paymentB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('create', Payment::class))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('update', $paymentA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('delete', $paymentA1))->toBeFalse();

    // 2. Manager A1: assigned branch A1 sales & costs only; cannot sell on cashier's shift
    expect(Gate::forUser($managerA1)->allows('view', $saleA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('viewCost', $saleA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('view', $saleA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('viewCost', $saleA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('create', [Sale::class, $cashierShiftA1]))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('view', $itemA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('viewCost', $itemA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('view', $itemA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('view', $paymentA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('view', $paymentA2))->toBeFalse();

    // 3. Cashier A1: own sales/items/payments in assigned branch only; viewCost strictly denied; only own open shift on create
    expect(Gate::forUser($cashierA1)->allows('create', [Sale::class, $cashierShiftA1]))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('create', [Sale::class, $closedCashierShiftA1]))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('create', [Sale::class, $otherShiftA1]))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('view', $saleA1))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('view', $otherSaleA1))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('view', $saleA2))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('viewCost', $saleA1))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('view', $itemA1))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('view', $otherItemA1))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('viewCost', $itemA1))->toBeFalse()
        ->and(Gate::forUser($cashierA1)->allows('view', $paymentA1))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('view', $otherPaymentA1))->toBeFalse();

    // 4. Inactive user and suspended tenant denied everywhere
    $inactiveShift = Shift::factory()->forBranch($branchA1)->forUser($inactiveCashierA1)->create();
    $inactiveSale = Sale::factory()->forShift($inactiveShift)->create();
    $inactiveItem = SaleItem::factory()->forSale($inactiveSale)->forPack($packA)->create();
    $inactivePayment = Payment::factory()->forSale($inactiveSale)->create();

    foreach ([$inactiveCashierA1, $suspendedOwner] as $blocked) {
        $targetShift = $blocked->is($suspendedOwner) ? $shiftS1 : $inactiveShift;
        $targetSale = $blocked->is($suspendedOwner) ? $saleS1 : $inactiveSale;

        expect(Gate::forUser($blocked)->allows('viewAny', Sale::class))->toBeFalse()
            ->and(Gate::forUser($blocked)->allows('create', Sale::class))->toBeFalse()
            ->and(Gate::forUser($blocked)->allows('create', [Sale::class, $targetShift]))->toBeFalse()
            ->and(Gate::forUser($blocked)->allows('view', $targetSale))->toBeFalse()
            ->and(Gate::forUser($blocked)->allows('viewCost', $targetSale))->toBeFalse()
            ->and(Gate::forUser($blocked)->allows('viewAny', SaleItem::class))->toBeFalse()
            ->and(Gate::forUser($blocked)->allows('viewAny', Payment::class))->toBeFalse();
    }

    expect(Gate::forUser($inactiveCashierA1)->allows('view', $inactiveItem))->toBeFalse()
        ->and(Gate::forUser($inactiveCashierA1)->allows('viewCost', $inactiveItem))->toBeFalse()
        ->and(Gate::forUser($inactiveCashierA1)->allows('view', $inactivePayment))->toBeFalse();
});
