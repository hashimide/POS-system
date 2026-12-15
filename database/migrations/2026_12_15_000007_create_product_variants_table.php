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
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('unit_id');
            $table->string('name', 255);
            $table->decimal('reorder_level', 12, 3)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('product_id');
            $table->index('unit_id');
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'product_id'], 'product_variants_tenant_product_foreign')
                ->references(['tenant_id', 'id'])
                ->on('products')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'unit_id'], 'product_variants_tenant_unit_foreign')
                ->references(['tenant_id', 'id'])
                ->on('units')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE product_variants ADD CONSTRAINT product_variants_name_non_empty_check CHECK (btrim(name) <> '' AND name = btrim(name))");
        DB::statement('ALTER TABLE product_variants ADD CONSTRAINT product_variants_reorder_level_check CHECK (reorder_level >= 0)');
        DB::statement('CREATE UNIQUE INDEX product_variants_tenant_product_lower_name_unique ON product_variants (tenant_id, product_id, lower(name))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};
