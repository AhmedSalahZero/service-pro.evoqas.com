<?php

namespace App\Services\FinancialResults;

use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use Illuminate\Support\Facades\DB;

/**
 * BUVarianceBuilder
 *
 * Produces a per-Business-Unit variance report by:
 *   1. Building the PLAN BU P&L exactly the way BusinessUnitPLController does
 *      (via BusinessUnitPLBuilder).
 *   2. Building an ACTUAL BU P&L that mirrors the same structure, sourced
 *      from plan_actuals. Where actuals can be attributed to a single BU
 *      (revenue per service_item, manpower per department, per_employee
 *      expenses, bonuses, fixed/one-time rows with a known allocation),
 *      they are placed accordingly. Lines whose actual cannot be attributed
 *      per-BU (direct customer expenses, depreciation, ROU, finance costs,
 *      income tax) are kept at the plan value so the variance is zero on
 *      those lines.
 *   3. Computing variance = actual − plan per line / month / BU.
 *
 * Note: the existing BUVarianceAggregator is left untouched. This builder
 * is the new engine used by BUVarianceReportController to render a
 * P&L-shaped variance report per BU (planned vs actual vs variance).
 */
class BUVarianceBuilder
{
    public function __construct(
        private readonly Company $company,
        private readonly FinancialAnnualPlan $plan
    ) {
    }

    public function build(): array
    {
        $stage  = $this->plan->modified_stage ?? 'master';
        $locked = match ($stage) {
            'q1'    => range(0, 2),
            'q2'    => range(0, 5),
            'q3'    => range(0, 8),
            default => [],
        };

        // ── Plan-side aggregator outputs ──────────────────────────────
        // F18: a Modified plan reads its closed months from the MASTER plan's actuals.
        $master = $this->plan;
        while ($master->parent_plan_id !== null) {
            $parent = FinancialAnnualPlan::find($master->parent_plan_id);
            if (! $parent) {
                break;
            }
            $master = $parent;
        }

        $rev      = (new RevenueAggregator($this->plan, $master))->build();
        $manpower = (new ManpowerAggregator($this->plan, $locked, $master))->build();

        $expensesPrelim = (new ExpensesAggregator($this->plan, $locked, $master))->build();
        $prelimPL       = $this->buildPrelimPL($rev, $manpower, $expensesPrelim);

        $expAgg = new ExpensesAggregator($this->plan, $locked, $master);
        $expAgg->setPreliminaryPL($prelimPL);
        $expenses = $expAgg->build();

        $dep = (new DepreciationAggregator($this->plan))->build();

        // ── Allocation ────────────────────────────────────────────────
        $rawAlloc   = $this->plan->bu_depreciation_allocation;
        $allocation = is_string($rawAlloc) ? (json_decode($rawAlloc, true) ?? []) : ($rawAlloc ?? []);

        // ── Plan BU P&L (per-row breakdown enabled for actual splitting) ─
        $builder = new BusinessUnitPLBuilder($this->company, $this->plan);
        $built   = $builder->build($rev, $manpower, $expenses, $dep, $allocation, [
            'bu_breakdowns_per_row' => true,
        ]);

        if (empty($built['business_units'])) {
            return [
                'business_units'        => [],
                'plan_data'             => [],
                'actual_data'           => [],
                'variance_data'         => [],
                'allocation'            => (object) [],
                'monthLabels'           => $this->planMonthLabels(),
                'company_depreciation'  => array_fill(0, 12, 0.0),
                'company_rou_amort'     => array_fill(0, 12, 0.0),
                'company_finance_costs' => array_fill(0, 12, 0.0),
                'corporate_tax_rate'    => 0,
                'no_bus'                => true,
            ];
        }

        $businessUnits = $built['business_units'];
        $planBuData    = $built['bu_data'];

        // ── Load actuals (must read from root master plan id) ─────────
        $actualsPlanId = $this->resolveActualsPlanId();
        $actuals       = $this->loadActuals($actualsPlanId);

        // ── Build actual + variance per BU ────────────────────────────
        $actualBuData   = [];
        $varianceBuData = [];
        foreach ($businessUnits as $buName) {
            $actualBuData[$buName] = $this->buildActualForBU($planBuData[$buName], $buName, $actuals);
        }

        // ROU amortization and lease interest: when the user typed them in Enter Actuals, the typed company
        // figure is split between the units with the same allocation the plan uses.
        $actualBuData = $this->applyEnteredRouAndLease($actualBuData, $actuals, $built['company_lease_interest'] ?? array_fill(0, 12, 0.0));

        // Corporate tax: the user types an ESTIMATED tax per month during the year and the real tax at
        // year end (Enter Actuals, "Corporate Income Tax"). When something was typed, share it between
        // the units by their actual profit; when nothing was typed the tax stays at plan.
        $actualBuData = $this->applyEnteredTax($actualBuData, $actuals);

        foreach ($businessUnits as $buName) {
            $varianceBuData[$buName] = $this->computeVariance($planBuData[$buName], $actualBuData[$buName]);
        }

        return [
            'business_units'        => $businessUnits,
            'plan_data'             => $planBuData,
            'actual_data'           => $actualBuData,
            'variance_data'         => $varianceBuData,
            'allocation'            => $built['allocation'],
            'monthLabels'           => $this->planMonthLabels(),
            'company_depreciation'  => $built['company_depreciation'],
            'company_rou_amort'     => $built['company_rou_amort'],
            'company_finance_costs' => $built['company_finance_costs'],
            'corporate_tax_rate'    => $built['corporate_tax_rate'],
            'no_bus'                => false,
        ];
    }

