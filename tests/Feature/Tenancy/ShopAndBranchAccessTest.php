<?php

use App\Actions\Branches\CreateBranch;
use App\Actions\Branches\UpdateBranch;
use App\Actions\Tenancy\UpdateShopSettings;
use App\Enums\TenantStatus;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

it('AC6: allows shop_owner to update own tenant name via UpdateShopSettings without changing status', function () {
    $tenantA = Tenant::factory()->active()->create(['name' => 'Old Shop Name']);
    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();

    $action = new UpdateShopSettings;

    $updated = $action->execute($ownerA, $tenantA, [
        'name' => 'New Shop Name',
        'status' => TenantStatus::Suspended->value,
    ]);

    expect($updated->name)->toBe('New Shop Name')
        ->and($updated->status)->toBe(TenantStatus::Active)
        ->and($tenantA->fresh()->status)->toBe(TenantStatus::Active);

    expect(fn () => $action->execute($ownerA, $tenantA, ['name' => '']))
        ->toThrow(ValidationException::class);
});

it('AC2: validates and updates optional cashier_max_discount_bps via UpdateShopSettings', function () {
    $tenant = Tenant::factory()->active()->create(['name' => 'Discount Shop']);
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $action = new UpdateShopSettings;

    expect($tenant->fresh()->cashier_max_discount_bps)->toBe(500);

    // Omitting cashier_max_discount_bps preserves existing value
    $updated = $action->execute($owner, $tenant, ['name' => 'Discount Shop Renamed']);
    expect($updated->cashier_max_discount_bps)->toBe(500);

    // Boundary values 0 and 10000 and numeric strings accepted
    expect($action->execute($owner, $tenant, ['name' => 'Discount Shop', 'cashier_max_discount_bps' => 0])->cashier_max_discount_bps)->toBe(0)
        ->and($action->execute($owner, $tenant, ['name' => 'Discount Shop', 'cashier_max_discount_bps' => '10000'])->cashier_max_discount_bps)->toBe(10_000)
        ->and($action->execute($owner, $tenant, ['name' => 'Discount Shop', 'cashier_max_discount_bps' => 750])->cashier_max_discount_bps)->toBe(750);

    // Invalid types and out-of-range values rejected (bool, float, null, negative, >10000, decimal string)
    foreach ([true, false, 500.0, 12.5, null, -1, 10_001, '500.5', 'abc'] as $invalidBps) {
        expect(fn () => $action->execute($owner, $tenant, [
            'name' => 'Discount Shop',
            'cashier_max_discount_bps' => $invalidBps,
        ]))->toThrow(ValidationException::class);
    }

    expect($tenant->fresh()->cashier_max_discount_bps)->toBe(750);
});

it('AC6: allows shop_owner to create and update branches in own tenant with Asia/Karachi default timezone', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();

    $createBranch = new CreateBranch;
    $updateBranch = new UpdateBranch;

    $created = $createBranch->execute($ownerA, [
        'tenant_id' => $tenantB->getKey(),
        'name' => 'Main Branch',
        'address' => '123 Market Road',
        'receipt_header' => 'Shop Header',
        'receipt_footer' => 'Thank you',
    ]);

    expect($created->tenant_id)->toBe($tenantA->getKey())
        ->and($created->name)->toBe('Main Branch')
        ->and($created->timezone)->toBe('Asia/Karachi')
        ->and($created->is_active)->toBeTrue()
        ->and($created->address)->toBe('123 Market Road');

    $updated = $updateBranch->execute($ownerA, $created, [
        'name' => 'Main Branch',
        'address' => '456 High Street',
        'timezone' => 'UTC',
        'receipt_header' => 'Updated Header',
        'receipt_footer' => 'Visit again',
        'is_active' => false,
    ]);

    expect($updated->name)->toBe('Main Branch')
        ->and($updated->address)->toBe('456 High Street')
        ->and($updated->timezone)->toBe('UTC')
        ->and($updated->receipt_header)->toBe('Updated Header')
        ->and($updated->receipt_footer)->toBe('Visit again')
        ->and($updated->is_active)->toBeFalse();
});

it('AC6: rejects invalid timezones and duplicate branch names within the same tenant while permitting cross-tenant reuse', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Main Branch']);
    $branchA2 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Second Branch']);

    $createBranch = new CreateBranch;
    $updateBranch = new UpdateBranch;

    expect(fn () => $createBranch->execute($ownerA, [
        'name' => 'Invalid TZ Branch',
        'timezone' => 'Mars/Olympus',
    ]))->toThrow(ValidationException::class);

    expect(fn () => $updateBranch->execute($ownerA, $branchA1, [
        'name' => 'Main Branch',
        'timezone' => 'Not/A_Timezone',
    ]))->toThrow(ValidationException::class);

    expect(fn () => $createBranch->execute($ownerA, [
        'name' => 'Main Branch',
    ]))->toThrow(ValidationException::class);

    expect(fn () => $updateBranch->execute($ownerA, $branchA2, [
        'name' => 'Main Branch',
    ]))->toThrow(ValidationException::class);

    $branchB1 = $createBranch->execute($ownerB, [
        'name' => 'Main Branch',
    ]);

    expect($branchB1->tenant_id)->toBe($tenantB->getKey())
        ->and($branchB1->name)->toBe('Main Branch')
        ->and($branchA1->fresh()->timezone)->toBe('Asia/Karachi')
        ->and($branchA2->fresh()->name)->toBe('Second Branch');
});

