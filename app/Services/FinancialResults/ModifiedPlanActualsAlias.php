<?php

namespace App\Services\FinancialResults;

use App\Models\FinancialAnnualPlan;
use Illuminate\Support\Facades\DB;

/**
 * Actuals are always saved under the MASTER plan's row ids (exp_{id}, orev_{id}, orev_cost_{id}).
 * A Modified plan has its own COPIES of those rows with new ids, so a report on a Modified plan
 * would look for the wrong ids and find nothing (expenses, bonus and other revenue showed ~0).
 *
 * alias() adds, for every row of the Modified plan, an entry under the row's own id that points
 * to the same actuals as the matching master row. Reports then work unchanged.
 */
class ModifiedPlanActualsAlias
{
    /**
     * @param  array $byEntity  [entity_key => anything] (e.g. monthly arrays)
     * @return array            same array plus the aliases
     */
    public static function alias(FinancialAnnualPlan $plan, int $masterId, array $byEntity): array
    {
        if ($masterId === (int) $plan->id) {
            return $byEntity;
        }

        // ── Expense and bonus rows ──
        $keyOf = fn($r) => implode('|', [
            $r->tab_type, $r->expense_category_id ?? '', $r->expense_item_id ?? '',
            $r->tab_type === 'employee_bonus' ? ($r->department_name ?? '') : '',
            $r->tab_type === 'employee_bonus' ? ($r->title_name ?? '') : '',
            $r->row_order ?? '',
        ]);
        $masterByKey = [];
        foreach (DB::table('plan_expense_rows')->where('plan_id', $masterId)->get() as $mr) {
            $masterByKey[$keyOf($mr)] = (int) $mr->id;
        }
        foreach (DB::table('plan_expense_rows')->where('plan_id', $plan->id)->get() as $pr) {
            $mid = $masterByKey[$keyOf($pr)] ?? null;
            if ($mid && isset($byEntity['exp_' . $mid]) && !isset($byEntity['exp_' . $pr->id])) {
                $byEntity['exp_' . $pr->id] = $byEntity['exp_' . $mid];
            }
        }

        // ── Other revenue rows and their cost rows (same matching as OtherRevenueAggregator) ──
        $masterRevs = DB::table('plan_other_revenues')->where('plan_id', $masterId)
            ->orderBy('sort_order')->orderBy('id')->get()->values();
        $masterCosts = DB::table('plan_other_revenue_costs')->where('plan_id', $masterId)
            ->orderBy('sort_order')->orderBy('id')->get()->groupBy('plan_other_revenue_id');
        $myRevs = DB::table('plan_other_revenues')->where('plan_id', $plan->id)
            ->orderBy('sort_order')->orderBy('id')->get()->values();
        $myCosts = DB::table('plan_other_revenue_costs')->where('plan_id', $plan->id)
            ->orderBy('sort_order')->orderBy('id')->get()->groupBy('plan_other_revenue_id');

        $revKey = fn($r) => ($r->name ?? '') . '|' . $r->sort_order;
        $masterRevByKey = [];
        foreach ($masterRevs as $mr) {
            $masterRevByKey[$revKey($mr)] ??= $mr;
        }

        foreach ($myRevs as $i => $rev) {
            $match = $masterRevByKey[$revKey($rev)] ?? ($masterRevs[$i] ?? null);
            if (!$match) continue;

            if (isset($byEntity['orev_' . $match->id]) && !isset($byEntity['orev_' . $rev->id])) {
                $byEntity['orev_' . $rev->id] = $byEntity['orev_' . $match->id];
            }

            $masterList  = ($masterCosts[$match->id] ?? collect())->values();
            $masterByKey = [];
            foreach ($masterList as $mc) {
                $masterByKey[($mc->name ?? '') . '|' . $mc->sort_order] ??= $mc;
            }
            foreach (($myCosts[$rev->id] ?? collect())->values() as $j => $c) {
                $mc = $masterByKey[($c->name ?? '') . '|' . $c->sort_order] ?? ($masterList[$j] ?? null);
                if ($mc && isset($byEntity['orev_cost_' . $mc->id]) && !isset($byEntity['orev_cost_' . $c->id])) {
                    $byEntity['orev_cost_' . $c->id] = $byEntity['orev_cost_' . $mc->id];
                }
            }
        }

        return $byEntity;
    }
}
