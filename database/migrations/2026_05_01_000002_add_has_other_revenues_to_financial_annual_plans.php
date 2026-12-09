<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ZSP-018: the plan navigation reads plan->has_other_revenues, but the column only existed on the
 * older business_plans table, so the "Other Revenues saved" dot could never turn on.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('financial_annual_plans', 'has_other_revenues')) {
            Schema::table('financial_annual_plans', function (Blueprint $table) {
                $table->boolean('has_other_revenues')->default(false);
            });
        }

        // Plans that already have other revenues saved should show the dot.
        DB::table('financial_annual_plans')
            ->whereIn('id', DB::table('plan_other_revenues')->select('plan_id'))
            ->update(['has_other_revenues' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('financial_annual_plans', 'has_other_revenues')) {
            Schema::table('financial_annual_plans', function (Blueprint $table) {
                $table->dropColumn('has_other_revenues');
            });
        }
    }
};
