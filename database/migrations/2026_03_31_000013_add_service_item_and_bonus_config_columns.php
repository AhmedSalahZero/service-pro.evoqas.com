<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add service_item_id to plan_expense_rows
        // (used by Variable % rows to target a specific service item's revenues/collections)
        Schema::table('plan_expense_rows', function (Blueprint $table) {
            $table->foreignId('service_item_id')
                ->nullable()
                ->after('expense_item_id')
                ->constrained('service_items')
                ->nullOnDelete();
        });

        // Add bonus_payment_config to financial_annual_plans
        // Stores company-wide bonus payment month schedule
        // { fixed_months: [1..12], variable_months: [1..12] }
        Schema::table('financial_annual_plans', function (Blueprint $table) {
            $table->json('bonus_payment_config')->nullable()->after('has_actuals');
        });
    }

    public function down(): void
    {
        Schema::table('plan_expense_rows', function (Blueprint $table) {
            $table->dropForeign(['service_item_id']);
            $table->dropColumn('service_item_id');
        });

        Schema::table('financial_annual_plans', function (Blueprint $table) {
            $table->dropColumn('bonus_payment_config');
        });
    }
};
