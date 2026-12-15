<?php

use App\Actions\Staff\ActivateStaffUser;
use App\Actions\Staff\CreateStaffUser;
use App\Actions\Staff\DeactivateStaffUser;
use App\Actions\Staff\UpdateStaffUser;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

it('AC7: allows shop_owner to create shop_owner, manager, and cashier accounts within own tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();

    $action = new CreateStaffUser;

    $newOwner = $action->execute($ownerA, [
        'tenant_id' => $tenantB->getKey(),
        'name' => 'Second Owner',
        'email' => '  SECOND.OWNER@Example.Test ',
        'password' => 'secret-pass-123',
        'role' => UserRole::ShopOwner->value,
        'branch_id' => null,
    ]);

    $ownerWithBranch = $action->execute($ownerA, [
        'name' => 'Branch Owner',
        'email' => 'branch.owner@example.test',
        'password' => 'secret-pass-123',
        'role' => UserRole::ShopOwner,
        'branch_id' => $branchA->getKey(),
    ]);

    $manager = $action->execute($ownerA, [
        'name' => 'Shop Manager',
        'email' => 'manager@example.test',
        'password' => 'secret-pass-123',
        'role' => UserRole::Manager->value,
        'branch_id' => $branchA->getKey(),
    ]);

    $cashier = $action->execute($ownerA, [
        'name' => 'Front Cashier',
        'email' => 'cashier@example.test',
        'password' => 'secret-pass-123',
        'role' => UserRole::Cashier->value,
        'branch_id' => $branchA->getKey(),
    ]);

    expect($newOwner->tenant_id)->toBe($tenantA->getKey())
        ->and($newOwner->email)->toBe('second.owner@example.test')
        ->and($newOwner->role)->toBe(UserRole::ShopOwner)
        ->and($newOwner->branch_id)->toBeNull()
        ->and($newOwner->is_active)->toBeTrue()
        ->and(Hash::check('secret-pass-123', $newOwner->password))->toBeTrue()
        ->and($ownerWithBranch->branch_id)->toBe($branchA->getKey())
        ->and($manager->tenant_id)->toBe($tenantA->getKey())
        ->and($manager->role)->toBe(UserRole::Manager)
        ->and($manager->branch_id)->toBe($branchA->getKey())
        ->and($cashier->tenant_id)->toBe($tenantA->getKey())
        ->and($cashier->role)->toBe(UserRole::Cashier)
        ->and($cashier->branch_id)->toBe($branchA->getKey());

    expect(fn () => $action->execute($ownerA, [
        'name' => 'Duplicate Email Cashier',
        'email' => 'CASHIER@EXAMPLE.TEST',
        'password' => 'secret-pass-123',
        'role' => UserRole::Cashier->value,
        'branch_id' => $branchA->getKey(),
    ]))->toThrow(ValidationException::class);
});

it('AC7: allows shop_owner to update same-tenant staff including optional password and role transitions', function () {
    $tenantA = Tenant::factory()->create();
    $branchA1 = Branch::factory()->forTenant($tenantA)->create();
    $branchA2 = Branch::factory()->forTenant($tenantA)->create();
    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $cashier = User::factory()->cashier($branchA1)->create();
    $otherUser = User::factory()->cashier($branchA1)->create(['email' => 'taken@example.test']);

    $originalPasswordHash = $cashier->password;
    $action = new UpdateStaffUser;

    $updated = $action->execute($ownerA, $cashier, [
        'name' => 'Promoted Manager',
        'email' => $cashier->email,
        'role' => UserRole::Manager->value,
        'branch_id' => $branchA2->getKey(),
    ]);

    expect($updated->name)->toBe('Promoted Manager')
        ->and($updated->role)->toBe(UserRole::Manager)
        ->and($updated->branch_id)->toBe($branchA2->getKey())
        ->and($updated->password)->toBe($originalPasswordHash);

    $updatedWithPassword = $action->execute($ownerA, $updated, [
        'name' => 'Promoted Manager',
        'email' => 'MANAGER.NEW@example.test',
        'role' => UserRole::Manager->value,
        'branch_id' => $branchA2->getKey(),
        'password' => 'new-strong-password',
    ]);

    expect($updatedWithPassword->email)->toBe('manager.new@example.test')
        ->and(Hash::check('new-strong-password', $updatedWithPassword->password))->toBeTrue();

    expect(fn () => $action->execute($ownerA, $updatedWithPassword, [
        'name' => 'Collision',
        'email' => $otherUser->email,
        'role' => UserRole::Manager->value,
        'branch_id' => $branchA2->getKey(),
    ]))->toThrow(ValidationException::class);
});

