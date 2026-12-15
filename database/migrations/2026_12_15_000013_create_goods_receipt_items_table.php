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
        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('goods_receipt_id');
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('variant_pack_id');
            $table->decimal('quantity', 12, 3);
            $table->decimal('base_quantity_per_pack', 12, 3);
            $table->decimal('unit_cost', 14, 4);
            $table->bigInteger('line_total_paisa');
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('goods_receipt_id');
            $table->index('variant_id');
            $table->index('variant_pack_id');

            $table->foreign(['tenant_id', 'goods_receipt_id'], 'goods_receipt_items_tenant_receipt_foreign')
                ->references(['tenant_id', 'id'])
                ->on('goods_receipts')
                ->cascadeOnDelete();
            $table->foreign(['tenant_id', 'variant_id'], 'goods_receipt_items_tenant_variant_foreign')
                ->references(['tenant_id', 'id'])
                ->on('product_variants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'variant_id', 'variant_pack_id'], 'goods_receipt_items_tenant_variant_pack_foreign')
                ->references(['tenant_id', 'variant_id', 'id'])
                ->on('variant_packs')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE goods_receipt_items ADD CONSTRAINT goods_receipt_items_quantity_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE goods_receipt_items ADD CONSTRAINT goods_receipt_items_base_quantity_per_pack_check CHECK (base_quantity_per_pack > 0)');
        DB::statement('ALTER TABLE goods_receipt_items ADD CONSTRAINT goods_receipt_items_unit_cost_check CHECK (unit_cost >= 0)');
        DB::statement('ALTER TABLE goods_receipt_items ADD CONSTRAINT goods_receipt_items_line_total_paisa_check CHECK (line_total_paisa >= 0)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_posted_goods_receipt_item_mutation()
            RETURNS trigger AS $$
            DECLARE
                parent_status varchar(32);
                first_id bigint;
                second_id bigint;
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    SELECT status
                    INTO parent_status
                    FROM goods_receipts
                    WHERE id = NEW.goods_receipt_id
                    FOR SHARE;

                    IF parent_status = 'posted' THEN
                        RAISE EXCEPTION 'Items of a posted goods receipt are immutable.' USING ERRCODE = '55000';
                    END IF;

                    RETURN NEW;
                END IF;

                IF TG_OP = 'DELETE' THEN
                    SELECT status
                    INTO parent_status
                    FROM goods_receipts
                    WHERE id = OLD.goods_receipt_id
                    FOR SHARE;

                    IF parent_status = 'posted' THEN
                        RAISE EXCEPTION 'Items of a posted goods receipt are immutable.' USING ERRCODE = '55000';
                    END IF;

                    RETURN OLD;
                END IF;

                IF OLD.goods_receipt_id = NEW.goods_receipt_id THEN
                    SELECT status
                    INTO parent_status
                    FROM goods_receipts
                    WHERE id = NEW.goods_receipt_id
                    FOR SHARE;

                    IF parent_status = 'posted' THEN
                        RAISE EXCEPTION 'Items of a posted goods receipt are immutable.' USING ERRCODE = '55000';
                    END IF;
                ELSE
                    first_id := LEAST(OLD.goods_receipt_id, NEW.goods_receipt_id);
                    second_id := GREATEST(OLD.goods_receipt_id, NEW.goods_receipt_id);

                    SELECT status
                    INTO parent_status
                    FROM goods_receipts
                    WHERE id = first_id
                    FOR SHARE;

                    IF parent_status = 'posted' THEN
                        RAISE EXCEPTION 'Items of a posted goods receipt are immutable.' USING ERRCODE = '55000';
                    END IF;

                    SELECT status
                    INTO parent_status
                    FROM goods_receipts
                    WHERE id = second_id
                    FOR SHARE;

                    IF parent_status = 'posted' THEN
                        RAISE EXCEPTION 'Items of a posted goods receipt are immutable.' USING ERRCODE = '55000';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER goods_receipt_items_prevent_posted_mutation
            BEFORE INSERT OR UPDATE OR DELETE ON goods_receipt_items
            FOR EACH ROW
            EXECUTE FUNCTION prevent_posted_goods_receipt_item_mutation();
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS goods_receipt_items_prevent_posted_mutation ON goods_receipt_items;');
        Schema::dropIfExists('goods_receipt_items');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_posted_goods_receipt_item_mutation();');
    }
};
