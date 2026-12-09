<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * bp_opening_balances
     *
     * One row per business plan. Mirrors plan_opening_balances exactly.
     * All complex items (fixed_assets, lt_investments, rou_assets, etc.)
     * are stored as JSON — same structure as the annual plan opening balances.
     *
     * NOTE: month_index values inside schedules (settlement_schedule,
     * rent_schedule, etc.) are 0-based within the 60-month study window
     * (0 = Year1-Jan, 59 = Year5-Dec).
     */
    public function up(): void
    {
        Schema::create('bp_opening_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')
                  ->constrained('business_plans')
                  ->cascadeOnDelete();

            // ── Cash & ODA ────────────────────────────────────────────
            $table->decimal('cash_bank',   15, 2)->default(0);
            $table->decimal('oda_amount',  15, 2)->default(0);

            // ── Fixed Assets ──────────────────────────────────────────
            // JSON [{asset_name, gross_amount, accum_dep, monthly_dep_amount, dep_months_remaining}]
            $table->json('fixed_assets')->nullable();
            $table->decimal('total_net_fa', 15, 2)->default(0); // computed sum for quick display

            // ── Non-Current Assets ────────────────────────────────────
            // LT Investments: [{label, amount, dividend_schedule:[{month_index,amount}], settlement_schedule:[...]}]
            $table->json('lt_investments')->nullable();

            // ROU Assets (IFRS 16): [{label, amount, amortization_schedule:[{month_index,amount}]}]
            $table->json('rou_assets')->nullable();

            // Other LT Assets: [{name, amount, settlement_schedule:[{month_index,amount}]}]
            $table->json('other_lt_assets')->nullable();

            // ── Current Assets ────────────────────────────────────────
            // AR: {amount, settlement_schedule:[{month_index,amount}]}
            $table->json('accounts_receivable')->nullable();

            // Notes Receivable: {amount, settlement_schedule:[{month_index,amount}]}
            $table->json('notes_receivable')->nullable();

            // Other Debtors: [{name, amount, settlement_schedule:[{month_index,amount}]}]
            $table->json('other_debtors')->nullable();

            // ── Non-Current Liabilities ───────────────────────────────
            // LT Bank Loans: [{name, amount, installment_schedule:[{month_index,amount}]}]
            $table->json('lt_bank_loans')->nullable();

            // Lease Rent Liabilities (IFRS 16):
            // [{label, amount, rent_schedule:[{month_index,amount}], interest_schedule:[{month_index,amount}]}]
            $table->json('lease_rent_liabilities')->nullable();

            // Other LT Liabilities: [{name, amount, settlement_schedule:[{month_index,amount}]}]
            $table->json('other_lt_liabilities')->nullable();

            // ── Current Liabilities ───────────────────────────────────
            // AP: {amount, settlement_schedule:[{month_index,amount}]}
            $table->json('accounts_payable')->nullable();

            // Notes Payable: {amount, settlement_schedule:[{month_index,amount}]}
            $table->json('notes_payable')->nullable();

            // Other Creditors: [{name, amount, settlement_schedule:[{month_index,amount}]}]
            $table->json('other_creditors')->nullable();

            // ── Equity ────────────────────────────────────────────────
            // {paid_up_capital, legal_reserve, general_reserve, retained_earnings}
            $table->json('equity_data')->nullable();

            $table->timestamps();

            $table->unique('plan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bp_opening_balances');
    }
};
