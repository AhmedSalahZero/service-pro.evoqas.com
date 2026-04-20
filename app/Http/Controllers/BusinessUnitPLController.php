<?php

namespace App\Http\Controllers;

use App\Http\Concerns\PlanHelpers;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Services\FinancialResults\RevenueAggregator;
use App\Services\FinancialResults\ManpowerAggregator;
use App\Services\FinancialResults\ExpensesAggregator;
use App\Services\FinancialResults\DepreciationAggregator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * BusinessUnitPLController
 *
 * Renders a full per-BU Income Statement.
 *
 * P&L structure per BU:
 *   Revenue            — service items belonging to this BU
 *   Direct Expenses    — prorated by BU revenue share
 *   COS Manpower       — departments: cost_of_service, this BU
 *   COS Expenses       — expense rows attributed to this BU + COS cost_center
 *   ─ Gross Profit
 *   Sales Manpower     — departments: sales_marketing, this BU
 *   Sales Expenses     — expense rows: sales_marketing, this BU
 *   Admin Manpower     — departments: admin_general, this BU
 *   Admin Expenses     — expense rows: admin_general, this BU
 *   Employee Bonus     — bonus rows: dept in this BU
 *   ─ EBITDA
 *   Depreciation       — company total × user allocation %
 *   ROU Amortization   — company total × same allocation %
 *   ─ EBIT
 *   Finance Costs      — company total × BU revenue share %
 *   ─ EBT
 *   Corporate Tax      — EBT × plan rate, Dec only, positive EBT
 *   ─ Net Income
 *
 * Routes:
 *   GET  company.plans.bu-pl             → index()
 *   POST company.plans.bu-pl.allocation  → saveAllocation()
 */
class BusinessUnitPLController extends Controller
{
    use PlanHelpers;

