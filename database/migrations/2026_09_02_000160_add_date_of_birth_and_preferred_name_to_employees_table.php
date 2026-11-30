<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 05A-2 — Employee master fields (additive only).
 *
 * Adds two nullable employee master fields:
 * - date_of_birth     DATE (nullable)
 * - preferred_name    VARCHAR(100) (nullable)
 *
 * The employees table is NOT recreated; no existing column is changed,
 * renamed or removed. SQLite supports these plain ALTER TABLE ADD COLUMN
 * additions and the same schema is PostgreSQL/Supabase-compatible.
 * No compensation, bank, document or payroll fields are introduced here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->date('date_of_birth')->nullable();
            $table->string('preferred_name', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('preferred_name');
            $table->dropColumn('date_of_birth');
        });
    }
};
