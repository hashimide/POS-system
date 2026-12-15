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
        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('vendor_id');
            $table->string('grn_no', 64)->nullable();
            $table->string('vendor_invoice_no', 128)->nullable();
            $table->date('received_on');
            $table->string('status', 32)->default('draft');
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('branch_id');
            $table->index('vendor_id');
            $table->index('posted_by');
            $table->index(['tenant_id', 'branch_id', 'status'], 'goods_receipts_tenant_branch_status_index');
            $table->unique(['tenant_id', 'id']);

            $table->foreign(['tenant_id', 'branch_id'], 'goods_receipts_tenant_branch_foreign')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'vendor_id'], 'goods_receipts_tenant_vendor_foreign')
                ->references(['tenant_id', 'id'])
                ->on('vendors')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'posted_by'], 'goods_receipts_tenant_posted_by_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE goods_receipts ADD CONSTRAINT goods_receipts_status_check CHECK (status IN ('draft', 'posted'))");
        DB::statement("ALTER TABLE goods_receipts ADD CONSTRAINT goods_receipts_state_consistency_check CHECK ((status = 'draft' AND grn_no IS NULL AND posted_by IS NULL AND posted_at IS NULL) OR (status = 'posted' AND grn_no IS NOT NULL AND btrim(grn_no) <> '' AND grn_no = btrim(grn_no) AND posted_by IS NOT NULL AND posted_at IS NOT NULL))");
        DB::statement("ALTER TABLE goods_receipts ADD CONSTRAINT goods_receipts_vendor_invoice_no_trimmed_check CHECK (vendor_invoice_no IS NULL OR (btrim(vendor_invoice_no) <> '' AND vendor_invoice_no = btrim(vendor_invoice_no)))");
        DB::statement('CREATE UNIQUE INDEX goods_receipts_tenant_branch_grn_no_unique ON goods_receipts (tenant_id, branch_id, grn_no) WHERE grn_no IS NOT NULL');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_posted_goods_receipt_mutation()
            RETURNS trigger AS $$
            BEGIN
                IF OLD.status = 'posted' THEN
                    RAISE EXCEPTION 'Posted goods receipts are immutable.' USING ERRCODE = '55000';
                END IF;

                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER goods_receipts_prevent_posted_mutation
            BEFORE UPDATE OR DELETE ON goods_receipts
            FOR EACH ROW
            EXECUTE FUNCTION prevent_posted_goods_receipt_mutation();
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS goods_receipts_prevent_posted_mutation ON goods_receipts;');
        Schema::dropIfExists('goods_receipts');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_posted_goods_receipt_mutation();');
    }
};
