<?php

namespace App\Services\FinancialResults;

use App\Models\FinancialAnnualPlan;
use App\Models\PlanActual;
use Illuminate\Support\Facades\DB;

/**
 * ManpowerAggregator
 *
 * Reads plan_manpower_results (persisted by ManpowerController::calculate)
 * and returns 12-month salary cost arrays split by cost_center.
 *
 * FIXES APPLIED:
 *   1. month_index stored as 1-based (1–12) → access with $rows[$m + 1] not $rows[$m]
 *   2. Double-counting removed: total_manpower_cost = gross_salary only
 *      (gross already = net + salary_tax + social_ins; adding them again was wrong)
 *   3. Split by cost_center using department_breakdown JSON + manpower_departments table
 *
 * Cost center values: cost_of_service | sales_marketing | admin_general
 *
 * Output:
 *   gross_salary[0..11]              — total company gross salary per month
 *   net_salary[0..11]                — total net salary (for cash flow payment)
 *   salary_tax_expense[0..11]        — for cash timing (paid month N+1)
 *   social_ins_expense[0..11]        — for cash timing (paid month N+1)
 *   total_manpower_cost[0..11]       — = gross_salary (no double-counting)
 *
 *   By cost center (each [0..11]):
 *   cos_gross[0..11]                 — Cost of Service departments gross salary
 *   sales_gross[0..11]               — Sales & Marketing departments gross salary
 *   admin_gross[0..11]               — Admin & General departments gross salary
 *
 *   cos_net[0..11]                   — Cost of Service net salary (cash outflow)
 *   sales_net[0..11]                 — Sales & Marketing net salary
 *   admin_net[0..11]                 — Admin & General net salary
 *
 *   department_lines[]               — per-department detail rows for P&L drill-down
 *     each: { name, cost_center, gross[0..11], net[0..11], annual_gross }
 *
 *   annual_manpower_cost             — total annual gross salary
 *   has_data
 */
class ManpowerAggregator
{
    private FinancialAnnualPlan $plan;
    private FinancialAnnualPlan $masterPlan; // root master — actuals always stored here
    private array $lockedMonths;

    public function __construct(FinancialAnnualPlan $plan, array $lockedMonths = [], ?FinancialAnnualPlan $masterPlan = null)
    {
        $this->plan         = $plan;
        $this->masterPlan   = $masterPlan ?? $plan;
        $this->lockedMonths = $lockedMonths;
    }

