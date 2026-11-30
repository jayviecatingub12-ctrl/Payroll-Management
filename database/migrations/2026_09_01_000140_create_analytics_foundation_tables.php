<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Analytics and ML foundation (STEP 03 — schema only).
 *
 * - ml_predictions persists prediction history (fixes legacy issue: ML was
 *   retrained per request with no persistence). No model is trained here.
 * - financial_metrics is a CLEAN financial metric store. The legacy system
 *   wrongly treated payroll totals as gross revenue; payroll cost and
 *   revenue are separate metric_types here, enabling an honest
 *   Labor Cost % = Payroll Cost / Gross Revenue later. No metric values
 *   are inserted in this phase.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ml_models', function (Blueprint $table) {
            $table->id();
            $table->string('model_key', 100)->unique();
            $table->string('model_version', 50)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            // Metadata only — model artifacts (if any) live in controlled
            // file/object storage, never as serialized objects in the DB.
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('ml_predictions', function (Blueprint $table) {
            $table->id();
            // Loose reference to ml_models.model_key (no FK): prediction
            // history stays immutable even if the registry row changes.
            $table->string('model_key', 100);
            $table->string('model_version', 50)->nullable();
            $table->string('prediction_type', 60);
            $table->string('entity_type', 60)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('feature_snapshot');
            $table->json('prediction');
            $table->json('actual')->nullable();
            $table->json('evaluation_metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('model_key');
            $table->index('prediction_type');
            $table->index(['entity_type', 'entity_id']);
            $table->index('created_at');
        });

        Schema::create('financial_metrics', function (Blueprint $table) {
            $table->id();
            $table->date('metric_date');
            $table->string('metric_type', 60);
            $table->rawColumn('amount', 'DECIMAL(14,2) NOT NULL DEFAULT 0 CHECK (amount >= 0)');
            $table->string('unit', 20)->default('PHP');
            $table->string('source', 60)->default('manual');
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            // One value per metric type per source per day.
            $table->unique(['metric_date', 'metric_type', 'source']);
            $table->index('metric_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_metrics');
        Schema::dropIfExists('ml_predictions');
        Schema::dropIfExists('ml_models');
    }
};
