<?php

namespace App\Services\FinancialResults;

use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use Illuminate\Support\Facades\DB;

/**
 * BusinessUnitPLBuilder
 *
 * Reusable engine that builds a per-Business-Unit Income Statement from
 * already-computed aggregator outputs.
 *
 * Inputs (all from existing FinancialResults aggregators):
 *   $rev      — RevenueAggregator output
 *   $manpower — ManpowerAggregator output
 *   $expenses — ExpensesAggregator output (post second pass)
 *   $dep      — DepreciationAggregator output
 *
 * The builder is split into small focused methods so that BUVarianceBuilder
 * can call buildOne() twice — once with plan inputs, once with actual mirror
 * inputs — and get directly comparable per-BU P&L structures.
 *
 * Each output line carries identifying metadata so a downstream consumer
 * (the variance builder) can match plan lines to their actual sources:
 *   revenue_lines[i].si_id          — service_item id
 *   cos/sales/admin_mp_lines[i].dept_name
 *   cos/sales/admin_exp_lines[i].row_id            — single source row (percentage / per_employee)
 *   cos/sales/admin_exp_lines[i].aggregated_rows   — [{row_id, monthly[12]}] for Fixed & One-Time
 *   bonus_lines[i].bonus_row_id
 */
class BusinessUnitPLBuilder
{
    public function __construct(
        private readonly Company $company,
        private readonly FinancialAnnualPlan $plan
    ) {
    }

    // ─────────────────────────────────────────────────────────────────
    //  PUBLIC API
    // ─────────────────────────────────────────────────────────────────

