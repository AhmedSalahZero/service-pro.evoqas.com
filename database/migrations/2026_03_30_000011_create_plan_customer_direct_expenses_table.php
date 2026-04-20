<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_customer_direct_expenses', function (Blueprint $table) {
            $table->id();

            $table->foreignId('plan_id')
                  ->constrained('financial_annual_plans')
                  ->cascadeOnDelete();

            $table->foreignId('customer_id')
                  ->constrained('customers')
                  ->cascadeOnDelete();

            // Display order within the customer's expense list
            $table->smallInteger('sort_order')->default(0);

            // 'percentage' = % of service revenue  |  'fixed' = fixed repeating amount
            $table->enum('expense_type', ['percentage', 'fixed']);

            $table->string('expense_name')->default('');

            // ── Percentage type ─────────────────────────────────────
            // JSON array of service_item_id integers this % applies to.
            // Empty array means "all services for this customer".
            $table->json('applied_service_ids')->nullable();

            // The percentage rate (e.g. 5.00 = 5%)
            $table->decimal('rate_pct', 8, 4)->default(0);

            // ── Fixed type ──────────────────────────────────────────
            $table->decimal('monthly_amount', 15, 2)->default(0);
            $table->string('start_month', 7)->nullable();   // e.g. '2025-01'
            $table->string('end_month',   7)->nullable();   // e.g. '2025-12'

            // 12-month override values (both types can override per month)
            // Stored as JSON array of 12 decimals [m1, m2, ..., m12]
            $table->json('monthly_values')->nullable();

            // Payment terms — mirrors collection terms structure:
            // { preset: 'cash'|'net_30'|...|'custom', advance_pct: 0, tranches: [{pct, days}] }
            $table->json('payment_terms')->nullable();

            $table->timestamps();

            // ── Indexes ─────────────────────────────────────────────
            $table->index(['plan_id', 'customer_id'], 'idx_pcde_plan_customer');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_customer_direct_expenses');
    }
};