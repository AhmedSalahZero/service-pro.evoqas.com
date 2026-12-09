<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Price Calculator: pricing plans (folders), calculators and their cost lines.
// All results are worked out by the SERVER (App\Services\Pricing\PricingEngine)
// and stored here so a saved price never changes by accident.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'name'], 'pricing_plans_company_name_unique');
        });

        Schema::create('pricing_calculators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('pricing_plan_id')->nullable()->constrained('pricing_plans')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('name');
            $table->date('calc_date');

            // The service being priced (ids can be removed later, so names are kept too)
            $table->foreignId('service_item_id')->nullable()->constrained('service_items')->nullOnDelete();
            $table->string('service_category_name')->nullable();
            $table->string('service_item_name')->nullable();
            $table->string('business_unit_name')->nullable();
            $table->string('service_nature', 20)->nullable();          // retainer | job_order
            $table->decimal('delivery_days', 10, 2);
            $table->boolean('use_freelancer')->default(false);

            // What the user decides
            $table->decimal('working_days_per_month', 5, 2)->default(22);
            $table->decimal('corporate_tax_pct', 6, 2)->default(0);
            $table->decimal('net_profit_pct', 6, 2)->default(0);
            $table->decimal('vat_pct', 6, 2)->default(0);
            $table->decimal('price_sensitivity_pct', 6, 2)->default(0);

            // Results (main currency of the company)
            $table->decimal('total_fixed_cost', 15, 2)->default(0);
            $table->decimal('total_pct_of_price', 8, 4)->default(0);   // all "% of price" costs, in percent
            $table->decimal('price_ex_vat', 15, 2)->default(0);
            $table->decimal('price_inc_vat', 15, 2)->default(0);
            $table->decimal('price_per_day_ex_vat', 15, 2)->default(0);
            $table->decimal('price_per_day_inc_vat', 15, 2)->default(0);
            $table->decimal('net_profit', 15, 2)->default(0);
            $table->decimal('net_profit_per_day', 15, 2)->default(0);
            $table->decimal('sens_price_ex_vat', 15, 2)->default(0);
            $table->decimal('sens_price_inc_vat', 15, 2)->default(0);
            $table->decimal('sens_price_per_day_ex_vat', 15, 2)->default(0);
            $table->decimal('sens_price_per_day_inc_vat', 15, 2)->default(0);
            $table->decimal('sens_net_profit', 15, 2)->default(0);
            $table->decimal('sens_net_profit_per_day', 15, 2)->default(0);
            $table->decimal('sens_net_profit_pct', 8, 4)->default(0);

            // Optional conversion to another currency (display only)
            $table->string('foreign_currency', 3)->nullable();
            $table->decimal('exchange_rate', 18, 6)->nullable();       // 1 foreign = X main currency

            $table->timestamps();

            $table->index(['company_id', 'pricing_plan_id']);
        });

        Schema::create('pricing_calculator_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pricing_calculator_id')->constrained('pricing_calculators')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();

            // manpower | freelancer | other_variable | other_direct | sales_marketing | general
            $table->string('line_group', 20);
            $table->string('label');                                    // position or expense name (typed or picked)
            $table->unsignedBigInteger('manpower_title_id')->nullable();
            $table->unsignedBigInteger('expense_item_id')->nullable();

            // quantity x unit cost = the fixed part (days x cost per day, or units x cost per unit)
            $table->decimal('quantity', 12, 2)->default(0);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->decimal('pct_of_price', 8, 4)->default(0);          // the part that grows with the price
            $table->decimal('fixed_cost', 15, 2)->default(0);

            // What the Financial Annual Plan suggested (kept to see if the user changed it)
            $table->decimal('suggested_unit_cost', 15, 2)->nullable();

            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['pricing_calculator_id', 'line_group']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pricing_calculator_lines');
        Schema::dropIfExists('pricing_calculators');
        Schema::dropIfExists('pricing_plans');
    }
};