    private function applyEnteredRouAndLease(array $actualBuData, array $actuals, array $planLease): array
    {
        $z        = array_fill(0, 12, 0.0);
        $rouTyped = array_values(array_replace($z, $actuals['by_entity']['exp_rou_amortization'] ?? []));
        $leaTyped = array_values(array_replace($z, $actuals['by_entity']['cash_lease_interest']  ?? []));
        $hasRou   = abs(array_sum($rouTyped)) >= 0.005;
        $hasLease = abs(array_sum($leaTyped)) >= 0.005;
        if (! $hasRou && ! $hasLease) {
            return $actualBuData;   // nothing typed: both lines stay at plan
        }

        foreach ($actualBuData as $n => $bu) {
            $a = (float) ($bu['alloc_pct'] ?? 0) / 100;

            $rou = $bu['rou_amortization'] ?? $z;
            if ($hasRou) {
                $rou = array_map(fn($v) => round($v * $a, 2), $rouTyped);
            }
            $fc = $bu['finance_costs'] ?? $z;
            if ($hasLease) {
                $fc = array_map(fn($f, $p, $t) => round($f - $p * $a + $t * $a, 2), $fc, $planLease, $leaTyped);
            }

            $dep     = $bu['depreciation'] ?? $z;
            $div     = $bu['lt_dividends'] ?? $z;
            $tax     = $bu['income_tax']   ?? $z;
            $totalDA = array_map(fn($d, $r) => round($d + $r, 2), $dep, $rou);
            $ebit    = array_map(fn($e, $da) => round($e - $da, 2), $bu['ebitda'] ?? $z, $totalDA);
            $ebt     = array_map(fn($e, $f, $d) => round($e - $f + $d, 2), $ebit, $fc, $div);
            $net     = array_map(fn($e, $t) => round($e - $t, 2), $ebt, $tax);

            $actualBuData[$n]['rou_amortization'] = $rou;
            $actualBuData[$n]['total_da']         = $totalDA;
            $actualBuData[$n]['ebit']             = $ebit;
            $actualBuData[$n]['finance_costs']    = $fc;
            $actualBuData[$n]['ebt']              = $ebt;
            $actualBuData[$n]['net_income']       = $net;
            if (isset($actualBuData[$n]['annual']) && is_array($actualBuData[$n]['annual'])) {
                foreach (['rou_amortization' => $rou, 'total_da' => $totalDA, 'ebit' => $ebit, 'finance_costs' => $fc, 'ebt' => $ebt, 'net_income' => $net] as $k => $arr) {
                    $actualBuData[$n]['annual'][$k] = round(array_sum($arr), 2);
                }
            }
        }

        return $actualBuData;
    }