    /**
     * Build the full set of per-BU P&L blocks plus the company-level
     * monthly arrays consumed by the BU view.
     *
     * @param array $rev       RevenueAggregator output
     * @param array $manpower  ManpowerAggregator output
     * @param array $expenses  ExpensesAggregator output
     * @param array $dep       DepreciationAggregator output
     * @param array $allocation   [buName => percent]   may be empty (auto-equal)
     * @param array $options   ['bu_breakdowns_per_row' => bool]
     */
    public function build(
        array $rev,
        array $manpower,
        array $expenses,
        array $dep,
        array $allocation = [],
        array $options = []
    ): array {
        $businessUnits = $this->resolveBusinessUnits();

        if (empty($businessUnits)) {
            return [
                'business_units'        => [],
                'bu_data'               => [],
                'allocation'            => (object) [],
                'company_depreciation'  => array_fill(0, 12, 0.0),
                'company_rou_amort'     => array_fill(0, 12, 0.0),
                'company_finance_costs' => array_fill(0, 12, 0.0),
                'corporate_tax_rate'    => (float) ($this->plan->corporate_tax_rate ?? 0),
            ];
        }

        if (empty($allocation)) {
            $equal = round(100 / count($businessUnits), 4);
            foreach ($businessUnits as $bu) {
                $allocation[$bu] = $equal;
            }
        }

        $siToBU       = $this->siToBUMap();
        $deptToBU     = $this->deptToBUMap();
        $catBUNames   = $this->catBUNamesMap($siToBU);

        // ── Company-level figures the BU report must add up to ────────
        // Run once: finance costs, LT dividends, income tax and other revenues
        // all come from the company statement so the BU view cannot drift from it.
        $fr = $options['company_fr'] ?? null;
        if ($fr === null) {
            try {
                $fr = (new FinancialResultsAggregator($this->plan))->build();
            } catch (\Throwable $e) {
                $fr = [];
            }
        }
        $companyPL = $fr['pl']        ?? [];
        $otherRev  = $fr['other_rev'] ?? [];

        // Use the company statement's OWN manpower and expense figures. The controller
        // builds a rougher first pass, so variable bonuses and profit-based costs came out
        // lower here than on the company P&L and the units did not add up.
        if (!empty($fr['manpower'])) { $manpower = $fr['manpower']; }
        if (!empty($fr['expenses'])) { $expenses = $fr['expenses']; }

        // Fixed / one-time rows are split from the plan's saved row amounts. In the closed months of a
        // Modified plan the company statement uses the ACTUAL amount of each row, so hand the units the
        // same company figure (otherwise ~56,000 of actual cost never reached any unit).
        $lockedIdx = match ($this->plan->modified_stage ?? 'master') {
            'q1' => [0, 1, 2], 'q2' => [0, 1, 2, 3, 4, 5], 'q3' => [0, 1, 2, 3, 4, 5, 6, 7, 8], default => [],
        };
        $companyRowMonthly = [];
        if ($lockedIdx) {
            foreach ($expenses['expense_lines'] ?? [] as $el) {
                if (!empty($el['id'])) {
                    $companyRowMonthly[(int) $el['id']] = array_values($el['monthly'] ?? []);
                }
            }
        }
        $buBreakdowns = $this->loadBuBreakdowns(
            $options['bu_breakdowns_per_row'] ?? false, $allocation, $companyRowMonthly, $lockedIdx
        );

        // Everything the BU report needs to share costs fairly
        $ctx = $this->buildContext($rev, $otherRev, $siToBU, $allocation, $businessUnits);

        $enrichedExpLines = $this->enrichExpenseLines(
            $expenses['expense_lines'] ?? [],
            $siToBU,
            $deptToBU,
            $catBUNames
        );

        $enrichedBonusLines = $this->enrichBonusLines(
            $expenses['bonus_lines'] ?? [],
            $deptToBU
        );

        $companyDep = $dep['depreciation']     ?? array_fill(0, 12, 0.0);
        // ROU amortisation is not in the depreciation aggregator output - it comes from the
        // company P&L (opening-balance ROU schedules).
        $companyRou = isset($companyPL['rou_amortization'])
            ? array_map(fn($v) => round((float) $v, 2), array_values($companyPL['rou_amortization']))
            : ($dep['rou_amortization'] ?? array_fill(0, 12, 0.0));
        // Company finance costs: take them from the company P&L (it already runs the
        // overdraft engine month by month). The old estimate used a flat opening ODA.
        $companyFC  = isset($companyPL['total_interest'])
            ? array_map(fn($v) => round((float) $v, 2), array_values($companyPL['total_interest']))
            : $this->companyFinanceCosts($dep);
        $companyDiv = isset($companyPL['lt_dividends'])
            ? array_map(fn($v) => round((float) $v, 2), array_values($companyPL['lt_dividends']))
            : array_fill(0, 12, 0.0);
        $companyTax = isset($companyPL['income_tax'])
            ? array_map(fn($v) => round((float) $v, 2), array_values($companyPL['income_tax']))
            : null;
        $companyAnnualEBT = isset($companyPL['ebt']) ? array_sum($companyPL['ebt']) : null;

        $corpTax = (float) ($this->plan->corporate_tax_rate ?? 0) / 100;

        $buData = [];
        foreach ($businessUnits as $buName) {
            $buData[$buName] = $this->buildOneBU(
                $buName,
                $rev,
                $manpower,
                $expenses,
                $enrichedExpLines,
                $enrichedBonusLines,
                $companyDep,
                $companyRou,
                $companyFC,
                $allocation,
                $corpTax,
                $siToBU,
                $deptToBU,
                $buBreakdowns,
                $ctx,
                $companyDiv,
                $companyTax,
                $companyAnnualEBT
            );
        }

        $reconciliation = $this->buildReconciliation($buData, $companyPL);

        return [
            'business_units'        => $businessUnits,
            'bu_data'               => $buData,
            'reconciliation'        => $reconciliation,
            'allocation'            => $allocation,
            'company_depreciation'  => array_map(fn($v) => round($v, 2), $companyDep),
            'company_rou_amort'     => array_map(fn($v) => round($v, 2), $companyRou),
            'company_finance_costs' => array_map(fn($v) => round($v, 2), $companyFC),
            // lease interest part of the finance costs (the Variance report swaps it for what was typed)
            'company_lease_interest' => isset($companyPL['lease_interest'])
                ? array_map(fn($v) => round((float) $v, 2), array_values($companyPL['lease_interest']))
                : $this->leaseInterestFromOB(DB::table('plan_opening_balances')->where('plan_id', $this->masterPlanId())->first()),
            'corporate_tax_rate'    => (float) ($this->plan->corporate_tax_rate ?? 0),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  CONTEXT — links between services, categories, departments and units
    //  that the sharing rules need. Built once per report.
    // ─────────────────────────────────────────────────────────────────
    private function buildContext(array $rev, array $otherRev, array $siToBU, array $allocation, array $businessUnits): array
    {
        $z12   = array_fill(0, 12, 0.0);
        $alloc = [];
        foreach ($businessUnits as $bu) $alloc[$bu] = (float) ($allocation[$bu] ?? 0) / 100;

        // Monthly revenue per service item
        $itemRev = [];
        foreach ($rev['revenue_tree'] ?? [] as $svc) {
            if (!empty($svc['id'])) $itemRev[$svc['id']] = array_values($svc['monthly'] ?? $z12);
        }

        // Which service items sit in which category (Company Settings)
        $catItems = [];
        foreach (DB::table('service_items')->where('company_id', $this->company->id)->get(['id', 'service_category_id']) as $it) {
            if ($it->service_category_id) $catItems[$it->service_category_id][] = (int) $it->id;
        }

        // ── Other revenues → unit shares from the services they are built on ──
        $orevRows = DB::table('plan_other_revenues')->where('plan_id', $this->plan->id)->get()->keyBy('id');
        $masterId = $this->masterPlanId();
        $masterRows = $masterId === (int) $this->plan->id
            ? $orevRows
            : DB::table('plan_other_revenues')->where('plan_id', $masterId)->orderBy('sort_order')->orderBy('id')->get()->values();

        $otherOut = [];
        $i = 0;
        foreach ($otherRev['lines'] ?? [] as $line) {
            $row = $orevRows->get($line['id'] ?? 0);
            $baseIds = $row ? (json_decode($row->service_item_ids ?? '[]', true) ?: []) : [];

            // master row id (actuals are stored under it)
            $mId = (int) ($line['id'] ?? 0);
            if ($masterId !== (int) $this->plan->id && $row) {
                $match = $masterRows->first(fn($r) => ($r->name ?? '') === ($row->name ?? '') && $r->sort_order == $row->sort_order)
                      ?? ($masterRows[$i] ?? null);
                $mId = $match ? (int) $match->id : $mId;
            }
            $i++;
            $mCostIds = DB::table('plan_other_revenue_costs')->where('plan_other_revenue_id', $mId)->pluck('id')->map(fn($v) => (int) $v)->all();

            $shares = [];
            foreach ($businessUnits as $bu) {
                $arr = [];
                for ($m = 0; $m < 12; $m++) {
                    $tot = 0.0; $buW = 0.0; $sharedW = 0.0;
                    foreach ($baseIds as $sid) {
                        $w = (float) ($itemRev[$sid][$m] ?? 0);
                        $tot += $w;
                        $b = $siToBU[$sid] ?? null;
                        if ($b === $bu) $buW += $w;
                        elseif ($b === null || $b === '') $sharedW += $w;
                    }
                    $arr[$m] = $tot > 0 ? ($buW + $sharedW * $alloc[$bu]) / $tot : $alloc[$bu];
                }
                $shares[$bu] = $arr;
            }

            $otherOut[] = [
                'name'            => $line['name'] ?? 'Other revenue',
                'master_id'       => $mId,
                'master_cost_ids' => $mCostIds,
                'monthly'         => array_values($line['monthly'] ?? $z12),
                'costs'           => array_values($line['costs'] ?? $z12),
                'shares'          => $shares,
            ];
        }

        // ── Per-employee expenses → shares from headcount of the departments they apply to ──
        $deptBU = DB::table('manpower_departments')->where('company_id', $this->company->id)->pluck('business_unit_name', 'id')->toArray();
        $mpRows = DB::table('plan_manpower_rows')->where('plan_id', $this->plan->id)
            ->get(['manpower_department_id', 'manpower_title_id', 'monthly_count']);
        $perEmp = [];
        $peRows = DB::table('plan_expense_rows')->where('plan_id', $this->plan->id)->where('tab_type', 'per_employee')
            ->get(['id', 'applied_department_ids', 'applied_title_ids']);
        foreach ($peRows as $pe) {
            $deptIds  = json_decode($pe->applied_department_ids ?? '[]', true) ?: [];
            $titleIds = json_decode($pe->applied_title_ids ?? '[]', true) ?: [];
            $buHC = []; $sharedHC = $z12;
            foreach ($businessUnits as $bu) $buHC[$bu] = $z12;
            foreach ($mpRows as $mr) {
                if ($deptIds && !in_array((int) $mr->manpower_department_id, array_map('intval', $deptIds), true)) continue;
                if ($titleIds && !in_array((int) $mr->manpower_title_id, array_map('intval', $titleIds), true)) continue;
                $counts = json_decode($mr->monthly_count ?? '[]', true) ?: [];
                $b = $deptBU[$mr->manpower_department_id] ?? null;
                for ($m = 0; $m < 12; $m++) {
                    $c = (float) ($counts[$m] ?? 0);
                    if ($b !== null && $b !== '' && isset($buHC[$b])) $buHC[$b][$m] += $c;
                    else $sharedHC[$m] += $c;
                }
            }
            foreach ($businessUnits as $bu) {
                $arr = [];
                for ($m = 0; $m < 12; $m++) {
                    $tot = $sharedHC[$m];
                    foreach ($businessUnits as $b2) $tot += $buHC[$b2][$m];
                    $arr[$m] = $tot > 0 ? ($buHC[$bu][$m] + $sharedHC[$m] * $alloc[$bu]) / $tot : $alloc[$bu];
                }
                $perEmp[$pe->id][$bu] = $arr;
            }
        }

        return [
            'si_to_bu'            => $siToBU,
            'item_rev'            => $itemRev,
            'cat_items'           => $catItems,
            'other_rev'           => $otherOut,
            'per_employee_shares' => $perEmp,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  RECONCILIATION — do the units add up to the company statement?
    // ─────────────────────────────────────────────────────────────────
    private function buildReconciliation(array $buData, array $companyPL): array
    {
        if (empty($companyPL)) return [];

        $sumBU = function (string $key) use ($buData): float {
            $t = 0.0;
            foreach ($buData as $bu) $t += (float) ($bu['annual'][$key] ?? 0);
            return round($t, 2);
        };
        $co = fn(string $key) => round((float) ($companyPL['annual'][$key] ?? array_sum($companyPL[$key] ?? [])), 2);

        $rows = [];
        foreach ([
            ['Total revenue',  'revenue',    'total_revenue'],
            ['Gross profit',   'gross_profit', 'gross_profit'],
            ['EBITDA',         'ebitda',     'ebitda'],
            ['EBIT',           'ebit',       'ebit'],
            ['Income before tax', 'ebt',     'ebt'],
            ['Income tax',     'income_tax', 'income_tax'],
            ['Net income',     'net_income', 'net_income'],
        ] as [$label, $buKey, $coKey]) {
            $b = $sumBU($buKey);
            $c = $co($coKey);
            $rows[] = ['label' => $label, 'company' => $c, 'business_units' => $b, 'difference' => round($b - $c, 2)];
        }
        return $rows;
    }

    // ─────────────────────────────────────────────────────────────────
    //  BUILD ONE BU P&L
    // ─────────────────────────────────────────────────────────────────
    private function buildOneBU(
        string $buName,
        array  $rev,
        array  $manpower,
        array  $expenses,
        array  $enrichedExpLines,
        array  $enrichedBonusLines,
        array  $companyDep,
        array  $companyRou,
        array  $companyFC,
        array  $allocation,
        float  $corpTax,
        array  $siToBU,
        array  $deptToBU,
        array  $buBreakdowns,
        array  $ctx = [],
        array  $companyDiv = [],
        ?array $companyTax = null,
        ?float $companyAnnualEBT = null
    ): array {
        $ann = fn(array $a) => round(array_sum($a), 2);
        $z12 = array_fill(0, 12, 0.0);
        $alloc = (float) ($allocation[$buName] ?? 0) / 100;   // the user's allocation base for this unit

        // ── 1. Revenue ────────────────────────────────────────────────
        $revMonthly   = array_fill(0, 12, 0.0);
        $revenueLines = [];

        foreach ($rev['revenue_tree'] ?? [] as $svc) {
            $siId = $svc['id'] ?? null;
            $siBU = $siId ? ($siToBU[$siId] ?? null) : null;
            // A service with no Business Unit in Company Settings is shared:
            // every unit carries its slice according to the allocation base.
            $share = $siBU === $buName ? 1.0 : (($siBU === null || $siBU === '') ? $alloc : 0.0);
            if ($share <= 0) continue;

            $monthly = array_values($svc['monthly'] ?? $z12);
            for ($m = 0; $m < 12; $m++) {
                $revMonthly[$m] += (float) ($monthly[$m] ?? 0) * $share;
            }
            $revenueLines[] = [
                'label'   => ($svc['name'] ?? '—') . ($share < 1 ? ' (shared)' : ''),
                'si_id'   => $siId,
                'share'   => $share,
                'monthly' => array_map(fn($v) => round($v * $share, 2), $monthly),
                'annual'  => round(array_sum($monthly) * $share, 2),
            ];
        }
        $grossOnlyMonthly = array_map(fn($v) => round($v, 2), $revMonthly);

        // ── 1b. Other revenues (linked to services → their Business Unit) ──
        foreach ($ctx['other_rev'] ?? [] as $or) {
            $share = $or['shares'][$buName] ?? null;
            if ($share === null) continue;
            $mm = [];
            for ($m = 0; $m < 12; $m++) {
                $mm[$m] = round(((float) ($or['monthly'][$m] ?? 0)) * (float) ($share[$m] ?? 0), 2);
                $revMonthly[$m] += $mm[$m];
            }
            if (array_sum($mm) == 0.0) continue;
            $revenueLines[] = [
                'label'          => 'Other revenue — ' . $or['name'],
                'si_id'          => null,
                'orev_master_id' => $or['master_id'],
                'share_monthly'  => array_map(fn($v) => round((float) $v, 6), $share),
                'monthly'        => $mm,
                'annual'         => round(array_sum($mm), 2),
            ];
        }
        $revMonthly  = array_map(fn($v) => round($v, 2), $revMonthly);

        $annualCoRev = round(array_sum($rev['gross_revenue'] ?? array_fill(0, 12, 0.0)), 2);
        $revShare    = $annualCoRev > 0 ? $ann($grossOnlyMonthly) / $annualCoRev : 0.0;

        // ── 2. Direct Customer Expenses ───────────────────────────────
        $directTotal = $expenses['direct_expenses']['monthly'] ?? array_fill(0, 12, 0.0);
        $directBU    = array_map(fn($v) => round($v * $revShare, 2), $directTotal);

        // ── 3 & 4. COS Manpower + Expenses ────────────────────────────
        $cosMP  = $this->manpowerForBU($buName, 'cost_of_service', $manpower['department_lines'] ?? [], $deptToBU, $alloc);
        $cosExp = $this->expForBU($buName, 'cost_of_service', $enrichedExpLines, $revShare, $revMonthly, $buBreakdowns, $ctx, $alloc);

        // ── 5. Gross Profit ───────────────────────────────────────────
        $grossProfit = [];
        for ($m = 0; $m < 12; $m++) {
            $grossProfit[$m] = round(
                $revMonthly[$m] - $directBU[$m] - $cosMP['total'][$m] - $cosExp['total'][$m],
                2
            );
        }

        // ── 6 & 7. Sales + Admin ──────────────────────────────────────
        $salMP  = $this->manpowerForBU($buName, 'sales_marketing', $manpower['department_lines'] ?? [], $deptToBU, $alloc);
        $salExp = $this->expForBU($buName, 'sales_marketing', $enrichedExpLines, $revShare, $revMonthly, $buBreakdowns, $ctx, $alloc);
        $admMP  = $this->manpowerForBU($buName, 'admin_general', $manpower['department_lines'] ?? [], $deptToBU, $alloc);
        $admExp = $this->expForBU($buName, 'admin_general', $enrichedExpLines, $revShare, $revMonthly, $buBreakdowns, $ctx, $alloc);

        $totalSales = array_map(fn($m, $e) => round($m + $e, 2), $salMP['total'], $salExp['total']);
        $totalAdmin = array_map(fn($m, $e) => round($m + $e, 2), $admMP['total'], $admExp['total']);

        // ── 8. Employee Bonus ─────────────────────────────────────────
        $bonus = $this->bonusForBU($buName, $enrichedBonusLines, $alloc);

        // ── 9. EBITDA ─────────────────────────────────────────────────
        $ebitda = [];
        for ($m = 0; $m < 12; $m++) {
            $ebitda[$m] = round(
                $grossProfit[$m] - $totalSales[$m] - $totalAdmin[$m] - $bonus['total'][$m],
                2
            );
        }

        // ── 10. Depreciation & ROU ────────────────────────────────────
        $allocPct = (float) ($allocation[$buName] ?? 0) / 100;
        $depBU    = array_map(fn($v) => round($v * $allocPct, 2), $companyDep);
        $rouBU    = array_map(fn($v) => round($v * $allocPct, 2), $companyRou);
        $totalDA  = array_map(fn($d, $r) => round($d + $r, 2), $depBU, $rouBU);

        // ── 11. EBIT ──────────────────────────────────────────────────
        $ebit = array_map(fn($e, $da) => round($e - $da, 2), $ebitda, $totalDA);

        // ── 12. Finance Costs — shared, split by the allocation base ──
        $fc = array_map(fn($v) => round($v * $alloc, 2), $companyFC);

        // ── 12b. Other income (LT investment dividends / losses) — shared ─
        $div = array_map(fn($v) => round(((float) $v) * $alloc, 2), $companyDiv ?: $z12);

        // ── 13. EBT ───────────────────────────────────────────────────
        $ebt       = array_map(fn($e, $f, $d) => round($e + $d - $f, 2), $ebit, $fc, $div);
        $annualEBT = $ann($ebt);

        // ── 14. Corporate Tax ─────────────────────────────────────────
        // The company books one tax charge (December, only if the year is profitable).
        // Each unit carries its share of that charge in proportion to its own profit,
        // so the unit taxes add up to the company tax exactly.
        $tax = $z12;
        if ($companyTax !== null && $companyAnnualEBT !== null && abs($companyAnnualEBT) > 0.005) {
            $ratio = $annualEBT / $companyAnnualEBT;
            foreach ($companyTax as $mi => $t) {
                $tax[$mi] = round($t * $ratio, 2);
            }
        } elseif ($annualEBT > 0 && $corpTax > 0) {
            $tax[11] = round($annualEBT * $corpTax, 2);
        }

        // ── 15. Net Income ────────────────────────────────────────────
        $netIncome = array_map(fn($e, $t) => round($e - $t, 2), $ebt, $tax);

        return [
            'bu_name'            => $buName,
            'revenue'            => $revMonthly,
            'revenue_lines'      => $revenueLines,
            'direct_expenses'    => $directBU,
            'cos_manpower'       => $cosMP['total'],
            'cos_manpower_lines' => $cosMP['lines'],
            'cos_expenses'       => $cosExp['total'],
            'cos_expense_lines'  => $cosExp['lines'],
            'gross_profit'       => $grossProfit,
            'sales_manpower'     => $salMP['total'],
            'sales_mp_lines'     => $salMP['lines'],
            'sales_expenses'     => $salExp['total'],
            'sales_exp_lines'    => $salExp['lines'],
            'total_sales'        => $totalSales,
            'admin_manpower'     => $admMP['total'],
            'admin_mp_lines'     => $admMP['lines'],
            'admin_expenses'     => $admExp['total'],
            'admin_exp_lines'    => $admExp['lines'],
            'total_admin'        => $totalAdmin,
            'employee_bonus'     => $bonus['total'],
            'bonus_lines'        => $bonus['lines'],
            'ebitda'             => $ebitda,
            'depreciation'       => $depBU,
            'rou_amortization'   => $rouBU,
            'total_da'           => $totalDA,
            'ebit'               => $ebit,
            'finance_costs'      => $fc,
            'lt_dividends'       => $div,
            'ebt'                => $ebt,
            'income_tax'         => $tax,
            'net_income'         => $netIncome,
            'rev_share_pct'      => round($revShare * 100, 2),
            'alloc_pct'          => round($allocPct * 100, 2),
            'annual'             => [
                'revenue'          => $ann($revMonthly),
                'direct_expenses'  => $ann($directBU),
                'cos_manpower'     => $ann($cosMP['total']),
                'cos_expenses'     => $ann($cosExp['total']),
                'gross_profit'     => $ann($grossProfit),
                'total_sales'      => $ann($totalSales),
                'total_admin'      => $ann($totalAdmin),
                'employee_bonus'   => $ann($bonus['total']),
                'ebitda'           => $ann($ebitda),
                'depreciation'     => $ann($depBU),
                'rou_amortization' => $ann($rouBU),
                'total_da'         => $ann($totalDA),
                'ebit'             => $ann($ebit),
                'finance_costs'    => $ann($fc),
                'lt_dividends'     => $ann($div),
                'ebt'              => $ann($ebt),
                'income_tax'       => $ann($tax),
                'net_income'       => $ann($netIncome),
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  MANPOWER FOR BU
    // ─────────────────────────────────────────────────────────────────
    private function manpowerForBU(string $buName, string $costCenter, array $deptLines, array $deptToBU, float $alloc = 0.0): array
    {
        $total = array_fill(0, 12, 0.0);
        $lines = [];

        foreach ($deptLines as $dept) {
            if (($dept['cost_center'] ?? '') !== $costCenter) continue;

            // A department that belongs to a Business Unit is charged to that unit.
            // A shared department (Admin, Finance, Sales...) has no unit: every unit
            // carries its slice according to the allocation base the user filled in.
            $deptBU = $deptToBU[$dept['name']] ?? null;
            if ($deptBU === $buName) {
                $share = 1.0;
            } elseif ($deptBU === null || $deptBU === '') {
                $share = $alloc;
            } else {
                continue;
            }
            if ($share <= 0) continue;

            $monthly = array_values($dept['gross'] ?? array_fill(0, 12, 0.0));
            for ($m = 0; $m < 12; $m++) {
                $total[$m] += (float) ($monthly[$m] ?? 0) * $share;
            }
            $lines[] = [
                'label'     => $dept['name'] . ($share < 1 ? ' (shared)' : ''),
                'dept_name' => $dept['name'],
                'share'     => $share,
                'monthly'   => array_map(fn($v) => round($v * $share, 2), $monthly),
                'annual'    => round(array_sum($monthly) * $share, 2),
            ];
        }

        return [
            'total' => array_map(fn($v) => round($v, 2), $total),
            'lines' => $lines,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  EXPENSES FOR BU
    // ─────────────────────────────────────────────────────────────────
    private function expForBU(
        string $buName,
        string $costCenter,
        array  $lines,
        float  $revShare,
        array  $buRevMonthly,
        array  $buBreakdowns,
        array  $ctx = [],
        float  $alloc = 0.0
    ): array {
        $z     = array_fill(0, 12, 0.0);
        $total = $z;
        $out   = [];

        // ── Fixed/one_time: one aggregated block from buBreakdowns ────
        $fixedCcMonthly = $buBreakdowns[$buName][$costCenter] ?? null;
        if ($fixedCcMonthly !== null) {
            $monthly = array_slice(array_pad(array_map('floatval', array_values($fixedCcMonthly)), 12, 0.0), 0, 12);
            $annual  = round(array_sum($monthly), 2);
            $aggregatedRows = $buBreakdowns['__per_row__'][$buName][$costCenter] ?? [];
            if ($annual != 0) {
                for ($m = 0; $m < 12; $m++) $total[$m] += $monthly[$m];
                $out[] = [
                    'label'           => 'Fixed & One-Time Expenses',
                    'tab'             => 'fixed_recurring',
                    'monthly'         => array_map(fn($v) => round($v, 2), $monthly),
                    'annual'          => $annual,
                    'aggregated_rows' => $aggregatedRows,
                ];
            }
        }

        // ── Percentage and per_employee: the company line × this unit's share ──
        // Percentage-of-revenue / cost-per-unit costs belong to the services they
        // are linked to (item or category in Company Settings) and so to the unit
        // that owns those services. Per-employee costs follow the headcount of
        // the departments they apply to. Anything not linked is shared by the
        // allocation base. In every case the unit shares add up to 100%.
        foreach ($lines as $line) {
            if (($line['cost_center'] ?? '') !== $costCenter) continue;

            $tab = $line['tab_type'] ?? '';
            if ($tab === 'fixed_recurring' || $tab === 'one_time') continue;

            $companyMonthly = array_map('floatval', array_pad(array_values($line['monthly'] ?? $z), 12, 0.0));
            $rowId          = $line['id'] ?? null;
            $share          = null;

            if ($tab === 'percentage') {
                $share = $this->percentageShare($line, $buName, $ctx, $alloc);
            } elseif ($tab === 'per_employee') {
                $share = $ctx['per_employee_shares'][$rowId][$buName] ?? array_fill(0, 12, $alloc);
            }
            if ($share === null) continue;

            $monthly = [];
            for ($m = 0; $m < 12; $m++) $monthly[$m] = round($companyMonthly[$m] * (float) ($share[$m] ?? 0), 2);
            if (array_sum($monthly) == 0.0) continue;

            for ($m = 0; $m < 12; $m++) $total[$m] += $monthly[$m];
            $out[] = [
                'label'   => $line['label'],
                'tab'     => $tab,
                'row_id'  => $rowId,
                'monthly' => $monthly,
                'annual'  => round(array_sum($monthly), 2),
            ];
        }

        // ── Costs of other revenues (cost of service) ─────────────────
        if ($costCenter === 'cost_of_service') {
            foreach ($ctx['other_rev'] ?? [] as $or) {
                $share = $or['shares'][$buName] ?? null;
                if ($share === null) continue;
                $mm = [];
                for ($m = 0; $m < 12; $m++) $mm[$m] = round(((float) ($or['costs'][$m] ?? 0)) * (float) ($share[$m] ?? 0), 2);
                if (array_sum($mm) == 0.0) continue;
                for ($m = 0; $m < 12; $m++) $total[$m] += $mm[$m];
                $out[] = [
                    'label'                => 'Other revenue costs — ' . $or['name'],
                    'tab'                  => 'other_rev_cost',
                    'orev_cost_master_ids' => $or['master_cost_ids'],
                    'share_monthly'        => array_map(fn($v) => round((float) $v, 6), $share),
                    'monthly'              => $mm,
                    'annual'               => round(array_sum($mm), 2),
                ];
            }
        }

        return [
            'total' => array_map(fn($v) => round($v, 2), $total),
            'lines' => $out,
        ];
    }

    /** Monthly share (0..1) of a percentage-of-revenue expense line that belongs to one unit. */
    private function percentageShare(array $line, string $buName, array $ctx, float $alloc): array
    {
        $siId  = $line['service_item_id']     ?? null;
        $catId = $line['service_category_id'] ?? null;
        $siToBU   = $ctx['si_to_bu']  ?? [];
        $itemRev  = $ctx['item_rev']  ?? [];
        $catItems = $ctx['cat_items'] ?? [];

        if ($siId) {
            $bu = $siToBU[$siId] ?? null;
            $v  = $bu === $buName ? 1.0 : (($bu === null || $bu === '') ? $alloc : 0.0);
            return array_fill(0, 12, $v);
        }

        if ($catId && !empty($catItems[$catId])) {
            $share = array_fill(0, 12, 0.0);
            for ($m = 0; $m < 12; $m++) {
                $totalW = 0.0; $buW = 0.0; $sharedW = 0.0;
                foreach ($catItems[$catId] as $itemId) {
                    $w = (float) ($itemRev[$itemId][$m] ?? 0);
                    $totalW += $w;
                    $bu = $siToBU[$itemId] ?? null;
                    if ($bu === $buName) $buW += $w;
                    elseif ($bu === null || $bu === '') $sharedW += $w;
                }
                $share[$m] = $totalW > 0 ? ($buW + $sharedW * $alloc) / $totalW : $alloc;
            }
            return $share;
        }

        return array_fill(0, 12, $alloc);
    }

    // ─────────────────────────────────────────────────────────────────
    //  BONUS FOR BU
    // ─────────────────────────────────────────────────────────────────
    private function bonusForBU(string $buName, array $enrichedBonusLines, float $alloc = 0.0): array
    {
        $total = array_fill(0, 12, 0.0);
        $lines = [];

        foreach ($enrichedBonusLines as $line) {
            $deptBU = $line['dept_bu_name'] ?? null;
            if ($deptBU === $buName) {
                $share = 1.0;
            } elseif ($deptBU === null || $deptBU === '') {
                $share = $alloc;      // shared department → allocation base
            } else {
                continue;
            }
            if ($share <= 0) continue;

            $monthly = array_values($line['monthly'] ?? array_fill(0, 12, 0.0));
            for ($m = 0; $m < 12; $m++) {
                $total[$m] += (float) ($monthly[$m] ?? 0) * $share;
            }
            $lines[] = [
                'label'        => $line['label'] . ($share < 1 ? ' (shared)' : ''),
                'bonus_row_id' => $line['id'] ?? null,
                'share'        => $share,
                'monthly'      => array_map(fn($v) => round($v * $share, 2), $monthly),
                'annual'       => round(array_sum($monthly) * $share, 2),
            ];
        }

        return [
            'total' => array_map(fn($v) => round($v, 2), $total),
            'lines' => $lines,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  ENRICH EXPENSE LINES
    // ─────────────────────────────────────────────────────────────────
    private function enrichExpenseLines(
        array $lines,
        array $siToBU,
        array $deptToBU,
        array $catBUNames
    ): array {
        if (empty($lines)) return $lines;

        $rowMeta = DB::table('plan_expense_rows as r')
            ->leftJoin('manpower_departments as d', 'd.id', '=', 'r.manpower_department_id')
            ->where('r.plan_id', $this->plan->id)
            ->whereIn('r.tab_type', ['percentage', 'fixed_recurring', 'one_time', 'per_employee'])
            ->select(
                'r.id',
                'r.tab_type',
                'r.service_item_id',
                'r.service_category_id',
                'r.rate',
                'd.business_unit_name as dept_bu_name'
            )
            ->get()
            ->keyBy('id');

        return array_map(function (array $line) use ($rowMeta, $siToBU, $catBUNames) {
            $rowId = $line['id'] ?? null;
            $meta  = $rowId ? $rowMeta->get($rowId) : null;

            $line['si_bu_name']   = null;
            $line['cat_bu_names'] = [];
            $line['dept_bu_name'] = null;
            $line['rate']         = 0.0;
            $line['service_item_id']     = null;
            $line['service_category_id'] = null;

            if (!$meta) return $line;

            $line['service_item_id']     = $meta->service_item_id ? (int) $meta->service_item_id : null;
            $line['service_category_id'] = $meta->service_category_id ? (int) $meta->service_category_id : null;
            $line['rate']         = (float) ($meta->rate ?? 0);
            $line['dept_bu_name'] = $meta->dept_bu_name ?? null;

            if ($meta->service_item_id) {
                $line['si_bu_name'] = $siToBU[$meta->service_item_id] ?? null;
            } elseif ($meta->service_category_id) {
                $line['cat_bu_names'] = array_keys($catBUNames[$meta->service_category_id] ?? []);
            }

            return $line;
        }, $lines);
    }

    // ─────────────────────────────────────────────────────────────────
    //  ENRICH BONUS LINES
    // ─────────────────────────────────────────────────────────────────
    private function enrichBonusLines(array $lines, array $deptToBU): array
    {
        if (empty($lines)) return $lines;

        $bonusRowMeta = DB::table('plan_expense_rows as r')
            ->leftJoin('manpower_departments as d', 'd.id', '=', 'r.manpower_department_id')
            ->where('r.plan_id', $this->plan->id)
            ->where('r.tab_type', 'employee_bonus')
            ->select('r.id', 'r.department_name', 'r.title_name', 'd.business_unit_name as dept_bu_name')
            ->get();

        $byDeptTitle = [];
        $byDept      = [];
        foreach ($bonusRowMeta as $meta) {
            $deptTitleLabel = trim(($meta->department_name ?? '') . ' — ' . ($meta->title_name ?? ''));
            $byDeptTitle[$deptTitleLabel] = $meta;
            if (!isset($byDept[$meta->department_name])) {
                $byDept[$meta->department_name] = $meta;
            }
        }

        return array_map(function (array $line) use ($byDeptTitle, $byDept, $deptToBU) {
            $label = $line['label'] ?? '';
            $meta  = $byDeptTitle[$label] ?? null;

            if (!$meta) {
                $deptName = trim(explode('—', $label)[0] ?? '');
                $meta     = $byDept[$deptName] ?? null;
            }

            $line['id']           = $line['id'] ?? ($meta ? (int) $meta->id : null);
            $line['dept_bu_name'] = $meta ? ($meta->dept_bu_name ?? null) : ($deptToBU[$label] ?? null);

            return $line;
        }, $lines);
    }

    // ─────────────────────────────────────────────────────────────────
    //  LOAD BU BREAKDOWNS
    //
    //  Returns [buName => [cost_center => [m0..m11]]] aggregated.
    //  When $perRow = true, additionally returns under the special key
    //  '__per_row__' a [buName][cost_center] => [{row_id, monthly[12]}]
    //  so the variance builder can re-split actuals by the same plan ratio.
    // ─────────────────────────────────────────────────────────────────
    private function loadBuBreakdowns(bool $perRow = false, array $allocation = [], array $companyRowMonthly = [], array $lockedIdx = []): array
    {
        $rows = DB::table('plan_expense_rows as r')
            ->leftJoin('expense_categories as c', 'c.id', '=', 'r.expense_category_id')
            ->where('r.plan_id', $this->plan->id)
            ->whereIn('r.tab_type', ['fixed_recurring', 'one_time'])
            ->select('r.id', 'r.allocation_config', 'c.cost_center')
            ->get()
            ->keyBy('id');

        if ($rows->isEmpty()) return [];

        $businessUnits = $this->resolveBusinessUnits();
        if (empty($businessUnits)) return [];

        // ── BU revenue (1-indexed) for by_revenue splits ──────────────
        $buRevenue = [];
        foreach ($businessUnits as $bu) {
            $buRevenue[$bu] = array_fill(1, 12, 0.0);
        }
        $siToBU = $this->siToBUMap();
        $ftable = match ($this->plan->modified_stage ?? 'master') {
            'q1'    => 'plan_q1_forecasts',
            'q2'    => 'plan_q2_forecasts',
            'q3'    => 'plan_q3_forecasts',
            default => 'plan_master_forecasts',
        };
        foreach (DB::table($ftable)->where('plan_id', $this->plan->id)->get() as $fr) {
            $bu = $siToBU[$fr->service_item_id] ?? null;
            if (!$bu || !isset($buRevenue[$bu])) continue;
            for ($m = 1; $m <= 12; $m++) {
                $buRevenue[$bu][$m] += (float) ($fr->{"month{$m}"} ?? 0);
            }
        }

        // ── BU headcount (1-indexed) for by_manpower splits ───────────
        $buHeadcount = [];
        foreach ($businessUnits as $bu) {
            $buHeadcount[$bu] = array_fill(1, 12, 0.0);
        }
        $deptIdToBU = DB::table('manpower_departments')
            ->where('company_id', $this->plan->company_id)
            ->pluck('business_unit_name', 'id')
            ->toArray();
        foreach (DB::table('plan_manpower_rows')->where('plan_id', $this->plan->id)->get() as $mr) {
            $bu = $deptIdToBU[$mr->manpower_department_id] ?? null;
            if (!$bu || !isset($buHeadcount[$bu])) continue;
            $counts = json_decode($mr->monthly_count ?? '[]', true) ?? [];
            for ($m = 1; $m <= 12; $m++) {
                $buHeadcount[$bu][$m] += (float) ($counts[$m - 1] ?? 0);
            }
        }

        // ── Monthly amount per row from row_breakdown ────────────────
        $rowAmounts = [];
        foreach (DB::table('plan_expense_results')
            ->where('plan_id', $this->plan->id)
            ->orderBy('month_index')
            ->get(['month_index', 'row_breakdown']) as $result) {

            $mi = (int) $result->month_index - 1;
            if ($mi < 0 || $mi >= 12) continue;
            foreach (json_decode($result->row_breakdown ?? '[]', true) ?: [] as $entry) {
                $rid = $entry['row_id'] ?? null;
                if (!$rid || !$rows->has($rid)) continue;
                $rowAmounts[$rid][$mi] = (float) ($entry['amount'] ?? 0);
            }
        }

        // ── Distribute per row → [buName][cost_center][m0..m11] ──────
        $out    = [];
        $perRowOut = [];

        foreach ($rows as $rowId => $row) {
            $cc          = $row->cost_center ?? 'admin_general';
            $allocConfig = json_decode($row->allocation_config ?? '{}', true) ?: ['method' => 'equally', 'splits' => []];
            $monthly     = $rowAmounts[$rowId] ?? [];
            // Closed months of a Modified plan: use the company's (actual-blended) amount for this row
            if (isset($companyRowMonthly[$rowId])) {
                foreach ($lockedIdx as $li) {
                    $monthly[$li] = (float) ($companyRowMonthly[$rowId][$li] ?? 0);
                }
            }

            // Track this row's BU monthly distribution for ratio calc
            $rowPerBuMonthly = [];

            for ($m = 0; $m < 12; $m++) {
                $amt = (float) ($monthly[$m] ?? 0);
                if ($amt == 0) continue;

                $splits = $this->splitAcrossBUs($allocConfig, $businessUnits, $buRevenue, $buHeadcount, $m + 1, $allocation);
                foreach ($splits as $bu => $pct) {
                    $buAmt = $amt * $pct / 100;
                    if ($buAmt == 0) continue;
                    $out[$bu][$cc][$m] = ($out[$bu][$cc][$m] ?? 0.0) + $buAmt;
                    if ($perRow) {
                        $rowPerBuMonthly[$bu][$m] = ($rowPerBuMonthly[$bu][$m] ?? 0.0) + $buAmt;
                    }
                }
            }

            if ($perRow) {
                foreach ($rowPerBuMonthly as $bu => $monthlyByBu) {
                    $padded = array_fill(0, 12, 0.0);
                    foreach ($monthlyByBu as $m => $v) $padded[$m] = round($v, 2);
                    $perRowOut[$bu][$cc][] = [
                        'row_id'  => (int) $rowId,
                        'monthly' => $padded,
                    ];
                }
            }
        }

        if ($perRow) {
            $out['__per_row__'] = $perRowOut;
        }

        return $out;
    }

    private function splitAcrossBUs(
        array $allocConfig,
        array $businessUnits,
        array $buRevenue,
        array $buHeadcount,
        int   $month,
        array $allocation = []
    ): array {
        if (empty($businessUnits)) return [];

        $method = $allocConfig['method'] ?? 'equally';
        $splits = [];

        if ($method === 'equally') {
            // "Equally" follows the allocation base the user filled in on this page
            // (equal shares until they set their own).
            $hasBase = !empty($allocation) && abs(array_sum(array_map('floatval', $allocation)) - 100) < 0.5;
            $pct = 100.0 / count($businessUnits);
            foreach ($businessUnits as $bu) $splits[$bu] = $hasBase ? (float) ($allocation[$bu] ?? 0) : $pct;

        } elseif ($method === 'by_revenue') {
            $total = array_sum(array_map(fn($d) => $d[$month] ?? 0, $buRevenue));
            foreach ($businessUnits as $bu) {
                $splits[$bu] = $total > 0 ? (($buRevenue[$bu][$month] ?? 0) / $total) * 100 : 0;
            }

        } elseif ($method === 'by_manpower') {
            $total = array_sum(array_map(fn($d) => $d[$month] ?? 0, $buHeadcount));
            foreach ($businessUnits as $bu) {
                $splits[$bu] = $total > 0 ? (($buHeadcount[$bu][$month] ?? 0) / $total) * 100 : 0;
            }

        } elseif ($method === 'custom') {
            $customSplits = $allocConfig['splits'] ?? [];
            foreach ($businessUnits as $bu) $splits[$bu] = (float) ($customSplits[$bu] ?? 0);

        } else {
            $pct = 100.0 / count($businessUnits);
            foreach ($businessUnits as $bu) $splits[$bu] = $pct;
        }

        return $splits;
    }

    // ─────────────────────────────────────────────────────────────────
    //  COMPANY FINANCE COSTS
    // ─────────────────────────────────────────────────────────────────
    private function companyFinanceCosts(array $dep): array
    {
        $faLoanInterest = $dep['loan_interest'] ?? array_fill(0, 12, 0.0);

        // F17: the opening balance belongs to the MASTER plan (see masterPlanId()).
        $ob      = DB::table('plan_opening_balances')->where('plan_id', $this->masterPlanId())->first();
        $obODA   = (float) ($ob->oda_amount ?? 0);
        $odaRate = (float) ($this->plan->oda_interest_rate ?? 0) / 100 / 12;

        $odaInterest = array_fill(0, 12, 0.0);
        $running     = $obODA;
        for ($m = 0; $m < 12; $m++) {
            $odaInterest[$m] = round($running * $odaRate, 2);
        }

        $leaseInterest = $this->leaseInterestFromOB($ob);

        $total = array_fill(0, 12, 0.0);
        for ($m = 0; $m < 12; $m++) {
            $total[$m] = round(
                ($faLoanInterest[$m] ?? 0) + $odaInterest[$m] + $leaseInterest[$m],
                2
            );
        }
        return $total;
    }

    private function leaseInterestFromOB(?object $ob): array
    {
        $total = array_fill(0, 12, 0.0);
        if (!$ob) return $total;

        // F19: the Opening Balances screen saves months as "2026-03", not as a
        // number. The old code read that text as the number 2026, threw the
        // entry away, and lease interest never reached the unit finance costs.
        $planStart = $this->plan->start_date
            ? \Carbon\Carbon::parse($this->plan->start_date)->startOfMonth()
            : \Carbon\Carbon::create((int) $this->plan->plan_year, 1, 1)->startOfMonth();

        $items = json_decode($ob->lease_rent_liabilities ?? '[]', true) ?? [];
        foreach ($items as $item) {
            foreach ($item['interest_schedule'] ?? [] as $entry) {
                if (isset($entry['month_index'])) {
                    $mi = (int) $entry['month_index'];
                } elseif (isset($entry['month']) && is_string($entry['month'])) {
                    try {
                        $mi = (int) $planStart->diffInMonths(\Carbon\Carbon::parse($entry['month'])->startOfMonth());
                    } catch (\Exception $e) {
                        $mi = -1;
                    }
                } else {
                    $mi = -1;
                }
                if ($mi >= 0 && $mi < 12) {
                    $total[$mi] += (float) ($entry['amount'] ?? 0);
                }
            }
        }
        return array_map(fn($v) => round($v, 2), $total);
    }

    // ─────────────────────────────────────────────────────────────────
    //  LOOKUP HELPERS
    // ─────────────────────────────────────────────────────────────────
    public function resolveBusinessUnits(): array
    {
        return DB::table('manpower_departments')
            ->where('company_id', $this->company->id)
            ->whereNotNull('business_unit_name')
            ->where('business_unit_name', '!=', '')
            ->distinct()
            ->orderBy('business_unit_name')
            ->pluck('business_unit_name')
            ->values()
            ->toArray();
    }

    public function siToBUMap(): array
    {
        return DB::table('service_items')
            ->where('company_id', $this->company->id)
            ->whereNotNull('business_unit_name')
            ->pluck('business_unit_name', 'id')
            ->toArray();
    }

    public function deptToBUMap(): array
    {
        return DB::table('manpower_departments')
            ->where('company_id', $this->company->id)
            ->pluck('business_unit_name', 'department_name')
            ->toArray();
    }

    public function catBUNamesMap(array $siToBU): array
    {
        $items = DB::table('service_items')
            ->where('company_id', $this->company->id)
            ->get(['id', 'service_category_id', 'business_unit_name']);

        $map = [];
        foreach ($items as $item) {
            $bu = $siToBU[$item->id] ?? $item->business_unit_name ?? null;
            if ($bu && $item->service_category_id) {
                $map[$item->service_category_id][$bu] = true;
            }
        }
        return $map;
    }

    /**
     * The Opening Balance is saved on the MASTER plan only. A Modified plan
     * must read the master's, so walk up parent_plan_id to the root.
     */
    private function masterPlanId(): int
    {
        $current = $this->plan;
        while ($current->parent_plan_id !== null) {
            $parent = \App\Models\FinancialAnnualPlan::find($current->parent_plan_id);
            if (! $parent) {
                break;
            }
            $current = $parent;
        }
        return (int) $current->id;
    }
}
