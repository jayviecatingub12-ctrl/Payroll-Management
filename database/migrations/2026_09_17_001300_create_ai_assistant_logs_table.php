<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * GEMINI AI ASSISTANCE (Phase 3.2 thesis feature) — audit ledger.
     *
     * ADDITIVE ONLY: no existing table is altered. Append-only by schema
     * (created_at only, no updated_at): one fingerprint row per Gemini
     * generation attempt — user, module/context, model, SHA-256 context
     * and prompt hashes, bounded response excerpt, outcome status.
     *
     * The full prompt, raw context, API keys, secrets and PII are never
     * stored here. No rows are seeded — rows are created only by real
     * generation attempts through GeminiAssistantService.
     */
    public function up(): void
    {
        Schema::create('ai_assistant_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('module', 60);
            $table->string('context', 60);
            $table->string('model', 60);
            $table->char('context_hash', 64);
            $table->char('prompt_hash', 64);
            $table->string('response_excerpt', 2000)->nullable();
            $table->string('status', 20);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['module', 'context'], 'ai_logs_module_context_index');
            $table->index('created_at', 'ai_logs_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_assistant_logs');
    }
};
