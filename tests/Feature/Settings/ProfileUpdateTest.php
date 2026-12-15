<?php

namespace Tests\Feature\Settings;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/settings/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/settings/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/settings/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_profile_update_cannot_modify_tenant_role_branch_or_active_status()
    {
        $tenantA = Tenant::factory()->create();
        $branchA = Branch::factory()->forTenant($tenantA)->create();
        $tenantB = Tenant::factory()->create();
        $branchB = Branch::factory()->forTenant($tenantB)->create();

        $cashier = User::factory()->cashier($branchA)->create();

        $response = $this
            ->actingAs($cashier)
            ->patch('/settings/profile', [
                'name' => 'Updated Cashier',
                'email' => $cashier->email,
                'tenant_id' => $tenantB->getKey(),
                'branch_id' => $branchB->getKey(),
                'role' => UserRole::ShopOwner->value,
                'is_active' => false,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $cashier->refresh();

        $this->assertSame('Updated Cashier', $cashier->name);
        $this->assertSame($tenantA->getKey(), $cashier->tenant_id);
        $this->assertSame($branchA->getKey(), $cashier->branch_id);
        $this->assertSame(UserRole::Cashier, $cashier->role);
        $this->assertTrue($cashier->is_active);
    }

    public function test_self_service_account_deletion_is_disabled_and_does_not_delete_user()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/settings/profile', [
                'password' => 'password',
            ]);

        $this->assertContains($response->status(), [404, 405]);
        $this->assertFalse(Route::has('profile.destroy'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh());
    }
}
