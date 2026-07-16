<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_manpower_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('financial_annual_plans')->cascadeOnDelete();
            $table->tinyInteger('month_index');                          // 1–12
            $table->string('month_label', 10);                          // e.g. "Jan 26"
            $table->decimal('gross_salary_cost',    15, 2)->default(0);
            $table->decimal('net_salary_cost',      15, 2)->default(0);
            $table->decimal('salary_taxes_expense', 15, 2)->default(0);
            $table->decimal('social_ins_expense',   15, 2)->default(0);
            $table->decimal('salary_taxes_payable', 15, 2)->default(0); // B/S — paid next month
            $table->decimal('social_ins_payable',   15, 2)->default(0); // B/S — paid next month
            $table->json('department_breakdown')->nullable();            // dept_name => {gross,net,taxes,soc_ins}
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_manpower_results');
    }
};