<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');

            // Identity
            $table->string('name');
            $table->string('study_currency', 10)->default('EGP');
            $table->date('start_date');           // always Jan 1 of plan_year
            $table->date('end_date');             // always Dec 31 of plan_year + 4
            $table->unsignedSmallInteger('plan_year'); // first year of the 5-year study

            // Rates (read by engine — never hardcoded)
            $table->decimal('corporate_tax_rate',  5, 2)->default(0);  // e.g. 22.50
            $table->decimal('oda_interest_rate',   5, 2)->default(0);  // annual %
            $table->decimal('oda_credit_limit',   15, 2)->default(0);

            // Cash policy — 60-element JSON arrays (one value per month)
            $table->json('min_cash_balance')->nullable();      // [0..59]
            $table->json('extra_equity_injection')->nullable(); // [0..59]

            // Progress tracking (same pattern as annual plan)
            $table->boolean('has_revenue_projection')->default(false);
            $table->boolean('has_manpower')->default(false);
            $table->boolean('has_expenses')->default(false);
            $table->boolean('has_fixed_assets')->default(false);
            $table->boolean('has_other_revenues')->default(false);
            $table->boolean('has_opening_balance')->default(false);

            $table->boolean('is_active')->default(false);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'plan_year']);
            $table->index(['company_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_plans');
    }
};
