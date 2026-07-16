<?php

namespace App\Http\Controllers;

use App\Http\Concerns\PlanHelpers;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Services\FinancialResults\BUVarianceBuilder;
use Inertia\Inertia;

/**
 * BUVarianceReportController
 *
 * Renders /companies/{company}/plans/{plan}/bu-variance — a per-BU P&L
 * comparing planned vs actual values, with variance computed as
 * (actual - plan) for every line and aggregate.
 *
 * The planned side reuses the BU P&L engine that powers the BusinessUnitPL
 * page (BusinessUnitPLBuilder). Actuals are read from plan_actuals and
 * mapped to each BU using the same allocation/attribution logic the plan
 * uses, so the two structures are directly comparable.
 *
 * The existing BUVarianceAggregator service is intentionally left untouched.
 */
class BUVarianceReportController extends Controller
{
    use PlanHelpers;

    public function index(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $report = (new BUVarianceBuilder($company, $plan))->build();

        return Inertia::render('FinancialPlan/BUVarianceReport', [
            'company' => $company->only('id', 'name'),
            'plan'    => [
                'id'                 => $plan->id,
                'name'               => $plan->name,
                'plan_year'          => $plan->plan_year,
                'plan_basis'         => $plan->plan_basis,
                'study_currency'     => $plan->study_currency ?? 'EGP',
                'modified_stage'     => $plan->modified_stage,
                'stage_label'        => match ($plan->modified_stage) {
                    'q1'    => 'Modified Q1',
                    'q2'    => 'Modified Q2',
                    'q3'    => 'Modified Q3',
                    default => 'Master Plan',
                },
                'corporate_tax_rate' => (float) ($plan->corporate_tax_rate ?? 0),
            ],
            'planNav'        => $this->buildPlanNav($company, $plan, 'bu_variance'),
            'businessUnits'  => $report['business_units'],
            'planData'       => $report['plan_data'],
            'actualData'     => $report['actual_data'],
            'varianceData'   => $report['variance_data'],
            'noBUs'          => $report['no_bus'] ?? false,
            'monthLabels'    => $report['monthLabels'],
            'allocation'     => $report['allocation'],
            'companyDepreciation'  => $report['company_depreciation'],
            'companyRouAmort'      => $report['company_rou_amort'],
            'companyFinanceCosts'  => $report['company_finance_costs'],
            'corporateTaxRate'     => $report['corporate_tax_rate'],
        ]);
    }
}
