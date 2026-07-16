<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_annual_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();

            $table->string('name');
            $table->string('study_currency', 10)->default('EGP');
            $table->date('start_date');   // always first day of the chosen month
            $table->date('end_date');     // always last day of month 12

            // Plan basis
            $table->enum('plan_basis', ['by_customer', 'by_service'])->default('by_service');
            $table->unsignedSmallInteger('new_customer_count')->default(0); // only used in by_customer mode

            // Rates (global for the study)
            $table->decimal('corporate_tax_rate',  6, 2)->default(22.50);
            $table->decimal('salary_tax_rate',      6, 2)->default(10.00);
            $table->decimal('social_insurance_rate',6, 2)->default(26.00);

            // Progress flags
            $table->boolean('has_sales_projection') ->default(false);
            $table->boolean('has_manpower')         ->default(false);
            $table->boolean('has_expenses')         ->default(false);
            $table->boolean('has_fixed_assets')     ->default(false);
            $table->boolean('has_opening_balance')  ->default(false);
            $table->boolean('has_actuals')          ->default(false);

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_annual_plans');
    }
};
