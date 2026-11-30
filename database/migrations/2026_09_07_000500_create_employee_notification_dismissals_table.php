<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Employee self-service notification dismissals (mark-as-read).
     *
     * Additive only. Notifications themselves are DERIVED read-only from
     * existing attendance/payroll rows (no notification content is stored);
     * this table records only which derived alert keys an employee has
     * dismissed. Rows carry no amounts, no remarks, no government IDs, no
     * contact data — just the owning user and the opaque alert key.
     */
    public function up(): void
    {
        Schema::create('employee_notification_dismissals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('alert_key', 120);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'alert_key']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_notification_dismissals');
    }
};
