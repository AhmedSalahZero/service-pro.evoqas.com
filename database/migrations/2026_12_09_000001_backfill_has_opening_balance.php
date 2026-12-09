<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Opening Balance screen never switched the "Opening Balance" step on in the plan list.
 * Plans whose Opening Balance was already saved (and their Modified plans) are marked as done.
 */
return new class extends Migration
{
    public function up(): void
    {
        $withOb = DB::table('plan_opening_balances')->pluck('plan_id')->all();
        if (empty($withOb)) {
            return;
        }

        $family = $withOb;
        do {
            $children = DB::table('financial_annual_plans')->whereIn('parent_plan_id', $family)->pluck('id')->all();
            $new      = array_diff($children, $family);
            $family   = array_merge($family, $new);
        } while (! empty($new));

        DB::table('financial_annual_plans')->whereIn('id', $family)->update(['has_opening_balance' => true]);
    }

    public function down(): void
    {
        // nothing to undo: the flag only reflects data that exists
    }
};
