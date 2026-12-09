<?php

namespace App\Http\Controllers;

use App\Http\Concerns\PlanHelpers;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Models\PlanPriorIncomeStatement;
use App\Services\FinancialResults\PriorIncomeStatementLines;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Last 12 Months Income Statement (optional).
 *
 * The user can enter the income statement of the 12 months before the plan starts - month by month, or as one
 * figure for the whole period. It belongs to the master plan (like the Opening Balance): a Modified plan opens
 * and saves the master's form. When it exists, Financial Results compares the plan with it.
 */
class PriorIncomeStatementController extends Controller
{
    use PlanHelpers;

    // GET /companies/{company}/plans/{plan}/prior-income-statement
    public function index(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $master = $this->masterOf($plan);
        if ($master->id !== $plan->id) {
            return redirect()->route('company.plans.prior-income-statement', [$company->id, $master->id]);
        }

        $saved = PlanPriorIncomeStatement::where('plan_id', $plan->id)->first();

        return Inertia::render('FinancialPlan/PriorIncomeStatement', [
            'company'     => ['id' => $company->id, 'name' => $company->name],
            'plan'        => [
                'id' => $plan->id, 'name' => $plan->name, 'start_date' => $plan->start_date,
                'plan_year' => $plan->plan_year, 'study_currency' => $plan->study_currency ?? 'EGP',
            ],
            'priorMonths' => $this->priorMonthLabels($plan),
            'lines'       => PriorIncomeStatementLines::forCompany($company->id),
            'saved'       => $saved ? ['mode' => $saved->mode, 'values' => $saved->data, 'notes' => $saved->notes] : null,
            'planNav'     => $this->buildPlanNav($company, $plan, 'prior_income_statement'),
        ]);
    }

    // POST /companies/{company}/plans/{plan}/prior-income-statement
    public function store(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);
        $plan = $this->masterOf($plan);

        $mode = $request->input('mode');
        $rules = [
            'mode'   => ['required', 'in:monthly,annual'],
            'values' => ['required', 'array'],
            'notes'  => ['nullable', 'string', 'max:2000'],
        ];
        if ($mode === 'monthly') {
            $rules['values.*']   = ['array', 'size:12'];
            $rules['values.*.*'] = ['nullable', 'numeric'];
        } else {
            $rules['values.*'] = ['nullable', 'numeric'];
        }
        $request->validate($rules);

        // keep only the lines this company has; text boxes left empty count as zero
        $allowed = array_flip(PriorIncomeStatementLines::keys($company->id));
        $data    = [];
        foreach ((array) $request->input('values') as $key => $v) {
            if (! isset($allowed[$key])) {
                continue;
            }
            $data[$key] = $mode === 'monthly'
                ? array_map(fn ($x) => round((float) $x, 2), array_values((array) $v))
                : round((float) $v, 2);
        }

        PlanPriorIncomeStatement::updateOrCreate(
            ['plan_id' => $plan->id],
            ['company_id' => $company->id, 'mode' => $mode, 'data' => $data, 'notes' => $request->input('notes')]
        );

        return response()->json(['success' => true]);
    }

    // DELETE /companies/{company}/plans/{plan}/prior-income-statement
    public function destroy(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);
        $plan = $this->masterOf($plan);

        PlanPriorIncomeStatement::where('plan_id', $plan->id)->delete();

        return response()->json(['success' => true]);
    }

    // ─────────────────────────────────────────────────────────────────

    private function masterOf(FinancialAnnualPlan $plan): FinancialAnnualPlan
    {
        $root = $plan;
        while ($root->parent_plan_id !== null && ($parent = FinancialAnnualPlan::find($root->parent_plan_id))) {
            $root = $parent;
        }
        return $root;
    }

    /** "Jan 2025" ... "Dec 2025": the 12 months before the plan's first month. */
    private function priorMonthLabels(FinancialAnnualPlan $plan): array
    {
        $start = $plan->start_date
            ? Carbon::parse($plan->start_date)->startOfMonth()
            : Carbon::create((int) $plan->plan_year, 1, 1);

        $labels = [];
        for ($i = 12; $i >= 1; $i--) {
            $labels[] = $start->copy()->subMonths($i)->format('M Y');
        }
        return $labels;
    }
}
