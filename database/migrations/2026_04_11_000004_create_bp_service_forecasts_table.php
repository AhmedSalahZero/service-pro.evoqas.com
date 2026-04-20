<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * bp_service_forecasts
     *
     * One row per service item per plan.
     * month1..month60 = gross revenue per month (5 years × 12).
     * quantity_values = JSON [0..59] — monthly quantities (optional, for unit-price plans).
     * unit_price_values = JSON [0..59] — monthly unit prices.
     *
     * VAT and WHT are plan-level rates, same for all months of a service item.
     * Collection term is stored in bp_collection_terms (one row per service item).
     */
    public function up(): void
    {
        Schema::create('bp_service_forecasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')
                  ->constrained('business_plans')
                  ->cascadeOnDelete();
            $table->foreignId('service_item_id')
                  ->constrained('service_items')
                  ->cascadeOnDelete();

            // Rates
            $table->decimal('vat_pct',          5, 2)->default(0);
            $table->decimal('withholding_pct',  5, 2)->default(0);

            // Contract type (same as annual plan)
            $table->string('contract_type', 30)->nullable(); // retainer | unit_completion | etc.

            // Optional quantity/price breakdown
            $table->json('quantity_values')->nullable();    // [0..59]
            $table->json('unit_price_values')->nullable();  // [0..59]

            // 60 monthly revenue columns (month1 = Year1-Jan, month60 = Year5-Dec)
            for ($m = 1; $m <= 60; $m++) {
                $table->decimal("month{$m}", 15, 2)->default(0);
            }

            $table->timestamps();

            $table->unique(['plan_id', 'service_item_id']);
            $table->index('plan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bp_service_forecasts');
    }
};
