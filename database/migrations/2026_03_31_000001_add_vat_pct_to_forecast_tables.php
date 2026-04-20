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
                // Inserted after withholding_pct — VAT % entered by the user per service item
                $table->decimal('vat_pct', 6, 2)->default(0)->after('withholding_pct');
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
                $table->dropColumn('vat_pct');
            });
        }
    }
};