<?php

namespace Database\Seeders;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoShopSeeder extends Seeder
{
    /**
     * Seed a fictional demo shop, branch, and staff accounts idempotently.
     */
    public function run(): void
    {
        $tenant = Tenant::query()->firstOrCreate(
            ['name' => 'Demo General Store'],
            ['status' => TenantStatus::Active],
        );

        $branch = Branch::withoutTenantScope()->firstOrCreate(
            [
                'tenant_id' => $tenant->getKey(),
                'name' => 'Main Branch',
            ],
            [
                'address' => 'Plot 12, Sample Market Road, Demo City',
                'timezone' => 'Asia/Karachi',
                'receipt_header' => 'Demo General Store — Main Branch',
                'receipt_footer' => 'Thank you for shopping with us!',
                'is_active' => true,
            ],
        );

        $staffAccounts = [
            [
                'email' => 'owner@demo.pos.test',
                'name' => 'Demo Owner',
                'role' => UserRole::ShopOwner,
                'branch_id' => null,
            ],
            [
                'email' => 'manager@demo.pos.test',
                'name' => 'Demo Manager',
                'role' => UserRole::Manager,
                'branch_id' => $branch->getKey(),
            ],
            [
                'email' => 'cashier@demo.pos.test',
                'name' => 'Demo Cashier',
                'role' => UserRole::Cashier,
                'branch_id' => $branch->getKey(),
            ],
        ];

        foreach ($staffAccounts as $account) {
            $existing = User::withoutTenantScope()
                ->where('email', $account['email'])
                ->first();

            if ($existing !== null) {
                continue;
            }

            $user = new User;
            $user->tenant_id = $tenant->getKey();
            $user->branch_id = $account['branch_id'];
            $user->name = $account['name'];
            $user->email = $account['email'];
            $user->email_verified_at = now();
            $user->password = 'password';
            $user->role = $account['role'];
            $user->is_active = true;
            $user->save();
        }
    }
}
