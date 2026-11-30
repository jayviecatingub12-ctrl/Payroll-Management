<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * System logs: audit trail, API/sync log, report export history
 * (STEP 03 — schema only; no middleware or listeners yet).
 *
 * audit_logs is append-only by application policy (created_at only, no
 * updated_at). Never log passwords or authentication secrets.
 * entity_type + entity_id are intentionally a loose polymorphic reference
 * (no FK) so audit history survives even if the target entity is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100);
            $table->string('module', 60)->nullable();
            $table->string('entity_type', 60)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('user_id');
            $table->index('module');
            $table->index(['entity_type', 'entity_id']);
            $table->index('created_at');
        });

        Schema::create('api_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->string('integration_name', 100);
            $table->string('endpoint', 255)->nullable();
            $table->rawColumn('direction', "VARCHAR(10) NOT NULL CHECK (direction IN ('inbound','outbound'))");
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','success','failed','partial'))");
            $table->rawColumn('records_processed', 'INTEGER NULL CHECK (records_processed IS NULL OR records_processed >= 0)')->nullable();
            // Hash only — raw sensitive payloads are NOT stored by default.
            $table->string('payload_hash', 64)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('integration_name');
            $table->index('status');
            $table->index('started_at');
        });

        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('report_key', 100);
            $table->json('parameters')->nullable();
            $table->rawColumn('format', "VARCHAR(20) NOT NULL CHECK (format IN ('pdf','excel','csv','html'))");
            $table->string('file_path', 500)->nullable();
            $table->timestamp('generated_at')->useCurrent();

            $table->index('user_id');
            $table->index('report_key');
            $table->index('generated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
        Schema::dropIfExists('api_sync_logs');
        Schema::dropIfExists('audit_logs');
    }
};