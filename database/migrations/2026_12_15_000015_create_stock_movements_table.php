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
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('variant_id');
            $table->string('type', 32);
            $table->decimal('quantity', 12, 3);
            $table->string('reference_type', 64)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('branch_id');
            $table->index('variant_id');
            $table->index('user_id');
            $table->index(['tenant_id', 'branch_id', 'variant_id', 'created_at'], 'stock_movements_ledger_lookup_index');
            $table->index(['tenant_id', 'reference_type', 'reference_id'], 'stock_movements_reference_index');

            $table->foreign(['tenant_id', 'branch_id'], 'stock_movements_tenant_branch_foreign')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'variant_id'], 'stock_movements_tenant_variant_foreign')
                ->references(['tenant_id', 'id'])
                ->on('product_variants')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'user_id'], 'stock_movements_tenant_user_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_check CHECK (type IN ('grn', 'adjustment', 'sale'))");
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_quantity_nonzero_check CHECK (quantity <> 0)');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_reference_pair_check CHECK ((reference_type IS NULL AND reference_id IS NULL) OR (reference_type IS NOT NULL AND btrim(reference_type) <> '' AND reference_type = btrim(reference_type) AND reference_id IS NOT NULL))");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_note_trimmed_check CHECK (note IS NULL OR (btrim(note) <> '' AND note = btrim(note)))");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_grn_rules_check CHECK (type <> 'grn' OR (quantity > 0 AND reference_type = 'goods_receipt' AND reference_id IS NOT NULL))");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_adjustment_note_check CHECK (type <> 'adjustment' OR (note IS NOT NULL AND btrim(note) <> ''))");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_stock_movement_mutation()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Stock movements are append-only and immutable.' USING ERRCODE = '55000';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER stock_movements_prevent_mutation
            BEFORE UPDATE OR DELETE ON stock_movements
            FOR EACH ROW
            EXECUTE FUNCTION prevent_stock_movement_mutation();
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS stock_movements_prevent_mutation ON stock_movements;');
        Schema::dropIfExists('stock_movements');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_stock_movement_mutation();');
    }
};
