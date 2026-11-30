<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PAYROLL ANOMALY DETECTION (Phase 1 thesis feature) — single ledger.
     *
     * ADDITIVE ONLY: no existing table is altered. One row per (payroll
     * run, payroll record, detector) triple storing the Isolation Forest
     * outcome (score, label, explainable evidence, review metadata).
     * Re-scans update the score/label in place (idempotent) and never
     * duplicate rows thanks to the unique triple constraint.
     *
     * No sample/fake rows are inserted here — rows are created only by
     * real scans over released payroll history.
     */
    public function up(): void
    {
        Schema::create('payroll_anomaly_detections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->restrictOnDelete();
            $table->foreignId('payroll_record_id')->nullable()->constrained('payroll_records')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('detector', 30); // e.g. isolation_forest (never threshold_rule)
            $table->json('feature_snapshot')->nullable(); // explainable evidence (amounts, ratios, medians)
            $table->decimal('anomaly_score', 10, 6);
            $table->string('label', 10); // anomaly|normal
            $table->json('configuration')->nullable(); // n_estimators, max_samples, contamination, random_state
            $table->string('review_status', 12)->default('detected'); // detected|reviewed|resolved|dismissed
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_remarks', 500)->nullable();
            $table->timestamp('detected_at')->useCurrent();
            $table->timestamps();

            $table->unique(['payroll_run_id', 'payroll_record_id', 'detector'], 'anomaly_run_record_detector_unique');
            $table->index(['payroll_run_id', 'label'], 'anomaly_run_label_index');
            $table->index(['detector', 'review_status'], 'anomaly_detector_review_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_anomaly_detections');
    }
};
