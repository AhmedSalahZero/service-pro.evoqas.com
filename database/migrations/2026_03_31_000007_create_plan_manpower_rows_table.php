<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_manpower_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('manpower_title_id')->nullable();    // FK to manpower_titles
            $table->unsignedBigInteger('manpower_department_id')->nullable(); // FK to manpower_departments
            $table->string('title_name');
            $table->string('department_name');
            $table->decimal('net_salary', 15, 2)->default(0);
            $table->decimal('salary_taxes_pct', 6, 2)->default(0);
            $table->decimal('social_insurance_pct', 6, 2)->default(0);
            $table->decimal('annual_increase_pct', 6, 2)->default(0);   // kept for future use; always 0 in 12-month plan
            $table->json('monthly_count');                               // 12-element array [Jan … Dec]
            $table->unsignedSmallInteger('row_order')->default(0);
            $table->timestamps();
        });

      
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_manpower_rows');
    }
};
