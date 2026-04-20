<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_annual_plans', function (Blueprint $table) {
            $table->boolean('has_oda_facility')
                  ->default(false)
                  ->after('bonus_payment_config')
                  ->comment('Whether this plan uses an ODA/overdraft facility to fund cash shortfalls');

            $table->decimal('oda_interest_rate', 6, 2)
                  ->default(0)
                  ->after('has_oda_facility')
                  ->comment('Annual ODA interest rate %');

            $table->decimal('oda_credit_limit', 18, 2)
                  ->default(0)
                  ->after('oda_interest_rate')
                  ->comment('Maximum ODA facility amount');
        });
    }

    public function down(): void
    {
        Schema::table('financial_annual_plans', function (Blueprint $table) {
            $table->dropColumn(['has_oda_facility', 'oda_interest_rate', 'oda_credit_limit']);
        });
    }
};