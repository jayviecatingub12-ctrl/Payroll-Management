<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll periods (STEP 03 — schema only).
 *
 * Cornerstone of the payroll lifecycle:
 *   draft -> calculated -> reviewed -> approved -> finalized -> paid
 * plus voided / reversed. Lifecycle transition logic is a later phase.
 *
 * pay_frequency supports monthly, semi-monthly, bi-weekly and weekly —
 * no monthly-only assumption. Overlap prevention between periods of the
 * same frequency is enforced at application level (not expressible as a
 * portable constraint) — documented in docs/04_DATABASE_PLAN.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        Schema::create('payroll_periods', function (Blueprint $table) use ($isSqlite) {
            $table->id();
            $table->string('period_code', 40)->unique();
            $table->rawColumn('pay_frequency', "VARCHAR(20) NOT NULL CHECK (pay_frequency IN ('monthly','semi_monthly','bi_weekly','weekly'))");
            $table->date('start_date');
            $table->rawColumn('end_date', $isSqlite
                ? 'DATE NOT NULL CHECK (end_date >= start_date)'
                : 'DATE NOT NULL');
            $table->date('cutoff_date')->nullable();
            $table->date('payment_date')->nullable();
            $table->rawColumn('status', "VARCHAR(20) NOT NULL DEFAULT 'draft' CHECK (status IN (".$this->lifecycleList().'))');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('pay_frequency');
            $table->index('start_date');
            $table->index('end_date');
            $table->index('payment_date');
        });

        if (! $isSqlite) {
            DB::statement('ALTER TABLE payroll_periods ADD CONSTRAINT ck_payroll_periods_end_date CHECK (end_date >= start_date)');
        }
    }

    private function lifecycleList(): string
    {
        return "'draft','calculated','reviewed','approved','finalized','paid','voided','reversed'";
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_periods');
    }
};
