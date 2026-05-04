<?php

namespace App\Http\Controllers;

use App\Http\Concerns\PlanHelpers;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Services\FinancialResults\BUVarianceAggregator;
use Inertia\Inertia;

class BUVarianceReportController extends Controller
{
    use PlanHelpers;

    public function index(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $report = (new BUVarianceAggregator($company, $plan))->build();

        return Inertia::render('FinancialPlan/BUVarianceReport', [
            'company' => $company->only('id', 'name'),
            'plan' => [
                'id'             => $plan->id,
                'name'           => $plan->name,
                'plan_year'      => $plan->plan_year,
                'study_currency' => $plan->study_currency ?? 'EGP',
            ],
            'report'  => $report,
            'planNav' => $this->buildPlanNav($company, $plan, 'bu_variance'),
        ]);
    }
}
