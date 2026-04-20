<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_expense_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();

            // ── Which tab this row belongs to ───────────────────────────────
            $table->enum('tab_type', [
                'percentage',
                'fixed_recurring',
                'one_time',
                'per_employee',
                'employee_bonus',
            ])->index();

            // ── Common expense identity ──────────────────────────────────────
            $table->foreignId('expense_category_id')->nullable()->constrained('expense_categories')->nullOnDelete();
            $table->foreignId('expense_item_id')->nullable()->constrained('expense_items')->nullOnDelete();

            // ── Date range ───────────────────────────────────────────────────
            $table->string('start_month', 7)->nullable();   // YYYY-MM
            $table->string('end_month',   7)->nullable();   // YYYY-MM

            // ── tab: percentage ──────────────────────────────────────────────
            $table->enum('pct_basis', [
                'pct_revenue',
                'pct_direct_cost',
                'pct_gross_profit',
                'cost_per_contract',
            ])->nullable();
            $table->decimal('rate', 10, 4)->default(0);   // % or flat cost per contract

            // ── tab: fixed_recurring ─────────────────────────────────────────
            $table->enum('frequency', [
                'monthly', 'quarterly', 'semi_annual', 'annual',
            ])->nullable();
            $table->decimal('amount', 15, 2)->default(0);

            // ── tab: one_time ────────────────────────────────────────────────
            $table->unsignedSmallInteger('amortization_months')->default(1);

            // ── shared: annual increase ──────────────────────────────────────
            $table->decimal('annual_increase_pct', 6, 2)->default(0);

            // ── payment policy (fixed_recurring, one_time, per_employee) ─────
            $table->json('payment_policy')->nullable();
            // Structure: { preset: 'net30'|'net60'|'net90'|'immediate'|'custom', tranches: [...] }

            // ── tab: per_employee ────────────────────────────────────────────
            // amount reused as amount_per_employee
            // Applied departments / titles stored as JSON arrays
            $table->json('applied_department_ids')->nullable();
            $table->json('applied_title_ids')->nullable();

            // ── tab: employee_bonus ──────────────────────────────────────────
            $table->foreignId('manpower_department_id')->nullable()->constrained('manpower_departments')->nullOnDelete();
            $table->string('department_name', 255)->nullable();
            $table->foreignId('manpower_title_id')->nullable()->constrained('manpower_titles')->nullOnDelete();
            $table->string('title_name', 255)->nullable();
            // Fixed bonus = multiplier of monthly salary (e.g. 1.0, 1.25, 1.5)
            $table->decimal('fixed_bonus_months', 6, 2)->default(0);
            // Variable bonus config:
            // { enabled: bool, pct: float, basis: 'revenues'|'gross_profit'|'ebitda'|'ebit'|'ebt',
            //   scope: 'total'|'business_unit', business_unit_name: string|null }
            $table->json('variable_bonus_config')->nullable();

            // ── BU allocation (fixed_recurring + one_time) ───────────────────
            // { method: 'by_revenue'|'equally'|'custom'|'by_manpower', splits: {bu_name: pct, ...} }
            $table->json('allocation_config')->nullable();

            $table->unsignedSmallInteger('row_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_expense_rows');
    }
};