<?php

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

it('AC1: creates tenants, branches, and user tenancy columns in PostgreSQL', function () {
    expect(Schema::hasTable('tenants'))->toBeTrue()
        ->and(Schema::hasTable('branches'))->toBeTrue()
        ->and(Schema::hasColumns('tenants', ['id', 'name', 'status', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasColumns('branches', [
            'id',
            'tenant_id',
            'name',
            'address',
            'timezone',
            'receipt_header',
            'receipt_footer',
            'is_active',
            'created_at',
            'updated_at',
        ]))->toBeTrue()
        ->and(Schema::hasColumns('users', ['tenant_id', 'branch_id', 'role', 'is_active']))->toBeTrue();
});

it('AC1: allows two different tenants to each create a branch named Main Branch', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create(['name' => 'Main Branch']);
    $branchB = Branch::factory()->forTenant($tenantB)->create(['name' => 'Main Branch']);

    expect($branchA->name)->toBe('Main Branch')
        ->and($branchB->name)->toBe('Main Branch')
        ->and($branchA->tenant_id)->not->toBe($branchB->tenant_id);
});

it('AC1: rejects duplicate branch names within the same tenant at the database level', function () {
    $tenant = Tenant::factory()->create();
    Branch::factory()->forTenant($tenant)->create(['name' => 'Main Branch']);

    expect(function () use ($tenant): void {
        DB::transaction(function () use ($tenant): void {
            DB::table('branches')->insert([
                'tenant_id' => $tenant->getKey(),
                'name' => 'Main Branch',
                'timezone' => 'Asia/Karachi',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    expect(Branch::withoutTenantScope()->where('tenant_id', $tenant->getKey())->count())->toBe(1);
});

it('AC1: rejects inserting a manager or cashier with a null branch_id while allowing null branch_id for shop_owner', function () {
    $tenant = Tenant::factory()->create();

    $owner = User::factory()->forTenant($tenant)->owner()->create();
    expect($owner->branch_id)->toBeNull()
        ->and($owner->role)->toBe(UserRole::ShopOwner);

    foreach (['manager', 'cashier'] as $role) {
        expect(function () use ($tenant, $role): void {
            DB::transaction(function () use ($tenant, $role): void {
                DB::table('users')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'branch_id' => null,
                    'name' => "Branchless {$role}",
                    'email' => "branchless-{$role}@example.test",
                    'password' => Hash::make('password'),
                    'role' => $role,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        })->toThrow(QueryException::class);
    }

    expect(User::withoutTenantScope()->where('tenant_id', $tenant->getKey())->count())->toBe(1);
});

it('AC1: rejects invalid tenants.status and users.role values via PostgreSQL check constraints', function () {
    expect(function (): void {
        DB::transaction(function (): void {
            DB::table('tenants')->insert([
                'name' => 'Invalid Status Shop',
                'status' => 'deleted',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();

    expect(function () use ($tenant, $branch): void {
        DB::transaction(function () use ($tenant, $branch): void {
            DB::table('users')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'name' => 'Invalid Role User',
                'email' => 'invalid-role@example.test',
                'password' => Hash::make('password'),
                'role' => 'super_admin',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);
});

it('AC1: rejects assigning Tenant B branch_id to a Tenant A user via composite foreign key', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    expect(function () use ($tenantA, $branchB): void {
        DB::transaction(function () use ($tenantA, $branchB): void {
            DB::table('users')->insert([
                'tenant_id' => $tenantA->getKey(),
                'branch_id' => $branchB->getKey(),
                'name' => 'Cross Tenant Cashier',
                'email' => 'cross-tenant-insert@example.test',
                'password' => Hash::make('password'),
                'role' => UserRole::Cashier->value,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    $cashierA = User::factory()->cashier($branchA)->create();

    expect(function () use ($cashierA, $branchB): void {
        DB::transaction(function () use ($cashierA, $branchB): void {
            DB::table('users')
                ->where('id', $cashierA->getKey())
                ->update(['branch_id' => $branchB->getKey()]);
        });
    })->toThrow(QueryException::class);

    expect($cashierA->fresh()->branch_id)->toBe($branchA->getKey());
});

it('AC1: restricts deleting tenants or branches that still have dependent records', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    User::factory()->cashier($branch)->create();

    expect(function () use ($branch): void {
        DB::transaction(function () use ($branch): void {
            DB::table('branches')->where('id', $branch->getKey())->delete();
        });
    })->toThrow(QueryException::class);

    expect(function () use ($tenant): void {
        DB::transaction(function () use ($tenant): void {
            DB::table('tenants')->where('id', $tenant->getKey())->delete();
        });
    })->toThrow(QueryException::class);
});

it('AC5: builds an active shop_owner on a new active tenant when User::factory()->create() is called with zero arguments', function () {
    $user = User::factory()->create();

    expect($user->tenant)->not->toBeNull()
        ->and($user->tenant->status)->toBe(TenantStatus::Active)
        ->and($user->role)->toBe(UserRole::ShopOwner)
        ->and($user->branch_id)->toBeNull()
        ->and($user->is_active)->toBeTrue();
});
