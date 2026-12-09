<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * bp_fixed_asset_rows — user input (mirrors plan_fixed_asset_rows).
     *   asset_type: general | per_employee
     *   equity_pct + debt_pct must sum to 100.
     *
     * bp_fixed_asset_calculations — persisted output (mirrors plan_fixed_asset_calculations).
     *   60 columns per series: dep_m1..dep_m60, pay_m1..pay_m60,
     *   loan_principal_m1..m60, loan_interest_m1..m60.
     *   BpDepreciationAggregator reads these columns directly.
     */
    public function up(): void
    {
        // ── Fixed Asset Input Rows ────────────────────────────────────
        Schema::create('bp_fixed_asset_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')
                  ->constrained('business_plans')
                  ->cascadeOnDelete();

            $table->string('asset_type', 20)->default('general'); // general | per_employee
            $table->string('asset_name');
            $table->foreignId('fixed_asset_setting_id')
                  ->nullable()
                  ->constrained('fixed_asset_settings')
                  ->nullOnDelete();

            $table->decimal('total_cost',          15, 2)->default(0);
            $table->unsignedSmallInteger('depreciation_years')->default(5);
            $table->string('start_date', 7)->nullable(); // YYYY-MM — when asset enters service

            // Financing split
            $table->decimal('equity_pct', 5, 2)->default(100); // % paid from equity
            $table->decimal('debt_pct',   5, 2)->default(0);   // % financed by loan

            // Loan config (used when debt_pct > 0)
            $table->decimal('loan_interest_rate', 5, 2)->default(0); // annual %
            $table->unsignedSmallInteger('loan_tenor_months')->default(0);
            $table->unsignedSmallInteger('grace_period_months')->default(0);

            // Payment schedule (JSON) — for equity portion installments
            $table->json('payment_schedule')->nullable();

            // Per-employee: department + title + quantity
            $table->foreignId('manpower_department_id')->nullable()->constrained('manpower_departments')->nullOnDelete();
            $table->foreignId('manpower_title_id')->nullable()->constrained('manpower_titles')->nullOnDelete();
            $table->unsignedSmallInteger('units_per_employee')->default(1);

            $table->unsignedSmallInteger('row_order')->default(0);
            $table->timestamps();

            $table->index('plan_id');
        });

        // ── Fixed Asset Calculations (persisted output) ───────────────
        Schema::create('bp_fixed_asset_calculations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')
                  ->constrained('business_plans')
                  ->cascadeOnDelete();
            $table->foreignId('asset_row_id')
                  ->constrained('bp_fixed_asset_rows')
                  ->cascadeOnDelete();

            // 60 months × 4 series = 240 columns
            // dep_m1..dep_m60       — depreciation charge per month
            // pay_m1..pay_m60       — equity cash payment per month
            // loan_principal_m1..60 — loan principal repayment per month
            // loan_interest_m1..60  — loan interest expense per month
            for ($m = 1; $m <= 60; $m++) {
                $table->decimal("dep_m{$m}",            12, 4)->default(0);
                $table->decimal("pay_m{$m}",            12, 4)->default(0);
                $table->decimal("loan_principal_m{$m}", 12, 4)->default(0);
                $table->decimal("loan_interest_m{$m}",  12, 4)->default(0);
            }

            // Summary totals (for quick display without re-aggregating)
            $table->decimal('total_depreciation', 15, 2)->default(0);
            $table->decimal('total_loan_interest', 15, 2)->default(0);

            $table->timestamps();

            $table->unique(['plan_id', 'asset_row_id']);
            $table->index('plan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bp_fixed_asset_calculations');
        Schema::dropIfExists('bp_fixed_asset_rows');
    }
};
