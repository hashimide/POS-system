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
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->bigInteger('opening_cash_paisa');
            $table->bigInteger('expected_cash_paisa')->nullable();
            $table->bigInteger('counted_cash_paisa')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('branch_id');
            $table->index('user_id');
            $table->index('closed_by');
            $table->index(['tenant_id', 'branch_id', 'opened_at'], 'shifts_tenant_branch_opened_at_index');
            $table->index(['tenant_id', 'user_id', 'opened_at'], 'shifts_tenant_user_opened_at_index');
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'branch_id', 'id'], 'shifts_tenant_branch_id_unique');

            $table->foreign(['tenant_id', 'branch_id'], 'shifts_tenant_branch_foreign')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'user_id'], 'shifts_tenant_user_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'closed_by'], 'shifts_tenant_closed_by_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE shifts ADD CONSTRAINT shifts_opening_cash_paisa_check CHECK (opening_cash_paisa >= 0)');
        DB::statement('ALTER TABLE shifts ADD CONSTRAINT shifts_counted_cash_paisa_check CHECK (counted_cash_paisa IS NULL OR counted_cash_paisa >= 0)');
        DB::statement("ALTER TABLE shifts ADD CONSTRAINT shifts_note_trimmed_check CHECK (note IS NULL OR (btrim(note) <> '' AND note = btrim(note)))");
        DB::statement('ALTER TABLE shifts ADD CONSTRAINT shifts_state_consistency_check CHECK ((closed_at IS NULL AND closed_by IS NULL AND expected_cash_paisa IS NULL AND counted_cash_paisa IS NULL) OR (closed_at IS NOT NULL AND closed_by IS NOT NULL AND expected_cash_paisa IS NOT NULL AND counted_cash_paisa IS NOT NULL AND closed_at >= opened_at))');
        DB::statement('CREATE UNIQUE INDEX shifts_one_open_per_user_unique ON shifts (tenant_id, user_id) WHERE closed_at IS NULL');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_invalid_shift_mutation()
            RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Shifts cannot be deleted.' USING ERRCODE = '55000';
                END IF;

                IF OLD.closed_at IS NOT NULL THEN
                    RAISE EXCEPTION 'Closed shifts are immutable.' USING ERRCODE = '55000';
                END IF;

                IF NEW.id IS DISTINCT FROM OLD.id
                    OR NEW.tenant_id IS DISTINCT FROM OLD.tenant_id
                    OR NEW.branch_id IS DISTINCT FROM OLD.branch_id
                    OR NEW.user_id IS DISTINCT FROM OLD.user_id
                    OR NEW.opened_at IS DISTINCT FROM OLD.opened_at
                    OR NEW.opening_cash_paisa IS DISTINCT FROM OLD.opening_cash_paisa THEN
                    RAISE EXCEPTION 'Core shift fields are immutable.' USING ERRCODE = '55000';
                END IF;

                IF NEW.closed_at IS NULL THEN
                    RAISE EXCEPTION 'Open shifts can only be updated to close.' USING ERRCODE = '55000';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER shifts_prevent_invalid_mutation
            BEFORE UPDATE OR DELETE ON shifts
            FOR EACH ROW
            EXECUTE FUNCTION prevent_invalid_shift_mutation();
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS shifts_prevent_invalid_mutation ON shifts;');
        Schema::dropIfExists('shifts');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_invalid_shift_mutation();');
    }
};
