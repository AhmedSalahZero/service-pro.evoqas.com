<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Q2 Modified Plan: Jan–Jun locked (from actuals), Jul–Dec editable
        Schema::create('plan_q2_forecasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')        ->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->foreignId('customer_id')    ->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('service_item_id')->nullable()->constrained('service_items')->nullOnDelete();
            $table->boolean('is_new_customer')->default(false);
            $table->unsignedTinyInteger('month');
            $table->decimal('quantity',  15, 4)->default(0);
            $table->decimal('unit_price',15, 4)->default(0);
            $table->timestamps();

            $table->unique(
                ['plan_id','customer_id','service_item_id','is_new_customer','month'],
                'pq2f_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_q2_forecasts');
    }
};
