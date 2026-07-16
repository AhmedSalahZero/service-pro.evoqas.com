<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Links which service items are included in a by_service plan
        Schema::create('plan_selected_service_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')        ->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->foreignId('service_item_id')->constrained('service_items')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['plan_id','service_item_id'], 'pssi_plan_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_selected_service_items');
    }
};
