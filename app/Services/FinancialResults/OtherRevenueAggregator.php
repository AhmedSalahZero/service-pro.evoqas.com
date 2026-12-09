<?php

namespace App\Services\FinancialResults;

use App\Models\FinancialAnnualPlan;
use App\Models\PlanActual;
use Illuminate\Support\Facades\DB;

/**
 * OtherRevenueAggregator
 *
 * Reads plan_other_revenues + plan_other_revenue_costs and returns
 * 12-month other revenue and associated cost schedules.
 *
 * Each other revenue = pct_values applied to base service item revenue.
 * Each cost row      = pct_values applied to the other revenue amount.
 *
 * FIXED (7 April 2026):
 *   Previously the cost side had NO payment timing logic — every cost was
 *   treated as cash-in-same-month regardless of payment_terms on the row.
 *   This caused 3 problems:
 *     1. Cash Flow — other revenue cost outflows were always same-month (wrong)
 *     2. Cash Flow — cost_payment_cash key was missing entirely
 *     3. Balance Sheet — no prepaid/accrual positions for other revenue costs
 *
 *   Fix: applyTermExpense() added — exact copy of ExpensesAggregator::applyTermExpense().
 *   It supports all 9 presets:
 *     cash · monthly · advance · net30 · net60 · net90 ·
 *     quarterly · semi_annually · annually · custom (tranches)
 *
 *   Each cost row now produces:
 *     - recognised monthly amount  (P&L — unchanged)
 *     - payment_cash monthly       (Cash Flow — NEW)
 *     - prepaid_balance[0..11]     (Balance Sheet asset — NEW)
 *     - accrual_balance[0..11]     (Balance Sheet liability — NEW)
 *
 * Output keys — UNCHANGED (existing callers unaffected):
 *   other_revenue_gross[0..11]   — total other revenue before costs
 *   other_revenue_costs[0..11]   — total costs recognised (P&L)
 *   other_revenue_net[0..11]     — gross - costs
 *   cash_collected[0..11]        — revenue cash inflow after collection terms
 *   lines[]                      — named revenue rows for P&L
 *   annual_gross / annual_net / annual_cash
 *
 * Output keys — NEW (for Cash Flow + Balance Sheet):
 *   cost_payment_cash[0..11]     — actual cash paid for costs (after payment_terms)
 *   cost_prepaid_lines[]         — cost rows with prepaid asset balance
 *   cost_accrual_lines[]         — cost rows with accrual liability balance
 *   total_cost_prepaid[0..11]    — aggregate prepaid asset per month
 *   total_cost_accrual[0..11]    — aggregate accrual liability per month
 *   annual_cost_payment_cash     — annual total cash paid for costs
 */
class OtherRevenueAggregator
{
    private FinancialAnnualPlan $plan;
    private FinancialAnnualPlan $masterPlan; // root master — actuals always stored here
    private array $serviceItemRevenue;
    private array $lockedMonths;

    public function __construct(FinancialAnnualPlan $plan, array $serviceItemRevenue = [], array $lockedMonths = [], ?FinancialAnnualPlan $masterPlan = null)
    {
        $this->plan               = $plan;
        $this->masterPlan         = $masterPlan ?? $plan;
        $this->serviceItemRevenue = $serviceItemRevenue;
        $this->lockedMonths       = $lockedMonths;
    }

