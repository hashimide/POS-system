<?php

use App\Actions\Purchasing\CreateDraftGoodsReceipt;
use App\Actions\Purchasing\DeleteDraftGoodsReceipt;
use App\Actions\Purchasing\PostGoodsReceipt;
use App\Actions\Purchasing\UpdateDraftGoodsReceipt;
use App\Actions\Stock\AdjustStock;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Models\Vendor;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC7: enforces the full Phase 3 policy matrix across roles, branches, tenants, inactive users, suspended tenants, and immutability', function () {
    $tenantA = Tenant::factory()->active()->create();
    $tenantB = Tenant::factory()->active()->create();
    $suspendedTenant = Tenant::factory()->suspended()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Branch 1']);
    $branchA2 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Branch 2']);
    $branchB1 = Branch::factory()->forTenant($tenantB)->create(['name' => 'Tenant B Branch']);
    $branchS1 = Branch::factory()->forTenant($suspendedTenant)->create(['name' => 'Suspended Branch']);

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $managerA1 = User::factory()->manager($branchA1)->create();
    $cashierA1 = User::factory()->cashier($branchA1)->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();
    $inactiveManagerA1 = User::factory()->manager($branchA1)->inactive()->create();
    $suspendedOwner = User::factory()->forTenant($suspendedTenant)->owner()->create();

    $vendorA = Vendor::factory()->forTenant($tenantA)->create();
    $vendorB = Vendor::factory()->forTenant($tenantB)->create();
    $vendorS = Vendor::factory()->forTenant($suspendedTenant)->create();

    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $unitA = Unit::factory()->forTenant($tenantA)->create();
    $productA = Product::factory()->forCategory($categoryA)->create();
    $variantA = ProductVariant::factory()->forProduct($productA)->forUnit($unitA)->create();

    $categoryB = Category::factory()->forTenant($tenantB)->create();
    $unitB = Unit::factory()->forTenant($tenantB)->create();
    $productB = Product::factory()->forCategory($categoryB)->create();
    $variantB = ProductVariant::factory()->forProduct($productB)->forUnit($unitB)->create();

    $draftA1 = GoodsReceipt::factory()->forBranch($branchA1)->forVendor($vendorA)->create();
    $postedA1 = GoodsReceipt::factory()->forBranch($branchA1)->forVendor($vendorA)->posted($ownerA, 'GRN-000001')->create();
    $draftA2 = GoodsReceipt::factory()->forBranch($branchA2)->forVendor($vendorA)->create();
    $postedA2 = GoodsReceipt::factory()->forBranch($branchA2)->forVendor($vendorA)->posted($ownerA, 'GRN-000001')->create();
    $draftB1 = GoodsReceipt::factory()->forBranch($branchB1)->forVendor($vendorB)->create();
    $draftS1 = GoodsReceipt::factory()->forBranch($branchS1)->forVendor($vendorS)->create();

    $stockA1 = BranchStock::factory()->forBranch($branchA1)->forVariant($variantA)->create(['quantity' => '10.000', 'average_cost' => '15.0000']);
    $stockA2 = BranchStock::factory()->forBranch($branchA2)->forVariant($variantA)->create(['quantity' => '20.000', 'average_cost' => '15.0000']);
    $stockB1 = BranchStock::factory()->forBranch($branchB1)->forVariant($variantB)->create(['quantity' => '5.000', 'average_cost' => '10.0000']);

    $movementA1 = StockMovement::factory()->forBranch($branchA1)->forVariant($variantA)->forUser($ownerA)->adjustment('10.000', 'Init A1')->create();
    $movementA2 = StockMovement::factory()->forBranch($branchA2)->forVariant($variantA)->forUser($ownerA)->adjustment('20.000', 'Init A2')->create();
    $movementB1 = StockMovement::factory()->forBranch($branchB1)->forVariant($variantB)->forUser($ownerB)->adjustment('5.000', 'Init B1')->create();

    // 1. Tenant A shop_owner: full access across Branch 1 and Branch 2, denied Tenant B, denied immutable mutations
    expect(Gate::forUser($ownerA)->allows('viewAny', GoodsReceipt::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', GoodsReceipt::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', [GoodsReceipt::class, $branchA1]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', [GoodsReceipt::class, $branchA2]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('create', [GoodsReceipt::class, $branchB1]))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('view', $draftA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('update', $draftA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('delete', $draftA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('post', $draftA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $draftA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('update', $draftA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('delete', $draftA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('post', $draftA2))->toBeTrue()
        // Posted GRN immutability even for shop_owner
        ->and(Gate::forUser($ownerA)->allows('view', $postedA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('update', $postedA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('delete', $postedA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('post', $postedA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('view', $postedA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('update', $postedA2))->toBeFalse()
        // Cross-tenant denied
        ->and(Gate::forUser($ownerA)->allows('view', $draftB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('update', $draftB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('delete', $draftB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('post', $draftB1))->toBeFalse()
        // BranchStock & StockMovement
        ->and(Gate::forUser($ownerA)->allows('viewAny', BranchStock::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $stockA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $stockA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $stockB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('adjust', [BranchStock::class, $branchA1]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('adjust', [BranchStock::class, $branchA2]))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('adjust', [BranchStock::class, $branchB1]))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('create', BranchStock::class))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('update', $stockA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('delete', $stockA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('viewAny', StockMovement::class))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $movementA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $movementA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $movementB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('create', StockMovement::class))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('update', $movementA1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('delete', $movementA1))->toBeFalse();

    // 2. Branch 1 manager: allowed on Branch 1, strictly denied on Branch 2 and Tenant B
    expect(Gate::forUser($managerA1)->allows('viewAny', GoodsReceipt::class))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('create', [GoodsReceipt::class, $branchA1]))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('create', [GoodsReceipt::class, $branchA2]))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('create', [GoodsReceipt::class, $branchB1]))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('view', $draftA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('update', $draftA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('delete', $draftA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('post', $draftA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('view', $postedA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('update', $postedA1))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('delete', $postedA1))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('post', $postedA1))->toBeFalse()
        // Branch 2 denied
        ->and(Gate::forUser($managerA1)->allows('view', $draftA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('update', $draftA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('delete', $draftA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('post', $draftA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('view', $stockA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('view', $stockA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('view', $stockB1))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('adjust', [BranchStock::class, $branchA1]))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('adjust', [BranchStock::class, $branchA2]))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('adjust', [BranchStock::class, $branchB1]))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('view', $movementA1))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('view', $movementA2))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('view', $movementB1))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('create', BranchStock::class))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('update', $stockA1))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('delete', $stockA1))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('create', StockMovement::class))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('update', $movementA1))->toBeFalse()
        ->and(Gate::forUser($managerA1)->allows('delete', $movementA1))->toBeFalse();

    // 3. Tenant B shop_owner: denied all Tenant A records
    expect(Gate::forUser($ownerB)->allows('create', [GoodsReceipt::class, $branchA1]))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('view', $draftA1))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('update', $draftA1))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('delete', $draftA1))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('post', $draftA1))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('view', $stockA1))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('adjust', [BranchStock::class, $branchA1]))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('view', $movementA1))->toBeFalse();

    // 4. Branch 1 cashier, inactive manager, and suspended-tenant owner: denied ALL Phase 3 abilities
    foreach ([$cashierA1, $inactiveManagerA1, $suspendedOwner] as $blockedUser) {
        expect(Gate::forUser($blockedUser)->allows('viewAny', GoodsReceipt::class))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('create', GoodsReceipt::class))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('create', [GoodsReceipt::class, $branchA1]))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('create', [GoodsReceipt::class, $branchS1]))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('view', $draftA1))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('view', $postedA1))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('view', $draftS1))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('update', $draftA1))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('delete', $draftA1))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('post', $draftA1))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('viewAny', BranchStock::class))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('view', $stockA1))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('adjust', [BranchStock::class, $branchA1]))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('adjust', [BranchStock::class, $branchS1]))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('create', BranchStock::class))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('update', $stockA1))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('delete', $stockA1))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('viewAny', StockMovement::class))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('view', $movementA1))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('create', StockMovement::class))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('update', $movementA1))->toBeFalse()
            ->and(Gate::forUser($blockedUser)->allows('delete', $movementA1))->toBeFalse();
    }
});

