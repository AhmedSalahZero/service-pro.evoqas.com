<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();

            $table->unique(['company_id', 'name'], 'business_units_company_name_unique');
        });

        Schema::create('plan_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('financial_row_id')->constrained('plan_expense_rows')->cascadeOnDelete();
            $table->foreignId('business_unit_id')->constrained('business_units')->cascadeOnDelete();
            $table->date('month');
            $table->decimal('percentage', 8, 4)->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('actual_value_snapshot', 15, 2)->default(0);
            $table->boolean('is_auto_calculated')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['plan_id', 'financial_row_id', 'business_unit_id', 'month'],
                'plan_allocations_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_allocations');
        Schema::dropIfExists('business_units');
    }
};
