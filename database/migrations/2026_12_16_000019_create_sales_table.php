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
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('shift_id');
            $table->unsignedBigInteger('user_id');
            $table->string('receipt_no', 32);
            $table->bigInteger('subtotal_paisa');
            $table->bigInteger('discount_paisa');
            $table->bigInteger('tax_paisa')->default(0);
            $table->bigInteger('rounding_paisa')->default(0);
            $table->bigInteger('total_paisa');
            $table->string('idempotency_key', 128);
            $table->char('request_fingerprint', 64);
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('branch_id');
            $table->index('shift_id');
            $table->index('user_id');
            $table->index(['tenant_id', 'branch_id', 'created_at'], 'sales_tenant_branch_created_at_index');
            $table->index(['tenant_id', 'shift_id', 'created_at'], 'sales_tenant_shift_created_at_index');
            $table->index(['tenant_id', 'user_id', 'created_at'], 'sales_tenant_user_created_at_index');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'branch_id', 'receipt_no'], 'sales_tenant_branch_receipt_no_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'sales_tenant_idempotency_key_unique');

            $table->foreign(['tenant_id', 'branch_id'], 'sales_tenant_branch_foreign')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id', 'shift_id'], 'sales_tenant_branch_shift_foreign')
                ->references(['tenant_id', 'branch_id', 'id'])
                ->on('shifts')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'user_id'], 'sales_tenant_user_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_receipt_no_trimmed_check CHECK (btrim(receipt_no) <> '' AND receipt_no = btrim(receipt_no))");
        DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_idempotency_key_trimmed_check CHECK (btrim(idempotency_key) <> '' AND idempotency_key = btrim(idempotency_key))");
        DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_request_fingerprint_hex_check CHECK (request_fingerprint ~ '^[0-9a-f]{64}$')");
        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_subtotal_paisa_check CHECK (subtotal_paisa >= 0)');
        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_discount_paisa_check CHECK (discount_paisa >= 0 AND discount_paisa <= subtotal_paisa)');
        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_tax_paisa_check CHECK (tax_paisa >= 0)');
        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_total_paisa_check CHECK (total_paisa >= 0 AND total_paisa = subtotal_paisa - discount_paisa + tax_paisa + rounding_paisa)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_sale_mutation()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Sales are immutable.' USING ERRCODE = '55000';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER sales_prevent_mutation
            BEFORE UPDATE OR DELETE ON sales
            FOR EACH ROW
            EXECUTE FUNCTION prevent_sale_mutation();

            CREATE OR REPLACE FUNCTION ensure_sale_shift_open()
            RETURNS trigger AS $$
            DECLARE
                parent_closed_at timestamp;
            BEGIN
                SELECT closed_at
                INTO parent_closed_at
                FROM shifts
                WHERE tenant_id = NEW.tenant_id
                  AND branch_id = NEW.branch_id
                  AND id = NEW.shift_id
                FOR SHARE;

                IF NOT FOUND THEN
                    RETURN NEW;
                END IF;

                IF parent_closed_at IS NOT NULL THEN
                    RAISE EXCEPTION 'Sales cannot be recorded on a closed shift.' USING ERRCODE = '55000';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER sales_ensure_shift_open
            BEFORE INSERT ON sales
            FOR EACH ROW
            EXECUTE FUNCTION ensure_sale_shift_open();
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS sales_ensure_shift_open ON sales;');
        DB::unprepared('DROP TRIGGER IF EXISTS sales_prevent_mutation ON sales;');
        Schema::dropIfExists('sales');
        DB::unprepared('DROP FUNCTION IF EXISTS ensure_sale_shift_open();');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_sale_mutation();');
    }
};
