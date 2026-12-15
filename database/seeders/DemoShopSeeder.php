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
        $tenant = Tenant::query()
            ->where('name', 'Demo General Store')
            ->first();

        if ($tenant === null) {
            $tenant = new Tenant;
            $tenant->name = 'Demo General Store';
            $tenant->status = TenantStatus::Active;
            $tenant->save();
        }

        $branch = Branch::withoutTenantScope()
            ->where('tenant_id', $tenant->getKey())
            ->where('name', 'Main Branch')
            ->first();

        if ($branch === null) {
            $branch = new Branch;
            $branch->tenant_id = $tenant->getKey();
            $branch->name = 'Main Branch';
            $branch->address = 'Plot 12, Sample Market Road, Demo City';
            $branch->timezone = 'Asia/Karachi';
            $branch->receipt_header = 'Demo General Store — Main Branch';
            $branch->receipt_footer = 'Thank you for shopping with us!';
            $branch->is_active = true;
            $branch->save();
        }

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
