<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_actuals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();

            // Nullable depending on mode
            $table->foreignId('customer_id')    ->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('service_item_id')->nullable()->constrained('service_items')->nullOnDelete();

            // New customer resolved rows: store name for display
            $table->boolean('is_new_customer')->default(false);
            $table->string('new_customer_name', 255)->nullable();

            $table->unsignedTinyInteger('month');   // 1–12
            $table->decimal('quantity',  15, 4)->default(0);
            $table->decimal('value',     15, 2)->default(0);   // actual revenue value (not qty×price)

            $table->timestamps();

            $table->unique(
                ['plan_id','customer_id','service_item_id','is_new_customer','new_customer_name','month'],
                'pa_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_actuals');
    }
};
