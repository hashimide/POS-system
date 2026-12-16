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
        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('variant_pack_id');
            $table->string('product_name', 255);
            $table->string('variant_name', 255);
            $table->string('pack_name', 255);
            $table->decimal('base_quantity_per_pack', 12, 3);
            $table->decimal('quantity', 12, 3);
            $table->bigInteger('unit_price_paisa');
            $table->decimal('unit_cost', 14, 4);
            $table->bigInteger('discount_paisa')->default(0);
            $table->bigInteger('tax_paisa')->default(0);
            $table->bigInteger('line_total_paisa');
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('sale_id');
            $table->index('variant_id');
            $table->index('variant_pack_id');
            $table->index(['tenant_id', 'sale_id', 'id'], 'sale_items_tenant_sale_id_index');

            $table->foreign(['tenant_id', 'sale_id'], 'sale_items_tenant_sale_foreign')
                ->references(['tenant_id', 'id'])
                ->on('sales')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'variant_id'], 'sale_items_tenant_variant_foreign')
                ->references(['tenant_id', 'id'])
                ->on('product_variants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'variant_id', 'variant_pack_id'], 'sale_items_tenant_variant_pack_foreign')
                ->references(['tenant_id', 'variant_id', 'id'])
                ->on('variant_packs')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE sale_items ADD CONSTRAINT sale_items_product_name_trimmed_check CHECK (btrim(product_name) <> '' AND product_name = btrim(product_name))");
        DB::statement("ALTER TABLE sale_items ADD CONSTRAINT sale_items_variant_name_trimmed_check CHECK (btrim(variant_name) <> '' AND variant_name = btrim(variant_name))");
        DB::statement("ALTER TABLE sale_items ADD CONSTRAINT sale_items_pack_name_trimmed_check CHECK (btrim(pack_name) <> '' AND pack_name = btrim(pack_name))");
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_base_quantity_per_pack_check CHECK (base_quantity_per_pack > 0)');
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_quantity_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_unit_price_paisa_check CHECK (unit_price_paisa >= 0)');
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_unit_cost_check CHECK (unit_cost >= 0)');
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_discount_paisa_check CHECK (discount_paisa >= 0)');
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_tax_paisa_check CHECK (tax_paisa >= 0)');
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_line_total_paisa_check CHECK (line_total_paisa >= 0)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_sale_item_mutation()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Sale items are immutable.' USING ERRCODE = '55000';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER sale_items_prevent_mutation
            BEFORE UPDATE OR DELETE ON sale_items
            FOR EACH ROW
            EXECUTE FUNCTION prevent_sale_item_mutation();

            CREATE OR REPLACE FUNCTION ensure_sale_item_shift_open()
            RETURNS trigger AS $$
            DECLARE
                parent_closed_at timestamp;
            BEGIN
                SELECT sh.closed_at
                INTO parent_closed_at
                FROM sales s
                JOIN shifts sh
                  ON sh.tenant_id = s.tenant_id
                 AND sh.branch_id = s.branch_id
                 AND sh.id = s.shift_id
                WHERE s.tenant_id = NEW.tenant_id
                  AND s.id = NEW.sale_id
                FOR SHARE OF sh;

                IF NOT FOUND THEN
                    RETURN NEW;
                END IF;

                IF parent_closed_at IS NOT NULL THEN
                    RAISE EXCEPTION 'Sale items cannot be added to a sale on a closed shift.' USING ERRCODE = '55000';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER sale_items_ensure_shift_open
            BEFORE INSERT ON sale_items
            FOR EACH ROW
            EXECUTE FUNCTION ensure_sale_item_shift_open();
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS sale_items_ensure_shift_open ON sale_items;');
        DB::unprepared('DROP TRIGGER IF EXISTS sale_items_prevent_mutation ON sale_items;');
        Schema::dropIfExists('sale_items');
        DB::unprepared('DROP FUNCTION IF EXISTS ensure_sale_item_shift_open();');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_sale_item_mutation();');
    }
};
