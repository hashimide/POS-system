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
        Schema::create('document_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->string('type', 32);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('branch_id');
            $table->unique(['tenant_id', 'branch_id', 'type'], 'document_counters_tenant_branch_type_unique');
            $table->foreign(['tenant_id', 'branch_id'], 'document_counters_tenant_branch_foreign')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
        });

        DB::statement("ALTER TABLE document_counters ADD CONSTRAINT document_counters_type_check CHECK (type IN ('grn', 'receipt'))");
        DB::statement('ALTER TABLE document_counters ADD CONSTRAINT document_counters_last_number_check CHECK (last_number >= 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_counters');
    }
};