it('AC7: enforces Action-level authorization for branch managers, cashiers, cross-tenant owners, inactive users, and suspended tenants', function () {
    $tenantA = Tenant::factory()->active()->create();
    $tenantB = Tenant::factory()->active()->create();
    $suspendedTenant = Tenant::factory()->suspended()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create();
    $branchA2 = Branch::factory()->forTenant($tenantA)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $managerA1 = User::factory()->manager($branchA1)->create();
    $cashierA1 = User::factory()->cashier($branchA1)->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();
    $inactiveManagerA1 = User::factory()->manager($branchA1)->inactive()->create();
    $suspendedOwner = User::factory()->forTenant($suspendedTenant)->owner()->create();

    $vendorA = Vendor::factory()->forTenant($tenantA)->create();
    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $pcsUnit = Unit::factory()->forTenant($tenantA)->create(['code' => 'pcs', 'allows_decimal' => false]);
    $productA = Product::factory()->forCategory($categoryA)->create();
    $variantA = ProductVariant::factory()->forProduct($productA)->forUnit($pcsUnit)->create();
    $packA = VariantPack::factory()->forVariant($variantA)->create(['base_quantity' => '1.000']);

    $draftA1 = app(CreateDraftGoodsReceipt::class)->execute($ownerA, [
        'branch_id' => $branchA1->getKey(),
        'vendor_id' => $vendorA->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            ['variant_id' => $variantA->getKey(), 'variant_pack_id' => $packA->getKey(), 'quantity' => 5, 'unit_cost' => '10.0000'],
        ],
    ]);

    $draftA2 = app(CreateDraftGoodsReceipt::class)->execute($ownerA, [
        'branch_id' => $branchA2->getKey(),
        'vendor_id' => $vendorA->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            ['variant_id' => $variantA->getKey(), 'variant_pack_id' => $packA->getKey(), 'quantity' => 5, 'unit_cost' => '10.0000'],
        ],
    ]);

    $branch1Payload = [
        'branch_id' => $branchA1->getKey(),
        'vendor_id' => $vendorA->getKey(),
        'received_on' => '2026-12-15',
        'items' => [
            ['variant_id' => $variantA->getKey(), 'variant_pack_id' => $packA->getKey(), 'quantity' => 2, 'unit_cost' => '10.0000'],
        ],
    ];

    $branch2Payload = [
        ...$branch1Payload,
        'branch_id' => $branchA2->getKey(),
    ];

    // Branch 1 manager denied creating/updating/deleting/posting GRN or adjusting stock on Branch 2
    expect(fn () => app(CreateDraftGoodsReceipt::class)->execute($managerA1, $branch2Payload))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(UpdateDraftGoodsReceipt::class)->execute($managerA1, $draftA2, $branch2Payload))
        ->toThrow(AuthorizationException::class);

    // Branch 1 manager also cannot move a Branch 1 draft to Branch 2
    expect(fn () => app(UpdateDraftGoodsReceipt::class)->execute($managerA1, $draftA1, $branch2Payload))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(DeleteDraftGoodsReceipt::class)->execute($managerA1, $draftA2))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(PostGoodsReceipt::class)->execute($managerA1, $draftA2))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(AdjustStock::class)->execute($managerA1, [
        'branch_id' => $branchA2->getKey(),
        'variant_id' => $variantA->getKey(),
        'quantity' => 5,
        'note' => 'Unauthorized other branch',
    ]))->toThrow(AuthorizationException::class);

    // Cashier, inactive manager, and suspended tenant owner denied all Phase 3 Actions
    foreach ([$cashierA1, $inactiveManagerA1, $suspendedOwner] as $blockedActor) {
        expect(fn () => app(CreateDraftGoodsReceipt::class)->execute($blockedActor, $branch1Payload))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(UpdateDraftGoodsReceipt::class)->execute($blockedActor, $draftA1, $branch1Payload))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(DeleteDraftGoodsReceipt::class)->execute($blockedActor, $draftA1))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(PostGoodsReceipt::class)->execute($blockedActor, $draftA1))
            ->toThrow(AuthorizationException::class);

        expect(fn () => app(AdjustStock::class)->execute($blockedActor, [
            'branch_id' => $branchA1->getKey(),
            'variant_id' => $variantA->getKey(),
            'quantity' => 5,
            'note' => 'Blocked actor',
        ]))->toThrow(AuthorizationException::class);
    }

    // Tenant B shop_owner denied mutating Tenant A drafts
    expect(fn () => app(UpdateDraftGoodsReceipt::class)->execute($ownerB, $draftA1, $branch1Payload))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(DeleteDraftGoodsReceipt::class)->execute($ownerB, $draftA1))
        ->toThrow(AuthorizationException::class);

    expect(fn () => app(PostGoodsReceipt::class)->execute($ownerB, $draftA1))
        ->toThrow(AuthorizationException::class);
});
