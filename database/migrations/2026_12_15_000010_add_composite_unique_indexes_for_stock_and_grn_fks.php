<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unique(['tenant_id', 'id'], 'users_tenant_id_id_unique');
        });

        Schema::table('variant_packs', function (Blueprint $table) {
            $table->unique(['tenant_id', 'variant_id', 'id'], 'variant_packs_tenant_variant_id_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('variant_packs', function (Blueprint $table) {
            $table->dropUnique('variant_packs_tenant_variant_id_unique');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_tenant_id_id_unique');
        });
    }
};
