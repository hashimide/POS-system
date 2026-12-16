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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('sale_id');
            $table->string('method', 32);
            $table->bigInteger('amount_paisa');
            $table->bigInteger('tendered_paisa');
            $table->bigInteger('change_paisa');
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('sale_id');
            $table->index(['tenant_id', 'sale_id', 'method'], 'payments_tenant_sale_method_index');

            $table->foreign(['tenant_id', 'sale_id'], 'payments_tenant_sale_foreign')
                ->references(['tenant_id', 'id'])
                ->on('sales')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN ('cash'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_paisa_check CHECK (amount_paisa >= 0)');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_tendered_paisa_check CHECK (tendered_paisa >= amount_paisa)');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_change_paisa_check CHECK (change_paisa >= 0 AND change_paisa = tendered_paisa - amount_paisa)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_payment_mutation()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Payments are immutable.' USING ERRCODE = '55000';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER payments_prevent_mutation
            BEFORE UPDATE OR DELETE ON payments
            FOR EACH ROW
            EXECUTE FUNCTION prevent_payment_mutation();

            CREATE OR REPLACE FUNCTION ensure_payment_shift_open()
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
                    RAISE EXCEPTION 'Payments cannot be added to a sale on a closed shift.' USING ERRCODE = '55000';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER payments_ensure_shift_open
            BEFORE INSERT ON payments
            FOR EACH ROW
            EXECUTE FUNCTION ensure_payment_shift_open();
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS payments_ensure_shift_open ON payments;');
        DB::unprepared('DROP TRIGGER IF EXISTS payments_prevent_mutation ON payments;');
        Schema::dropIfExists('payments');
        DB::unprepared('DROP FUNCTION IF EXISTS ensure_payment_shift_open();');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_payment_mutation();');
    }
};