    private function applyEnteredTax(array $actualBuData, array $actuals): array
    {
        $entered = array_values(array_replace(array_fill(0, 12, 0.0), $actuals['by_entity']['income_tax'] ?? []));
        if (abs(array_sum($entered)) < 0.005 || empty($actualBuData)) {
            return $actualBuData;
        }

        $names = array_keys($actualBuData);
        $ebt   = [];
        foreach ($names as $n) {
            $ebt[$n] = max(0.0, (float) array_sum($actualBuData[$n]['ebt'] ?? []));
        }
        $totalEbt = array_sum($ebt);

        foreach ($names as $n) {
            $share = $totalEbt > 0 ? $ebt[$n] / $totalEbt : 1 / count($names);
            $tax   = array_map(fn($v) => round($v * $share, 2), $entered);
            $net   = array_map(fn($e, $t) => round($e - $t, 2), $actualBuData[$n]['ebt'] ?? array_fill(0, 12, 0.0), $tax);

            $actualBuData[$n]['income_tax'] = $tax;
            $actualBuData[$n]['net_income'] = $net;
            if (isset($actualBuData[$n]['annual']) && is_array($actualBuData[$n]['annual'])) {
                $actualBuData[$n]['annual']['income_tax'] = round(array_sum($tax), 2);
                $actualBuData[$n]['annual']['net_income'] = round(array_sum($net), 2);
            }
        }

        return $actualBuData;
    }

