<?php

namespace App\Services\FinancialResults;

use App\Models\BusinessUnit;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BUVarianceAggregator
{
    public function __construct(
        private readonly Company $company,
        private readonly FinancialAnnualPlan $plan
    ) {
    }

    public function build(): array
    {
        $financialResults = (new FinancialResultsAggregator($this->plan))->build();
        $monthStarts      = $this->monthStarts();
        $businessUnits    = $this->businessUnits();
        $allocations      = $this->allocations();
        $actuals          = $this->expenseActualsByRow();
        $masterRowMap     = $this->masterRowMap();

        $revenueRows = $this->buildRevenueRows($financialResults, $monthStarts, $businessUnits);
        $expenseRows = collect($financialResults['expenses']['expense_lines'] ?? [])
            ->map(function (array $line) use ($monthStarts, $businessUnits, $allocations, $actuals, $masterRowMap) {
                $rowId = (int) ($line['id'] ?? 0);

                if ($rowId <= 0) {
                    return null;
                }

                $actualRowId = $masterRowMap[$rowId] ?? $rowId;
                $monthly = [];
                $annualBudget = 0.0;
                $annualActual = 0.0;
                $annualVariance = 0.0;
                $annualBuVariance = $this->emptyBuMap($businessUnits);

                foreach ($monthStarts as $monthIndex => $month) {
                    $budget = (float) ($line['monthly'][$monthIndex] ?? 0);
                    $actual = (float) ($actuals[$actualRowId][$monthIndex] ?? 0);
                    $variance = round($actual - $budget, 2);
                    $allocationKey = $rowId . '|' . $month->toDateString();
                    $monthAllocations = $allocations[$allocationKey] ?? collect();
                    $buVariance = $this->splitVarianceByBusinessUnit($variance, $businessUnits, $monthAllocations);

                    foreach ($buVariance as $businessUnitId => $amount) {
                        $annualBuVariance[$businessUnitId] = round(($annualBuVariance[$businessUnitId] ?? 0) + $amount, 2);
                    }

                    $annualBudget += $budget;
                    $annualActual += $actual;
                    $annualVariance += $variance;

                    $monthly[] = [
                        'month'       => $month->toDateString(),
                        'month_label' => $month->format('M Y'),
                        'budget'      => round($budget, 2),
                        'actual'      => round($actual, 2),
                        'variance'    => $variance,
                        'bu_variance' => $buVariance,
                        'allocated_percentage' => round((float) $monthAllocations->sum('percentage'), 4),
                    ];
                }

                return [
                    'row_id'      => $rowId,
                    'label'       => $line['label'] ?? 'Expense',
                    'cost_center' => $line['cost_center'] ?? 'admin_general',
                    'tab_type'    => $line['tab_type'] ?? null,
                    'monthly'     => $monthly,
                    'annual'      => [
                        'budget'      => round($annualBudget, 2),
                        'actual'      => round($annualActual, 2),
                        'variance'    => round($annualVariance, 2),
                        'bu_variance' => $annualBuVariance,
                    ],
                ];
            })
            ->filter()
            ->values();
        $rows = $revenueRows->concat($expenseRows)->values();

        return [
            'months'         => collect($monthStarts)->map(fn(Carbon $month) => [
                'date'  => $month->toDateString(),
                'label' => $month->format('M Y'),
            ])->values(),
            'business_units' => $businessUnits->map(fn(BusinessUnit $businessUnit) => [
                'id'   => $businessUnit->id,
                'name' => $businessUnit->name,
            ])->values(),
            'sections'       => [
                [
                    'key'   => 'revenue',
                    'label' => 'Revenue',
                    'rows'  => $revenueRows,
                ],
                [
                    'key'   => 'expenses',
                    'label' => 'Expenses',
                    'rows'  => $expenseRows,
                ],
            ],
            'rows'           => $rows,
            'summary'        => $this->summary($rows, $businessUnits),
        ];
    }

    private function monthStarts(): array
    {
        $start = Carbon::parse($this->plan->start_date)->startOfMonth();

        return array_map(fn(int $index) => $start->copy()->addMonths($index), range(0, 11));
    }

    private function businessUnits(): Collection
    {
        $names = collect()
            ->merge(DB::table('service_items')
                ->where('company_id', $this->company->id)
                ->whereNotNull('business_unit_name')
                ->where('business_unit_name', '!=', '')
                ->pluck('business_unit_name'))
            ->merge(DB::table('manpower_departments')
                ->where('company_id', $this->company->id)
                ->whereNotNull('business_unit_name')
                ->where('business_unit_name', '!=', '')
                ->pluck('business_unit_name'))
            ->map(fn($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->values();

        foreach ($names as $name) {
            BusinessUnit::firstOrCreate([
                'company_id' => $this->company->id,
                'name'       => $name,
            ]);
        }

        return BusinessUnit::where('company_id', $this->company->id)
            ->orderBy('name')
            ->get();
    }

    private function buildRevenueRows(array $financialResults, array $monthStarts, Collection $businessUnits): Collection
    {
        $serviceItemToBu = DB::table('service_items')
            ->where('company_id', $this->company->id)
            ->pluck('business_unit_name', 'id')
            ->toArray();
        $businessUnitByName = $businessUnits->keyBy('name');
        $actualsByServiceItem = $this->revenueActualsByServiceItem();

        return collect($financialResults['revenue']['revenue_tree'] ?? [])
            ->map(function (array $service) use ($monthStarts, $serviceItemToBu, $businessUnitByName, $actualsByServiceItem, $businessUnits) {
                $serviceItemId = (int) ($service['id'] ?? 0);
                $businessUnitName = trim((string) ($serviceItemToBu[$serviceItemId] ?? ''));
                $businessUnit = $businessUnitName !== '' ? $businessUnitByName->get($businessUnitName) : null;
                $monthly = [];
                $annualBudget = 0.0;
                $annualActual = 0.0;
                $annualVariance = 0.0;
                $annualBuVariance = $this->emptyBuMap($businessUnits);

                foreach ($monthStarts as $monthIndex => $month) {
                    $budget = (float) ($service['monthly'][$monthIndex] ?? 0);
                    $actual = (float) ($actualsByServiceItem[$serviceItemId][$monthIndex] ?? 0);
                    $variance = round($actual - $budget, 2);
                    $buVariance = $this->emptyBuMap($businessUnits);

                    if ($businessUnit) {
                        $buVariance[$businessUnit->id] = $variance;
                        $annualBuVariance[$businessUnit->id] = round(($annualBuVariance[$businessUnit->id] ?? 0) + $variance, 2);
                    }

                    $annualBudget += $budget;
                    $annualActual += $actual;
                    $annualVariance += $variance;

                    $monthly[] = [
                        'month'       => $month->toDateString(),
                        'month_label' => $month->format('M Y'),
                        'budget'      => round($budget, 2),
                        'actual'      => round($actual, 2),
                        'variance'    => $variance,
                        'bu_variance' => $buVariance,
                        'allocated_percentage' => $businessUnit ? 100.0 : 0.0,
                    ];
                }

                return [
                    'row_id'      => 'rev_si_' . $serviceItemId,
                    'label'       => $service['name'] ?? ('Service Item ' . $serviceItemId),
                    'cost_center' => $businessUnitName !== '' ? $businessUnitName : 'Unassigned BU',
                    'tab_type'    => 'revenue',
                    'monthly'     => $monthly,
                    'annual'      => [
                        'budget'      => round($annualBudget, 2),
                        'actual'      => round($annualActual, 2),
                        'variance'    => round($annualVariance, 2),
                        'bu_variance' => $annualBuVariance,
                    ],
                ];
            })
            ->values();
    }

    private function revenueActualsByServiceItem(): array
    {
        $actualsPlanId = $this->resolveActualsPlanId();
        $actuals = [];

        DB::table('plan_actuals')
            ->where('plan_id', $actualsPlanId)
            ->whereNotNull('service_item_id')
            ->get(['service_item_id', 'month', 'value'])
            ->each(function (object $actual) use (&$actuals) {
                $serviceItemId = (int) $actual->service_item_id;
                $monthIndex = (int) $actual->month - 1;

                if ($serviceItemId > 0 && $monthIndex >= 0 && $monthIndex < 12) {
                    $actuals[$serviceItemId][$monthIndex] = ($actuals[$serviceItemId][$monthIndex] ?? 0.0) + (float) $actual->value;
                }
            });

        return $actuals;
    }

    private function allocations(): Collection
    {
        return DB::table('plan_allocations')
            ->where('plan_id', $this->plan->id)
            ->get()
            ->groupBy(fn(object $allocation) => ((int) $allocation->financial_row_id) . '|' . Carbon::parse($allocation->month)->toDateString());
    }

    private function expenseActualsByRow(): array
    {
        $actualsPlanId = $this->resolveActualsPlanId();
        $actuals = [];

        DB::table('plan_actuals')
            ->where('plan_id', $actualsPlanId)
            ->whereNull('customer_id')
            ->whereNull('service_item_id')
            ->where('is_new_customer', false)
            ->where('new_customer_slot', 20)
            ->where('new_customer_name', 'like', 'exp_%')
            ->get(['new_customer_name', 'month', 'value'])
            ->each(function (object $actual) use (&$actuals) {
                $rowId = (int) str_replace('exp_', '', (string) $actual->new_customer_name);
                $monthIndex = (int) $actual->month - 1;

                if ($rowId > 0 && $monthIndex >= 0 && $monthIndex < 12) {
                    $actuals[$rowId][$monthIndex] = (float) $actual->value;
                }
            });

        return $actuals;
    }

    private function masterRowMap(): array
    {
        $masterPlanId = $this->resolveActualsPlanId();

        if ($masterPlanId === (int) $this->plan->id) {
            return [];
        }

        $masterRows = DB::table('plan_expense_rows')
            ->where('plan_id', $masterPlanId)
            ->get();

        $masterByKey = [];
        foreach ($masterRows as $row) {
            $masterByKey[$this->rowCompositeKey($row)] = (int) $row->id;
        }

        $map = [];
        DB::table('plan_expense_rows')
            ->where('plan_id', $this->plan->id)
            ->get()
            ->each(function (object $row) use (&$map, $masterByKey) {
                $masterId = $masterByKey[$this->rowCompositeKey($row)] ?? null;
                if ($masterId) {
                    $map[(int) $row->id] = $masterId;
                }
            });

        return $map;
    }

    private function rowCompositeKey(object $row): string
    {
        return implode('|', [
            $row->tab_type ?? '',
            $row->expense_category_id ?? '',
            $row->expense_item_id ?? '',
            $row->row_order ?? '',
        ]);
    }

    private function splitVarianceByBusinessUnit(float $variance, Collection $businessUnits, Collection $allocations): array
    {
        $amounts = $this->emptyBuMap($businessUnits);

        foreach ($allocations as $allocation) {
            $businessUnitId = (int) $allocation->business_unit_id;
            if (!array_key_exists($businessUnitId, $amounts)) {
                continue;
            }

            $amounts[$businessUnitId] = round($variance * (float) $allocation->percentage / 100, 2);
        }

        return $amounts;
    }

    private function emptyBuMap(Collection $businessUnits): array
    {
        return $businessUnits
            ->mapWithKeys(fn(BusinessUnit $businessUnit) => [$businessUnit->id => 0.0])
            ->toArray();
    }

    private function summary(Collection $rows, Collection $businessUnits): array
    {
        $summary = [
            'budget'      => 0.0,
            'actual'      => 0.0,
            'variance'    => 0.0,
            'bu_variance' => $this->emptyBuMap($businessUnits),
        ];

        foreach ($rows as $row) {
            $summary['budget'] += (float) $row['annual']['budget'];
            $summary['actual'] += (float) $row['annual']['actual'];
            $summary['variance'] += (float) $row['annual']['variance'];

            foreach ($row['annual']['bu_variance'] as $businessUnitId => $amount) {
                $summary['bu_variance'][$businessUnitId] = round(($summary['bu_variance'][$businessUnitId] ?? 0) + $amount, 2);
            }
        }

        $summary['budget'] = round($summary['budget'], 2);
        $summary['actual'] = round($summary['actual'], 2);
        $summary['variance'] = round($summary['variance'], 2);

        return $summary;
    }

    private function resolveActualsPlanId(): int
    {
        $current = $this->plan;
        $depth = 0;

        while ($current->parent_plan_id !== null && $depth < 3) {
            $parent = FinancialAnnualPlan::find($current->parent_plan_id);
            if (!$parent) {
                break;
            }
            $current = $parent;
            $depth++;
        }

        return (int) $current->id;
    }
}