it('AC7: denies manager, cashier, and inactive shop_owner all UserPolicy staff-management abilities and actions', function () {
    $tenantA = Tenant::factory()->create();
    $branchA = Branch::factory()->forTenant($tenantA)->create();

    $manager = User::factory()->manager($branchA)->create();
    $cashier = User::factory()->cashier($branchA)->create();
    $targetCashier = User::factory()->cashier($branchA)->create();
    $inactiveOwner = User::factory()->forTenant($tenantA)->owner()->inactive()->create();

    expect(Gate::forUser($manager)->allows('view', $manager))->toBeTrue()
        ->and(Gate::forUser($cashier)->allows('view', $cashier))->toBeTrue()
        ->and(Gate::forUser($manager)->allows('view', $targetCashier))->toBeFalse()
        ->and(Gate::forUser($cashier)->allows('view', $targetCashier))->toBeFalse()
        ->and(Gate::forUser($inactiveOwner)->allows('view', $targetCashier))->toBeFalse();

    $createStaff = new CreateStaffUser;
    $updateStaff = new UpdateStaffUser;
    $deactivateStaff = new DeactivateStaffUser;
    $activateStaff = new ActivateStaffUser;

    foreach ([$manager, $cashier, $inactiveOwner] as $actor) {
        expect(Gate::forUser($actor)->allows('viewAny', User::class))->toBeFalse()
            ->and(Gate::forUser($actor)->allows('create', User::class))->toBeFalse()
            ->and(Gate::forUser($actor)->allows('update', $targetCashier))->toBeFalse()
            ->and(Gate::forUser($actor)->allows('deactivate', $targetCashier))->toBeFalse()
            ->and(Gate::forUser($actor)->allows('activate', $targetCashier))->toBeFalse();

        expect(fn () => $createStaff->execute($actor, [
            'name' => 'Blocked Staff',
            'email' => 'blocked-'.Str::random(6).'@example.test',
            'password' => 'secret-pass-123',
            'role' => UserRole::Cashier->value,
            'branch_id' => $branchA->getKey(),
        ]))->toThrow(AuthorizationException::class);

        expect(fn () => $updateStaff->execute($actor, $targetCashier, [
            'name' => 'Blocked Update',
            'email' => $targetCashier->email,
            'role' => UserRole::Cashier->value,
            'branch_id' => $branchA->getKey(),
        ]))->toThrow(AuthorizationException::class);

        expect(fn () => $deactivateStaff->execute($actor, $targetCashier))
            ->toThrow(AuthorizationException::class);

        expect(fn () => $activateStaff->execute($actor, $targetCashier))
            ->toThrow(AuthorizationException::class);
    }
});

