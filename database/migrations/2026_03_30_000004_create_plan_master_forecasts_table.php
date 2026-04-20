<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_master_forecasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();

            // Nullable — one of these pairs identifies the row depending on plan_basis
            $table->foreignId('customer_id')    ->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('service_item_id')->nullable()->constrained('service_items')->nullOnDelete();

            // For by_customer mode: is this row for "new customers"?
            $table->boolean('is_new_customer')->default(false);

            $table->unsignedTinyInteger('month');   // 1–12
            $table->decimal('quantity',  15, 4)->default(0);
            $table->decimal('unit_price',15, 4)->default(0);
            // revenue = quantity * unit_price (computed in engine, not stored)

            $table->timestamps();

            $table->unique(
                ['plan_id','customer_id','service_item_id','is_new_customer','month'],
                'pmf_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_master_forecasts');
    }
};