    public function build(): array
    {
        // ── Load persisted results (month_index is 1-based: 1 to 12) ──
        $rows = DB::table('plan_manpower_results')
            ->where('plan_id', $this->plan->id)
            ->orderBy('month_index')
            ->get()
            ->keyBy('month_index'); // key 1..12

        // ── For Modified Plans: load manpower actuals for locked months ──
        // CRITICAL: actuals are always stored against the ROOT MASTER plan ID.
        $manpowerActuals = []; // [deptName][monthIndex 0-based] => value
        if (!empty($this->lockedMonths)) {
            $actualsRows = PlanActual::where('plan_id', $this->masterPlan->id)
                ->whereNull('customer_id')
                ->whereNull('service_item_id')
                ->whereIn('month', array_map(fn($m) => $m + 1, $this->lockedMonths))
                ->where('new_customer_slot', 10)  // SECTION_MANPOWER = 10 (per EnterActualsController)
                ->get();

            foreach ($actualsRows as $a) {
                $deptName = $a->new_customer_name;
                $manpowerActuals[$deptName][$a->month - 1] = (float) $a->value;
            }
        }

        // ── Load department → cost_center map ─────────────────────────
        $deptCostCenter = DB::table('manpower_departments')
            ->where('company_id', $this->plan->company_id)
            ->pluck('cost_center', 'department_name') // deptName => cost_center
            ->toArray();

        // ── Build hash → real department name reverse map ─────────────
        // EnterActualsController saves manpower actuals using:
        //   new_customer_name = 'mp_' . md5($deptName)  (entity_key)
        // ManpowerAggregator must map that hash BACK to the real dept name
        // so it can look up cost_center and use the correct display name.
        $hashToDeptName = [];
        foreach (array_keys($deptCostCenter) as $deptName) {
            $hashToDeptName['mp_' . md5($deptName)] = $deptName;
        }

        // ── Initialize arrays ─────────────────────────────────────────
        $gross    = array_fill(0, 12, 0.0);
        $net      = array_fill(0, 12, 0.0);
        $taxExp   = array_fill(0, 12, 0.0);
        $socIns   = array_fill(0, 12, 0.0);

        // By cost center
        $cosGross   = array_fill(0, 12, 0.0);
        $salesGross = array_fill(0, 12, 0.0);
        $adminGross = array_fill(0, 12, 0.0);
        $cosNet     = array_fill(0, 12, 0.0);
        $salesNet   = array_fill(0, 12, 0.0);
        $adminNet   = array_fill(0, 12, 0.0);

        // Per-department lines for drill-down
        $deptLines = []; // deptName => { name, cost_center, gross[0..11], net[0..11] }

        for ($m = 0; $m < 12; $m++) {
            // FIX: month_index is 1-based → use $m + 1 as the key
            $row = $rows[$m + 1] ?? null;

            // For locked months on Modified Plans: read from plan_actuals instead
            if (in_array($m, $this->lockedMonths) && !empty($manpowerActuals)) {
                // Actuals are entered on the SAME basis the Enter Actuals screen shows as
                // "planned" — the GROSS salary cost. The P&L therefore takes them as gross.
                // Net salary, salary tax and social insurance (needed for cash timing only)
                // are derived from the plan's own ratios for that month.
                $fBreakdown = $row ? (json_decode($row->department_breakdown ?? '{}', true) ?: []) : [];
                $fGross     = $row ? (float) ($row->gross_salary_cost ?? 0) : 0.0;
                $rowNetPct  = $fGross > 0 ? (float) ($row->net_salary_cost      ?? 0) / $fGross : 1.0;
                $rowTaxPct  = $fGross > 0 ? (float) ($row->salary_taxes_expense ?? 0) / $fGross : 0.0;
                $rowSocPct  = $fGross > 0 ? (float) ($row->social_ins_expense   ?? 0) / $fGross : 0.0;

                foreach ($manpowerActuals as $entityKey => $monthValues) {
                    // Resolve real department name from hash key
                    $deptName = $hashToDeptName[$entityKey] ?? $entityKey; // fallback to key if not found

                    $dGross = (float) ($monthValues[$m] ?? 0.0);
                    $fb     = $fBreakdown[$deptName] ?? null;
                    $netPct = ($fb && (float) ($fb['gross'] ?? 0) > 0) ? (float) ($fb['net'] ?? 0) / (float) $fb['gross'] : $rowNetPct;
                    $dNet   = $dGross * $netPct;

                    $costCenter = $deptCostCenter[$deptName] ?? 'admin_general';

                    switch ($costCenter) {
                        case 'cost_of_service':
                            $cosGross[$m]   += $dGross;
                            $cosNet[$m]     += $dNet;
                            break;
                        case 'sales_marketing':
                            $salesGross[$m] += $dGross;   // (was added twice before — doubled Sales manpower)
                            $salesNet[$m]   += $dNet;
                            break;
                        default:
                            $adminGross[$m] += $dGross;
                            $adminNet[$m]   += $dNet;
                            break;
                    }

                    if (!isset($deptLines[$deptName])) {
                        $deptLines[$deptName] = [
                            'name'        => $deptName,  // real department name
                            'cost_center' => $costCenter,
                            'gross'       => array_fill(0, 12, 0.0),
                            'net'         => array_fill(0, 12, 0.0),
                        ];
                    }
                    $deptLines[$deptName]['gross'][$m] += $dGross;
                    $deptLines[$deptName]['net'][$m]   += $dNet;

                    $gross[$m] += $dGross;
                    $net[$m]   += $dNet;
                }
                $taxExp[$m] = $gross[$m] * $rowTaxPct;
                $socIns[$m] = $gross[$m] * $rowSocPct;
                continue; // skip forecast-based logic for this month
            }

            if (!$row) continue;

            // FIX: total = gross_salary only. gross already includes net+tax+soc_ins.
            // salary_tax and social_ins are stored SEPARATELY only for cash timing.
            $gross[$m]  = (float) ($row->gross_salary_cost   ?? 0);
            $net[$m]    = (float) ($row->net_salary_cost     ?? 0);
            $taxExp[$m] = (float) ($row->salary_taxes_expense ?? 0);
            $socIns[$m] = (float) ($row->social_ins_expense  ?? 0);
            // total_manpower_cost = gross_salary (NOT gross + tax + soc_ins again)

            // ── Split by cost_center using department_breakdown ────────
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

                // Accumulate per-department line
                if (!isset($deptLines[$deptName])) {
                    $deptLines[$deptName] = [
                        'name'        => $deptName,
                        'cost_center' => $costCenter,
                        'gross'       => array_fill(0, 12, 0.0),
                        'net'         => array_fill(0, 12, 0.0),
                    ];
                }
                $deptLines[$deptName]['gross'][$m] += $dGross;
                $deptLines[$deptName]['net'][$m]   += $dNet;
            }
        }

        // ── Build department_lines with annual totals ─────────────────
        $departmentLines = array_values(array_map(function ($dept) {
            return [
                'name'         => $dept['name'],
                'cost_center'  => $dept['cost_center'],
                'gross'        => array_map(fn($v) => round($v, 2), $dept['gross']),
                'net'          => array_map(fn($v) => round($v, 2), $dept['net']),
                'annual_gross' => round(array_sum($dept['gross']), 2),
            ];
        }, $deptLines));

        return [
            // Totals
            'gross_salary'          => array_map(fn($v) => round($v, 2), $gross),
            'net_salary'            => array_map(fn($v) => round($v, 2), $net),
            'salary_tax_expense'    => array_map(fn($v) => round($v, 2), $taxExp),
            'social_ins_expense'    => array_map(fn($v) => round($v, 2), $socIns),
            // FIX: total = gross only (no double-counting)
            'total_manpower_cost'   => array_map(fn($v) => round($v, 2), $gross),

            // By cost center
            'cos_gross'             => array_map(fn($v) => round($v, 2), $cosGross),
            'sales_gross'           => array_map(fn($v) => round($v, 2), $salesGross),
            'admin_gross'           => array_map(fn($v) => round($v, 2), $adminGross),
            'cos_net'               => array_map(fn($v) => round($v, 2), $cosNet),
            'sales_net'             => array_map(fn($v) => round($v, 2), $salesNet),
            'admin_net'             => array_map(fn($v) => round($v, 2), $adminNet),

            // Per-department drill-down
            'department_lines'      => $departmentLines,

            // Annual
            'annual_manpower_cost'  => round(array_sum($gross), 2),
            'annual_cos_gross'      => round(array_sum($cosGross), 2),
            'annual_sales_gross'    => round(array_sum($salesGross), 2),
            'annual_admin_gross'    => round(array_sum($adminGross), 2),

            'has_data'              => $rows->isNotEmpty(),
        ];
    }
}