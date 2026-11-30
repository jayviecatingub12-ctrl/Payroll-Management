<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Claims and reimbursement foundation (STEP 03 — schema only).
 *
 * - claim_documents store METADATA + storage paths only; files never go in
 *   the database. Uploads themselves are a later phase.
 * - claim_verifications / claim_approvals are append-only history tables.
 * - reimbursements link to the claim now; the payroll linkage is optional
 *   and nullable so payment integration can be attached later without a
 *   redesign.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claims', function (Blueprint $table) {
            $table->id();
            $table->string('claim_number', 40)->unique();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('claim_type', 50);
            $table->date('expense_date')->nullable();
            $table->rawColumn('submitted_amount', 'DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (submitted_amount >= 0)');
            $table->rawColumn('approved_amount', 'DECIMAL(12,2) NULL CHECK (approved_amount IS NULL OR approved_amount >= 0)')->nullable();
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'submitted' CHECK (status IN ('submitted','under_review','verified','approved','rejected','paid','cancelled'))");
            $table->string('currency', 3)->default('PHP');
            $table->string('description', 200)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index('employee_id');
            $table->index('status');
            $table->index('expense_date');
            $table->index('claim_type');
        });

        Schema::create('claim_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained('claims')->cascadeOnDelete();
            $table->string('document_type', 50)->nullable();
            $table->string('file_path', 500);
            $table->string('original_filename', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->rawColumn('file_size', 'BIGINT NULL CHECK (file_size IS NULL OR file_size >= 0)')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('claim_id');
            $table->index('uploaded_by');
        });

        Schema::create('claim_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained('claims')->cascadeOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->rawColumn('verification_status', "VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (verification_status IN ('pending','verified','rejected'))");
            $table->text('remarks')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('claim_id');
            $table->index('verified_by');
            $table->index('verification_status');
        });

        Schema::create('claim_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('claim_id')->constrained('claims')->cascadeOnDelete();
            $table->rawColumn('action', "VARCHAR(20) NOT NULL CHECK (action IN ('approved','rejected','returned','cancelled'))");
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamp('acted_at');
            $table->timestamp('created_at')->nullable();

            $table->index('claim_id');
            $table->index('acted_by');
            $table->index('acted_at');
        });

        Schema::create('reimbursements', function (Blueprint $table) {
            $table->id();
            $table->string('reimbursement_number', 40)->unique();
            $table->foreignId('claim_id')->constrained('claims')->restrictOnDelete();
            // Optional future linkage to the payroll record that paid this.
            $table->foreignId('payroll_record_id')->nullable()->constrained('payroll_records')->nullOnDelete();
            $table->rawColumn('amount', 'DECIMAL(12,2) NOT NULL DEFAULT 0 CHECK (amount >= 0)');
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','processed','paid','cancelled'))");
            $table->string('payment_method', 50)->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index('claim_id');
            $table->index('status');
            $table->index('payroll_record_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reimbursements');
        Schema::dropIfExists('claim_approvals');
        Schema::dropIfExists('claim_verifications');
        Schema::dropIfExists('claim_documents');
        Schema::dropIfExists('claims');
    }
};