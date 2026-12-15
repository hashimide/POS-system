<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id')->nullable()->after('id');
            $table->unsignedBigInteger('branch_id')->nullable()->after('tenant_id');
            $table->string('role', 32)->default('cashier')->after('password');
            $table->boolean('is_active')->default(true)->after('role');
        });

        if (DB::table('users')->whereNull('tenant_id')->exists()) {
            $now = now();
            $fallbackTenantId = DB::table('tenants')->insertGetId([
                'name' => 'Default Shop',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('users')
                ->whereNull('tenant_id')
                ->update([
                    'tenant_id' => $fallbackTenantId,
                    'role' => 'shop_owner',
                ]);
        }

        DB::statement('ALTER TABLE users ALTER COLUMN tenant_id SET NOT NULL');

        Schema::table('users', function (Blueprint $table) {
            $table->index('tenant_id');
            $table->index('branch_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'], 'users_tenant_branch_foreign')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('shop_owner', 'manager', 'cashier'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_branch_check CHECK (role = 'shop_owner' OR branch_id IS NOT NULL)");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_branch_check');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign('users_tenant_branch_foreign');
            $table->dropForeign(['tenant_id']);
            $table->dropIndex(['branch_id']);
            $table->dropIndex(['tenant_id']);
            $table->dropColumn(['tenant_id', 'branch_id', 'role', 'is_active']);
        });
    }
};
