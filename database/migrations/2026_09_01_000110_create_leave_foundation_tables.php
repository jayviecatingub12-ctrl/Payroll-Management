<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leave foundation (STEP 03 — schema only).
 *
 * Gives the future analytics real underlying leave data (legacy referenced
 * leave utilization without reliable tables). used_days is tracked; the
 * remaining balance is derived, not stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->boolean('is_paid')->default(true);
            $table->rawColumn('default_entitlement_days', 'DECIMAL(5,2) NULL CHECK (default_entitlement_days IS NULL OR default_entitlement_days >= 0)')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) use ($isSqlite) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            $table->date('start_date');
            $table->rawColumn('end_date', $isSqlite
                ? 'DATE NOT NULL CHECK (end_date >= start_date)'
                : 'DATE NOT NULL');
            $table->rawColumn('days', 'DECIMAL(5,2) NOT NULL DEFAULT 0 CHECK (days >= 0)');
            $table->string('reason', 200)->nullable();
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','approved','rejected','cancelled','taken'))");
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('decision_remarks')->nullable();
            $table->timestamps();

            $table->index('employee_id');
            $table->index('leave_type_id');
            $table->index('status');
            $table->index('start_date');
        });

        Schema::create('leave_balances', function (Blueprint $table) use ($isSqlite) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            $table->date('period_start');
            $table->rawColumn('period_end', $isSqlite
                ? 'DATE NOT NULL CHECK (period_end >= period_start)'
                : 'DATE NOT NULL');
            $table->rawColumn('entitled_days', 'DECIMAL(5,2) NOT NULL DEFAULT 0 CHECK (entitled_days >= 0)');
            $table->rawColumn('used_days', 'DECIMAL(5,2) NOT NULL DEFAULT 0 CHECK (used_days >= 0)');
            $table->timestamps();

            $table->unique(['employee_id', 'leave_type_id', 'period_start']);
        });

        if (! $isSqlite) {
            DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT ck_leave_requests_end_date CHECK (end_date >= start_date)');
            DB::statement('ALTER TABLE leave_balances ADD CONSTRAINT ck_leave_balances_period_end CHECK (period_end >= period_start)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_balances');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_types');
    }
};