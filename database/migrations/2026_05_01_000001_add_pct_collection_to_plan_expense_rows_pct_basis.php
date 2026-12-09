<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ZSP-009: the Expenses screen offers "% Collection" (pct_collection) and the calculation
 * already supports it, but the database column only accepted four other values,
 * so such a row could not be saved. Add the missing value.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE plan_expense_rows MODIFY pct_basis ENUM('pct_revenue','pct_collection','pct_direct_cost','pct_gross_profit','cost_per_contract') NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('plan_expense_rows')->where('pct_basis', 'pct_collection')->update(['pct_basis' => 'pct_revenue']);
            DB::statement("ALTER TABLE plan_expense_rows MODIFY pct_basis ENUM('pct_revenue','pct_direct_cost','pct_gross_profit','cost_per_contract') NULL");
        }
    }
};
