<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * bp_collection_terms
     *
     * One row per service item per plan (by_service mode only — no customer column).
     * Mirrors plan_collection_terms but without customer_id / new_customer_slot.
     *
     * term_type: cash | monthly | net30 | net60 | net90 | advance |
     *            quarterly | semi_annually | annually | custom
     * advance_pct: % collected the month before invoice (for term_type = advance).
     * custom_splits: JSON [{pct, days}] for custom collection schedule.
     */
    public function up(): void
    {
        Schema::create('bp_collection_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')
                  ->constrained('business_plans')
                  ->cascadeOnDelete();
            $table->foreignId('service_item_id')
                  ->constrained('service_items')
                  ->cascadeOnDelete();

            $table->string('term_type', 30)->default('cash');
            $table->decimal('advance_pct', 5, 2)->default(0); // for advance term
            $table->json('custom_splits')->nullable();          // [{pct, days}]

            $table->timestamps();

            $table->unique(['plan_id', 'service_item_id']);
            $table->index('plan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bp_collection_terms');
    }
};
