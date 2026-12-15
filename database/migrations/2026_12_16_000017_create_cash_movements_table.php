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
        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('shift_id');
            $table->string('direction', 16);
            $table->bigInteger('amount_paisa');
            $table->text('reason');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('shift_id');
            $table->index('user_id');
            $table->index(['tenant_id', 'shift_id', 'created_at'], 'cash_movements_tenant_shift_created_at_index');

            $table->foreign(['tenant_id', 'shift_id'], 'cash_movements_tenant_shift_foreign')
                ->references(['tenant_id', 'id'])
                ->on('shifts')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'user_id'], 'cash_movements_tenant_user_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_direction_check CHECK (direction IN ('in', 'out'))");
        DB::statement('ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_amount_paisa_check CHECK (amount_paisa > 0)');
        DB::statement("ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_reason_trimmed_check CHECK (btrim(reason) <> '' AND reason = btrim(reason))");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_cash_movement_mutation()
            RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Cash movements are append-only and immutable.' USING ERRCODE = '55000';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER cash_movements_prevent_mutation
            BEFORE UPDATE OR DELETE ON cash_movements
            FOR EACH ROW
            EXECUTE FUNCTION prevent_cash_movement_mutation();

            CREATE OR REPLACE FUNCTION ensure_cash_movement_shift_open()
            RETURNS trigger AS $$
            DECLARE
                parent_closed_at timestamp;
            BEGIN
                SELECT closed_at
                INTO parent_closed_at
                FROM shifts
                WHERE tenant_id = NEW.tenant_id
                  AND id = NEW.shift_id
                FOR SHARE;

                IF NOT FOUND THEN
                    RETURN NEW;
                END IF;

                IF parent_closed_at IS NOT NULL THEN
                    RAISE EXCEPTION 'Cash movements cannot be recorded on a closed shift.' USING ERRCODE = '55000';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER cash_movements_ensure_shift_open
            BEFORE INSERT ON cash_movements
            FOR EACH ROW
            EXECUTE FUNCTION ensure_cash_movement_shift_open();
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS cash_movements_ensure_shift_open ON cash_movements;');
        DB::unprepared('DROP TRIGGER IF EXISTS cash_movements_prevent_mutation ON cash_movements;');
        Schema::dropIfExists('cash_movements');
        DB::unprepared('DROP FUNCTION IF EXISTS ensure_cash_movement_shift_open();');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_cash_movement_mutation();');
    }
};
