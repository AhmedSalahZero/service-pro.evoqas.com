<?php

namespace App\Services\Pricing;

use App\Models\FinancialAnnualPlan;
use Illuminate\Support\Facades\DB;

/**
 * PlanCostSuggester - suggests a cost per day for each position.
 *
 * Source: the LATEST Financial Annual Plan whose "active" toggle is on (the same
 * plan the dashboard uses). For every title in that plan:
 *   gross monthly cost per person = net salary / (1 - salary tax % - insurance %)
 *   cost per day                  = gross monthly cost / working days per month (22)
 * It is only a suggestion; the user can type any other cost.
 */
class PlanCostSuggester
{
    public const DEFAULT_WORKING_DAYS = 22;

    /**
     * @return array{plan:?array{id:int,name:string},working_days:float,titles:array<int,array>}
     */
    public function forCompany(int $companyId, float $workingDays = self::DEFAULT_WORKING_DAYS): array
    {
        $workingDays = $workingDays > 0 ? $workingDays : self::DEFAULT_WORKING_DAYS;

        $plan = FinancialAnnualPlan::where('company_id', $companyId)
            ->where('is_active', true)
            ->orderByDesc('id')
            ->first();

        if (! $plan) {
            return ['plan' => null, 'working_days' => $workingDays, 'titles' => []];
        }

        $rows = DB::table('plan_manpower_rows')
            ->where('plan_id', $plan->id)
            ->where('company_id', $companyId)
            ->orderBy('row_order')
            ->get();

        $titles = [];
        foreach ($rows as $row) {
            $tax = (float) $row->salary_taxes_pct / 100;
            $ins = (float) $row->social_insurance_pct / 100;
            $net = (float) $row->net_salary;

            if ($net <= 0 || ($tax + $ins) >= 1) {
                continue;   // no usable salary on this row
            }

            $gross = $net / (1 - $tax - $ins);

            $titles[] = [
                'manpower_title_id' => $row->manpower_title_id ? (int) $row->manpower_title_id : null,
                'title_name'        => $row->title_name,
                'department_name'   => $row->department_name,
                'monthly_gross'     => round($gross, 2),
                'cost_per_day'      => round($gross / $workingDays, 2),
            ];
        }

        return [
            'plan'         => ['id' => $plan->id, 'name' => $plan->name],
            'working_days' => $workingDays,
            'titles'       => $titles,
        ];
    }
}