    // ─────────────────────────────────────────────────────────────────
    //  INDEX
    // ─────────────────────────────────────────────────────────────────
    public function index(Company $company, FinancialAnnualPlan $plan): \Inertia\Response
    {
        $this->authorizePlan($company, $plan);

        $stage  = $plan->modified_stage ?? 'master';
        $locked = $this->lockedMonthsForStage($stage);

        // ── Run aggregators ───────────────────────────────────────────
        $revAgg = new RevenueAggregator($plan);
        $rev    = $revAgg->build();

        $manpowerAgg = new ManpowerAggregator($plan, $locked);
        $manpower    = $manpowerAgg->build();

        // Two-pass expenses (same pattern as FinancialResultsAggregator)
        $expAggPrelim   = new ExpensesAggregator($plan, $locked);
        $expensesPrelim = $expAggPrelim->build();
        $prelimPL       = $this->buildPrelimPL($rev, $manpower, $expensesPrelim, $plan->company_id);

        $expAgg = new ExpensesAggregator($plan, $locked);
        $expAgg->setPreliminaryPL($prelimPL);
        $expenses = $expAgg->build();

        $depAgg = new DepreciationAggregator($plan);
        $dep    = $depAgg->build();

        // ── BU list ───────────────────────────────────────────────────
        $businessUnits = $this->resolveBusinessUnits($company);

        if (empty($businessUnits)) {
            return Inertia::render('FinancialPlan/BusinessUnitPL', [
                'company'             => $company->only('id', 'name'),
                'plan'                => $this->planMeta($plan),
                'planNav'             => $this->buildPlanNav($company, $plan, 'bu_pl'),
                'buData'              => [],
                'businessUnits'       => [],
                'noBUs'               => true,
                'monthLabels'         => $this->planMonthLabels($plan),
                'allocation'          => (object)[],
                'companyDepreciation' => array_fill(0, 12, 0.0),
                'companyRouAmort'     => array_fill(0, 12, 0.0),
                'companyFinanceCosts' => array_fill(0, 12, 0.0),
                'corporateTaxRate'    => 0,
            ]);
        }

        // ── Allocation ────────────────────────────────────────────────
        $rawAlloc   = $plan->bu_depreciation_allocation;
        $allocation = is_string($rawAlloc)
            ? (json_decode($rawAlloc, true) ?? [])
            : ($rawAlloc ?? []);

        if (empty($allocation)) {
            $equal = round(100 / count($businessUnits), 4);
            foreach ($businessUnits as $bu) {
                $allocation[$bu] = $equal;
            }
        }

        // ── Enrich expense lines with BU attribution ──────────────────
        $siToBU           = $this->siToBUMap($company->id);
        $deptToBU         = $this->deptToBUMap($company->id);
        $catBUNames       = $this->catBUNamesMap($company->id, $siToBU);
        $buBreakdowns     = $this->loadBuBreakdowns($plan->id);
        $enrichedExpLines = $this->enrichExpenseLines(
            $expenses['expense_lines'] ?? [],
            $plan->id,
            $siToBU,
            $deptToBU,
            $catBUNames
        );
        $enrichedBonusLines = $this->enrichBonusLines(
            $expenses['bonus_lines'] ?? [],
            $plan->id,
            $deptToBU
        );

        // ── Company-level monthly arrays ──────────────────────────────
        $companyDep = $dep['depreciation']     ?? array_fill(0, 12, 0.0);
        $companyRou = $dep['rou_amortization'] ?? array_fill(0, 12, 0.0);
        $companyFC  = $this->companyFinanceCosts($dep, $plan);

        $corpTax = (float) ($plan->corporate_tax_rate ?? 0) / 100;

        // ── Build BU P&L data ─────────────────────────────────────────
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
                $buBreakdowns
            );
        }

        return Inertia::render('FinancialPlan/BusinessUnitPL', [
            'company'             => $company->only('id', 'name'),
            'plan'                => $this->planMeta($plan),
            'planNav'             => $this->buildPlanNav($company, $plan, 'bu_pl'),
            'buData'              => $buData,
            'businessUnits'       => $businessUnits,
            'noBUs'               => false,
            'monthLabels'         => $this->planMonthLabels($plan),
            'allocation'          => $allocation,
            'companyDepreciation' => array_map(fn($v) => round($v, 2), $companyDep),
            'companyRouAmort'     => array_map(fn($v) => round($v, 2), $companyRou),
            'companyFinanceCosts' => array_map(fn($v) => round($v, 2), $companyFC),
            'corporateTaxRate'    => (float) ($plan->corporate_tax_rate ?? 0),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    //  SAVE ALLOCATION
    // ─────────────────────────────────────────────────────────────────
    public function saveAllocation(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $allocation = $request->input('allocation', []);
        $sum        = array_sum(array_values($allocation));

        if (abs($sum - 100) > 0.1) {
            return back()->withErrors(['allocation' => 'Allocation percentages must sum to 100%.']);
        }

        $plan->update(['bu_depreciation_allocation' => $allocation]);

        return redirect()
            ->route('company.plans.bu-pl', [$company->id, $plan->id])
            ->with('success', 'Depreciation allocation saved.');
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
        array  $buBreakdowns   // [buName => [cost_center => [m0..m11]]]
    ): array {
        $ann = fn(array $a) => round(array_sum($a), 2);

        // ── 1. Revenue ────────────────────────────────────────────────
        $revMonthly   = array_fill(0, 12, 0.0);
        $revenueLines = [];

        foreach ($rev['revenue_tree'] as $svc) {
            $siId = $svc['id'] ?? null;
            $siBU = $siId ? ($siToBU[$siId] ?? null) : null;
            if ($siBU !== $buName) continue;

            $monthly = array_values($svc['monthly']);
            for ($m = 0; $m < 12; $m++) {
                $revMonthly[$m] += (float) ($monthly[$m] ?? 0);
            }
            $revenueLines[] = [
                'label'   => $svc['name'] ?? '—',
                'monthly' => array_map(fn($v) => round($v, 2), $monthly),
                'annual'  => round(array_sum($monthly), 2),
            ];
        }
        $revMonthly  = array_map(fn($v) => round($v, 2), $revMonthly);
        $annualBURev = $ann($revMonthly);

        // ── Revenue share % (annual basis) ───────────────────────────
        $annualCoRev = round(array_sum($rev['gross_revenue']), 2);
        $revShare    = $annualCoRev > 0 ? $annualBURev / $annualCoRev : 0.0;

        // ── 2. Direct Customer Expenses ───────────────────────────────
        $directTotal = $expenses['direct_expenses']['monthly'] ?? array_fill(0, 12, 0.0);
        $directBU    = array_map(fn($v) => round($v * $revShare, 2), $directTotal);

        // ── 3 & 4. COS Manpower + Expenses ───────────────────────────
        $cosMP  = $this->manpowerForBU($buName, 'cost_of_service', $manpower['department_lines'] ?? [], $deptToBU);
        $cosExp = $this->expForBU($buName, 'cost_of_service', $enrichedExpLines, $revShare, $revMonthly, $buBreakdowns);

        // ── 5. Gross Profit ───────────────────────────────────────────
        $grossProfit = [];
        for ($m = 0; $m < 12; $m++) {
            $grossProfit[$m] = round(
                $revMonthly[$m] - $directBU[$m] - $cosMP['total'][$m] - $cosExp['total'][$m],
                2
            );
        }

        // ── 6 & 7. Sales + Admin ──────────────────────────────────────
        $salMP  = $this->manpowerForBU($buName, 'sales_marketing', $manpower['department_lines'] ?? [], $deptToBU);
        $salExp = $this->expForBU($buName, 'sales_marketing', $enrichedExpLines, $revShare, $revMonthly, $buBreakdowns);
        $admMP  = $this->manpowerForBU($buName, 'admin_general', $manpower['department_lines'] ?? [], $deptToBU);
        $admExp = $this->expForBU($buName, 'admin_general', $enrichedExpLines, $revShare, $revMonthly, $buBreakdowns);

        $totalSales = array_map(fn($m, $e) => round($m + $e, 2), $salMP['total'], $salExp['total']);
        $totalAdmin = array_map(fn($m, $e) => round($m + $e, 2), $admMP['total'], $admExp['total']);

        // ── 8. Employee Bonus ─────────────────────────────────────────
        $bonus = $this->bonusForBU($buName, $enrichedBonusLines);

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

        // ── 12. Finance Costs ─────────────────────────────────────────
        $fc = array_map(fn($v) => round($v * $revShare, 2), $companyFC);

        // ── 13. EBT ───────────────────────────────────────────────────
        $ebt       = array_map(fn($e, $f) => round($e - $f, 2), $ebit, $fc);
        $annualEBT = $ann($ebt);

        // ── 14. Corporate Tax (Dec only, positive annual EBT) ─────────
        $tax = array_fill(0, 12, 0.0);
        if ($annualEBT > 0 && $corpTax > 0) {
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
                'ebt'              => $ann($ebt),
                'income_tax'       => $ann($tax),
                'net_income'       => $ann($netIncome),
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  MANPOWER FOR BU
    // ─────────────────────────────────────────────────────────────────
    private function manpowerForBU(string $buName, string $costCenter, array $deptLines, array $deptToBU): array
    {
        $total = array_fill(0, 12, 0.0);
        $lines = [];

        // Normalize cost_center mapping
        // ManpowerAggregator uses: cost_of_service | sales_marketing | admin_general
        // We receive the same values — match directly.
        foreach ($deptLines as $dept) {
            if (($dept['cost_center'] ?? '') !== $costCenter) continue;
            if (($deptToBU[$dept['name']] ?? null) !== $buName) continue;

            $monthly = array_values($dept['gross']);
            for ($m = 0; $m < 12; $m++) {
                $total[$m] += (float) ($monthly[$m] ?? 0);
            }
            $lines[] = [
                'label'   => $dept['name'],
                'monthly' => array_map(fn($v) => round($v, 2), $monthly),
                'annual'  => $dept['annual_gross'] ?? round(array_sum($monthly), 2),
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
        array  $buBreakdowns   // [buName => [cost_center => [m0..m11]]]
    ): array {
        $total = array_fill(0, 12, 0.0);
        $out   = [];

        // ── Fixed/one_time: one aggregated block from buBreakdowns ────
        // Already has allocation applied per row. Emit once, not per line.
        $fixedCcMonthly = $buBreakdowns[$buName][$costCenter] ?? null;
        if ($fixedCcMonthly !== null) {
            $monthly = array_slice(array_pad(array_map('floatval', array_values($fixedCcMonthly)), 12, 0.0), 0, 12);
            $annual  = round(array_sum($monthly), 2);
            if ($annual != 0) {
                for ($m = 0; $m < 12; $m++) $total[$m] += $monthly[$m];
                $out[] = [
                    'label'   => 'Fixed & One-Time Expenses',
                    'tab'     => 'fixed_recurring',
                    'monthly' => array_map(fn($v) => round($v, 2), $monthly),
                    'annual'  => $annual,
                ];
            }
        }

        // ── Percentage and per_employee: computed per line ────────────
        foreach ($lines as $line) {
            if (($line['cost_center'] ?? '') !== $costCenter) continue;

            $tab = $line['tab_type'] ?? '';
            if ($tab === 'fixed_recurring' || $tab === 'one_time') continue; // handled above

            $monthly = array_fill(0, 12, 0.0);
            $matched = false;

            if ($tab === 'percentage') {
                $siBU  = $line['si_bu_name']   ?? null;
                $catBU = $line['cat_bu_names'] ?? [];
                $rate  = (float) ($line['rate'] ?? 0);

                if ($siBU === $buName) {
                    for ($m = 0; $m < 12; $m++) {
                        $monthly[$m] = round(($buRevMonthly[$m] ?? 0) * $rate / 100, 2);
                    }
                    $matched = true;
                } elseif (in_array($buName, $catBU)) {
                    for ($m = 0; $m < 12; $m++) {
                        $monthly[$m] = round(($buRevMonthly[$m] ?? 0) * $rate / 100, 2);
                    }
                    $matched = true;
                } elseif (empty($siBU) && empty($catBU)) {
                    $raw = array_values($line['monthly']);
                    for ($m = 0; $m < 12; $m++) {
                        $monthly[$m] = round(($raw[$m] ?? 0) * $revShare, 2);
                    }
                    $matched = true;
                }

            } elseif ($tab === 'per_employee') {
                if (($line['dept_bu_name'] ?? null) === $buName) {
                    $monthly = array_map('floatval', array_values($line['monthly']));
                    $matched = true;
                }
            }

            if (!$matched) continue;

            $monthly = array_slice(array_pad($monthly, 12, 0.0), 0, 12);
            for ($m = 0; $m < 12; $m++) $total[$m] += $monthly[$m];
            $out[] = [
                'label'   => $line['label'],
                'tab'     => $tab,
                'monthly' => array_map(fn($v) => round($v, 2), $monthly),
                'annual'  => round(array_sum($monthly), 2),
            ];
        }

        return [
            'total' => array_map(fn($v) => round($v, 2), $total),
            'lines' => $out,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  BONUS FOR BU
    // ─────────────────────────────────────────────────────────────────
    private function bonusForBU(string $buName, array $enrichedBonusLines): array
    {
        $total = array_fill(0, 12, 0.0);
        $lines = [];

        foreach ($enrichedBonusLines as $line) {
            if (($line['dept_bu_name'] ?? null) !== $buName) continue;

            $monthly = array_values($line['monthly'] ?? array_fill(0, 12, 0.0));
            for ($m = 0; $m < 12; $m++) {
                $total[$m] += (float) ($monthly[$m] ?? 0);
            }
            $lines[] = [
                'label'   => $line['label'],
                'monthly' => array_map(fn($v) => round($v, 2), $monthly),
                'annual'  => round(array_sum($monthly), 2),
            ];
        }

        return [
            'total' => array_map(fn($v) => round($v, 2), $total),
            'lines' => $lines,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  ENRICH EXPENSE LINES
    //  Adds si_bu_name, cat_bu_names, dept_bu_name, rate to each line.
    //  Only percentage and per_employee lines need BU attribution here.
    //  fixed_recurring / one_time BU amounts come from loadBuBreakdowns().
    // ─────────────────────────────────────────────────────────────────
    private function enrichExpenseLines(
        array $lines,
        int   $planId,
        array $siToBU,
        array $deptToBU,
        array $catBUNames
    ): array {
        if (empty($lines)) return $lines;

        $rowMeta = DB::table('plan_expense_rows as r')
            ->leftJoin('manpower_departments as d', 'd.id', '=', 'r.manpower_department_id')
            ->where('r.plan_id', $planId)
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

        return array_map(function (array $line) use ($rowMeta, $siToBU, $deptToBU, $catBUNames) {
            $rowId = $line['id'] ?? null;
            $meta  = $rowId ? $rowMeta->get($rowId) : null;

            $line['si_bu_name']   = null;
            $line['cat_bu_names'] = [];
            $line['dept_bu_name'] = null;
            $line['rate']         = 0.0;

            if (!$meta) return $line;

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
    //  bonus_lines from ExpensesAggregator: {label, monthly[0..11], ...}
    //  We add dept_bu_name by looking up the department on plan_expense_rows.
    // ─────────────────────────────────────────────────────────────────
    private function enrichBonusLines(array $lines, int $planId, array $deptToBU): array
    {
        if (empty($lines)) return $lines;

        // Bonus rows in plan_expense_rows carry manpower_department_id
        $bonusRowMeta = DB::table('plan_expense_rows as r')
            ->leftJoin('manpower_departments as d', 'd.id', '=', 'r.manpower_department_id')
            ->where('r.plan_id', $planId)
            ->where('r.tab_type', 'employee_bonus')
            ->select('r.id', 'r.department_name', 'd.business_unit_name as dept_bu_name')
            ->get();

        // Build label→BU map (department_name may carry the label context)
        $labelToBU = [];
        foreach ($bonusRowMeta as $meta) {
            if ($meta->dept_bu_name) {
                $labelToBU[$meta->department_name] = $meta->dept_bu_name;
            }
        }

        return array_map(function (array $line) use ($labelToBU, $deptToBU) {
            // Try to match by label (which is dept/title name in bonus lines)
            $label  = $line['label'] ?? '';
            $deptBU = $labelToBU[$label] ?? null;

            // Fallback: check if label is a known department name
            if (!$deptBU) {
                $deptBU = $deptToBU[$label] ?? null;
            }

            $line['dept_bu_name'] = $deptBU;
            return $line;
        }, $lines);
    }

    // ─────────────────────────────────────────────────────────────────
    //  LOAD BU BREAKDOWNS
    //  Returns [buName => [m0..m11]] — aggregated fixed/one_time amounts
    //  per BU per month from plan_expense_results.bu_breakdown.
    // ─────────────────────────────────────────────────────────────────
    /**
     * Returns [buName => [cost_center => [m0..m11]]]
     *
     * Reads each fixed_recurring / one_time row's monthly amount from
     * plan_expense_results.row_breakdown, then applies the row's
     * allocation_config to split that amount across BUs.
     * Cost center is read from the row's expense_category.
     */
    private function loadBuBreakdowns(int $planId): array
    {
        // ── Row metadata ──────────────────────────────────────────────
        $rows = DB::table('plan_expense_rows as r')
            ->leftJoin('expense_categories as c', 'c.id', '=', 'r.expense_category_id')
            ->where('r.plan_id', $planId)
            ->whereIn('r.tab_type', ['fixed_recurring', 'one_time'])
            ->select('r.id', 'r.allocation_config', 'c.cost_center')
            ->get()
            ->keyBy('id');

        if ($rows->isEmpty()) return [];

        // ── Company / plan info ───────────────────────────────────────
        $plan = DB::table('financial_annual_plans')->find($planId);

        // ── BU list ───────────────────────────────────────────────────
        $businessUnits = DB::table('manpower_departments')
            ->where('company_id', $plan->company_id)
            ->whereNotNull('business_unit_name')
            ->where('business_unit_name', '!=', '')
            ->distinct()
            ->pluck('business_unit_name')
            ->values()
            ->toArray();

        if (empty($businessUnits)) return [];

        // ── BU revenue (1-indexed months) for by_revenue splits ───────
        $buRevenue = [];
        foreach ($businessUnits as $bu) {
            $buRevenue[$bu] = array_fill(1, 12, 0.0);
        }
        $siToBU = DB::table('service_items')
            ->where('company_id', $plan->company_id)
            ->whereNotNull('business_unit_name')
            ->pluck('business_unit_name', 'id')
            ->toArray();

        $ftable = match ($plan->modified_stage ?? 'master') {
            'q1'    => 'plan_q1_forecasts',
            'q2'    => 'plan_q2_forecasts',
            'q3'    => 'plan_q3_forecasts',
            default => 'plan_master_forecasts',
        };
        foreach (DB::table($ftable)->where('plan_id', $planId)->get() as $fr) {
            $bu = $siToBU[$fr->service_item_id] ?? null;
            if (!$bu || !isset($buRevenue[$bu])) continue;
            for ($m = 1; $m <= 12; $m++) {
                $buRevenue[$bu][$m] += (float) ($fr->{"month{$m}"} ?? 0);
            }
        }

        // ── BU headcount (1-indexed months) for by_manpower splits ────
        $buHeadcount = [];
        foreach ($businessUnits as $bu) {
            $buHeadcount[$bu] = array_fill(1, 12, 0.0);
        }
        $deptToBU = DB::table('manpower_departments')
            ->where('company_id', $plan->company_id)
            ->pluck('business_unit_name', 'id')
            ->toArray();
        foreach (DB::table('plan_manpower_rows')->where('plan_id', $planId)->get() as $mr) {
            $bu = $deptToBU[$mr->manpower_department_id] ?? null;
            if (!$bu || !isset($buHeadcount[$bu])) continue;
            $counts = json_decode($mr->monthly_count ?? '[]', true) ?? [];
            for ($m = 1; $m <= 12; $m++) {
                $buHeadcount[$bu][$m] += (float) ($counts[$m - 1] ?? 0);
            }
        }

        // ── Monthly amount per row from row_breakdown ─────────────────
        $rowAmounts = []; // [row_id => [m0..m11]]
        foreach (DB::table('plan_expense_results')
            ->where('plan_id', $planId)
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
        $out = [];

        foreach ($rows as $rowId => $row) {
            $cc          = $row->cost_center ?? 'admin_general';
            $allocConfig = json_decode($row->allocation_config ?? '{}', true) ?: ['method' => 'equally', 'splits' => []];
            $monthly     = $rowAmounts[$rowId] ?? [];

            for ($m = 0; $m < 12; $m++) {
                $amt = (float) ($monthly[$m] ?? 0);
                if ($amt == 0) continue;

                $splits = $this->splitAcrossBUs($allocConfig, $businessUnits, $buRevenue, $buHeadcount, $m + 1);
                foreach ($splits as $bu => $pct) {
                    $buAmt = $amt * $pct / 100;
                    if ($buAmt == 0) continue;
                    $out[$bu][$cc][$m] = ($out[$bu][$cc][$m] ?? 0.0) + $buAmt;
                }
            }
        }

        return $out;
    }

    /**
     * Returns [buName => pct] summing to 100.
     * Mirrors ExpensesProjectionController::computeAllocationSplits exactly.
     */
    private function splitAcrossBUs(
        array $allocConfig,
        array $businessUnits,
        array $buRevenue,
        array $buHeadcount,
        int   $month   // 1-indexed
    ): array {
        if (empty($businessUnits)) return [];

        $method = $allocConfig['method'] ?? 'equally';
        $splits = [];

        if ($method === 'equally') {
            $pct = 100.0 / count($businessUnits);
            foreach ($businessUnits as $bu) $splits[$bu] = $pct;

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
    private function companyFinanceCosts(array $dep, FinancialAnnualPlan $plan): array
    {
        $faLoanInterest = $dep['loan_interest'] ?? array_fill(0, 12, 0.0);

        $ob      = DB::table('plan_opening_balances')->where('plan_id', $plan->id)->first();
        $obODA   = (float) ($ob->oda_amount ?? 0);
        $odaRate = (float) ($plan->oda_interest_rate ?? 0) / 100 / 12;

        $odaInterest = array_fill(0, 12, 0.0);
        $running     = $obODA;
        for ($m = 0; $m < 12; $m++) {
            $odaInterest[$m] = round($running * $odaRate, 2);
            // Keep running flat — drawdown/settlement unknown here; approximation is acceptable
            // since we only need this for BU % allocation, not exact cash flow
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

        $items = json_decode($ob->lease_rent_liabilities ?? '[]', true) ?? [];
        foreach ($items as $item) {
            foreach ($item['interest_schedule'] ?? [] as $entry) {
                $mi = isset($entry['month_index'])
                    ? (int) $entry['month_index']
                    : ((int) ($entry['month'] ?? 0) - 1);
                if ($mi >= 0 && $mi < 12) {
                    $total[$mi] += (float) ($entry['amount'] ?? 0);
                }
            }
        }
        return array_map(fn($v) => round($v, 2), $total);
    }

    // ─────────────────────────────────────────────────────────────────
    //  PRELIMINARY P&L (for ExpensesAggregator two-pass)
    // ─────────────────────────────────────────────────────────────────
    private function buildPrelimPL(array $rev, array $manpower, array $expenses, int $companyId): array
    {
        $annualRevenue = round(array_sum($rev['gross_revenue']), 2);

        $cosManpower = $manpower['cos_gross']                  ?? array_fill(0, 12, 0.0);
        $cosExpenses = $expenses['cos_expenses']               ?? array_fill(0, 12, 0.0);
        $directCust  = $expenses['direct_expenses']['monthly'] ?? array_fill(0, 12, 0.0);
        $costOfSvc   = array_map(fn($m, $e, $d) => $m + $e + $d, $cosManpower, $cosExpenses, $directCust);
        $grossProfit = array_map(fn($r, $c) => $r - $c, $rev['gross_revenue'], $costOfSvc);
        $annualGP    = round(array_sum($grossProfit), 2);

        $totalOpex   = $expenses['total_opex'] ?? array_fill(0, 12, 0.0);
        $ebitda      = array_map(fn($g, $o) => $g - $o, $grossProfit, $totalOpex);

        // BU revenue for bonus scoping
        $siToBU = DB::table('service_items')
            ->where('company_id', $companyId)
            ->whereNotNull('business_unit_name')
            ->pluck('business_unit_name', 'id')
            ->toArray();

        $buAnnualRevenue = [];
        foreach ($rev['revenue_tree'] as $svc) {
            $siId   = $svc['id'] ?? null;
            $buName = $siId ? ($siToBU[$siId] ?? null) : null;
            if (!$buName) continue;
            $buAnnualRevenue[$buName] = ($buAnnualRevenue[$buName] ?? 0)
                + round(array_sum(array_values($svc['monthly'])), 2);
        }

        return [
            'annual_revenue'       => $annualRevenue,
            'annual_gp'            => $annualGP,
            'annual_ebitda'        => round(array_sum($ebitda), 2),
            'annual_net_profit'    => round(array_sum($ebitda), 2),
            'bu_annual_revenue'    => $buAnnualRevenue,
            'bu_annual_gp'         => [],
            'bu_annual_ebitda'     => [],
            'bu_annual_net_profit' => [],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  LOOKUP HELPERS
    // ─────────────────────────────────────────────────────────────────
    private function resolveBusinessUnits(Company $company): array
    {
        return DB::table('manpower_departments')
            ->where('company_id', $company->id)
            ->whereNotNull('business_unit_name')
            ->where('business_unit_name', '!=', '')
            ->distinct()
            ->orderBy('business_unit_name')
            ->pluck('business_unit_name')
            ->values()
            ->toArray();
    }

    private function siToBUMap(int $companyId): array
    {
        return DB::table('service_items')
            ->where('company_id', $companyId)
            ->whereNotNull('business_unit_name')
            ->pluck('business_unit_name', 'id')
            ->toArray();
    }

    private function deptToBUMap(int $companyId): array
    {
        return DB::table('manpower_departments')
            ->where('company_id', $companyId)
            ->pluck('business_unit_name', 'department_name')
            ->toArray();
    }

    private function catBUNamesMap(int $companyId, array $siToBU): array
    {
        $items = DB::table('service_items')
            ->where('company_id', $companyId)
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

    // ─────────────────────────────────────────────────────────────────
    //  PLAN METADATA
    // ─────────────────────────────────────────────────────────────────
    private function planMeta(FinancialAnnualPlan $plan): array
    {
        return [
            'id'                 => $plan->id,
            'name'               => $plan->name,
            'plan_year'          => $plan->plan_year,
            'plan_basis'         => $plan->plan_basis,
            'study_currency'     => $plan->study_currency,
            'modified_stage'     => $plan->modified_stage,
            'stage_label'        => match ($plan->modified_stage) {
                'q1'    => 'Modified Q1',
                'q2'    => 'Modified Q2',
                'q3'    => 'Modified Q3',
                default => 'Master Plan',
            },
            'corporate_tax_rate' => (float) ($plan->corporate_tax_rate ?? 0),
        ];
    }

    private function planMonthLabels(FinancialAnnualPlan $plan): array
    {
        $year  = (int) ($plan->plan_year ?? now()->year);
        $names = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        return array_map(fn($n) => "$n $year", $names);
    }
}