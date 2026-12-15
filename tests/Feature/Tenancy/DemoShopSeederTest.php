<?php

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;

it('AC10: runs db:seed idempotently twice and seeds 1 active demo shop, 1 Asia/Karachi branch, and 3 active .test staff accounts', function () {
    $this->artisan('db:seed')->assertSuccessful();
    $this->artisan('db:seed')->assertSuccessful();

    $tenants = Tenant::query()->get();
    $branches = Branch::withoutTenantScope()->get();
    $users = User::withoutTenantScope()->orderBy('id')->get();

    expect($tenants)->toHaveCount(1)
        ->and($branches)->toHaveCount(1)
        ->and($users)->toHaveCount(3);

    $tenant = $tenants->first();
    $branch = $branches->first();

    expect($tenant->name)->toBe('Demo General Store')
        ->and($tenant->status)->toBe(TenantStatus::Active)
        ->and($branch->tenant_id)->toBe($tenant->getKey())
        ->and($branch->name)->toBe('Main Branch')
        ->and($branch->timezone)->toBe('Asia/Karachi')
        ->and($branch->is_active)->toBeTrue()
        ->and($branch->receipt_header)->not->toBeEmpty()
        ->and($branch->receipt_footer)->not->toBeEmpty();

    $owner = $users->firstWhere('email', 'owner@demo.pos.test');
    $manager = $users->firstWhere('email', 'manager@demo.pos.test');
    $cashier = $users->firstWhere('email', 'cashier@demo.pos.test');

    expect($owner)->not->toBeNull()
        ->and($owner->tenant_id)->toBe($tenant->getKey())
        ->and($owner->role)->toBe(UserRole::ShopOwner)
        ->and($owner->branch_id)->toBeNull()
        ->and($owner->is_active)->toBeTrue()
        ->and($manager)->not->toBeNull()
        ->and($manager->tenant_id)->toBe($tenant->getKey())
        ->and($manager->role)->toBe(UserRole::Manager)
        ->and($manager->branch_id)->toBe($branch->getKey())
        ->and($manager->is_active)->toBeTrue()
        ->and($cashier)->not->toBeNull()
        ->and($cashier->tenant_id)->toBe($tenant->getKey())
        ->and($cashier->role)->toBe(UserRole::Cashier)
        ->and($cashier->branch_id)->toBe($branch->getKey())
        ->and($cashier->is_active)->toBeTrue();

    foreach ($users as $user) {
        expect($user->email)->toEndWith('.test');

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }
});

it('AC10: resolves all Phase 1 translation keys across en, ur-Latn, and ur locales with matching key sets', function (string $locale) {
    $keys = [
        'account_inactive',
        'tenant_suspended',
        'cannot_deactivate_self',
        'cannot_remove_last_owner',
        'invalid_branch_for_tenant',
        'branch_required_for_role',
    ];

    foreach ($keys as $key) {
        $translationKey = "messages.{$key}";
        $translated = __($translationKey, [], $locale);

        expect($translated)
            ->toBeString()
            ->not->toBeEmpty()
            ->not->toBe($translationKey);
    }

    $englishKeys = array_keys(require base_path('lang/en/messages.php'));
    $romanUrduKeys = array_keys(require base_path('lang/ur-Latn/messages.php'));
    $urduKeys = array_keys(require base_path('lang/ur/messages.php'));

    expect($romanUrduKeys)->toEqual($englishKeys)
        ->and($urduKeys)->toEqual($englishKeys);
})->with(['en', 'ur-Latn', 'ur']);
