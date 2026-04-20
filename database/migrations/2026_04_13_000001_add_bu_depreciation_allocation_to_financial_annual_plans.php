<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_annual_plans', function (Blueprint $table) {
            // JSON: {"BU Name": 25.5, "BU Name 2": 74.5}  — must sum to 100
            $table->json('bu_depreciation_allocation')->nullable()->after('extra_equity_injection');
        });
    }

    public function down(): void
    {
        Schema::table('financial_annual_plans', function (Blueprint $table) {
            $table->dropColumn('bu_depreciation_allocation');
        });
    }
};