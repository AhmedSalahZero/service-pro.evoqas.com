<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * bp_manpower_rows — user input per title/department (same as plan_manpower_rows).
     *   monthly_count = JSON [0..59] — headcount per month across 5 years.
     *
     * bp_manpower_results — persisted calculation output (same as plan_manpower_results).
     *   month_index is 1-based (1..60).
     *   department_breakdown = JSON {deptName: {gross, net}} — for cost center split.
     */
    public function up(): void
    {
        // ── Manpower Input Rows ───────────────────────────────────────
        Schema::create('bp_manpower_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')
                  ->constrained('business_plans')
                  ->cascadeOnDelete();
            $table->foreignId('manpower_department_id')
                  ->constrained('manpower_departments')
                  ->cascadeOnDelete();
            $table->foreignId('manpower_title_id')
                  ->constrained('manpower_titles')
                  ->cascadeOnDelete();

            $table->json('monthly_count');              // [0..59] headcount per month
            $table->decimal('basic_salary',    12, 2)->default(0);
            $table->decimal('allowances_pct',   5, 2)->default(0); // % of basic
            $table->decimal('annual_increase_pct', 5, 2)->default(0);
            $table->decimal('social_ins_pct',   5, 2)->default(0);
            $table->decimal('salary_tax_pct',   5, 2)->default(0);

            $table->timestamps();

            $table->index(['plan_id', 'manpower_department_id']);
        });

        // ── Manpower Results (persisted calculation) ──────────────────
        Schema::create('bp_manpower_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')
                  ->constrained('business_plans')
                  ->cascadeOnDelete();

            // month_index is 1-based: 1 = Year1-Jan, 60 = Year5-Dec
            $table->unsignedSmallInteger('month_index');

            $table->decimal('gross_salary_cost',     12, 2)->default(0);
            $table->decimal('net_salary_cost',       12, 2)->default(0);
            $table->decimal('salary_taxes_expense',  12, 2)->default(0);
            $table->decimal('social_ins_expense',    12, 2)->default(0);

            // JSON: {deptName: {gross, net}} — for cost center split in aggregator
            $table->json('department_breakdown')->nullable();

            $table->timestamps();

            $table->unique(['plan_id', 'month_index']);
            $table->index('plan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bp_manpower_results');
        Schema::dropIfExists('bp_manpower_rows');
    }
};
