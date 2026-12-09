<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Income statement of the 12 months BEFORE the plan starts (optional).
 * Entered once on the master plan: either month by month ("monthly") or as one figure for the
 * whole period ("annual"). Financial Results uses it to compare the plan with last year.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_prior_income_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->string('mode', 10)->default('monthly');   // monthly | annual
            $table->json('data');                              // line key => [12 monthly values] (monthly) or number (annual)
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique('plan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_prior_income_statements');
    }
};
