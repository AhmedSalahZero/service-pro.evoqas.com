<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_opening_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();

            // ── Header ────────────────────────────────────────────────
            $table->date('as_of_date')->nullable();          // auto = plan start − 1 day
            $table->string('notes', 500)->nullable();

            // ── ASSETS — Non-Current ──────────────────────────────────
            // Fixed Assets: [{label, gross_amount, accum_dep, monthly_dep, dep_months_remaining}]
            $table->json('fixed_assets')->nullable();
            // Long-Term Investments: [{label, amount, settlement_schedule, dividends_schedule}]
            $table->json('lt_investments')->nullable();
            // Other Long-Term Assets: [{label, amount, settlement_schedule}]
            $table->json('other_lt_assets')->nullable();
            // Right of Use Assets IFRS 16: [{label, amount, settlement_schedule}]
            $table->json('rou_assets')->nullable();

            // ── ASSETS — Current ──────────────────────────────────────
            // Cash & Bank (scalar)
            $table->decimal('cash_bank', 18, 4)->default(0);
            // Accounts Receivable: {amount, settlement_schedule[]}
            $table->json('accounts_receivable')->nullable();
            // Notes Receivable: {amount, settlement_schedule[]}
            $table->json('notes_receivable')->nullable();
            // Other Debtors: [{label, amount, settlement_schedule}]
            $table->json('other_debtors')->nullable();

            // ── LIABILITIES — Current ────────────────────────────────
            // ODA Outstanding Balance (scalar)
            $table->decimal('oda_amount', 18, 4)->default(0);
            // Accounts Payable: {amount, settlement_schedule[]}
            $table->json('accounts_payable')->nullable();
            // Notes Payable: {amount, settlement_schedule[]}
            $table->json('notes_payable')->nullable();
            // Other Creditors: [{label, amount, settlement_schedule}]
            $table->json('other_creditors')->nullable();

            // ── LIABILITIES — Non-Current ────────────────────────────
            // Lease Rent Liabilities IFRS 16: [{label, amount, rent_schedule, interest_schedule}]
            $table->json('lease_rent_liabilities')->nullable();
            // Long-Term Bank Loans: [{label, amount, installment_schedule, interest_schedule}]
            $table->json('lt_bank_loans')->nullable();
            // Other Long-Term Liabilities: [{label, amount, settlement_schedule}]
            $table->json('other_lt_liabilities')->nullable();

            // ── SHAREHOLDERS' EQUITY ─────────────────────────────────
            // equity_data: {paid_up_capital, legal_reserve, general_reserve,
            //               retained_earnings, retained_earnings_dividend_schedule}
            $table->json('equity_data')->nullable();

            // ── Computed Summary (stored for Financial Results quick reads) ─
            $table->decimal('total_assets',      18, 4)->default(0);
            $table->decimal('total_liabilities', 18, 4)->default(0);
            $table->decimal('total_equity',      18, 4)->default(0);
            $table->decimal('total_net_fa',      18, 4)->default(0);
            $table->boolean('is_balanced')->default(false);

            $table->timestamps();

            $table->unique('plan_id'); // one opening balance per plan
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_opening_balances');
    }
};