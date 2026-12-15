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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('category_id');
            $table->string('code', 64);
            $table->string('name', 255);
            $table->string('name_ur', 255)->nullable();
            $table->boolean('track_stock')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('category_id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code']);
            $table->foreign(['tenant_id', 'category_id'], 'products_tenant_category_foreign')
                ->references(['tenant_id', 'id'])
                ->on('categories')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE products ADD CONSTRAINT products_code_normalized_check CHECK (btrim(code) <> '' AND code = upper(btrim(code)))");
        DB::statement("ALTER TABLE products ADD CONSTRAINT products_name_non_empty_check CHECK (btrim(name) <> '' AND name = btrim(name))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
