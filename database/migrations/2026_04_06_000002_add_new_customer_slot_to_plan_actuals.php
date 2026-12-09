<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_actuals', function (Blueprint $table) {
            if (!Schema::hasColumn('plan_actuals', 'new_customer_slot')) {
                $table->unsignedTinyInteger('new_customer_slot')
                      ->default(0)
                      ->after('is_new_customer')
                      ->comment('1-based slot number for new customers in by_customer mode. 0 = not a new customer.');
            }
        });
    }

    public function down(): void
    {
        Schema::table('plan_actuals', function (Blueprint $table) {
            if (Schema::hasColumn('plan_actuals', 'new_customer_slot')) {
                $table->dropColumn('new_customer_slot');
            }
        });
    }
};