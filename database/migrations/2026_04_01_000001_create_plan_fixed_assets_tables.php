<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── TABLE 1: plan_fixed_asset_rows ────────────────────────────────
        // One row per asset entry per plan (general + per-employee combined).
        // The Financial Results engine reads this to recalculate any time.
        // ─────────────────────────────────────────────────────────────────
        Schema::create('plan_fixed_asset_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();

            // Asset type: 'general' | 'per_employee'
            $table->enum('asset_type', ['general', 'per_employee'])->default('general');

            // ── Link to company settings ──────────────────────────────────
            // fixed_asset_settings.id — always required (dropdown only, no free text)
            $table->unsignedBigInteger('fixed_asset_setting_id')->nullable();
            $table->string('asset_name');          // denormalised from settings at save time

            // ── Per-Employee only ─────────────────────────────────────────
            $table->unsignedBigInteger('manpower_department_id')->nullable();
            $table->unsignedBigInteger('manpower_title_id')->nullable();
            $table->unsignedInteger('headcount')->default(1);   // number of employees
            $table->decimal('unit_cost', 18, 4)->default(0);    // cost per employee

            // ── Cost ─────────────────────────────────────────────────────
            // General: user enters total cost directly
            // Per-Employee: total = unit_cost × headcount (computed before save)
            $table->decimal('total_cost', 18, 4)->default(0);

            // ── Depreciation ─────────────────────────────────────────────
            $table->unsignedInteger('depreciation_years')->default(0);  // useful life in years
            $table->string('start_date', 7);    // YYYY-MM — when asset is acquired / starts depreciating

            // ── Funding ──────────────────────────────────────────────────
            $table->decimal('equity_pct', 8, 4)->default(100);   // % funded by equity
            $table->decimal('debt_pct', 8, 4)->default(0);       // % funded by bank loan

            // Loan details (used only when debt_pct > 0)
            $table->decimal('interest_pct', 8, 4)->default(0);   // annual interest rate %
            $table->unsignedInteger('tenor_months')->default(0); // loan repayment period
            $table->unsignedInteger('grace_months')->default(0); // grace period before repayment starts

            // ── Payment Terms ─────────────────────────────────────────────
            // cash | installment | customize
            $table->enum('payment_term', ['cash', 'installment', 'customize'])->default('cash');

            // Installment config (JSON) — reservation_pct, contractual_pct, after_months,
            // grace_period, count, interval
            $table->json('installment_config')->nullable();

            // Custom tranches (JSON) — [{rate, days, basis}, ...]
            $table->json('custom_payment')->nullable();

            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['plan_id', 'asset_type']);
            $table->index('fixed_asset_setting_id');
        });

        // ── TABLE 2: plan_fixed_asset_calculations ────────────────────────
        // Persisted 12-month schedule per asset row.
        // Written by the Calculate button. Read by Financial Results.
        // ─────────────────────────────────────────────────────────────────
        Schema::create('plan_fixed_asset_calculations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->foreignId('asset_row_id')->constrained('plan_fixed_asset_rows')->cascadeOnDelete();

            // 12-month depreciation charge
            $table->decimal('dep_m1',  18, 4)->default(0);
            $table->decimal('dep_m2',  18, 4)->default(0);
            $table->decimal('dep_m3',  18, 4)->default(0);
            $table->decimal('dep_m4',  18, 4)->default(0);
            $table->decimal('dep_m5',  18, 4)->default(0);
            $table->decimal('dep_m6',  18, 4)->default(0);
            $table->decimal('dep_m7',  18, 4)->default(0);
            $table->decimal('dep_m8',  18, 4)->default(0);
            $table->decimal('dep_m9',  18, 4)->default(0);
            $table->decimal('dep_m10', 18, 4)->default(0);
            $table->decimal('dep_m11', 18, 4)->default(0);
            $table->decimal('dep_m12', 18, 4)->default(0);

            // 12-month equity cash payment (capex outflow — equity portion)
            $table->decimal('pay_m1',  18, 4)->default(0);
            $table->decimal('pay_m2',  18, 4)->default(0);
            $table->decimal('pay_m3',  18, 4)->default(0);
            $table->decimal('pay_m4',  18, 4)->default(0);
            $table->decimal('pay_m5',  18, 4)->default(0);
            $table->decimal('pay_m6',  18, 4)->default(0);
            $table->decimal('pay_m7',  18, 4)->default(0);
            $table->decimal('pay_m8',  18, 4)->default(0);
            $table->decimal('pay_m9',  18, 4)->default(0);
            $table->decimal('pay_m10', 18, 4)->default(0);
            $table->decimal('pay_m11', 18, 4)->default(0);
            $table->decimal('pay_m12', 18, 4)->default(0);

            // 12-month loan principal repayment
            $table->decimal('loan_principal_m1',  18, 4)->default(0);
            $table->decimal('loan_principal_m2',  18, 4)->default(0);
            $table->decimal('loan_principal_m3',  18, 4)->default(0);
            $table->decimal('loan_principal_m4',  18, 4)->default(0);
            $table->decimal('loan_principal_m5',  18, 4)->default(0);
            $table->decimal('loan_principal_m6',  18, 4)->default(0);
            $table->decimal('loan_principal_m7',  18, 4)->default(0);
            $table->decimal('loan_principal_m8',  18, 4)->default(0);
            $table->decimal('loan_principal_m9',  18, 4)->default(0);
            $table->decimal('loan_principal_m10', 18, 4)->default(0);
            $table->decimal('loan_principal_m11', 18, 4)->default(0);
            $table->decimal('loan_principal_m12', 18, 4)->default(0);

            // 12-month loan interest expense
            $table->decimal('loan_interest_m1',  18, 4)->default(0);
            $table->decimal('loan_interest_m2',  18, 4)->default(0);
            $table->decimal('loan_interest_m3',  18, 4)->default(0);
            $table->decimal('loan_interest_m4',  18, 4)->default(0);
            $table->decimal('loan_interest_m5',  18, 4)->default(0);
            $table->decimal('loan_interest_m6',  18, 4)->default(0);
            $table->decimal('loan_interest_m7',  18, 4)->default(0);
            $table->decimal('loan_interest_m8',  18, 4)->default(0);
            $table->decimal('loan_interest_m9',  18, 4)->default(0);
            $table->decimal('loan_interest_m10', 18, 4)->default(0);
            $table->decimal('loan_interest_m11', 18, 4)->default(0);
            $table->decimal('loan_interest_m12', 18, 4)->default(0);

            // Totals (annual aggregates — stored for quick Financial Results reads)
            $table->decimal('total_capex',          18, 4)->default(0);
            $table->decimal('total_depreciation',   18, 4)->default(0);
            $table->decimal('total_equity_payment', 18, 4)->default(0);
            $table->decimal('total_loan_principal', 18, 4)->default(0);
            $table->decimal('total_loan_interest',  18, 4)->default(0);

            $table->timestamps();

            $table->unique('asset_row_id');   // one calc row per asset row
            $table->index('plan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_fixed_asset_calculations');
        Schema::dropIfExists('plan_fixed_asset_rows');
    }
};