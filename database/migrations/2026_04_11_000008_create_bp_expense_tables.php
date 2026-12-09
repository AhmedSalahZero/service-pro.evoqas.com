<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * bp_expense_rows — user input rows (mirrors plan_expense_rows).
     *
     *   tab_type: fixed_recurring | percentage | one_time | employee_bonus | per_employee
     *
     *   For percentage tab:
     *     pct_basis: pct_revenue | pct_collection | pct_gross_profit | pct_direct_cost
     *     service_category_id: nullable — if set, % applies to that category's revenue
     *     service_item_id: nullable — if set, % applies to that specific service item
     *
     *   payment_policy: JSON {preset, advance_pct, tranches}
     *   bonus_payment_config: JSON — for employee_bonus tab
     *
     * bp_expense_results — persisted calculation output (mirrors plan_expense_results).
     *   month_index is 1-based: 1..60.
     *   row_breakdown = JSON [{row_id, amount}] — for per-row drill-down.
     */
    public function up(): void
    {
        // ── Expense Input Rows ────────────────────────────────────────
        Schema::create('bp_expense_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')
                  ->constrained('business_plans')
                  ->cascadeOnDelete();
            $table->foreignId('expense_category_id')
                  ->constrained('expense_categories')
                  ->cascadeOnDelete();
            $table->foreignId('expense_item_id')
                  ->nullable()
                  ->constrained('expense_items')
                  ->nullOnDelete();

            // Tab / type
            $table->string('tab_type', 30);  // fixed_recurring | percentage | one_time | employee_bonus | per_employee

            // Fixed / One-time
            $table->decimal('amount',           15, 2)->default(0);
            $table->string('start_month', 7)->nullable(); // YYYY-MM
            $table->string('end_month',   7)->nullable(); // YYYY-MM

            // Percentage tab
            $table->string('pct_basis', 30)->nullable();         // pct_revenue | pct_collection | etc.
            $table->decimal('percentage',        5, 2)->default(0);
            $table->foreignId('service_category_id')->nullable()->constrained('expense_categories')->nullOnDelete();
            $table->foreignId('service_item_id')->nullable()->constrained('service_items')->nullOnDelete();

            // Per-employee tab
            $table->json('applied_department_ids')->nullable();
            $table->json('applied_title_ids')->nullable();

            // Annual increase
            $table->decimal('annual_increase_pct', 5, 2)->default(0);

            // Payment timing
            $table->json('payment_policy')->nullable(); // {preset, advance_pct, tranches}

            // Employee bonus config
            $table->json('bonus_payment_config')->nullable();

            $table->unsignedSmallInteger('row_order')->default(0);
            $table->timestamps();

            $table->index(['plan_id', 'expense_category_id']);
            $table->index(['plan_id', 'tab_type']);
        });

        // ── Expense Results (persisted calculation) ───────────────────
        Schema::create('bp_expense_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')
                  ->constrained('business_plans')
                  ->cascadeOnDelete();

            // month_index is 1-based: 1 = Year1-Jan, 60 = Year5-Dec
            $table->unsignedSmallInteger('month_index');

            $table->decimal('total_fixed',      12, 2)->default(0);
            $table->decimal('total_percentage', 12, 2)->default(0);
            $table->decimal('total_one_time',   12, 2)->default(0);
            $table->decimal('total_per_emp',    12, 2)->default(0);
            $table->decimal('total_bonus',      12, 2)->default(0);
            $table->decimal('grand_total',      12, 2)->default(0);

            // JSON [{row_id, amount}] — per-row breakdown for aggregator
            $table->json('row_breakdown')->nullable();

            $table->timestamps();

            $table->unique(['plan_id', 'month_index']);
            $table->index('plan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bp_expense_results');
        Schema::dropIfExists('bp_expense_rows');
    }
};
