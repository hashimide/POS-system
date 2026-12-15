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
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name', 255);
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('parent_id');
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'parent_id'], 'categories_tenant_parent_foreign')
                ->references(['tenant_id', 'id'])
                ->on('categories')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE categories ADD CONSTRAINT categories_parent_not_self_check CHECK (parent_id IS NULL OR parent_id <> id)');
        DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_name_non_empty_check CHECK (btrim(name) <> '' AND name = btrim(name))");
        DB::statement('CREATE UNIQUE INDEX categories_tenant_root_lower_name_unique ON categories (tenant_id, lower(name)) WHERE parent_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX categories_tenant_parent_lower_name_unique ON categories (tenant_id, parent_id, lower(name)) WHERE parent_id IS NOT NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
