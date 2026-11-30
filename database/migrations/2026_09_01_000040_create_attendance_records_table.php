<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance foundation (STEP 03 — schema only).
 *
 * Separated hour buckets (overtime, night differential, regular/special
 * holiday) directly support future premium-pay rules, which the legacy
 * attendance table could not express.
 *
 * Uniqueness decision: UNIQUE(employee_id, work_date, duty_code).
 * duty_code is NOT NULL with default 'REG' so the unique index is
 * deterministic on both SQLite and PostgreSQL (partial/nullable unique
 * indexes are not portable across both engines). A future split-shift
 * duty code can be added without redesign.
 */
return new class extends Migration
{
    private function hours(string $column): string
    {
        return "DECIMAL(5,2) NOT NULL DEFAULT 0 CHECK ({$column} >= 0)";
    }

    public function up(): void
    {
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('work_date');
            $table->string('duty_code', 30)->default('REG');
            $table->timestamp('time_in')->nullable();
            $table->timestamp('time_out')->nullable();
            $table->rawColumn('attendance_status', "VARCHAR(20) NOT NULL DEFAULT 'present' CHECK (attendance_status IN ('present','late','absent','on_leave','rest_day','holiday','incomplete'))");
            $table->rawColumn('regular_hours', $this->hours('regular_hours'));
            $table->rawColumn('overtime_hours', $this->hours('overtime_hours'));
            $table->rawColumn('night_differential_hours', $this->hours('night_differential_hours'));
            $table->rawColumn('holiday_hours', $this->hours('holiday_hours'));
            $table->rawColumn('special_holiday_hours', $this->hours('special_holiday_hours'));
            $table->rawColumn('late_minutes', 'SMALLINT NOT NULL DEFAULT 0 CHECK (late_minutes >= 0)');
            $table->rawColumn('undertime_minutes', 'SMALLINT NOT NULL DEFAULT 0 CHECK (undertime_minutes >= 0)');
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'work_date', 'duty_code']);
            $table->index('work_date');
            $table->index('attendance_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
    }
};
