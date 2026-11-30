<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PREDICTION PERFORMANCE & MANAGEMENT ACTION TRACKING — append-only action ledger.
     *
     * Additive only. No existing table is altered, no existing prediction is modified.
     * Each management decision (acknowledge, review, action, close) creates a new row.
     * Historical rows are never updated or deleted — full audit trail of human decisions.
     *
     * Architecture discovered (Phase 1):
     * - analytics_predictions is append-only, id PK, stores prediction_type, period_type, model_type,
     *   historical_* , prediction_* , predicted_value, model_metadata->horizon
     * - Targets map to HistoricalPayrollDatasetService fields: total_payroll_cost→payroll_cost etc.
     * - Predictions are immutable, so actions must reference prediction_id and remain append-only.
     */
    public function up(): void
    {
        Schema::create('analytics_prediction_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('analytics_prediction_id')->constrained('analytics_predictions')->cascadeOnDelete();
            $table->string('action_status', 20); // pending, acknowledged, under_review, action_taken, closed
            $table->string('action_type', 30)->nullable(); // monitor, review, cost_control, staffing_review, etc.
            $table->text('action_notes')->nullable();
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['analytics_prediction_id', 'action_status']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_prediction_actions');
    }
};
