<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * MACHINE LEARNING FOUNDATION — Prediction storage (ADDITIVE ONLY).
     *
     * Append-only ledger of every payroll cost trend prediction generated.
     * No existing business table is altered. Historical predictions are never
     * deleted — the table is the audit trail of what was predicted, when, and
     * with what model/metadata. Sensitive training records are never stored
     * (only aggregate period-level metrics + model metadata).
     */
    public function up(): void
    {
        Schema::create('analytics_predictions', function (Blueprint $table) {
            $table->id();
            $table->string('prediction_type', 50); // e.g. payroll_cost, gross, net, overtime, deductions
            $table->string('model_type', 50); // e.g. Random Forest
            $table->string('period_type', 10); // week|month|year (ReportingPeriod::TYPES)
            $table->date('historical_period_start');
            $table->date('historical_period_end');
            $table->string('prediction_period_label', 50)->nullable(); // human label like "Feb 2026" or "Wk Feb 3-9"
            $table->date('prediction_period_start');
            $table->date('prediction_period_end');
            $table->decimal('predicted_value', 14, 2);
            $table->decimal('confidence_lower', 14, 2)->nullable();
            $table->decimal('confidence_upper', 14, 2)->nullable();
            $table->unsignedInteger('historical_observations');
            $table->json('model_metadata')->nullable(); // algorithm, features, training_timestamp, metrics, etc.
            $table->timestamp('created_at')->useCurrent();

            $table->index(['prediction_type', 'period_type']);
            $table->index('prediction_period_start');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_predictions');
    }
};
