<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Models\ManpowerDepartment;
use App\Models\ManpowerTitle;
use App\Models\PlanSelectedCustomer;
use App\Models\PlanSelectedServiceItem;
use App\Models\PlanMasterForecast;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Carbon\Carbon;

class ManpowerController extends Controller
{
    // ─────────────────────────────────────────────────────────────────
    //  INDEX — render the Manpower Projection page
    // ─────────────────────────────────────────────────────────────────
    public function index(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        // ── Default rates from the plan ───────────────────────────────
        $defaultTaxRate    = (float) $plan->salary_tax_rate;
        $defaultSocInsRate = (float) $plan->social_insurance_rate;

        // ── Company Settings: departments + titles (HQ / non-branch) ─
        $departments = ManpowerDepartment::where('company_id', $company->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $deptTitles = ManpowerTitle::where('company_id', $company->id)
            ->where('is_branch_title', false)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('manpower_department_id');

        // Build dept + titles structure for Vue
        $departmentData = $departments->map(function ($dept) use ($deptTitles, $defaultTaxRate, $defaultSocInsRate) {
            $titles = $deptTitles->get($dept->id, collect())->map(function ($t) use ($defaultTaxRate, $defaultSocInsRate) {
                return [
                    'title_id'             => $t->id,
                    'title_name'           => $t->title_name,
                    'dept_id'              => $t->manpower_department_id,
                    'default_tax_rate'     => $defaultTaxRate,
                    'default_soc_ins_rate' => $defaultSocInsRate,
                ];
            })->values()->toArray();

            return [
                'id'     => $dept->id,
                'name'   => $dept->department_name,
                'titles' => $titles,
            ];
        })->values()->toArray();

        // ── Saved projection rows ─────────────────────────────────────
        $savedRows = DB::table('plan_manpower_rows')
            ->where('plan_id', $plan->id)
            ->orderBy('row_order')
            ->orderBy('id')
            ->get()
            ->map(function ($r) {
                return [
                    'id'                   => $r->id,
                    'manpower_title_id'    => $r->manpower_title_id,
                    'manpower_dept_id'     => $r->manpower_department_id,
                    'title_name'           => $r->title_name,
                    'department_name'      => $r->department_name,
                    'net_salary'           => (float) $r->net_salary,
                    'salary_taxes_pct'     => (float) $r->salary_taxes_pct,
                    'social_insurance_pct' => (float) $r->social_insurance_pct,
                    'annual_increase_pct'  => (float) $r->annual_increase_pct,
                    'monthly_count'        => json_decode($r->monthly_count ?? '[]', true) ?? [],
                ];
            })->toArray();

        // ── Saved results (persisted from last Calculate) ─────────────
        $savedResults = DB::table('plan_manpower_results')
            ->where('plan_id', $plan->id)
            ->orderBy('month_index')
            ->get()
            ->map(function ($r) {
                return [
                    'month'                  => $r->month_label,
                    'month_index'            => (int) $r->month_index,
                    'gross_salary_cost'      => (float) $r->gross_salary_cost,
                    'net_salary_cost'        => (float) $r->net_salary_cost,
                    'salary_taxes_expense'   => (float) $r->salary_taxes_expense,
                    'social_ins_expense'     => (float) $r->social_ins_expense,
                    'salary_taxes_payable'   => (float) $r->salary_taxes_payable,
                    'social_ins_payable'     => (float) $r->social_ins_payable,
                    'department_breakdown'   => json_decode($r->department_breakdown ?? '{}', true) ?? [],
                ];
            })->toArray();

        // ── 12 month labels from plan start_date ──────────────────────
        $startDate   = Carbon::parse($plan->start_date)->startOfMonth();
        $monthLabels = [];
        for ($m = 0; $m < 12; $m++) {
            $monthLabels[] = $startDate->copy()->addMonths($m)->format('M y');
        }

        return Inertia::render('FinancialPlan/ManpowerProjection', [
            'company'           => $company->only('id', 'name', 'currency'),
            'plan'              => [
                'id'                    => $plan->id,
                'name'                  => $plan->name,
                'study_currency'        => $plan->study_currency,
                'start_date'            => $plan->start_date->format('Y-m'),
                'salary_tax_rate'       => $defaultTaxRate,
                'social_insurance_rate' => $defaultSocInsRate,
                'has_manpower'          => (bool) $plan->has_manpower,
            ],
            'departmentData'    => $departmentData,
            'savedRows'         => $savedRows,
            'savedResults'      => $savedResults,   // ← results table reappears on every page reload
            'monthLabels'       => $monthLabels,
            'defaultTaxRate'    => $defaultTaxRate,
            'defaultSocInsRate' => $defaultSocInsRate,
            'planNav'           => $this->buildPlanNav($company, $plan, 'manpower'),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    //  SAVE — persist projection rows + mark has_manpower = true
    // ─────────────────────────────────────────────────────────────────
    public function save(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $rows = $request->input('rows', []);

        // ZSP-008: salary tax % + social insurance % must stay below 100%,
        // otherwise gross salary cannot be worked out (net / (1 - tax - insurance)).
        $errors = [];
        foreach ($rows as $i => $row) {
            $tax = (float) ($row['salary_taxes_pct'] ?? 0);
            $soc = (float) ($row['social_insurance_pct'] ?? 0);
            if ($tax < 0 || $tax > 100) {
                $errors["rows.$i.salary_taxes_pct"] = 'Salary tax % must be between 0 and 100.';
            }
            if ($soc < 0 || $soc > 100) {
                $errors["rows.$i.social_insurance_pct"] = 'Social insurance % must be between 0 and 100.';
            }
            if (! isset($errors["rows.$i.salary_taxes_pct"]) && ! isset($errors["rows.$i.social_insurance_pct"]) && $tax + $soc >= 100) {
                $errors["rows.$i.salary_taxes_pct"] = 'Salary tax % plus social insurance % must be less than 100%.';
            }
        }
        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        // Clean replace — delete existing rows then re-insert
        DB::table('plan_manpower_rows')
            ->where('plan_id', $plan->id)
            ->delete();

        foreach ($rows as $i => $row) {
            DB::table('plan_manpower_rows')->insert([
                'plan_id'                => $plan->id,
                'company_id'             => $company->id,
                'manpower_title_id'      => $row['manpower_title_id'] ?? null,
                'manpower_department_id' => $row['manpower_dept_id'] ?? null,
                'title_name'             => $row['title_name'] ?? '',
                'department_name'        => $row['department_name'] ?? '',
                'net_salary'             => (float) ($row['net_salary'] ?? 0),
                'salary_taxes_pct'       => (float) ($row['salary_taxes_pct'] ?? 0),
                'social_insurance_pct'   => (float) ($row['social_insurance_pct'] ?? 0),
                'annual_increase_pct'    => (float) ($row['annual_increase_pct'] ?? 0),
                'monthly_count'          => json_encode($row['monthly_count'] ?? array_fill(0, 12, 0)),
                'row_order'              => $i,
                'created_at'             => now(),
                'updated_at'             => now(),
            ]);
        }

        // Mark section as done
        $plan->update(['has_manpower' => true]);

        return response()->json(['success' => true]);
    }

    // ─────────────────────────────────────────────────────────────────
    //  CALCULATE — build monthly cost schedule + write to results table
    // ─────────────────────────────────────────────────────────────────
    public function calculate(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $rows = DB::table('plan_manpower_rows')
            ->where('plan_id', $plan->id)
            ->orderBy('row_order')
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'No rows to calculate.'], 422);
        }

        // ZSP-008: rows saved before the check existed may still hold impossible rates
        foreach ($rows as $r) {
            if ((float) $r->salary_taxes_pct + (float) $r->social_insurance_pct >= 100) {
                return response()->json([
                    'success' => false,
                    'message' => "Salary tax % plus social insurance % must be less than 100% (row: {$r->title_name}).",
                ], 422);
            }
        }

        // ── Build monthly arrays (12 months fixed) ────────────────────
        $monthlyGross  = array_fill(0, 12, 0.0);
        $monthlyNet    = array_fill(0, 12, 0.0);
        $monthlyTax    = array_fill(0, 12, 0.0);
        $monthlySocIns = array_fill(0, 12, 0.0);
        $deptBreakdown = []; // dept_name => [gross[], net[], taxes[], soc_ins[]]

        foreach ($rows as $row) {
            $netSalary    = (float) $row->net_salary;
            $taxPct       = (float) $row->salary_taxes_pct / 100;
            $socInsPct    = (float) $row->social_insurance_pct / 100;
            $monthlyCount = json_decode($row->monthly_count ?? '[]', true) ?? [];
            $deptName     = $row->department_name;

            if (!isset($deptBreakdown[$deptName])) {
                $deptBreakdown[$deptName] = [
                    'gross'   => array_fill(0, 12, 0.0),
                    'net'     => array_fill(0, 12, 0.0),
                    'taxes'   => array_fill(0, 12, 0.0),
                    'soc_ins' => array_fill(0, 12, 0.0),
                ];
            }

            for ($m = 0; $m < 12; $m++) {
                $count = (int) ($monthlyCount[$m] ?? 0);
                if ($count <= 0) continue;

                $netCost    = $netSalary * $count;
                $grossCost  = $netCost / (1-$taxPct-$socInsPct);
                $taxCost    = $grossCost * $taxPct;
                $socInsCost = $grossCost * $socInsPct;
                // $grossCost  = $netCost + $taxCost + $socInsCost;
                // $grossCost  = $netCost / (1-$taxPct-$socInsPct);

                $monthlyGross[$m]  += $grossCost;
                $monthlyNet[$m]    += $netCost;
                $monthlyTax[$m]    += $taxCost;
                $monthlySocIns[$m] += $socInsCost;

                $deptBreakdown[$deptName]['gross'][$m]   += $grossCost;
                $deptBreakdown[$deptName]['net'][$m]     += $netCost;
                $deptBreakdown[$deptName]['taxes'][$m]   += $taxCost;
                $deptBreakdown[$deptName]['soc_ins'][$m] += $socInsCost;
            }
        }

        // ── Write results to DB (clean replace) ───────────────────────
        DB::table('plan_manpower_results')
            ->where('plan_id', $plan->id)
            ->delete();

        $startDate = Carbon::parse($plan->start_date)->startOfMonth();
        $results   = [];

        for ($m = 0; $m < 12; $m++) {
            $deptMonth = [];
            foreach ($deptBreakdown as $dName => $cols) {
                $deptMonth[$dName] = [
                    'gross'   => round($cols['gross'][$m], 2),
                    'net'     => round($cols['net'][$m], 2),
                    'taxes'   => round($cols['taxes'][$m], 2),
                    'soc_ins' => round($cols['soc_ins'][$m], 2),
                ];
            }

            $monthLabel = $startDate->copy()->addMonths($m)->format('M y');

            DB::table('plan_manpower_results')->insert([
                'plan_id'              => $plan->id,
                'month_index'          => $m + 1,
                'month_label'          => $monthLabel,
                'gross_salary_cost'    => round($monthlyGross[$m], 2),
                'net_salary_cost'      => round($monthlyNet[$m], 2),
                'salary_taxes_expense' => round($monthlyTax[$m], 2),
                'social_ins_expense'   => round($monthlySocIns[$m], 2),
                'salary_taxes_payable' => round($monthlyTax[$m], 2),
                'social_ins_payable'   => round($monthlySocIns[$m], 2),
                'department_breakdown' => json_encode($deptMonth),
                'created_at'           => now(),
                'updated_at'           => now(),
            ]);

            // Also build return array for immediate Vue display
            $results[] = [
                'month'                  => $monthLabel,
                'month_index'            => $m + 1,
                'gross_salary_cost'      => round($monthlyGross[$m], 2),
                'net_salary_cost'        => round($monthlyNet[$m], 2),
                'salary_taxes_expense'   => round($monthlyTax[$m], 2),
                'social_ins_expense'     => round($monthlySocIns[$m], 2),
                'salary_taxes_payable'   => round($monthlyTax[$m], 2),
                'social_ins_payable'     => round($monthlySocIns[$m], 2),
                'department_breakdown'   => $deptMonth,
            ];
        }

        return response()->json([
            'success' => true,
            'results' => $results,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────

    private function authorizePlan(Company $company, FinancialAnnualPlan $plan): void
    {
        $user = auth()->user();
        if (!$user->is_super_admin && $user->company_id !== $company->id) {
            abort(403);
        }
        if ($plan->company_id !== $company->id) {
            abort(404);
        }
    }

    private function buildPlanNav(Company $company, FinancialAnnualPlan $plan, string $currentPage): array
    {
        $base = "/companies/{$company->id}/plans/{$plan->id}";

        $salesItems = [];
        if ($plan->plan_basis === 'by_customer') {
            $customerGroups = \App\Models\PlanSelectedCustomer::where('plan_id', $plan->id)
                ->where('is_new_customer', false)
                ->whereNotNull('customer_id')
                ->with('customer')
                ->orderBy('sort_order')
                ->get()
                ->groupBy('customer_id');

            foreach ($customerGroups as $customerId => $rows) {
                $customerName = $rows->first()->customer?->customer_name ?? "Customer {$customerId}";
                $hasForecast  = PlanMasterForecast::where('plan_id', $plan->id)
                    ->where('customer_id', $customerId)
                    ->where('is_new_customer', false)
                    ->exists();
                $salesItems[] = [
                    'key'     => "sales_customer_{$customerId}",
                    'label'   => $customerName,
                    'href'    => "{$base}/projection/customer/{$customerId}",
                    'is_done' => $hasForecast,
                ];
            }

            for ($slot = 1; $slot <= (int) $plan->new_customer_count; $slot++) {
                $isDone = PlanMasterForecast::where('plan_id', $plan->id)
                    ->where('is_new_customer', true)
                    ->where('new_customer_slot', $slot)
                    ->exists();
                $salesItems[] = [
                    'key'     => "sales_slot_{$slot}",
                    'label'   => "New Customer {$slot}",
                    'href'    => "{$base}/projection/new-customer/{$slot}",
                    'is_done' => $isDone,
                ];
            }
        } else {
            $salesItems = \App\Models\PlanSelectedServiceItem::where('plan_id', $plan->id)
                ->with('serviceItem')
                ->orderBy('sort_order')
                ->get()
                ->map(fn($row) => [
                    'key'     => "sales_service_{$row->service_item_id}",
                    'label'   => $row->serviceItem?->item_name ?? "Item {$row->service_item_id}",
                    'href'    => "{$base}/projection/service-item/{$row->service_item_id}",
                    'is_done' => PlanMasterForecast::where('plan_id', $plan->id)
                        ->where('service_item_id', $row->service_item_id)
                        ->exists(),
                ])
                ->values()
                ->toArray();
        }

        return [
            'companyId'   => $company->id,
            'planId'      => $plan->id,
            'masterPlanId' => $this->resolveMasterPlanId($plan),
            'planBasis'   => $plan->plan_basis,
            'currentPage' => $currentPage,
            'salesItems'  => $salesItems,
            'statuses'    => [
                'setup'                     => ['is_saved' => true],
                'other_revenues'            => ['is_saved' => (bool) ($plan->has_other_revenues ?? false)],
                'manpower'                  => ['is_saved' => (bool) $plan->has_manpower],
                'expenses'                  => ['is_saved' => (bool) $plan->has_expenses],
                'fixed_assets_general'      => ['is_saved' => (bool) $plan->has_fixed_assets],
                'fixed_assets_per_employee' => ['is_saved' => (bool) ($plan->has_fixed_assets_per_employee ?? false)],
                'opening_balance'           => ['is_saved' => (bool) $plan->has_opening_balance],
                'results'                   => ['is_saved' => false],
            ],
        ];
    }
    /**
     * Walk up parent_plan_id chain to find the root master plan ID.
     * Returns the plan's own ID if it has no parent (it IS the master).
     */
    private function resolveMasterPlanId(\App\Models\FinancialAnnualPlan $plan): int
    {
        $current = $plan;
        while ($current->parent_plan_id !== null) {
            $parent = \App\Models\FinancialAnnualPlan::find($current->parent_plan_id);
            if (!$parent) break;
            $current = $parent;
        }
        return $current ? $current->id : $plan->id;
    }

}