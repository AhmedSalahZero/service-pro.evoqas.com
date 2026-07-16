<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_annual_plans', function (Blueprint $table) {
            // 12-element JSON arrays [0..11] — one value per month
            $table->json('min_cash_balance')->nullable()->after('oda_credit_limit');
            $table->json('extra_equity_injection')->nullable()->after('min_cash_balance');
        });
    }

    public function down(): void
    {
        Schema::table('financial_annual_plans', function (Blueprint $table) {
            $table->dropColumn(['min_cash_balance', 'extra_equity_injection']);
        });
    }
};