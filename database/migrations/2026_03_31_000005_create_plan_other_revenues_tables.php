<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── plan_other_revenues ─────────────────────────────────────────
        // One row per "Other Revenue" item added to a plan.
        // service_item_ids: JSON array of service_item ids whose monthly
        //                   revenues are summed to form the base.
        // pct_values:       JSON array of 12 decimals — the % to apply
        //                   each month against the base.
        // collection_terms: JSON — same structure as plan_collection_terms
        //                   (preset, advance_pct, tranches).
        Schema::create('plan_other_revenues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->string('name', 255);
            $table->json('service_item_ids');           // [1, 5, 12, …]
            $table->json('pct_values');                 // [10.5, 10.5, …] — 12 elements
            $table->json('collection_terms')->nullable(); // { preset, advance_pct, tranches }
            $table->smallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // ── plan_other_revenue_costs ────────────────────────────────────
        // One cost row per plan_other_revenue row.
        // pct_values:    JSON — 12 monthly percentages of the parent
        //                other_revenue computed amount.
        // payment_terms: JSON — same structure used for expense payment
        //                terms (preset, advance_pct, tranches).
        Schema::create('plan_other_revenue_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_other_revenue_id')
                  ->constrained('plan_other_revenues')
                  ->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->string('name', 255)->default('');
            $table->json('pct_values');                  // [5.0, 5.0, …] — 12 elements
            $table->json('payment_terms')->nullable();   // { preset, advance_pct, tranches }
            $table->smallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_other_revenue_costs');
        Schema::dropIfExists('plan_other_revenues');
    }
};