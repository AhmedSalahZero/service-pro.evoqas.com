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
        $buBreakdowns = $this->loadBuBreakdowns($options['bu_breakdowns_per_row'] ?? false);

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
        $companyRou = $dep['rou_amortization'] ?? array_fill(0, 12, 0.0);
        $companyFC  = $this->companyFinanceCosts($dep);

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
                $buBreakdowns
            );
        }

        return [
            'business_units'        => $businessUnits,
            'bu_data'               => $buData,
            'allocation'            => $allocation,
            'company_depreciation'  => array_map(fn($v) => round($v, 2), $companyDep),
            'company_rou_amort'     => array_map(fn($v) => round($v, 2), $companyRou),
            'company_finance_costs' => array_map(fn($v) => round($v, 2), $companyFC),
            'corporate_tax_rate'    => (float) ($this->plan->corporate_tax_rate ?? 0),
        ];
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
        array  $buBreakdowns
    ): array {
        $ann = fn(array $a) => round(array_sum($a), 2);

        // ── 1. Revenue ────────────────────────────────────────────────
        $revMonthly   = array_fill(0, 12, 0.0);
        $revenueLines = [];

        foreach ($rev['revenue_tree'] ?? [] as $svc) {
            $siId = $svc['id'] ?? null;
            $siBU = $siId ? ($siToBU[$siId] ?? null) : null;
            if ($siBU !== $buName) continue;

            $monthly = array_values($svc['monthly'] ?? array_fill(0, 12, 0.0));
            for ($m = 0; $m < 12; $m++) {
                $revMonthly[$m] += (float) ($monthly[$m] ?? 0);
            }
            $revenueLines[] = [
                'label'   => $svc['name'] ?? '—',
                'si_id'   => $siId,
                'monthly' => array_map(fn($v) => round($v, 2), $monthly),
                'annual'  => round(array_sum($monthly), 2),
            ];
        }
        $revMonthly  = array_map(fn($v) => round($v, 2), $revMonthly);
        $annualBURev = $ann($revMonthly);

        $annualCoRev = round(array_sum($rev['gross_revenue'] ?? array_fill(0, 12, 0.0)), 2);
        $revShare    = $annualCoRev > 0 ? $annualBURev / $annualCoRev : 0.0;

        // ── 2. Direct Customer Expenses ───────────────────────────────
        $directTotal = $expenses['direct_expenses']['monthly'] ?? array_fill(0, 12, 0.0);
        $directBU    = array_map(fn($v) => round($v * $revShare, 2), $directTotal);

        // ── 3 & 4. COS Manpower + Expenses ────────────────────────────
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

        foreach ($deptLines as $dept) {
            if (($dept['cost_center'] ?? '') !== $costCenter) continue;
            if (($deptToBU[$dept['name']] ?? null) !== $buName) continue;

            $monthly = array_values($dept['gross'] ?? array_fill(0, 12, 0.0));
            for ($m = 0; $m < 12; $m++) {
                $total[$m] += (float) ($monthly[$m] ?? 0);
            }
            $lines[] = [
                'label'     => $dept['name'],
                'dept_name' => $dept['name'],
                'monthly'   => array_map(fn($v) => round($v, 2), $monthly),
                'annual'    => $dept['annual_gross'] ?? round(array_sum($monthly), 2),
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
        array  $buBreakdowns
    ): array {
        $total = array_fill(0, 12, 0.0);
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

        // ── Percentage and per_employee: computed per line ────────────
        foreach ($lines as $line) {
            if (($line['cost_center'] ?? '') !== $costCenter) continue;

            $tab = $line['tab_type'] ?? '';
            if ($tab === 'fixed_recurring' || $tab === 'one_time') continue;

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
                    $raw = array_values($line['monthly'] ?? array_fill(0, 12, 0.0));
                    for ($m = 0; $m < 12; $m++) {
                        $monthly[$m] = round(($raw[$m] ?? 0) * $revShare, 2);
                    }
                    $matched = true;
                }

            } elseif ($tab === 'per_employee') {
                if (($line['dept_bu_name'] ?? null) === $buName) {
                    $monthly = array_map('floatval', array_values($line['monthly'] ?? array_fill(0, 12, 0.0)));
                    $matched = true;
                }
            }

            if (!$matched) continue;

            $monthly = array_slice(array_pad($monthly, 12, 0.0), 0, 12);
            for ($m = 0; $m < 12; $m++) $total[$m] += $monthly[$m];
            $out[] = [
                'label'   => $line['label'],
                'tab'     => $tab,
                'row_id'  => $line['id'] ?? null,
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
                'label'        => $line['label'],
                'bonus_row_id' => $line['id'] ?? null,
                'monthly'      => array_map(fn($v) => round($v, 2), $monthly),
                'annual'       => round(array_sum($monthly), 2),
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
    private function loadBuBreakdowns(bool $perRow = false): array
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

            // Track this row's BU monthly distribution for ratio calc
            $rowPerBuMonthly = [];

            for ($m = 0; $m < 12; $m++) {
                $amt = (float) ($monthly[$m] ?? 0);
                if ($amt == 0) continue;

                $splits = $this->splitAcrossBUs($allocConfig, $businessUnits, $buRevenue, $buHeadcount, $m + 1);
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
        int   $month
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
    private function companyFinanceCosts(array $dep): array
    {
        $faLoanInterest = $dep['loan_interest'] ?? array_fill(0, 12, 0.0);

        $ob      = DB::table('plan_opening_balances')->where('plan_id', $this->plan->id)->first();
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
}
