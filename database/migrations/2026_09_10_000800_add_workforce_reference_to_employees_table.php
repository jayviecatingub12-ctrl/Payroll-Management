<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Workforce provisioning identity (Workforce → Payroll auto-provisioning).
 *
 * Stores the originating Workforce employee_code so repeated provisioning
 * requests with the same reference resolve the existing Payroll employee
 * instead of creating duplicates. Matching is ONLY on this stable
 * identifier — never on names, departments, or positions.
 *
 * Nullable + unique: normal (non-provisioned) employees keep NULL, and
 * multiple NULLs coexist. This is cross-system correlation metadata, NOT a
 * foreign key: the databases remain separate and no joins cross systems.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('workforce_reference', 30)->nullable()->unique()->after('employee_number');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique(['workforce_reference']);
            $table->dropColumn('workforce_reference');
        });
    }
};
