<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Links which customers + service items are included in a by_customer plan
        Schema::create('plan_selected_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')        ->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->foreignId('customer_id')    ->constrained('customers')->cascadeOnDelete();
            $table->foreignId('service_item_id')->constrained('service_items')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['plan_id','customer_id','service_item_id'], 'psc_plan_cust_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_selected_customers');
    }
};
