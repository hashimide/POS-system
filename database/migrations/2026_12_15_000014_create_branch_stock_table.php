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
        Schema::create('branch_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('quantity', 12, 3)->default(0);
            $table->decimal('average_cost', 14, 4)->default(0);
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('branch_id');
            $table->index('variant_id');
            $table->index(['tenant_id', 'branch_id'], 'branch_stock_tenant_branch_index');
            $table->unique(['tenant_id', 'branch_id', 'variant_id'], 'branch_stock_tenant_branch_variant_unique');

            $table->foreign(['tenant_id', 'branch_id'], 'branch_stock_tenant_branch_foreign')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'variant_id'], 'branch_stock_tenant_variant_foreign')
                ->references(['tenant_id', 'id'])
                ->on('product_variants')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE branch_stock ADD CONSTRAINT branch_stock_quantity_check CHECK (quantity >= 0)');
        DB::statement('ALTER TABLE branch_stock ADD CONSTRAINT branch_stock_average_cost_check CHECK (average_cost >= 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('branch_stock');
    }
};