it('AC6: denies manager, cashier, and inactive shop_owner from updating tenant settings or managing branches', function () {
    $tenantA = Tenant::factory()->create();
    $branchA1 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Branch A1']);

    $manager = User::factory()->manager($branchA1)->create();
    $cashier = User::factory()->cashier($branchA1)->create();
    $inactiveOwner = User::factory()->forTenant($tenantA)->owner()->inactive()->create();

    $updateShop = new UpdateShopSettings;
    $createBranch = new CreateBranch;
    $updateBranch = new UpdateBranch;

    foreach ([$manager, $cashier, $inactiveOwner] as $actor) {
        expect(Gate::forUser($actor)->allows('update', $tenantA))->toBeFalse()
            ->and(Gate::forUser($actor)->allows('create', Branch::class))->toBeFalse()
            ->and(Gate::forUser($actor)->allows('update', $branchA1))->toBeFalse();

        expect(fn () => $updateShop->execute($actor, $tenantA, ['name' => 'Unauthorized Rename']))
            ->toThrow(AuthorizationException::class);

        expect(fn () => $createBranch->execute($actor, ['name' => 'Unauthorized Branch']))
            ->toThrow(AuthorizationException::class);

        expect(fn () => $updateBranch->execute($actor, $branchA1, ['name' => 'Renamed Branch']))
            ->toThrow(AuthorizationException::class);
    }

    expect($tenantA->fresh()->name)->not->toBe('Unauthorized Rename')
        ->and($branchA1->fresh()->name)->toBe('Branch A1');
});

it('AC6: denies Tenant A shop_owner from viewing or updating Tenant B or Branch B1', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create(['name' => 'Shop B']);
    $branchB1 = Branch::factory()->forTenant($tenantB)->create(['name' => 'Branch B1']);

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();

    expect(Gate::forUser($ownerA)->allows('view', $tenantB))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('update', $tenantB))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('view', $branchB1))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('update', $branchB1))->toBeFalse();

    expect(fn () => (new UpdateShopSettings)->execute($ownerA, $tenantB, ['name' => 'Hijacked Shop']))
        ->toThrow(AuthorizationException::class);

    expect(fn () => (new UpdateBranch)->execute($ownerA, $branchB1, ['name' => 'Hijacked Branch']))
        ->toThrow(AuthorizationException::class);

    expect($tenantB->fresh()->name)->toBe('Shop B')
        ->and($branchB1->fresh()->name)->toBe('Branch B1');
});

it('AC6: scopes BranchPolicy view and TenantPolicy view by role, branch assignment, and tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA1 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Branch A1']);
    $branchA2 = Branch::factory()->forTenant($tenantA)->create(['name' => 'Branch A2']);
    $branchB1 = Branch::factory()->forTenant($tenantB)->create(['name' => 'Branch B1']);

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $managerA1 = User::factory()->manager($branchA1)->create();
    $cashierA1 = User::factory()->cashier($branchA1)->create();
    $inactiveManagerA1 = User::factory()->manager($branchA1)->inactive()->create();

    expect(Gate::forUser($ownerA)->allows('view', $tenantA))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('view', $tenantA))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('view', $tenantA))->toBeTrue()
        ->and(Gate::forUser($inactiveManagerA1)->allows('view', $tenantA))->toBeFalse();

    expect(Gate::forUser($ownerA)->allows('viewAny', Branch::class))->toBeTrue()
        ->and(Gate::forUser($managerA1)->allows('viewAny', Branch::class))->toBeTrue()
        ->and(Gate::forUser($cashierA1)->allows('viewAny', Branch::class))->toBeTrue()
        ->and(Gate::forUser($inactiveManagerA1)->allows('viewAny', Branch::class))->toBeFalse();

    expect(Gate::forUser($ownerA)->allows('view', $branchA1))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $branchA2))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('view', $branchB1))->toBeFalse();

    foreach ([$managerA1, $cashierA1] as $branchStaff) {
        expect(Gate::forUser($branchStaff)->allows('view', $branchA1))->toBeTrue()
            ->and(Gate::forUser($branchStaff)->allows('view', $branchA2))->toBeFalse()
            ->and(Gate::forUser($branchStaff)->allows('view', $branchB1))->toBeFalse();
    }

    expect(Gate::forUser($inactiveManagerA1)->allows('view', $branchA1))->toBeFalse();
});

it('AC6: returns false from BranchPolicy delete and TenantPolicy delete for all roles', function () {
    $tenantA = Tenant::factory()->create();
    $branchA1 = Branch::factory()->forTenant($tenantA)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $managerA1 = User::factory()->manager($branchA1)->create();
    $cashierA1 = User::factory()->cashier($branchA1)->create();

    foreach ([$ownerA, $managerA1, $cashierA1] as $actor) {
        expect(Gate::forUser($actor)->allows('delete', $branchA1))->toBeFalse()
            ->and(Gate::forUser($actor)->allows('delete', $tenantA))->toBeFalse();
    }
});
