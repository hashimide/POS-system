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
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedInteger('cashier_max_discount_bps')->default(500);
        });

        DB::statement('ALTER TABLE tenants ADD CONSTRAINT tenants_cashier_max_discount_bps_check CHECK (cashier_max_discount_bps >= 0 AND cashier_max_discount_bps <= 10000)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE tenants DROP CONSTRAINT IF EXISTS tenants_cashier_max_discount_bps_check');

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('cashier_max_discount_bps');
        });
    }
};
