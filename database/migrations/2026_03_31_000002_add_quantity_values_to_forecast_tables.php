<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tables = [
            'plan_master_forecasts',
            'plan_q1_forecasts',
            'plan_q2_forecasts',
            'plan_q3_forecasts',
        ];

        foreach ($tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                // JSON array of 12 monthly quantity values — used by by_service mode only.
                // unit_price (already exists) stores the price per unit.
                // month1–month12 store the computed revenue (qty × price).
                $table->json('quantity_values')->nullable()->after('uc_contract_amount');
            });
        }
    }

    public function down(): void
    {
        $tables = [
            'plan_master_forecasts',
            'plan_q1_forecasts',
            'plan_q2_forecasts',
            'plan_q3_forecasts',
        ];

        foreach ($tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('quantity_values');
            });
        }
    }
};