it('AC7: rejects creating or updating manager or cashier without a branch_id or with another tenant branch_id', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $secondOwnerA = User::factory()->forTenant($tenantA)->owner()->create();
    $cashierA = User::factory()->cashier($branchA)->create();

    $createStaff = new CreateStaffUser;
    $updateStaff = new UpdateStaffUser;

    $initialUserCount = User::withoutTenantScope()->count();

    foreach ([UserRole::Manager, UserRole::Cashier] as $role) {
        expect(fn () => $createStaff->execute($ownerA, [
            'name' => 'No Branch Staff',
            'email' => 'no-branch-'.$role->value.'@example.test',
            'password' => 'secret-pass-123',
            'role' => $role->value,
            'branch_id' => null,
        ]))->toThrow(ValidationException::class);

        expect(fn () => $createStaff->execute($ownerA, [
            'name' => 'Cross Tenant Branch Staff',
            'email' => 'cross-branch-'.$role->value.'@example.test',
            'password' => 'secret-pass-123',
            'role' => $role->value,
            'branch_id' => $branchB->getKey(),
        ]))->toThrow(ValidationException::class);
    }

    expect(fn () => $createStaff->execute($ownerA, [
        'name' => 'Cross Tenant Branch Owner',
        'email' => 'cross-branch-owner@example.test',
        'password' => 'secret-pass-123',
        'role' => UserRole::ShopOwner->value,
        'branch_id' => $branchB->getKey(),
    ]))->toThrow(ValidationException::class);

    expect(User::withoutTenantScope()->count())->toBe($initialUserCount);

    expect(fn () => $updateStaff->execute($ownerA, $secondOwnerA, [
        'name' => $secondOwnerA->name,
        'email' => $secondOwnerA->email,
        'role' => UserRole::Manager->value,
        'branch_id' => null,
    ]))->toThrow(ValidationException::class);

    expect(fn () => $updateStaff->execute($ownerA, $cashierA, [
        'name' => 'Tampered Cashier',
        'email' => $cashierA->email,
        'role' => UserRole::Cashier->value,
        'branch_id' => null,
    ]))->toThrow(ValidationException::class);

    expect(fn () => $updateStaff->execute($ownerA, $cashierA, [
        'name' => 'Cross Tenant Cashier',
        'email' => $cashierA->email,
        'role' => UserRole::Cashier->value,
        'branch_id' => $branchB->getKey(),
    ]))->toThrow(ValidationException::class);

    expect($secondOwnerA->fresh()->role)->toBe(UserRole::ShopOwner)
        ->and($secondOwnerA->fresh()->branch_id)->toBeNull()
        ->and($cashierA->fresh()->branch_id)->toBe($branchA->getKey())
        ->and($cashierA->fresh()->name)->not->toBe('Cross Tenant Cashier');
});

it('AC7: denies Tenant A shop_owner from viewing, updating, deactivating, or activating any user in Tenant B', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $cashierB = User::factory()->cashier($branchB)->create(['name' => 'Tenant B Cashier']);

    expect(Gate::forUser($ownerA)->allows('view', $cashierB))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('update', $cashierB))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('deactivate', $cashierB))->toBeFalse()
        ->and(Gate::forUser($ownerA)->allows('activate', $cashierB))->toBeFalse();

    expect(fn () => (new UpdateStaffUser)->execute($ownerA, $cashierB, [
        'name' => 'Hijacked User',
        'email' => $cashierB->email,
        'role' => UserRole::Cashier->value,
        'branch_id' => $branchA->getKey(),
    ]))->toThrow(AuthorizationException::class);

    expect(fn () => (new DeactivateStaffUser)->execute($ownerA, $cashierB))
        ->toThrow(AuthorizationException::class);

    expect(fn () => (new ActivateStaffUser)->execute($ownerA, $cashierB))
        ->toThrow(AuthorizationException::class);

    expect($cashierB->fresh()->name)->toBe('Tenant B Cashier')
        ->and($cashierB->fresh()->is_active)->toBeTrue();
});

it('AC7: returns false from UserPolicy delete for all roles', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $managerA = User::factory()->manager($branchA)->create();
    $cashierA = User::factory()->cashier($branchA)->create();
    $cashierB = User::factory()->cashier($branchB)->create();

    foreach ([$ownerA, $managerA, $cashierA] as $actor) {
        expect(Gate::forUser($actor)->allows('delete', $actor))->toBeFalse()
            ->and(Gate::forUser($actor)->allows('delete', $cashierA))->toBeFalse()
            ->and(Gate::forUser($actor)->allows('delete', $cashierB))->toBeFalse();
    }
});

