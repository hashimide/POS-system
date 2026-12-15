<?php

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC2: scopes Branch and User queries strictly to the active tenant when TenantContext is set', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create(['name' => 'A Main']);
    $branchB = Branch::factory()->forTenant($tenantB)->create(['name' => 'B Main']);

    $userA = User::factory()->cashier($branchA)->create();
    $userB = User::factory()->cashier($branchB)->create();

    app(TenantContext::class)->set($tenantA);

    expect(Branch::all()->pluck('id')->all())->toBe([$branchA->getKey()])
        ->and(Branch::find($branchB->getKey()))->toBeNull()
        ->and(User::all()->pluck('id')->all())->toBe([$userA->getKey()])
        ->and(User::find($userB->getKey()))->toBeNull()
        ->and(User::withoutTenantScope()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$userA->getKey(), $userB->getKey()])->sort()->values()->all());
});

it('AC2: auto-assigns tenant_id from TenantContext when creating a Branch without explicit tenant_id', function () {
    $tenantA = Tenant::factory()->create();
    app(TenantContext::class)->set($tenantA);

    $branch = Branch::create([
        'name' => 'Auto Scoped Branch',
        'timezone' => 'Asia/Karachi',
    ]);

    expect($branch->tenant_id)->toBe($tenantA->getKey())
        ->and(Branch::find($branch->getKey()))->not->toBeNull();
});

it('AC2: fails closed for Branch queries when TenantContext is unset and exposes withoutTenantScope escape hatch', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $context = app(TenantContext::class);
    $context->clear();

    expect($context->check())->toBeFalse()
        ->and($context->id())->toBeNull()
        ->and(Branch::query()->get())->toBeEmpty()
        ->and(Branch::find($branchA->getKey()))->toBeNull()
        ->and(Branch::withoutTenantScope()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$branchA->getKey(), $branchB->getKey()])->sort()->values()->all());

    expect(function (): void {
        DB::transaction(function (): void {
            Branch::create([
                'name' => 'Unscoped Orphan Branch',
                'timezone' => 'Asia/Karachi',
            ]);
        });
    })->toThrow(QueryException::class);
});

it('AC2: scopes queries inside TenantContext::runFor and restores prior context even when callback throws', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $context = app(TenantContext::class);
    $context->clear();

    $idsInsideFromUnset = $context->runFor($tenantB, fn (): array => Branch::all()->pluck('id')->all());

    expect($idsInsideFromUnset)->toBe([$branchB->getKey()])
        ->and($context->check())->toBeFalse()
        ->and($context->id())->toBeNull();

    $context->set($tenantA);

    $idsInsideFromA = $context->runFor($tenantB, fn (): array => Branch::all()->pluck('id')->all());

    expect($idsInsideFromA)->toBe([$branchB->getKey()])
        ->and($context->id())->toBe($tenantA->getKey())
        ->and(Branch::all()->pluck('id')->all())->toBe([$branchA->getKey()]);

    expect(function () use ($context, $tenantB): void {
        $context->runFor($tenantB, function (): never {
            throw new RuntimeException('Simulated failure inside tenant context');
        });
    })->toThrow(RuntimeException::class, 'Simulated failure inside tenant context');

    expect($context->id())->toBe($tenantA->getKey())
        ->and(Branch::all()->pluck('id')->all())->toBe([$branchA->getKey()]);
});

it('AC3: binds TenantContext during authenticated requests, clears it after response, and prevents cross-request leakage', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $userA = User::factory()->forTenant($tenantA)->owner()->create();
    $userB = User::factory()->forTenant($tenantB)->owner()->create();

    Route::middleware('web')->get('/_test/tenant-context-probe', function (TenantContext $tenantContext) {
        return response()->json([
            'checked' => $tenantContext->check(),
            'tenant_id' => $tenantContext->id(),
            'branch_ids' => Branch::query()->orderBy('id')->pluck('id')->all(),
            'user_ids' => User::query()->orderBy('id')->pluck('id')->all(),
        ]);
    });

    $context = app(TenantContext::class);

    $this->actingAs($userA)
        ->get('/dashboard')
        ->assertOk();

    expect($context->check())->toBeFalse()
        ->and($context->id())->toBeNull();

    $this->actingAs($userA)
        ->get('/_test/tenant-context-probe')
        ->assertOk()
        ->assertExactJson([
            'checked' => true,
            'tenant_id' => $tenantA->getKey(),
            'branch_ids' => [$branchA->getKey()],
            'user_ids' => [$userA->getKey()],
        ]);

    expect($context->check())->toBeFalse();

    $this->post('/logout')->assertRedirect('/');

    $this->get('/_test/tenant-context-probe')
        ->assertOk()
        ->assertExactJson([
            'checked' => false,
            'tenant_id' => null,
            'branch_ids' => [],
            'user_ids' => [$userA->getKey(), $userB->getKey()],
        ]);

    expect($context->check())->toBeFalse();

    $this->actingAs($userB)
        ->get('/_test/tenant-context-probe')
        ->assertOk()
        ->assertExactJson([
            'checked' => true,
            'tenant_id' => $tenantB->getKey(),
            'branch_ids' => [$branchB->getKey()],
            'user_ids' => [$userB->getKey()],
        ]);

    expect($context->check())->toBeFalse()
        ->and($context->id())->toBeNull();
});

it('AC3: clears TenantContext in finally even when a downstream route throws an exception', function () {
    $tenantA = Tenant::factory()->create();
    $userA = User::factory()->forTenant($tenantA)->owner()->create();

    Route::middleware('web')->get('/_test/tenant-context-boom', function (): never {
        throw new RuntimeException('Downstream failure');
    });

    $this->actingAs($userA)
        ->get('/_test/tenant-context-boom')
        ->assertStatus(500);

    expect(app(TenantContext::class)->check())->toBeFalse()
        ->and(app(TenantContext::class)->id())->toBeNull();
});
