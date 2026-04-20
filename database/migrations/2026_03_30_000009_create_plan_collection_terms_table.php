<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_collection_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')        ->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->foreignId('service_item_id')->constrained('service_items')->cascadeOnDelete();

            // Nullable in by_service mode, filled in by_customer mode
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->boolean('is_new_customer')->default(false);

            // Collection term type
            $table->enum('term_type', ['monthly','quarterly','semi_annually','annually','custom'])
                  ->default('monthly');

            // For custom: up to 12 monthly % splits (JSON array of 12 decimals summing to 100)
            // For standard types: auto-computed by engine
            $table->json('custom_splits')->nullable();

            // Advance payment % collected before service delivery
            $table->decimal('advance_pct', 6, 2)->default(0);

            $table->timestamps();

            $table->unique(
                ['plan_id','service_item_id','customer_id','is_new_customer'],
                'pct_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_collection_terms');
    }
};
