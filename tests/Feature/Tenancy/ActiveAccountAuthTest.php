<?php

use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC4: authenticates an active user of an active tenant on POST /login and redirects to dashboard', function () {
    $tenant = Tenant::factory()->active()->create();
    $user = User::factory()->forTenant($tenant)->owner()->active()->create();

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(route('dashboard', absolute: false));
});

it('AC4: rejects a deactivated user with valid credentials on POST /login and leaves them as a guest', function () {
    $tenant = Tenant::factory()->active()->create();
    $user = User::factory()->forTenant($tenant)->owner()->inactive()->create();

    $response = $this->from('/login')->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertGuest();
    $response->assertRedirect('/login')
        ->assertSessionHasErrors([
            'email' => __('messages.account_inactive'),
        ]);
});

it('AC4: rejects an active user of a suspended tenant with valid credentials on POST /login and leaves them as a guest', function () {
    $tenant = Tenant::factory()->suspended()->create();
    $user = User::factory()->forTenant($tenant)->owner()->active()->create();

    $response = $this->from('/login')->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertGuest();
    $response->assertRedirect('/login')
        ->assertSessionHasErrors([
            'email' => __('messages.tenant_suspended'),
        ]);
});

it('AC4: returns generic auth.failed for deactivated or suspended-tenant users when password is wrong', function () {
    $activeTenant = Tenant::factory()->active()->create();
    $inactiveUser = User::factory()->forTenant($activeTenant)->owner()->inactive()->create();

    $suspendedTenant = Tenant::factory()->suspended()->create();
    $suspendedTenantUser = User::factory()->forTenant($suspendedTenant)->owner()->active()->create();

    foreach ([$inactiveUser, $suspendedTenantUser] as $user) {
        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $response->assertRedirect('/login')
            ->assertSessionHasErrors([
                'email' => __('auth.failed'),
            ]);
    }
});

it('AC4: logs out, invalidates session, clears TenantContext, and redirects to login when an active user is deactivated mid-session', function () {
    $tenant = Tenant::factory()->active()->create();
    $user = User::factory()->forTenant($tenant)->owner()->active()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $previousSessionId = session()->getId();

    $user->is_active = false;
    $user->save();

    Auth::forgetGuards();

    $response = $this->get('/dashboard');

    $this->assertGuest();
    expect(app(TenantContext::class)->check())->toBeFalse()
        ->and(session()->getId())->not->toBe($previousSessionId);

    $response->assertRedirect(route('login', absolute: false))
        ->assertSessionHasErrors([
            'email' => __('messages.account_inactive'),
        ]);
});

it('AC4: logs out, invalidates session, clears TenantContext, and redirects to login when a tenant is suspended mid-session', function () {
    $tenant = Tenant::factory()->active()->create();
    $user = User::factory()->forTenant($tenant)->owner()->active()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $previousSessionId = session()->getId();

    $tenant->status = TenantStatus::Suspended;
    $tenant->save();

    Auth::forgetGuards();

    $response = $this->get('/dashboard');

    $this->assertGuest();
    expect(app(TenantContext::class)->check())->toBeFalse()
        ->and(session()->getId())->not->toBe($previousSessionId);

    $response->assertRedirect(route('login', absolute: false))
        ->assertSessionHasErrors([
            'email' => __('messages.tenant_suspended'),
        ]);
});
