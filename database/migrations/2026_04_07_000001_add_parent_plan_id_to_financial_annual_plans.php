<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds parent_plan_id to financial_annual_plans.
 *
 * A plan with parent_plan_id IS a Modified Plan (Q1, Q2, or Q3).
 * A plan with parent_plan_id = NULL IS the Master Plan.
 *
 * Also adds modified_stage to explicitly store 'q1' | 'q2' | 'q3'
 * so we don't have to infer it from the forecast tables.
 *
 * Run: php artisan migrate
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_annual_plans', function (Blueprint $table) {

            // Which master plan is this modified plan derived from?
            // NULL = this IS the master plan.
            $table->unsignedBigInteger('parent_plan_id')
                  ->nullable()
                  ->after('company_id');

            // Explicit stage label for modified plans: 'q1', 'q2', 'q3'
            // NULL = master plan.
            $table->enum('modified_stage', ['q1', 'q2', 'q3'])
                  ->nullable()
                  ->after('parent_plan_id');

            // Foreign key — if master is deleted, modified plans are deleted too
            $table->foreign('parent_plan_id')
                  ->references('id')
                  ->on('financial_annual_plans')
                  ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::table('financial_annual_plans', function (Blueprint $table) {
            $table->dropForeign(['parent_plan_id']);
            $table->dropColumn(['parent_plan_id', 'modified_stage']);
        });
    }
};