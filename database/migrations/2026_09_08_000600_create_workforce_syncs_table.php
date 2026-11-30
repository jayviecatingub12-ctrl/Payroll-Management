<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Workforce sync ledger (idempotency + status for the external
     * Workforce Management System).
     *
     * Additive only. One row per accepted sync_reference: repeats of the
     * same reference replay the stored outcome instead of touching
     * attendance again. References only identity + linkage metadata — no
     * tokens, no credentials, no salary data.
     */
    public function up(): void
    {
        Schema::create('workforce_syncs', function (Blueprint $table) {
            $table->id();
            $table->string('sync_reference', 100)->unique();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('action', 20);
            $table->foreignId('attendance_record_id')->nullable()->constrained('attendance_records')->nullOnDelete();
            $table->boolean('duplicate')->default(false);
            $table->timestamps();

            $table->index('employee_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workforce_syncs');
    }
};
