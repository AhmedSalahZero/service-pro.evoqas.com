<?php

namespace App\Services;

use App\Models\BusinessUnit;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Models\PlanAllocation;
use App\Models\PlanExpenseRow;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlanAllocationService
{
    public function businessUnitsForCompany(Company $company): Collection
    {
        $names = collect()
            ->merge(DB::table('service_items')
                ->where('company_id', $company->id)
                ->whereNotNull('business_unit_name')
                ->where('business_unit_name', '!=', '')
                ->pluck('business_unit_name'))
            ->merge(DB::table('manpower_departments')
                ->where('company_id', $company->id)
                ->whereNotNull('business_unit_name')
                ->where('business_unit_name', '!=', '')
                ->pluck('business_unit_name'))
            ->map(fn($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        foreach ($names as $name) {
            BusinessUnit::firstOrCreate([
                'company_id' => $company->id,
                'name'       => $name,
            ]);
        }

        return BusinessUnit::where('company_id', $company->id)
            ->whereIn('name', $names)
            ->orderBy('name')
            ->get();
    }

    public function monthStarts(FinancialAnnualPlan $plan): array
    {
        $start = Carbon::parse($plan->start_date)->startOfMonth();

        return array_map(
            fn($index) => $start->copy()->addMonths($index),
            range(0, 11)
        );
    }

    public function expenseRows(FinancialAnnualPlan $plan): Collection
    {
        return PlanExpenseRow::query()
            ->leftJoin('expense_categories as ec', 'ec.id', '=', 'plan_expense_rows.expense_category_id')
            ->leftJoin('expense_items as ei', 'ei.id', '=', 'plan_expense_rows.expense_item_id')
            ->where('plan_expense_rows.plan_id', $plan->id)
            ->select(
                'plan_expense_rows.*',
                'ec.category_name',
                'ec.cost_center',
                'ei.item_name'
            )
            ->orderBy('ec.cost_center')
            ->orderBy('plan_expense_rows.row_order')
            ->get()
            ->map(function ($row) {
                $row->allocation_label = $this->expenseRowLabel($row);
                return $row;
            });
    }

    public function actualValuesByRow(FinancialAnnualPlan $plan): array
    {
        $values = [];

        DB::table('plan_actuals')
            ->where('plan_id', $plan->id)
            ->where('new_customer_slot', 20)
            ->whereNull('customer_id')
            ->whereNull('service_item_id')
            ->where('is_new_customer', false)
            ->where('new_customer_name', 'like', 'exp_%')
            ->get(['new_customer_name', 'month', 'value'])
            ->each(function ($actual) use (&$values) {
                $rowId = (int) str_replace('exp_', '', (string) $actual->new_customer_name);
                $monthIndex = (int) $actual->month - 1;

                if ($rowId > 0 && $monthIndex >= 0 && $monthIndex < 12) {
                    $values[$rowId][$monthIndex] = (float) $actual->value;
                }
            });

        return $values;
    }

    public function overview(Company $company, FinancialAnnualPlan $plan): array
    {
        $businessUnits = $this->businessUnitsForCompany($company);
        $monthStarts   = $this->monthStarts($plan);
        $actualValues  = $this->actualValuesByRow($plan);
        $rows          = $this->expenseRows($plan);

        $allocations = PlanAllocation::query()
            ->where('plan_id', $plan->id)
            ->with('businessUnit:id,name')
            ->get()
            ->groupBy(fn($allocation) => $allocation->financial_row_id . '|' . $allocation->month->format('Y-m-d'));

        return [
            'business_units' => $businessUnits->map(fn($unit) => [
                'id'   => $unit->id,
                'name' => $unit->name,
            ])->values(),
            'months' => collect($monthStarts)->map(fn(Carbon $month, int $index) => [
                'index' => $index,
                'date'  => $month->toDateString(),
                'label' => $month->format('M Y'),
            ])->values(),
            'rows' => $rows->map(function ($row) use ($monthStarts, $actualValues, $allocations) {
                return [
                    'id'     => $row->id,
                    'label'  => $row->allocation_label,
                    'months' => collect($monthStarts)->map(function (Carbon $month, int $index) use ($row, $actualValues, $allocations) {
                        $key = $row->id . '|' . $month->toDateString();
                        $sum = (float) ($allocations->get($key)?->sum('percentage') ?? 0);

                        return [
                            'month_index'  => $index,
                            'month'        => $month->toDateString(),
                            'actual_value' => (float) ($actualValues[$row->id][$index] ?? 0),
                            'status'       => $this->allocationStatus($sum),
                            'percentage'   => round($sum, 4),
                        ];
                    })->values(),
                ];
            })->values(),
        ];
    }

    public function saveCell(
        Company $company,
        FinancialAnnualPlan $plan,
        PlanExpenseRow $row,
        Carbon $month,
        array $allocations
    ): void {
        $businessUnits = $this->businessUnitsForCompany($company)->keyBy('id');
        $actualValue   = $this->actualValue($plan, $row->id, $month);

        DB::transaction(function () use ($company, $plan, $row, $month, $allocations, $businessUnits, $actualValue) {
            foreach ($allocations as $allocation) {
                $businessUnitId = (int) $allocation['business_unit_id'];

                if (!$businessUnits->has($businessUnitId)) {
                    continue;
                }

                $percentage = round((float) $allocation['percentage'], 4);
                $amount     = round($actualValue * $percentage / 100, 2);

                PlanAllocation::updateOrCreate(
                    [
                        'plan_id'           => $plan->id,
                        'financial_row_id'  => $row->id,
                        'business_unit_id'  => $businessUnitId,
                        'month'             => $month->toDateString(),
                    ],
                    [
                        'company_id'             => $company->id,
                        'percentage'             => $percentage,
                        'amount'                 => $amount,
                        'actual_value_snapshot'  => $actualValue,
                        'is_auto_calculated'     => (bool) ($allocation['is_auto_calculated'] ?? false),
                        'created_by'             => Auth::id(),
                    ]
                );
            }
        });
    }

    public function resetCell(FinancialAnnualPlan $plan, int $rowId, Carbon $month): void
    {
        PlanAllocation::where('plan_id', $plan->id)
            ->where('financial_row_id', $rowId)
            ->whereDate('month', $month->toDateString())
            ->delete();
    }

    public function recalculatePlan(FinancialAnnualPlan $plan): void
    {
        $actualValues = $this->actualValuesByRow($plan);
        $start        = Carbon::parse($plan->start_date)->startOfMonth();

        PlanAllocation::where('plan_id', $plan->id)
            ->get()
            ->each(function (PlanAllocation $allocation) use ($actualValues, $start) {
                $monthIndex  = (int) $start->diffInMonths(Carbon::parse($allocation->month)->startOfMonth());
                $actualValue = (float) ($actualValues[$allocation->financial_row_id][$monthIndex] ?? 0);

                $allocation->update([
                    'amount'                => round($actualValue * (float) $allocation->percentage / 100, 2),
                    'actual_value_snapshot' => $actualValue,
                ]);
            });
    }

    public function actualValue(FinancialAnnualPlan $plan, int $rowId, Carbon $month): float
    {
        $start = Carbon::parse($plan->start_date)->startOfMonth();
        $monthNumber = $start->diffInMonths($month->copy()->startOfMonth()) + 1;

        if ($monthNumber < 1 || $monthNumber > 12) {
            return 0.0;
        }

        return (float) (DB::table('plan_actuals')
            ->where('plan_id', $plan->id)
            ->where('new_customer_slot', 20)
            ->whereNull('customer_id')
            ->whereNull('service_item_id')
            ->where('is_new_customer', false)
            ->where('new_customer_name', 'exp_' . $rowId)
            ->where('month', $monthNumber)
            ->value('value') ?? 0);
    }

    private function expenseRowLabel(object $row): string
    {
        if ($row->tab_type === 'employee_bonus') {
            return trim(($row->department_name ?? '') . ($row->title_name ? ' - ' . $row->title_name : '')) ?: 'Employee Bonus';
        }

        return $row->item_name
            ?? $row->category_name
            ?? (($row->department_name && $row->title_name)
                ? $row->department_name . ' - ' . $row->title_name
                : ($row->department_name ?? $row->title_name ?? 'Expense'));
    }

    private function allocationStatus(float $percentage): string
    {
        if (abs($percentage - 100) < 0.01) {
            return 'full';
        }

        if ($percentage > 0 && $percentage < 100) {
            return 'partial';
        }

        if ($percentage > 100) {
            return 'over';
        }

        return 'none';
    }
}
