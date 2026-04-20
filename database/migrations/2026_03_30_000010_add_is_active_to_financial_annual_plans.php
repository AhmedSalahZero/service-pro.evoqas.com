<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_annual_plans', function (Blueprint $table) {
            $table->boolean('is_active')->default(false)->after('has_actuals');
        });
    }

    public function down(): void
    {
        Schema::table('financial_annual_plans', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};