    public function build(): array
    {
        $revenues = DB::table('plan_other_revenues')
            ->where('plan_id', $this->plan->id)
            ->orderBy('sort_order')
            ->get();

        $costs = DB::table('plan_other_revenue_costs')
            ->where('plan_id', $this->plan->id)
            ->get()
            ->groupBy('plan_other_revenue_id');

        // ── For Modified Plans: load other revenue actuals for locked months ──
        // CRITICAL: actuals are always stored against the ROOT MASTER plan ID,
        // under the MASTER plan's row ids:
        //   other revenue      → section 30, key  orev_{master_revenue_id}
        //   other revenue cost → section 20, key  orev_cost_{master_cost_id}
        // A Modified plan holds its own COPIES of those rows (new ids), so every
        // row is mapped back to its master row before the actuals are looked up.
        // (ZSP-019: before this fix the wrong section was read and the ids were
        //  never mapped, so typed actuals were silently ignored.)
        $otherRevActuals  = []; // [entity_key][monthIndex 0-based] => value
        $otherCostActuals = [];
        $revToMaster      = []; // this plan's revenue row id => master row id
        $costToMaster     = []; // this plan's cost row id    => master row id
        if (!empty($this->lockedMonths)) {
            if ($this->masterPlan->id !== $this->plan->id) {
                [$revToMaster, $costToMaster] = $this->mapRowsToMaster($revenues, $costs);
            }

            $actualsRows = PlanActual::where('plan_id', $this->masterPlan->id)
                ->whereNull('customer_id')
                ->whereNull('service_item_id')
                ->whereIn('month', array_map(fn($m) => $m + 1, $this->lockedMonths))
                ->whereIn('new_customer_slot', [20, 30]) // 30 = other revenue, 20 = its costs
                ->get();

            foreach ($actualsRows as $a) {
                $key = (string) $a->new_customer_name;
                if (str_starts_with($key, 'orev_cost_')) {
                    $otherCostActuals[$key][$a->month - 1] = (float) $a->value;
                } elseif (str_starts_with($key, 'orev_')) {
                    $otherRevActuals[$key][$a->month - 1] = (float) $a->value;
                }
            }
        }

        // ── Revenue-side aggregates ───────────────────────────────────
        $grossMonthly = array_fill(0, 12, 0.0);
        $costsMonthly = array_fill(0, 12, 0.0);
        $cashMonthly  = array_fill(0, 12, 0.0);
        $lines        = [];

        // ── Cost-side payment aggregates (NEW) ────────────────────────
        $costPaymentCash  = array_fill(0, 12, 0.0);
        $totalCostPrepaid = array_fill(0, 12, 0.0);
        $totalCostAccrual = array_fill(0, 12, 0.0);
        $costPrepaidLines = [];
        $costAccrualLines = [];

        foreach ($revenues as $rev) {
            $pctValues       = json_decode($rev->pct_values      ?? '[]', true) ?: [];
            $collectionTerms = json_decode($rev->collection_terms ?? '{}', true) ?: [];
            $baseIds         = json_decode($rev->service_item_ids ?? '[]', true) ?: [];

            // ── Build monthly gross from base service item revenues × pct ──
            // For locked months on Modified Plans: read actuals directly
            $revMonthly = array_fill(0, 12, 0.0);
            $aRevKey    = 'orev_' . ($revToMaster[$rev->id] ?? $rev->id);
            for ($m = 0; $m < 12; $m++) {
                if (in_array($m, $this->lockedMonths) && isset($otherRevActuals[$aRevKey][$m])) {
                    $revMonthly[$m] = $otherRevActuals[$aRevKey][$m];
                } else {
                    $pct = (float) ($pctValues[$m] ?? ($pctValues[0] ?? 0));
                    foreach ($baseIds as $sid) {
                        $baseRev        = (float) ($this->serviceItemRevenue[$sid][$m] ?? 0);
                        $revMonthly[$m] += round($baseRev * $pct / 100, 2);
                    }
                }
            }

            // ── Build monthly costs + payment timing per cost row (FIXED) ──
            $revCosts        = array_fill(0, 12, 0.0);  // recognised (P&L)
            $revCostPayment  = array_fill(0, 12, 0.0);  // actual cash paid

            $costRows = $costs[$rev->id] ?? collect();

            foreach ($costRows as $costRow) {
                // 1. Recognised amount — pct × other revenue (blend actuals for locked months)
                $costPcts    = json_decode($costRow->pct_values ?? '[]', true) ?: [];
                $aCostKey    = 'orev_cost_' . ($costToMaster[$costRow->id] ?? $costRow->id);
                $rowRecog    = array_fill(0, 12, 0.0);
                for ($m = 0; $m < 12; $m++) {
                    if (in_array($m, $this->lockedMonths) && isset($otherCostActuals[$aCostKey][$m])) {
                        $rowRecog[$m] = $otherCostActuals[$aCostKey][$m];
                    } else {
                        $pct          = (float) ($costPcts[$m] ?? ($costPcts[0] ?? 0));
                        $rowRecog[$m] = round($revMonthly[$m] * $pct / 100, 2);
                    }
                    $revCosts[$m] += $rowRecog[$m];
                }

                // 2. Payment cash — apply payment_terms (NEW — mirrors ExpensesAggregator)
                $paymentTerms = json_decode($costRow->payment_terms ?? '{}', true) ?: [];
                $rowPayment   = $this->applyTermExpense($rowRecog, $paymentTerms);

                for ($m = 0; $m < 12; $m++) {
                    $revCostPayment[$m] += $rowPayment[$m];
                }

                // 3. Prepaid / Accrual balance per cost row (NEW — mirrors ExpensesAggregator)
                // prepaid_balance[m] = max(0, cumPaid − cumRecognised) → Asset
                // accrual_balance[m] = max(0, cumRecognised − cumPaid) → Liability
                $prepaidBal = array_fill(0, 12, 0.0);
                $accrualBal = array_fill(0, 12, 0.0);
                $cumRecog   = 0.0;
                $cumPaid    = 0.0;
                for ($m = 0; $m < 12; $m++) {
                    $cumRecog += $rowRecog[$m];
                    $cumPaid  += $rowPayment[$m];
                    $diff      = round($cumPaid - $cumRecog, 2);
                    if ($diff > 0) {
                        $prepaidBal[$m] = $diff;
                    } elseif ($diff < 0) {
                        $accrualBal[$m] = abs($diff);
                    }
                }

                // Accumulate into plan-level prepaid/accrual totals
                $label = ($rev->name ?? 'Other Revenue') . ' — ' . ($costRow->name ?? 'Cost');

                if (array_sum($prepaidBal) > 0) {
                    $costPrepaidLines[] = [
                        'label'   => $label,
                        'monthly' => $prepaidBal,
                        'annual'  => end($prepaidBal), // end-of-year balance
                    ];
                    for ($m = 0; $m < 12; $m++) {
                        $totalCostPrepaid[$m] += $prepaidBal[$m];
                    }
                }

                if (array_sum($accrualBal) > 0) {
                    $costAccrualLines[] = [
                        'label'   => $label,
                        'monthly' => $accrualBal,
                        'annual'  => end($accrualBal),
                    ];
                    for ($m = 0; $m < 12; $m++) {
                        $totalCostAccrual[$m] += $accrualBal[$m];
                    }
                }
            }

            // ── Apply collection terms to revenue ─────────────────────
            $collected = $this->applyCollectionTerms($revMonthly, $collectionTerms);

            // ── Accumulate plan-level totals ──────────────────────────
            for ($m = 0; $m < 12; $m++) {
                $grossMonthly[$m]   += $revMonthly[$m];
                $costsMonthly[$m]   += $revCosts[$m];
                $cashMonthly[$m]    += $collected[$m];
                $costPaymentCash[$m] += $revCostPayment[$m];
            }

            // ── Collect per-cost-row detail for VarianceReport lookup ────
            // VarianceReportController::buildPlanData() needs to resolve
            // orev_cost_{cost_row_id} → monthly array for each individual cost row.
            // We store cost_rows = [{id, monthly}] keyed so the controller can build
            // a flat $costRowById map without traversing all lines.
            $costRowDetail = [];
            foreach ($costRows as $costRow) {
                $costRowPcts  = json_decode($costRow->pct_values ?? '[]', true) ?: [];
                $aCostKey     = 'orev_cost_' . ($costToMaster[$costRow->id] ?? $costRow->id);
                $crMonthly    = array_fill(0, 12, 0.0);
                for ($m = 0; $m < 12; $m++) {
                    if (in_array($m, $this->lockedMonths) && isset($otherCostActuals[$aCostKey][$m])) {
                        $crMonthly[$m] = $otherCostActuals[$aCostKey][$m];
                    } else {
                        $pct           = (float) ($costRowPcts[$m] ?? ($costRowPcts[0] ?? 0));
                        $crMonthly[$m] = round($revMonthly[$m] * $pct / 100, 2);
                    }
                }
                $costRowDetail[] = [
                    'id'      => $costRow->id,
                    'monthly' => $crMonthly,
                    'annual'  => round(array_sum($crMonthly), 2),
                ];
            }

            $lines[] = [
                'id'           => $rev->id,       // ADDED — required by VarianceReportController
                'name'         => $rev->name,
                'monthly'      => $revMonthly,
                'costs'        => $revCosts,
                'cost_payment' => $revCostPayment,
                'cost_rows'    => $costRowDetail, // ADDED — per-cost-row breakdown for variance matching
                'collected'    => $collected,
                'annual'       => array_sum($revMonthly),
            ];
        }

        // ── Net revenue (gross − recognised costs) ────────────────────
        $netMonthly = [];
        for ($m = 0; $m < 12; $m++) {
            $netMonthly[$m] = round($grossMonthly[$m] - $costsMonthly[$m], 2);
        }

        return [
            // ── UNCHANGED keys (existing callers unaffected) ──────────
            'other_revenue_gross' => array_map(fn($v) => round($v, 2), $grossMonthly),
            'other_revenue_costs' => array_map(fn($v) => round($v, 2), $costsMonthly),
            'other_revenue_net'   => $netMonthly,
            'cash_collected'      => array_map(fn($v) => round($v, 2), $cashMonthly),
            'lines'               => $lines,
            'annual_gross'        => round(array_sum($grossMonthly), 2),
            'annual_net'          => round(array_sum($netMonthly), 2),
            'annual_cash'         => round(array_sum($cashMonthly), 2),

            // ── NEW keys (Cash Flow + Balance Sheet) ──────────────────
            'cost_payment_cash'       => array_map(fn($v) => round($v, 2), $costPaymentCash),
            'cost_prepaid_lines'      => $costPrepaidLines,
            'cost_accrual_lines'      => $costAccrualLines,
            'total_cost_prepaid'      => array_map(fn($v) => round($v, 2), $totalCostPrepaid),
            'total_cost_accrual'      => array_map(fn($v) => round($v, 2), $totalCostAccrual),
            'annual_cost_payment_cash' => round(array_sum($costPaymentCash), 2),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  MAP THIS PLAN'S ROWS BACK TO THE MASTER PLAN'S ROWS
    //
    //  createModifiedPlan() copies every other revenue and cost row and keeps
    //  its name and sort_order, so (name | sort_order) identifies a row in the
    //  master. If that ever fails to match (e.g. the master was edited later),
    //  the row's position in the list is used instead.
    //
    //  Returns [ revenueRowId => masterRevenueId, costRowId => masterCostId ].
    // ─────────────────────────────────────────────────────────────────
    private function mapRowsToMaster($revenues, $costs): array
    {
        $masterRevs = DB::table('plan_other_revenues')
            ->where('plan_id', $this->masterPlan->id)
            ->orderBy('sort_order')->orderBy('id')
            ->get()->values();

        $masterCosts = DB::table('plan_other_revenue_costs')
            ->where('plan_id', $this->masterPlan->id)
            ->orderBy('sort_order')->orderBy('id')
            ->get()->groupBy('plan_other_revenue_id');

        $revKey = fn($r) => ($r->name ?? '') . '|' . $r->sort_order;

        $masterRevByKey = [];
        foreach ($masterRevs as $mr) {
            $masterRevByKey[$revKey($mr)] ??= $mr;
        }

        $revToMaster  = [];
        $costToMaster = [];

        foreach ($revenues->values() as $i => $rev) {
            $match = $masterRevByKey[$revKey($rev)] ?? ($masterRevs[$i] ?? null);
            if (!$match) {
                continue;
            }
            $revToMaster[$rev->id] = $match->id;

            $myCosts     = ($costs[$rev->id] ?? collect())->sortBy([['sort_order', 'asc'], ['id', 'asc']])->values();
            $masterList  = ($masterCosts[$match->id] ?? collect())->values();
            $masterByKey = [];
            foreach ($masterList as $mc) {
                $masterByKey[($mc->name ?? '') . '|' . $mc->sort_order] ??= $mc;
            }
            foreach ($myCosts as $j => $c) {
                $mc = $masterByKey[($c->name ?? '') . '|' . $c->sort_order] ?? ($masterList[$j] ?? null);
                if ($mc) {
                    $costToMaster[$c->id] = $mc->id;
                }
            }
        }

        return [$revToMaster, $costToMaster];
    }

    // ─────────────────────────────────────────────────────────────────
    //  APPLY PAYMENT TERMS TO A MONTHLY COST ARRAY → payment[0..11]
    //
    //  Exact copy of ExpensesAggregator::applyTermExpense().
    //
    //  $monthly — cost recognised per month [0..11]
    //  $terms   — payment_terms JSON from plan_other_revenue_costs:
    //               preset      : cash | monthly | advance | net30 | net60 | net90 |
    //                             quarterly | semi_annually | annually | custom
    //               advance_pct : % paid in advance (for preset=advance)
    //               tranches    : [{ pct, days }] (for preset=custom)
    //
    //  advance:
    //    advance_pct% paid in month BEFORE cost (max(0, m−1)).
    //    Remaining balance paid in cost month m.
    //
    //  custom:
    //    Each tranche: offset = round(days / 30) months from cost month.
    //    pct as 0–100.
    //
    //  quarterly / semi_annually / annually:
    //    Entire period paid at start of period (in advance).
    // ─────────────────────────────────────────────────────────────────
    private function applyTermExpense(array $monthly, array $terms): array
    {
        $preset     = $terms['preset']      ?? 'cash';
        $advancePct = (float) ($terms['advance_pct'] ?? 0);
        $tranches   = $terms['tranches']    ?? [];

        $payment = array_fill(0, 12, 0.0);

        // ── Period-advance: paid at period start ──────────────────────
        if (in_array($preset, ['quarterly', 'semi_annually', 'annually'])) {
            $periodSize = match ($preset) {
                'quarterly'     => 3,
                'semi_annually' => 6,
                'annually'      => 12,
            };
            for ($m = 0; $m < 12; $m++) {
                $amt = (float) ($monthly[$m] ?? 0);
                if ($amt == 0) continue;
                $periodStart       = (int) floor($m / $periodSize) * $periodSize;
                $payment[$periodStart] += $amt;
            }
            return $payment;
        }

        for ($m = 0; $m < 12; $m++) {
            $amt = (float) ($monthly[$m] ?? 0);
            if ($amt == 0) continue;

            switch ($preset) {
                case 'cash':
                case 'monthly':
                    $payment[$m] += $amt;
                    break;

                case 'advance':
                    $advAmt  = ($advancePct > 0) ? round($amt * $advancePct / 100, 2) : 0.0;
                    $balance = round($amt - $advAmt, 4);
                    if ($advAmt > 0) {
                        $payment[max(0, $m - 1)] += $advAmt;
                    }
                    if ($balance > 0) {
                        $payment[$m] += $balance;
                    }
                    break;

                case 'net30':
                    if ($m + 1 < 12) $payment[$m + 1] += $amt;
                    break;

                case 'net60':
                    if ($m + 2 < 12) $payment[$m + 2] += $amt;
                    break;

                case 'net90':
                    if ($m + 3 < 12) $payment[$m + 3] += $amt;
                    break;

                case 'custom':
                    foreach ($tranches as $tranche) {
                        $pct    = (float) ($tranche['pct']  ?? 0);
                        $days   = (int) ($tranche['days'] ?? $tranche['month_offset'] ?? 0);
                        $offset = (int) round($days / 30);
                        $target = $m + $offset;
                        if ($target < 12 && $pct > 0) {
                            $payment[$target] += round($amt * $pct / 100, 2);
                        }
                    }
                    break;

                default:
                    $payment[$m] += $amt;
            }
        }

        return $payment;
    }

    // ─────────────────────────────────────────────────────────────────
    //  APPLY COLLECTION TERMS (revenue inflow — unchanged)
    // ─────────────────────────────────────────────────────────────────
    private function applyCollectionTerms(array $monthly, array $terms): array
    {
        $collected   = array_fill(0, 12, 0.0);
        $type        = $terms['term_type'] ?? 'cash';
        $customSplit = $terms['custom_split'] ?? $terms['custom_splits'] ?? [];

        // ── In-advance period terms ───────────────────────────────────
        // Quarterly / Semi-annually / Annually are collected IN ADVANCE:
        // all months in each period are collected at the FIRST month of that period.
        if (in_array($type, ['quarterly', 'semi_annually', 'annually'])) {
            $periodSize = match ($type) {
                'quarterly'     => 3,
                'semi_annually' => 6,
                'annually'      => 12,
            };
            for ($m = 0; $m < 12; $m++) {
                if ($monthly[$m] == 0) continue;
                $periodStart = (int) floor($m / $periodSize) * $periodSize;
                $collected[$periodStart] += $monthly[$m];
            }
            return $collected;
        }

        for ($m = 0; $m < 12; $m++) {
            $due = $monthly[$m];
            if ($due == 0) continue;

            switch ($type) {
                case 'monthly':
                case 'cash':
                    $collected[$m] += $due;
                    break;
                case 'net30':
                    if ($m + 1 < 12) $collected[$m + 1] += $due;
                    break;
                case 'net60':
                    if ($m + 2 < 12) $collected[$m + 2] += $due;
                    break;
                case 'net90':
                    if ($m + 3 < 12) $collected[$m + 3] += $due;
                    break;
                case 'custom':
                    foreach ($customSplit as $split) {
                        $offset  = (int) round(($split['days'] ?? $split['month_offset'] ?? 0) / 30);
                        $pct     = (float) ($split['pct'] ?? 0);
                        $targetM = $m + $offset;
                        if ($targetM < 12) {
                            $collected[$targetM] += round($due * $pct / 100, 2);
                        }
                    }
                    break;
                default:
                    $collected[$m] += $due;
            }
        }

        return $collected;
    }
}