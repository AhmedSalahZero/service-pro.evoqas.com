<?php

namespace App\Http\Controllers;

use App\Http\Concerns\PlanHelpers;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Services\FinancialResults\BusinessUnitPLBuilder;
use App\Services\FinancialResults\DepreciationAggregator;
use App\Services\FinancialResults\ExpensesAggregator;
use App\Services\FinancialResults\ManpowerAggregator;
use App\Services\FinancialResults\RevenueAggregator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * BusinessUnitPLController
 *
 * Renders a full per-BU Income Statement.
 *
 * The heavy P&L computation lives in BusinessUnitPLBuilder so the same
 * structure can be reused by the BU Variance report (plan + actual).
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
        // F18: actuals are always stored on the MASTER plan, so a Modified plan
        // must tell the aggregators who the master is. Without it the closed
        // months of a Modified plan read no actuals at all and showed zero.
        $master   = FinancialAnnualPlan::find($this->resolveMasterPlanId($plan)) ?? $plan;

        $rev      = (new RevenueAggregator($plan, $master))->build();
        $manpower = (new ManpowerAggregator($plan, $locked, $master))->build();

        // Two-pass expenses (same pattern as FinancialResultsAggregator)
        $expensesPrelim = (new ExpensesAggregator($plan, $locked, $master))->build();
        $prelimPL       = $this->buildPrelimPL($rev, $manpower, $expensesPrelim, $plan->company_id);

        $expAgg = new ExpensesAggregator($plan, $locked, $master);
        $expAgg->setPreliminaryPL($prelimPL);
        $expenses = $expAgg->build();

        $dep = (new DepreciationAggregator($plan))->build();

        // ── Allocation ────────────────────────────────────────────────
        $rawAlloc   = $plan->bu_depreciation_allocation;
        $allocation = is_string($rawAlloc)
            ? (json_decode($rawAlloc, true) ?? [])
            : ($rawAlloc ?? []);

        // ── Build BU P&L via service ──────────────────────────────────
        $builder = new BusinessUnitPLBuilder($company, $plan);
        $built   = $builder->build($rev, $manpower, $expenses, $dep, $allocation);

        if (empty($built['business_units'])) {
            return Inertia::render('FinancialPlan/BusinessUnitPL', [
                'company'             => $company->only('id', 'name'),
                'plan'                => $this->planMeta($plan),
                'planNav'             => $this->buildPlanNav($company, $plan, 'bu_pl'),
                'buData'              => [],
                'businessUnits'       => [],
                'noBUs'               => true,
                'monthLabels'         => $this->planMonthLabels($plan),
                'allocation'          => (object) [],
                'companyDepreciation' => array_fill(0, 12, 0.0),
                'companyRouAmort'     => array_fill(0, 12, 0.0),
                'companyFinanceCosts' => array_fill(0, 12, 0.0),
                'corporateTaxRate'    => 0,
            ]);
        }

        return Inertia::render('FinancialPlan/BusinessUnitPL', [
            'company'             => $company->only('id', 'name'),
            'plan'                => $this->planMeta($plan),
            'planNav'             => $this->buildPlanNav($company, $plan, 'bu_pl'),
            'buData'              => $built['bu_data'],
            'businessUnits'       => $built['business_units'],
            'noBUs'               => false,
            'monthLabels'         => $this->planMonthLabels($plan),
            'allocation'          => $built['allocation'],
            'companyDepreciation' => $built['company_depreciation'],
            'companyRouAmort'     => $built['company_rou_amort'],
            'companyFinanceCosts' => $built['company_finance_costs'],
            'corporateTaxRate'    => $built['corporate_tax_rate'],
            'reconciliation'      => $built['reconciliation'] ?? [],
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    //  SAVE ALLOCATION
    // ─────────────────────────────────────────────────────────────────
    public function saveAllocation(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        // Every share must be a real number from 0 to 100, and only this
        // company's own Business Units may be named. Before, text, negative
        // shares (150 and -50) and invented unit names were all accepted.
        $request->validate([
            'allocation'   => ['required', 'array', 'min:1'],
            'allocation.*' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $allocation = $request->input('allocation');

        $ownUnits = (new BusinessUnitPLBuilder($company, $plan))->resolveBusinessUnits();
        foreach (array_keys($allocation) as $unitName) {
            if (! in_array((string) $unitName, $ownUnits, true)) {
                return back()->withErrors(['allocation' => "'{$unitName}' is not a Business Unit of this company."]);
            }
        }

        $sum = array_sum(array_map('floatval', $allocation));

        if (abs($sum - 100) > 0.1) {
            return back()->withErrors(['allocation' => 'Allocation percentages must sum to 100%.']);
        }

        $plan->update(['bu_depreciation_allocation' => array_map('floatval', $allocation)]);

        return redirect()
            ->route('company.plans.bu-pl', [$company->id, $plan->id])
            ->with('success', 'Allocation base saved.');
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
