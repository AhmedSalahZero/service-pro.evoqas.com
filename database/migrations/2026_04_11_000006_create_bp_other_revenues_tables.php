<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * bp_other_revenues + bp_other_revenue_costs
     *
     * Mirrors plan_other_revenues / plan_other_revenue_costs exactly.
     * pct_values = JSON [0..59] (60 monthly % values applied to base service revenue).
     */
    public function up(): void
    {
        // ── Other Revenues ────────────────────────────────────────────
        Schema::create('bp_other_revenues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')
                  ->constrained('business_plans')
                  ->cascadeOnDelete();

            $table->string('name');
            $table->json('service_item_ids');      // base service items to apply % against
            $table->json('pct_values');            // [0..59] — % per month
            $table->json('collection_terms');      // {term_type, advance_pct, custom_splits}
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();

            $table->index('plan_id');
        });

        // ── Other Revenue Costs ───────────────────────────────────────
        Schema::create('bp_other_revenue_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bp_other_revenue_id')
                  ->constrained('bp_other_revenues')
                  ->cascadeOnDelete();
            $table->foreignId('plan_id')
                  ->constrained('business_plans')
                  ->cascadeOnDelete();

            $table->string('name');
            $table->json('pct_values');            // [0..59] — % of other revenue gross
            $table->json('payment_terms');         // {preset, advance_pct, tranches}
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();

            $table->index(['plan_id', 'bp_other_revenue_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bp_other_revenue_costs');
        Schema::dropIfExists('bp_other_revenues');
    }
};