it('AC8: allows shop_owner to deactivate and reactivate a cashier and purges remember_token and sessions on deactivation', function () {
    $tenantA = Tenant::factory()->create();
    $branchA = Branch::factory()->forTenant($tenantA)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $cashier = User::factory()->cashier($branchA)->create([
        'remember_token' => 'active-remember-token',
    ]);

    $sessionsTable = (string) config('session.table', 'sessions');

    DB::table($sessionsTable)->insert([
        [
            'id' => 'sess-cashier-1',
            'user_id' => $cashier->getKey(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PestTest',
            'payload' => base64_encode('test'),
            'last_activity' => now()->timestamp,
        ],
        [
            'id' => 'sess-owner-1',
            'user_id' => $ownerA->getKey(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PestTest',
            'payload' => base64_encode('test'),
            'last_activity' => now()->timestamp,
        ],
    ]);

    $deactivated = (new DeactivateStaffUser)->execute($ownerA, $cashier);

    expect($deactivated->is_active)->toBeFalse()
        ->and($deactivated->remember_token)->toBeNull()
        ->and(DB::table($sessionsTable)->where('user_id', $cashier->getKey())->exists())->toBeFalse()
        ->and(DB::table($sessionsTable)->where('user_id', $ownerA->getKey())->exists())->toBeTrue();

    $reactivated = (new ActivateStaffUser)->execute($ownerA, $deactivated);

    expect($reactivated->is_active)->toBeTrue()
        ->and($reactivated->tenant_id)->toBe($tenantA->getKey())
        ->and($reactivated->branch_id)->toBe($branchA->getKey())
        ->and($reactivated->role)->toBe(UserRole::Cashier);
});

it('AC8: prevents a shop_owner from deactivating themselves even when another active owner exists', function () {
    $tenantA = Tenant::factory()->create();
    $owner1 = User::factory()->forTenant($tenantA)->owner()->create();
    User::factory()->forTenant($tenantA)->owner()->create();

    expect(Gate::forUser($owner1)->allows('deactivate', $owner1))->toBeFalse();

    expect(fn () => (new DeactivateStaffUser)->execute($owner1, $owner1))
        ->toThrow(AuthorizationException::class);

    expect($owner1->fresh()->is_active)->toBeTrue();
});

it('AC8: prevents demoting or deactivating the sole active shop_owner of a tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $branchA = Branch::factory()->forTenant($tenantA)->create();

    $soleOwner = User::factory()->forTenant($tenantA)->owner()->active()->create();
    // An inactive second owner in Tenant A and an active owner in Tenant B must not satisfy the invariant.
    User::factory()->forTenant($tenantA)->owner()->inactive()->create();
    User::factory()->forTenant($tenantB)->owner()->active()->create();

    expect(fn () => (new UpdateStaffUser)->execute($soleOwner, $soleOwner, [
        'name' => $soleOwner->name,
        'email' => $soleOwner->email,
        'role' => UserRole::Manager->value,
        'branch_id' => $branchA->getKey(),
    ]))->toThrow(ValidationException::class);

    expect(fn () => (new DeactivateStaffUser)->execute($soleOwner, $soleOwner))
        ->toThrow(AuthorizationException::class);

    $freshOwner = $soleOwner->fresh();
    expect($freshOwner->role)->toBe(UserRole::ShopOwner)
        ->and($freshOwner->is_active)->toBeTrue();
});

it('AC8: allows a second active shop_owner to deactivate or demote the first owner while preserving sole-owner invariant afterwards', function () {
    $tenantA = Tenant::factory()->create();
    $branchA = Branch::factory()->forTenant($tenantA)->create();

    $owner1 = User::factory()->forTenant($tenantA)->owner()->active()->create();
    $owner2 = User::factory()->forTenant($tenantA)->owner()->active()->create();

    $deactivatedOwner1 = (new DeactivateStaffUser)->execute($owner2, $owner1);

    expect($deactivatedOwner1->is_active)->toBeFalse()
        ->and($owner2->fresh()->is_active)->toBeTrue();

    // Now owner2 is the sole active shop_owner and cannot be demoted.
    expect(fn () => (new UpdateStaffUser)->execute($owner2, $owner2, [
        'name' => $owner2->name,
        'email' => $owner2->email,
        'role' => UserRole::Manager->value,
        'branch_id' => $branchA->getKey(),
    ]))->toThrow(ValidationException::class);

    // Reactivate owner1, then demote owner1 to manager using owner2.
    $reactivatedOwner1 = (new ActivateStaffUser)->execute($owner2, $deactivatedOwner1);
    $demotedOwner1 = (new UpdateStaffUser)->execute($owner2, $reactivatedOwner1, [
        'name' => $reactivatedOwner1->name,
        'email' => $reactivatedOwner1->email,
        'role' => UserRole::Manager->value,
        'branch_id' => $branchA->getKey(),
    ]);

    expect($demotedOwner1->role)->toBe(UserRole::Manager)
        ->and($demotedOwner1->branch_id)->toBe($branchA->getKey())
        ->and($demotedOwner1->is_active)->toBeTrue();
});
