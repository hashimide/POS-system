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
        Schema::create('variant_packs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('variant_id');
            $table->string('name', 255);
            $table->decimal('base_quantity', 12, 3);
            $table->bigInteger('price_paisa');
            $table->string('barcode', 128)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('variant_id');
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'variant_id'], 'variant_packs_tenant_variant_foreign')
                ->references(['tenant_id', 'id'])
                ->on('product_variants')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE variant_packs ADD CONSTRAINT variant_packs_name_non_empty_check CHECK (btrim(name) <> '' AND name = btrim(name))");
        DB::statement('ALTER TABLE variant_packs ADD CONSTRAINT variant_packs_base_quantity_check CHECK (base_quantity > 0)');
        DB::statement('ALTER TABLE variant_packs ADD CONSTRAINT variant_packs_price_paisa_check CHECK (price_paisa >= 0)');
        DB::statement("ALTER TABLE variant_packs ADD CONSTRAINT variant_packs_barcode_trimmed_check CHECK (barcode IS NULL OR (btrim(barcode) <> '' AND barcode = btrim(barcode)))");
        DB::statement('CREATE UNIQUE INDEX variant_packs_tenant_variant_lower_name_unique ON variant_packs (tenant_id, variant_id, lower(name))');
        DB::statement('CREATE UNIQUE INDEX variant_packs_tenant_lower_barcode_unique ON variant_packs (tenant_id, lower(barcode)) WHERE barcode IS NOT NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('variant_packs');
    }
};
