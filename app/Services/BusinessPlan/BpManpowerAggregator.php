<?php

namespace App\Services\BusinessPlan;

use App\Models\BusinessPlan;
use Illuminate\Support\Facades\DB;

/**
 * BpManpowerAggregator
 *
 * Business Plan version of ManpowerAggregator.
 *
 * KEY DIFFERENCES from annual plan:
 *   - 60 months (5 years × 12) — indexed 0..59
 *   - No locked months / actuals blending
 *   - Reads from bp_manpower_results (month_index 1-based: 1..60)
 *   - Returns year_totals[0..4] per cost center for easy display
 *
 * Output:
 *   gross_salary[0..59]           — total company gross salary per month
 *   net_salary[0..59]             — total net salary (cash flow payment)
 *   salary_tax_expense[0..59]     — for cash timing (paid month N+1)
 *   social_ins_expense[0..59]     — for cash timing (paid month N+1)
 *   total_manpower_cost[0..59]    — = gross_salary (no double-counting)
 *
 *   cos_gross[0..59]              — Cost of Service departments gross salary
 *   sales_gross[0..59]            — Sales & Marketing departments gross salary
 *   admin_gross[0..59]            — Admin & General departments gross salary
 *   cos_net[0..59]                — Cost of Service net salary (cash outflow)
 *   sales_net[0..59]              — Sales & Marketing net salary
 *   admin_net[0..59]              — Admin & General net salary
 *
 *   department_lines[]            — per-department detail rows for P&L drill-down
 *   annual_manpower_cost          — 5-year total gross salary
 *   year_totals[0..4]             — gross salary per year
 *   has_data
 */
class BpManpowerAggregator
{
    private const MONTHS = 60;

    private BusinessPlan $plan;

    public function __construct(BusinessPlan $plan)
    {
        $this->plan = $plan;
    }

    public function build(): array
    {
        // Load persisted results (month_index is 1-based: 1 to 60)
        $rows = DB::table('bp_manpower_results')
            ->where('plan_id', $this->plan->id)
            ->orderBy('month_index')
            ->get()
            ->keyBy('month_index'); // key 1..60

        // Load department → cost_center map
        $deptCostCenter = DB::table('manpower_departments')
            ->where('company_id', $this->plan->company_id)
            ->pluck('cost_center', 'department_name')
            ->toArray();

        // Initialize arrays
        $gross  = array_fill(0, self::MONTHS, 0.0);
        $net    = array_fill(0, self::MONTHS, 0.0);
        $taxExp = array_fill(0, self::MONTHS, 0.0);
        $socIns = array_fill(0, self::MONTHS, 0.0);

        // By cost center
        $cosGross   = array_fill(0, self::MONTHS, 0.0);
        $salesGross = array_fill(0, self::MONTHS, 0.0);
        $adminGross = array_fill(0, self::MONTHS, 0.0);
        $cosNet     = array_fill(0, self::MONTHS, 0.0);
        $salesNet   = array_fill(0, self::MONTHS, 0.0);
        $adminNet   = array_fill(0, self::MONTHS, 0.0);

        // Per-department lines for drill-down
        $deptLines = [];

        for ($m = 0; $m < self::MONTHS; $m++) {
            // month_index is 1-based
            $row = $rows[$m + 1] ?? null;
            if (!$row) continue;

            // total = gross_salary only (gross already includes net+tax+soc_ins)
            $gross[$m]  = (float) ($row->gross_salary_cost    ?? 0);
            $net[$m]    = (float) ($row->net_salary_cost      ?? 0);
            $taxExp[$m] = (float) ($row->salary_taxes_expense ?? 0);
            $socIns[$m] = (float) ($row->social_ins_expense   ?? 0);

            // Split by cost_center using department_breakdown JSON
            $breakdown = json_decode($row->department_breakdown ?? '{}', true) ?: [];

            foreach ($breakdown as $deptName => $cols) {
                $dGross = (float) ($cols['gross'] ?? 0);
                $dNet   = (float) ($cols['net']   ?? 0);

                $costCenter = $deptCostCenter[$deptName] ?? 'admin_general';

                switch ($costCenter) {
                    case 'cost_of_service':
                        $cosGross[$m]   += $dGross;
                        $cosNet[$m]     += $dNet;
                        break;
                    case 'sales_marketing':
                        $salesGross[$m] += $dGross;
                        $salesNet[$m]   += $dNet;
                        break;
                    case 'admin_general':
                    default:
                        $adminGross[$m] += $dGross;
                        $adminNet[$m]   += $dNet;
                        break;
                }

                if (!isset($deptLines[$deptName])) {
                    $deptLines[$deptName] = [
                        'name'        => $deptName,
                        'cost_center' => $costCenter,
                        'gross'       => array_fill(0, self::MONTHS, 0.0),
                        'net'         => array_fill(0, self::MONTHS, 0.0),
                    ];
                }
                $deptLines[$deptName]['gross'][$m] += $dGross;
                $deptLines[$deptName]['net'][$m]   += $dNet;
            }
        }

        // Build department_lines with annual + year totals
        $departmentLines = array_values(array_map(function ($dept) {
            $yearTotals = [];
            for ($y = 0; $y < 5; $y++) {
                $yearTotals[$y] = round(array_sum(array_slice($dept['gross'], $y * 12, 12)), 2);
            }
            return [
                'name'         => $dept['name'],
                'cost_center'  => $dept['cost_center'],
                'gross'        => array_map(fn($v) => round($v, 2), $dept['gross']),
                'net'          => array_map(fn($v) => round($v, 2), $dept['net']),
                'annual_gross' => round(array_sum($dept['gross']), 2),
                'year_totals'  => $yearTotals,
            ];
        }, $deptLines));

        // Year totals for gross salary
        $yearTotals = [];
        for ($y = 0; $y < 5; $y++) {
            $yearTotals[$y] = round(array_sum(array_slice($gross, $y * 12, 12)), 2);
        }

        return [
            // Totals
            'gross_salary'         => array_map(fn($v) => round($v, 2), $gross),
            'net_salary'           => array_map(fn($v) => round($v, 2), $net),
            'salary_tax_expense'   => array_map(fn($v) => round($v, 2), $taxExp),
            'social_ins_expense'   => array_map(fn($v) => round($v, 2), $socIns),
            'total_manpower_cost'  => array_map(fn($v) => round($v, 2), $gross),

            // By cost center
            'cos_gross'            => array_map(fn($v) => round($v, 2), $cosGross),
            'sales_gross'          => array_map(fn($v) => round($v, 2), $salesGross),
            'admin_gross'          => array_map(fn($v) => round($v, 2), $adminGross),
            'cos_net'              => array_map(fn($v) => round($v, 2), $cosNet),
            'sales_net'            => array_map(fn($v) => round($v, 2), $salesNet),
            'admin_net'            => array_map(fn($v) => round($v, 2), $adminNet),

            // Per-department drill-down
            'department_lines'     => $departmentLines,

            // Annual + year breakdown
            'annual_manpower_cost' => round(array_sum($gross), 2),
            'annual_cos_gross'     => round(array_sum($cosGross), 2),
            'annual_sales_gross'   => round(array_sum($salesGross), 2),
            'annual_admin_gross'   => round(array_sum($adminGross), 2),
            'year_totals'          => $yearTotals,

            'has_data'             => $rows->isNotEmpty(),
        ];
    }
}