    // ─────────────────────────────────────────────────────────────────
    //  ACTUAL BU P&L
    //
    //  Walks the plan BU structure and replaces line values with actuals
    //  where attributable. Recomputes aggregate lines (gross profit,
    //  EBITDA, EBIT, EBT, Net Income).
    // ─────────────────────────────────────────────────────────────────
    private function buildActualForBU(array $planBu, string $buName, array $actuals): array
    {
        $z = array_fill(0, 12, 0.0);

        // ── Revenue lines (1 BU per service_item) ─────────────────────
        $revenueLines = [];
        $revMonthly   = $z;
        foreach ($planBu['revenue_lines'] ?? [] as $line) {
            $siId    = $line['si_id'] ?? null;
            $share   = (float) ($line['share'] ?? 1.0);   // < 1 for services shared by the allocation base
            if (!empty($line['orev_master_id'])) {
                // Other revenue: actual of the whole line × this unit's monthly share
                $whole   = $actuals['by_entity']['orev_' . $line['orev_master_id']] ?? $z;
                $sm      = $line['share_monthly'] ?? array_fill(0, 12, 1.0);
                $monthly = [];
                for ($m = 0; $m < 12; $m++) $monthly[$m] = (float) ($whole[$m] ?? 0) * (float) ($sm[$m] ?? 0);
            } else {
                $monthly = $siId !== null
                    ? array_map(fn($v) => $v * $share, ($actuals['revenue_by_si'][$siId] ?? $z))
                    : $z;
            }
            for ($m = 0; $m < 12; $m++) $revMonthly[$m] += $monthly[$m];
            $revenueLines[] = [
                'label'          => $line['label'],
                'si_id'          => $siId,
                'share'          => $line['share'] ?? null,
                'orev_master_id' => $line['orev_master_id'] ?? null,
                'share_monthly'  => $line['share_monthly'] ?? null,
                'monthly'        => array_map(fn($v) => round($v, 2), $monthly),
                'annual'         => round(array_sum($monthly), 2),
            ];
        }
        $revMonthly = array_map(fn($v) => round($v, 2), $revMonthly);

        // ── Direct customer expenses: no per-customer actuals — keep plan ─
        $directBU = $planBu['direct_expenses'] ?? $z;

        // ── Manpower per cost center ──────────────────────────────────
        $cosMP   = $this->actualManpowerLines($planBu['cos_manpower_lines'] ?? [], $actuals);
        $salesMP = $this->actualManpowerLines($planBu['sales_mp_lines']     ?? [], $actuals);
        $adminMP = $this->actualManpowerLines($planBu['admin_mp_lines']     ?? [], $actuals);

        // ── Expenses per cost center ──────────────────────────────────
        $cosExp   = $this->actualExpenseLines($planBu['cos_expense_lines'] ?? [], $actuals);
        $salesExp = $this->actualExpenseLines($planBu['sales_exp_lines']   ?? [], $actuals);
        $adminExp = $this->actualExpenseLines($planBu['admin_exp_lines']   ?? [], $actuals);

        // ── Bonus ─────────────────────────────────────────────────────
        $bonus = $this->actualBonusLines($planBu['bonus_lines'] ?? [], $actuals);

        // ── Aggregates ────────────────────────────────────────────────
        $grossProfit = [];
        for ($m = 0; $m < 12; $m++) {
            $grossProfit[$m] = round(
                $revMonthly[$m] - $directBU[$m] - $cosMP['total'][$m] - $cosExp['total'][$m],
                2
            );
        }

        $totalSales = array_map(fn($a, $b) => round($a + $b, 2), $salesMP['total'], $salesExp['total']);
        $totalAdmin = array_map(fn($a, $b) => round($a + $b, 2), $adminMP['total'], $adminExp['total']);

        $ebitda = [];
        for ($m = 0; $m < 12; $m++) {
            $ebitda[$m] = round(
                $grossProfit[$m] - $totalSales[$m] - $totalAdmin[$m] - $bonus['total'][$m],
                2
            );
        }

        // Depreciation, ROU, finance costs, income tax — keep plan values
        $depBU    = $planBu['depreciation']     ?? $z;
        $rouBU    = $planBu['rou_amortization'] ?? $z;
        $totalDA  = array_map(fn($a, $b) => round($a + $b, 2), $depBU, $rouBU);
        $ebit     = array_map(fn($e, $da) => round($e - $da, 2), $ebitda, $totalDA);
        $fc       = $planBu['finance_costs']    ?? $z;
        $div      = $planBu['lt_dividends']     ?? $z;
        $ebt      = array_map(fn($e, $f, $d) => round($e - $f + $d, 2), $ebit, $fc, $div);
        $tax      = $planBu['income_tax']       ?? $z;
        $netIncome = array_map(fn($e, $t) => round($e - $t, 2), $ebt, $tax);

        $ann = fn(array $a) => round(array_sum($a), 2);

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
            'sales_manpower'     => $salesMP['total'],
            'sales_mp_lines'     => $salesMP['lines'],
            'sales_expenses'     => $salesExp['total'],
            'sales_exp_lines'    => $salesExp['lines'],
            'total_sales'        => $totalSales,
            'admin_manpower'     => $adminMP['total'],
            'admin_mp_lines'     => $adminMP['lines'],
            'admin_expenses'     => $adminExp['total'],
            'admin_exp_lines'    => $adminExp['lines'],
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
            'rev_share_pct'      => $planBu['rev_share_pct'] ?? 0,
            'alloc_pct'          => $planBu['alloc_pct']     ?? 0,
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

    private function actualManpowerLines(array $planLines, array $actuals): array
    {
        $z     = array_fill(0, 12, 0.0);
        $total = $z;
        $lines = [];
        foreach ($planLines as $line) {
            $deptName = $line['dept_name'] ?? $line['label'] ?? '';
            $entity   = 'mp_' . md5((string) $deptName);
            $share    = (float) ($line['share'] ?? 1.0);   // shared department → allocation-base slice
            $monthly  = array_map(fn($v) => $v * $share, ($actuals['by_entity'][$entity] ?? $z));
            for ($m = 0; $m < 12; $m++) $total[$m] += $monthly[$m];
            $lines[] = [
                'label'     => $line['label'],
                'share'     => $line['share'] ?? null,
                'dept_name' => $deptName,
                'monthly'   => array_map(fn($v) => round($v, 2), $monthly),
                'annual'    => round(array_sum($monthly), 2),
            ];
        }
        return [
            'total' => array_map(fn($v) => round($v, 2), $total),
            'lines' => $lines,
        ];
    }

    /**
     * Translates each plan expense line into its actual counterpart.
     *
     *   percentage / per_employee  → 100% of the row's company-level actual,
     *                                multiplied by this BU's plan-share.
     *   Fixed & One-Time block     → sum across aggregated rows of
     *                                actual_total[row][m] × plan_bu_share[row][m].
     */
    private function actualExpenseLines(array $planLines, array $actuals): array
    {
        $z     = array_fill(0, 12, 0.0);
        $total = $z;
        $lines = [];

        foreach ($planLines as $line) {
            $monthly = $z;

            if (($line['tab'] ?? null) === 'other_rev_cost') {
                // Costs of an other revenue: actual of its cost rows × this unit's monthly share
                $sm = $line['share_monthly'] ?? array_fill(0, 12, 1.0);
                foreach ($line['orev_cost_master_ids'] ?? [] as $cid) {
                    $whole = $actuals['by_entity']['orev_cost_' . $cid] ?? $z;
                    for ($m = 0; $m < 12; $m++) $monthly[$m] += (float) ($whole[$m] ?? 0) * (float) ($sm[$m] ?? 0);
                }
            } elseif (isset($line['aggregated_rows']) && is_array($line['aggregated_rows'])) {
                // Fixed & One-Time block — split across BUs by plan share
                foreach ($line['aggregated_rows'] as $info) {
                    $rowId         = (int) ($info['row_id'] ?? 0);
                    $planForBu     = $info['monthly'] ?? $z;
                    $planTotalRow  = $actuals['plan_row_total_company'][$rowId] ?? $z;
                    $actualTotal   = $actuals['by_entity']['exp_' . $rowId] ?? $z;

                    for ($m = 0; $m < 12; $m++) {
                        $companyM = (float) ($planTotalRow[$m] ?? 0);
                        if ($companyM == 0.0) continue;
                        $share     = ((float) ($planForBu[$m] ?? 0)) / $companyM;
                        $monthly[$m] += (float) ($actualTotal[$m] ?? 0) * $share;
                    }
                }
            } elseif (!empty($line['row_id'])) {
                $rowId        = (int) $line['row_id'];
                $planForBu    = $line['monthly'] ?? $z;
                $planTotalRow = $actuals['plan_row_total_company'][$rowId] ?? $z;
                $actualTotal  = $actuals['by_entity']['exp_' . $rowId] ?? $z;

                for ($m = 0; $m < 12; $m++) {
                    $companyM = (float) ($planTotalRow[$m] ?? 0);
                    if ($companyM == 0.0) continue;
                    $share        = ((float) ($planForBu[$m] ?? 0)) / $companyM;
                    $monthly[$m]  = (float) ($actualTotal[$m] ?? 0) * $share;
                }
            }

            $rounded = array_map(fn($v) => round($v, 2), $monthly);
            for ($m = 0; $m < 12; $m++) $total[$m] += $rounded[$m];

            $newLine = [
                'label'   => $line['label'],
                'tab'     => $line['tab'] ?? null,
                'monthly' => $rounded,
                'annual'  => round(array_sum($rounded), 2),
            ];
            if (!empty($line['row_id']))          $newLine['row_id'] = $line['row_id'];
            if (!empty($line['orev_cost_master_ids'])) {
                $newLine['orev_cost_master_ids'] = $line['orev_cost_master_ids'];
                $newLine['share_monthly']        = $line['share_monthly'] ?? null;
            }
            if (!empty($line['aggregated_rows'])) $newLine['aggregated_rows'] = $line['aggregated_rows'];

            $lines[] = $newLine;
        }

        return [
            'total' => array_map(fn($v) => round($v, 2), $total),
            'lines' => $lines,
        ];
    }

    private function actualBonusLines(array $planLines, array $actuals): array
    {
        $z     = array_fill(0, 12, 0.0);
        $total = $z;
        $lines = [];
        foreach ($planLines as $line) {
            $rowId   = $line['bonus_row_id'] ?? null;
            $share   = (float) ($line['share'] ?? 1.0);   // shared department → allocation-base slice
            $monthly = $rowId ? array_map(fn($v) => $v * $share, ($actuals['by_entity']['exp_' . $rowId] ?? $z)) : $z;
            for ($m = 0; $m < 12; $m++) $total[$m] += $monthly[$m];
            $lines[] = [
                'label'        => $line['label'],
                'share'        => $line['share'] ?? null,
                'bonus_row_id' => $rowId,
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
    //  VARIANCE = ACTUAL − PLAN
    // ─────────────────────────────────────────────────────────────────
    private function computeVariance(array $plan, array $actual): array
    {
        $sub = function ($a, $b) {
            $aArr = is_array($a) ? $a : array_fill(0, 12, 0.0);
            $bArr = is_array($b) ? $b : array_fill(0, 12, 0.0);
            $out  = [];
            for ($m = 0; $m < 12; $m++) {
                $out[$m] = round(($aArr[$m] ?? 0) - ($bArr[$m] ?? 0), 2);
            }
            return $out;
        };

        $monthlyKeys = [
            'revenue', 'direct_expenses',
            'cos_manpower', 'cos_expenses', 'gross_profit',
            'sales_manpower', 'sales_expenses', 'total_sales',
            'admin_manpower', 'admin_expenses', 'total_admin',
            'employee_bonus', 'ebitda',
            'depreciation', 'rou_amortization', 'total_da',
            'ebit', 'finance_costs', 'ebt',
            'income_tax', 'net_income',
        ];

        $out = ['bu_name' => $plan['bu_name'] ?? null];
        foreach ($monthlyKeys as $k) {
            $out[$k] = $sub($actual[$k] ?? null, $plan[$k] ?? null);
        }

        $linePairs = [
            'revenue_lines',
            'cos_manpower_lines', 'cos_expense_lines',
            'sales_mp_lines', 'sales_exp_lines',
            'admin_mp_lines', 'admin_exp_lines',
            'bonus_lines',
        ];

        foreach ($linePairs as $listKey) {
            $planList   = $plan[$listKey]   ?? [];
            $actualList = $actual[$listKey] ?? [];

            $variance = [];
            foreach ($planList as $idx => $pLine) {
                $aLine = $actualList[$idx] ?? null;
                $variance[] = [
                    'label'   => $pLine['label'] ?? null,
                    'monthly' => $sub($aLine['monthly'] ?? null, $pLine['monthly'] ?? null),
                    'annual'  => round(
                        (float) ($aLine['annual'] ?? 0) - (float) ($pLine['annual'] ?? 0),
                        2
                    ),
                ];
            }
            $out[$listKey] = $variance;
        }

        $out['annual'] = [];
        foreach ($monthlyKeys as $k) {
            $a = (float) ($actual['annual'][$k] ?? 0);
            $p = (float) ($plan['annual'][$k]   ?? 0);
            $out['annual'][$k] = round($a - $p, 2);
        }

        return $out;
    }

    // ─────────────────────────────────────────────────────────────────
    //  LOAD ACTUALS  +  PLAN ROW TOTAL (company-level monthly per row)
    // ─────────────────────────────────────────────────────────────────
    private function loadActuals(int $actualsPlanId): array
    {
        $rows = DB::table('plan_actuals')
            ->where('plan_id', $actualsPlanId)
            ->get();

        $z = array_fill(0, 12, 0.0);

        $revenueBySi = [];
        $byEntity    = [];
        foreach ($rows as $row) {
            $month = (int) $row->month - 1;
            if ($month < 0 || $month >= 12) continue;
            $value = (float) $row->value;

            if ($row->service_item_id !== null) {
                $siId = (int) $row->service_item_id;
                if (!isset($revenueBySi[$siId])) $revenueBySi[$siId] = $z;
                $revenueBySi[$siId][$month] += $value;
                continue;
            }

            $entity = $row->new_customer_name;
            if ($entity === null || $entity === '') continue;
            if (!isset($byEntity[$entity])) $byEntity[$entity] = $z;
            $byEntity[$entity][$month] += $value;
        }

        // Modified plans: actuals sit under the MASTER plan's row ids - point this plan's rows at them.
        $byEntity = \App\Services\FinancialResults\ModifiedPlanActualsAlias::alias($this->plan, $actualsPlanId, $byEntity);

        // ── Plan-side row monthly (company-level) for share calculations ─
        $planRowTotalCompany = [];
        foreach (DB::table('plan_expense_results')
            ->where('plan_id', $this->plan->id)
            ->orderBy('month_index')
            ->get(['month_index', 'row_breakdown']) as $result) {
            $mi = (int) $result->month_index - 1;
            if ($mi < 0 || $mi >= 12) continue;
            foreach (json_decode($result->row_breakdown ?? '[]', true) ?: [] as $entry) {
                $rid = (int) ($entry['row_id'] ?? 0);
                if ($rid <= 0) continue;
                if (!isset($planRowTotalCompany[$rid])) $planRowTotalCompany[$rid] = $z;
                $planRowTotalCompany[$rid][$mi] += (float) ($entry['amount'] ?? 0);
            }
        }

        return [
            'revenue_by_si'           => $revenueBySi,
            'by_entity'               => $byEntity,
            'plan_row_total_company'  => $planRowTotalCompany,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  PRELIMINARY P&L (ExpensesAggregator second-pass input)
    // ─────────────────────────────────────────────────────────────────
    private function buildPrelimPL(array $rev, array $manpower, array $expenses): array
    {
        $annualRevenue = round(array_sum($rev['gross_revenue']), 2);

        $cosManpower = $manpower['cos_gross']                  ?? array_fill(0, 12, 0.0);
        $cosExpenses = $expenses['cos_expenses']               ?? array_fill(0, 12, 0.0);
        $directCust  = $expenses['direct_expenses']['monthly'] ?? array_fill(0, 12, 0.0);
        $costOfSvc   = array_map(fn($m, $e, $d) => $m + $e + $d, $cosManpower, $cosExpenses, $directCust);
        $grossProfit = array_map(fn($r, $c) => $r - $c, $rev['gross_revenue'], $costOfSvc);
        $annualGP    = round(array_sum($grossProfit), 2);

        $totalOpex = $expenses['total_opex'] ?? array_fill(0, 12, 0.0);
        $ebitda    = array_map(fn($g, $o) => $g - $o, $grossProfit, $totalOpex);

        $siToBU = DB::table('service_items')
            ->where('company_id', $this->company->id)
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
    //  RESOLVE ACTUALS PLAN ID — same convention as VarianceReportController
    // ─────────────────────────────────────────────────────────────────
    private function resolveActualsPlanId(): int
    {
        $current = $this->plan;
        $depth   = 0;
        while ($current->parent_plan_id !== null && $depth < 3) {
            $parent = FinancialAnnualPlan::find($current->parent_plan_id);
            if (!$parent) break;
            $current = $parent;
            $depth++;
        }
        return (int) $current->id;
    }

    // ─────────────────────────────────────────────────────────────────
    //  MONTH LABELS
    // ─────────────────────────────────────────────────────────────────
    private function planMonthLabels(): array
    {
        $year  = (int) ($this->plan->plan_year ?? now()->year);
        $names = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        return array_map(fn($n) => "$n $year", $names);
    }
}
