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
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name', 100);
            $table->boolean('allows_decimal')->default(false);
            $table->timestamps();

            $table->index('tenant_id');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code']);
        });

        DB::statement("ALTER TABLE units ADD CONSTRAINT units_code_normalized_check CHECK (btrim(code) <> '' AND code = lower(btrim(code)))");
        DB::statement("ALTER TABLE units ADD CONSTRAINT units_name_non_empty_check CHECK (btrim(name) <> '' AND name = btrim(name))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
