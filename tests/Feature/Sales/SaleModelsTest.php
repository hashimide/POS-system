<?php

use App\Enums\PaymentMethod;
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
use Illuminate\Database\Eloquent\MassAssignmentException;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC7: enforces fail-closed tenant scoping and inverse relations across Sale, SaleItem, and Payment', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $cashierA = User::factory()->cashier($branchA)->create();
    $cashierB = User::factory()->cashier($branchB)->create();

    $shiftA = Shift::factory()->forBranch($branchA)->forUser($cashierA)->create();
    $shiftB = Shift::factory()->forBranch($branchB)->forUser($cashierB)->create();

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

    $saleA = Sale::factory()->forShift($shiftA)->create();
    $saleB = Sale::factory()->forShift($shiftB)->create();

    $itemA = SaleItem::factory()->forSale($saleA)->forPack($packA)->create();
    $itemB = SaleItem::factory()->forSale($saleB)->forPack($packB)->create();

    $paymentA = Payment::factory()->forSale($saleA)->create();
    $paymentB = Payment::factory()->forSale($saleB)->create();

    $context = app(TenantContext::class);
    $context->set($tenantA);

    expect(Sale::all()->pluck('id')->all())->toBe([$saleA->getKey()])
        ->and(Sale::find($saleB->getKey()))->toBeNull()
        ->and(SaleItem::all()->pluck('id')->all())->toBe([$itemA->getKey()])
        ->and(SaleItem::find($itemB->getKey()))->toBeNull()
        ->and(Payment::all()->pluck('id')->all())->toBe([$paymentA->getKey()])
        ->and(Payment::find($paymentB->getKey()))->toBeNull()
        ->and($saleA->branch->is($branchA))->toBeTrue()
        ->and($saleA->shift->is($shiftA))->toBeTrue()
        ->and($saleA->user->is($cashierA))->toBeTrue()
        ->and($saleA->items->pluck('id')->all())->toBe([$itemA->getKey()])
        ->and($saleA->payments->pluck('id')->all())->toBe([$paymentA->getKey()])
        ->and($itemA->sale->is($saleA))->toBeTrue()
        ->and($itemA->variant->is($variantA))->toBeTrue()
        ->and($itemA->variantPack->is($packA))->toBeTrue()
        ->and($paymentA->sale->is($saleA))->toBeTrue()
        ->and($paymentA->method)->toBe(PaymentMethod::Cash)
        ->and($tenantA->sales->pluck('id')->all())->toBe([$saleA->getKey()])
        ->and($tenantA->saleItems->pluck('id')->all())->toBe([$itemA->getKey()])
        ->and($tenantA->payments->pluck('id')->all())->toBe([$paymentA->getKey()])
        ->and($branchA->sales->pluck('id')->all())->toBe([$saleA->getKey()])
        ->and($shiftA->sales->pluck('id')->all())->toBe([$saleA->getKey()])
        ->and($cashierA->sales->pluck('id')->all())->toBe([$saleA->getKey()])
        ->and($variantA->saleItems->pluck('id')->all())->toBe([$itemA->getKey()])
        ->and($packA->saleItems->pluck('id')->all())->toBe([$itemA->getKey()]);

    $context->clear();

    expect(Sale::query()->get())->toBeEmpty()
        ->and(SaleItem::query()->get())->toBeEmpty()
        ->and(Payment::query()->get())->toBeEmpty()
        ->and(Sale::withoutTenantScope()->count())->toBe(2)
        ->and(SaleItem::withoutTenantScope()->count())->toBe(2)
        ->and(Payment::withoutTenantScope()->count())->toBe(2);
});

it('AC1: blocks mass assignment and enforces immutability hooks on Sale, SaleItem, and Payment', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $cashier = User::factory()->cashier($branch)->create();
    $shift = Shift::factory()->forBranch($branch)->forUser($cashier)->create();

    $category = Category::factory()->forTenant($tenant)->create();
    $unit = Unit::factory()->forTenant($tenant)->create();
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($unit)->create();
    $pack = VariantPack::factory()->forVariant($variant)->create();

    $sale = Sale::factory()->forShift($shift)->create();
    $item = SaleItem::factory()->forSale($sale)->forPack($pack)->create();
    $payment = Payment::factory()->forSale($sale)->create();

    // Empty $fillable makes Sale, SaleItem, and Payment totally guarded against mass assignment
    expect(fn () => (new Sale)->fill([
        'tenant_id' => $tenant->getKey(),
        'receipt_no' => 'RCP-999999',
        'total_paisa' => 0,
        'idempotency_key' => 'forged',
        'request_fingerprint' => hash('sha256', 'forged'),
    ]))->toThrow(MassAssignmentException::class);

    expect(fn () => (new SaleItem)->fill([
        'tenant_id' => $tenant->getKey(),
        'unit_price_paisa' => 0,
        'unit_cost' => '0.0000',
    ]))->toThrow(MassAssignmentException::class);

    expect(fn () => (new Payment)->fill([
        'tenant_id' => $tenant->getKey(),
        'amount_paisa' => 0,
        'method' => 'cash',
    ]))->toThrow(MassAssignmentException::class);

    app(TenantContext::class)->set($tenant);

    // Immutability hooks throw LogicException on update and delete
    expect(function () use ($sale): void {
        $sale->receipt_no = 'RCP-999999';
        $sale->save();
    })->toThrow(LogicException::class);
    expect(fn () => $sale->delete())->toThrow(LogicException::class);

    expect(function () use ($item): void {
        $item->pack_name = 'Tampered';
        $item->save();
    })->toThrow(LogicException::class);
    expect(fn () => $item->delete())->toThrow(LogicException::class);

    expect(function () use ($payment): void {
        $payment->amount_paisa = 1;
        $payment->save();
    })->toThrow(LogicException::class);
    expect(fn () => $payment->delete())->toThrow(LogicException::class);
});
