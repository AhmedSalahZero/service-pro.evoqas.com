<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Models\Company;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user    = auth()->user();
        $company = $this->resolveCompany($request, $user);

        $props = [
            'companies'      => $user->is_super_admin
                ? Company::whereNull('deleted_at')->orderBy('name')
                    ->get(['id', 'name', 'is_active', 'legal_structure'])->toArray()
                : [],
            'currentCompany' => $company
                ? ['id' => $company->id, 'name' => $company->name, 'currency' => $company->currency ?? 'EGP']
                : null,
        ];

        if (!$company) {
            return Inertia::render('Dashboard/Index', array_merge($props, [
                'performance'    => null,
                'annualPlan'     => null,
                'selectedYear'   => now()->year,
                'selectedMonth'  => now()->month,
                'availableYears' => [],
            ]));
        }

        $cId = $company->id;

        // ── Resolve selected year/month (user picker) or default to today ─────
        $selectedYear  = (int) ($request->filled('year')  ? $request->year  : now()->year);
        $selectedMonth = (int) ($request->filled('month') ? $request->month : now()->month);
        $selectedMonth = max(1, min(12, $selectedMonth));

        $asOf     = Carbon::create($selectedYear, $selectedMonth, 1)->endOfMonth();
        $dateFrom = $asOf->copy()->startOfYear();

        $availableYears = $this->resolveAvailableYears($cId);

        return Inertia::render('Dashboard/Index', array_merge($props, [
            'performance'    => $this->buildPerformance($cId, $asOf, $dateFrom),
            'annualPlan'     => $this->buildAnnualPlan($cId, $asOf),
            'selectedYear'   => $selectedYear,
            'selectedMonth'  => $selectedMonth,
            'availableYears' => $availableYears,
        ]));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Available years — span of actual data + current year
    // ─────────────────────────────────────────────────────────────────────────
    private function resolveAvailableYears(int $cId): array
    {
        $years = collect();

        try {
            $min = DB::table('sales_data')->where('company_id', $cId)->min('date');
            $max = DB::table('sales_data')->where('company_id', $cId)->max('date');
            if ($min) $years->push(Carbon::parse($min)->year);
            if ($max) $years->push(Carbon::parse($max)->year);
        } catch (\Throwable $e) {}

        try {
            $min = DB::table('expense_data')->where('company_id', $cId)->min('date');
            $max = DB::table('expense_data')->where('company_id', $cId)->max('date');
            if ($min) $years->push(Carbon::parse($min)->year);
            if ($max) $years->push(Carbon::parse($max)->year);
        } catch (\Throwable $e) {}

        try {
            $min = DB::table('contract_data')->where('company_id', $cId)->min('contract_start_date');
            $max = DB::table('contract_data')->where('company_id', $cId)->max('contract_start_date');
            if ($min) $years->push(Carbon::parse($min)->year);
            if ($max) $years->push(Carbon::parse($max)->year);
        } catch (\Throwable $e) {}

        $years->push(now()->year);

        $minYear = $years->min() ?? now()->year;
        $maxYear = now()->year;

        return range($minYear, $maxYear);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PERFORMANCE — 4 cards
    // ─────────────────────────────────────────────────────────────────────────
    private function buildPerformance(int $cId, Carbon $asOf, Carbon $ytdFrom): array
    {
        $currFrom = $asOf->copy()->startOfMonth()->format('Y-m-d');
        $currTo   = $asOf->copy()->endOfMonth()->format('Y-m-d');
        $prevFrom = $asOf->copy()->subMonthNoOverflow()->startOfMonth()->format('Y-m-d');
        $prevTo   = $asOf->copy()->subMonthNoOverflow()->endOfMonth()->format('Y-m-d');
        $l3From   = $asOf->copy()->subMonthsNoOverflow(2)->startOfMonth()->format('Y-m-d');
        $ytdF     = $ytdFrom->copy()->startOfMonth()->format('Y-m-d');
        $ytdT     = $currTo;

        return [
            'contracts'     => $this->buildContractsPerf($cId, $currFrom, $currTo, $l3From, $ytdF, $ytdT, $prevFrom, $prevTo),
            'sales'         => $this->buildSalesPerf($cId, $currFrom, $currTo, $l3From, $ytdF, $ytdT, $prevFrom, $prevTo),
            'expenses'      => $this->buildExpensesPerf($cId, $currFrom, $currTo, $l3From, $ytdF, $ytdT, $prevFrom, $prevTo),
            'profitability' => $this->buildProfitabilityPerf($cId, $currFrom, $currTo, $l3From, $ytdF, $ytdT),
            'as_of_label'   => $asOf->format('F Y'),
        ];
    }

    // ── CONTRACT ANALYSIS ─────────────────────────────────────────────────────
    private function buildContractsPerf(int $cId, $cf, $ct, $l3f, $ytdf, $ytdt, $pf, $pt): array
    {
        try {
            $hasData = DB::table('contract_data')->where('company_id', $cId)->exists();
            if (!$hasData) return $this->emptyPerf();

            $base = fn() => DB::table('contract_data')->where('company_id', $cId);

            // Active portfolio — always full, not period-filtered
            $activeValue = (float) $base()->where('contract_status', 'active')->sum('value_main_currency');
            $activeCount = (int)   $base()->where('contract_status', 'active')->count();

            // New contracts signed in the selected period
            $curr = (float) $base()->whereBetween('contract_start_date', [$cf,   $ct  ])->sum('value_main_currency');
            $prev = (float) $base()->whereBetween('contract_start_date', [$pf,   $pt  ])->sum('value_main_currency');
            $l3   = (float) $base()->whereBetween('contract_start_date', [$l3f,  $ct  ])->sum('value_main_currency');
            $ytd  = (float) $base()->whereBetween('contract_start_date', [$ytdf, $ytdt])->sum('value_main_currency');

            $monthly = $base()
                ->whereBetween('contract_start_date', [$l3f, $ct])
                ->whereNotNull('contract_start_date')
                ->selectRaw("DATE_FORMAT(contract_start_date,'%b %Y') as label,
                             DATE_FORMAT(contract_start_date,'%Y%m')+0 as sk,
                             SUM(value_main_currency) as value")
                ->groupBy('label', 'sk')->orderBy('sk')
                ->pluck('value', 'label')->toArray();

            return [
                'current'      => $curr,
                'prev'         => $prev,
                'mom_pct'      => $prev > 0 ? round(($curr - $prev) / $prev * 100, 1) : null,
                'l3'           => $l3,
                'ytd'          => $ytd,
                'monthly'      => $monthly,
                'has_data'     => true,
                'active_value' => $activeValue,
                'active_count' => $activeCount,
            ];
        } catch (\Throwable $e) {
            return $this->emptyPerf();
        }
    }

    // ── SALES REVENUE ─────────────────────────────────────────────────────────
    private function buildSalesPerf(int $cId, $cf, $ct, $l3f, $ytdf, $ytdt, $pf, $pt): array
    {
        try {
            $hasData = DB::table('sales_data')->where('company_id', $cId)->exists();
            if (!$hasData) return $this->emptyPerf();

            $base = fn() => DB::table('sales_data')
                ->where('company_id', $cId)
                ->whereNotNull('date');

            $curr = (float) $base()->whereBetween('date', [$cf,   $ct  ])->sum('net_sales_value');
            $prev = (float) $base()->whereBetween('date', [$pf,   $pt  ])->sum('net_sales_value');
            $l3   = (float) $base()->whereBetween('date', [$l3f,  $ct  ])->sum('net_sales_value');
            $ytd  = (float) $base()->whereBetween('date', [$ytdf, $ytdt])->sum('net_sales_value');

            $monthly = $base()
                ->whereBetween('date', [$l3f, $ct])
                ->selectRaw("DATE_FORMAT(date,'%b %Y') as label, DATE_FORMAT(date,'%Y%m')+0 as sk, SUM(net_sales_value) as value")
                ->groupBy('label', 'sk')->orderBy('sk')
                ->pluck('value', 'label')->toArray();

            return [
                'current'  => $curr,
                'prev'     => $prev,
                'mom_pct'  => $prev > 0 ? round(($curr - $prev) / $prev * 100, 1) : null,
                'l3'       => $l3,
                'ytd'      => $ytd,
                'monthly'  => $monthly,
                'has_data' => true,
            ];
        } catch (\Throwable $e) {
            return $this->emptyPerf();
        }
    }

    // ── EXPENSES ──────────────────────────────────────────────────────────────
    private function buildExpensesPerf(int $cId, $cf, $ct, $l3f, $ytdf, $ytdt, $pf, $pt): array
    {
        try {
            $hasData = DB::table('expense_data')->where('company_id', $cId)->exists();
            if (!$hasData) return $this->emptyPerf();

            $base = fn() => DB::table('expense_data')
                ->where('company_id', $cId)
                ->whereNotNull('date');

            $curr = (float) $base()->whereBetween('date', [$cf,   $ct  ])->sum('expense_amount');
            $prev = (float) $base()->whereBetween('date', [$pf,   $pt  ])->sum('expense_amount');
            $l3   = (float) $base()->whereBetween('date', [$l3f,  $ct  ])->sum('expense_amount');
            $ytd  = (float) $base()->whereBetween('date', [$ytdf, $ytdt])->sum('expense_amount');

            $monthly = $base()
                ->whereBetween('date', [$l3f, $ct])
                ->selectRaw("DATE_FORMAT(date,'%b %Y') as label, DATE_FORMAT(date,'%Y%m')+0 as sk, SUM(expense_amount) as value")
                ->groupBy('label', 'sk')->orderBy('sk')
                ->pluck('value', 'label')->toArray();

            return [
                'current'  => $curr,
                'prev'     => $prev,
                'mom_pct'  => $prev > 0 ? round(($curr - $prev) / $prev * 100, 1) : null,
                'l3'       => $l3,
                'ytd'      => $ytd,
                'monthly'  => $monthly,
                'has_data' => true,
            ];
        } catch (\Throwable $e) {
            return $this->emptyPerf();
        }
    }

    // ── PROFITABILITY ─────────────────────────────────────────────────────────
    private function buildProfitabilityPerf(int $cId, $cf, $ct, $l3f, $ytdf, $ytdt): array
    {
        try {
            $hasSales    = DB::table('sales_data')->where('company_id', $cId)->exists();
            $hasExpenses = DB::table('expense_data')->where('company_id', $cId)->exists();
            if (!$hasSales && !$hasExpenses) return $this->emptyPerf();

            $rev = function ($from, $to) use ($cId, $hasSales): float {
                if (!$hasSales) return 0.0;
                return (float) DB::table('sales_data')
                    ->where('company_id', $cId)
                    ->whereNotNull('date')
                    ->whereBetween('date', [$from, $to])
                    ->sum('net_sales_value');
            };

            $exp = function ($from, $to) use ($cId, $hasExpenses): float {
                if (!$hasExpenses) return 0.0;
                return (float) DB::table('expense_data')
                    ->where('company_id', $cId)
                    ->whereNotNull('date')
                    ->whereBetween('date', [$from, $to])
                    ->sum('expense_amount');
            };

            $pf = Carbon::parse($cf)->subMonth()->startOfMonth()->format('Y-m-d');
            $pt = Carbon::parse($cf)->subDay()->format('Y-m-d');

            $curr = $rev($cf,   $ct)   - $exp($cf,   $ct);
            $prev = $rev($pf,   $pt)   - $exp($pf,   $pt);
            $l3   = $rev($l3f,  $ct)   - $exp($l3f,  $ct);
            $ytd  = $rev($ytdf, $ytdt) - $exp($ytdf, $ytdt);

            $monthly = [];
            for ($i = 2; $i >= 0; $i--) {
                $mStart          = Carbon::parse($ct)->subMonthsNoOverflow($i)->startOfMonth()->format('Y-m-d');
                $mEnd            = Carbon::parse($ct)->subMonthsNoOverflow($i)->endOfMonth()->format('Y-m-d');
                $label           = Carbon::parse($mEnd)->format('M Y');
                $monthly[$label] = $rev($mStart, $mEnd) - $exp($mStart, $mEnd);
            }

            return [
                'current'  => $curr,
                'prev'     => $prev,
                'mom_pct'  => $prev != 0 ? round(($curr - $prev) / abs($prev) * 100, 1) : null,
                'l3'       => $l3,
                'ytd'      => $ytd,
                'monthly'  => $monthly,
                'has_data' => true,
            ];
        } catch (\Throwable $e) {
            return $this->emptyPerf();
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ANNUAL PLAN & VARIANCE
    //
    // Two-section layout:
    //   Section 1 — Year To Date: YTD Budget (summed from forecast for elapsed
    //               months only) | YTD Actual (from plan_actuals) | Variance
    //   Section 2 — Full Year:    Total Annual Budget (all 12 months)
    //
    // YTD Budget = sum of month1..monthN from the correct forecast table
    //              (master / q1 / q2 / q3) where N = months elapsed so far.
    //
    // Cost actuals (manpower/expenses) are read from plan_actuals using the
    // new_customer_slot column as a section discriminator (10 = manpower, 20 = expense).
    // Depreciation has no actuals entry — always derived from plan fixed asset calculations.
    // ─────────────────────────────────────────────────────────────────────────
    private function buildAnnualPlan(int $cId, Carbon $asOf): ?array
    {
        try {
            $plan = DB::table('financial_annual_plans')
                ->where('company_id', $cId)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->first();

            if (!$plan) return null;

            $pid   = $plan->id;
            $stage = $plan->modified_stage;

            $forecastTable = match($stage) {
                'q1'    => 'plan_q1_forecasts',
                'q2'    => 'plan_q2_forecasts',
                'q3'    => 'plan_q3_forecasts',
                default => 'plan_master_forecasts',
            };

            // ── Months elapsed (plan month 1 = plan start_date month) ─────
            $planStart     = Carbon::parse($plan->start_date)->startOfMonth();
            $now           = $asOf->copy()->startOfMonth();   // follows the Month/Year picker
            $monthsElapsed = 0;
            if ($now->greaterThanOrEqualTo($planStart)) {
                $monthsElapsed = min(12, (int) $planStart->diffInMonths($now) + 1);
            }

            // ── Annual Budget (full 12 months from forecast table) ────────
            $allMonthCols  = array_map(fn($m) => "COALESCE(month{$m}, 0)", range(1, 12));
            $allSumExpr    = implode(' + ', $allMonthCols);

            $annualRevenue = (float) DB::table($forecastTable)
                ->where('plan_id', $pid)
                ->selectRaw("SUM({$allSumExpr}) as total")
                ->value('total');

            $annualManpower = (float) DB::table('plan_manpower_results')
                ->where('plan_id', $pid)
                ->sum('gross_salary_cost');

            $annualExpenses = (float) DB::table('plan_expense_results')
                ->where('plan_id', $pid)
                ->selectRaw('SUM(total_percentage + total_fixed_recurring + total_one_time + total_per_employee + total_employee_bonus) as total')
                ->value('total');

            $annualDepreciation = (float) DB::table('plan_fixed_asset_calculations')
                ->where('plan_id', $pid)
                ->sum('total_depreciation');

            $annualEbitda    = $annualRevenue - $annualManpower - $annualExpenses;
            $annualNetProfit = $annualEbitda - $annualDepreciation;

            // ── YTD Budget (sum forecast month1..monthN for elapsed months) ─
            $ytdRevenueB      = 0.0;
            $ytdManpowerB     = 0.0;
            $ytdExpensesB     = 0.0;
            $ytdDepreciationB = 0.0;

            if ($monthsElapsed > 0) {
                $ytdMonthCols = array_map(fn($m) => "COALESCE(month{$m}, 0)", range(1, $monthsElapsed));
                $ytdSumExpr   = implode(' + ', $ytdMonthCols);

                $ytdRevenueB = (float) DB::table($forecastTable)
                    ->where('plan_id', $pid)
                    ->selectRaw("SUM({$ytdSumExpr}) as total")
                    ->value('total');

                $ytdManpowerB = (float) DB::table('plan_manpower_results')
                    ->where('plan_id', $pid)
                    ->whereBetween('month_index', [1, $monthsElapsed])
                    ->sum('gross_salary_cost');

                $ytdExpensesB = (float) DB::table('plan_expense_results')
                    ->where('plan_id', $pid)
                    ->whereBetween('month_index', [1, $monthsElapsed])
                    ->selectRaw('SUM(total_percentage + total_fixed_recurring + total_one_time + total_per_employee + total_employee_bonus) as total')
                    ->value('total');

                $depCols            = array_map(fn($m) => "COALESCE(dep_m{$m}, 0)", range(1, $monthsElapsed));
                $depExpr            = implode(' + ', $depCols);
                $ytdDepreciationB   = (float) DB::table('plan_fixed_asset_calculations')
                    ->where('plan_id', $pid)
                    ->selectRaw("SUM({$depExpr}) as total")
                    ->value('total');
            }

            $ytdEbitdaB    = $ytdRevenueB - $ytdManpowerB - $ytdExpensesB;
            $ytdNetProfitB = $ytdEbitdaB - $ytdDepreciationB;

            // ── YTD Actuals ───────────────────────────────────────────────
            // All actuals come from plan_actuals.
            // Discriminator: new_customer_slot column (reused as section_id)
            //   Revenue  → customer_id or service_item_id is NOT NULL (section 0)
            //   Manpower → new_customer_slot = 10, customer_id = null, service_item_id = null
            //   Expense  → new_customer_slot = 20, customer_id = null, service_item_id = null
            // Only sum months up to $monthsElapsed.

            $ytdRevenueA = $monthsElapsed > 0
                ? (float) DB::table('plan_actuals')
                    ->where('plan_id', $pid)
                    ->where(function ($q) {
                        $q->whereNotNull('customer_id')
                          ->orWhereNotNull('service_item_id');
                    })
                    ->where('month', '<=', $monthsElapsed)
                    ->sum('value')
                : 0.0;

            $ytdManpowerA = $monthsElapsed > 0
                ? (float) DB::table('plan_actuals')
                    ->where('plan_id', $pid)
                    ->where('new_customer_slot', 10)
                    ->whereNull('customer_id')
                    ->whereNull('service_item_id')
                    ->where('is_new_customer', false)
                    ->where('month', '<=', $monthsElapsed)
                    ->sum('value')
                : 0.0;

            $ytdExpensesA = $monthsElapsed > 0
                ? (float) DB::table('plan_actuals')
                    ->where('plan_id', $pid)
                    ->where('new_customer_slot', 20)
                    ->whereNull('customer_id')
                    ->whereNull('service_item_id')
                    ->where('is_new_customer', false)
                    ->where('month', '<=', $monthsElapsed)
                    ->sum('value')
                : 0.0;

            $ytdDepreciationA = 0.0; // Depreciation has no actuals entry — always from plan
            $ytdEbitdaA       = $ytdRevenueA - $ytdManpowerA - $ytdExpensesA;
            $ytdNetProfitA    = $ytdEbitdaA - $ytdDepreciationA;

            // Months actually covered by entered actuals
            $maxActualMonth = (int) DB::table('plan_actuals')
                ->where('plan_id', $pid)
                ->max('month');

            // ── Build rows ────────────────────────────────────────────────
            $defs = [
                ['key' => 'revenue',    'label' => 'Total Revenue',      'color' => 'teal',
                 'ytd_b' => $ytdRevenueB,    'ytd_a' => $ytdRevenueA,    'annual_b' => $annualRevenue,    'is_cost' => false],
                ['key' => 'manpower',   'label' => 'Manpower Cost',      'color' => 'cyan',
                 'ytd_b' => $ytdManpowerB,   'ytd_a' => $ytdManpowerA,   'annual_b' => $annualManpower,   'is_cost' => true ],
                ['key' => 'expenses',   'label' => 'Operating Expenses', 'color' => 'gold',
                 'ytd_b' => $ytdExpensesB,   'ytd_a' => $ytdExpensesA,   'annual_b' => $annualExpenses,   'is_cost' => true ],
                ['key' => 'ebitda',     'label' => 'EBITDA',             'color' => 'navy',
                 'ytd_b' => $ytdEbitdaB,     'ytd_a' => $ytdEbitdaA,     'annual_b' => $annualEbitda,     'is_cost' => false],
                ['key' => 'net_profit', 'label' => 'Net Profit',         'color' => 'gold',
                 'ytd_b' => $ytdNetProfitB,  'ytd_a' => $ytdNetProfitA,  'annual_b' => $annualNetProfit,  'is_cost' => false],
            ];

            $rows = [];
            foreach ($defs as $d) {
                $ytdB = (float) $d['ytd_b'];
                $ytdA = (float) $d['ytd_a'];
                $var  = $d['is_cost'] ? ($ytdB - $ytdA) : ($ytdA - $ytdB);
                $varP = $ytdB != 0 ? round($var / abs($ytdB) * 100, 1) : null;

                $rows[] = [
                    'key'        => $d['key'],
                    'label'      => $d['label'],
                    'color'      => $d['color'],
                    'is_cost'    => $d['is_cost'],
                    'ytd_budget' => $ytdB,
                    'ytd_actual' => $ytdA,
                    'ytd_var'    => $var,
                    'ytd_var_pct'=> $varP,
                    'annual_budget' => (float) $d['annual_b'],
                ];
            }

            return [
                'plan_id'          => $pid,
                'plan_name'        => $plan->name,
                'plan_year'        => Carbon::parse($plan->start_date)->year,
                'modified_stage'   => $stage,
                'months_elapsed'   => $monthsElapsed,
                'max_actual_month' => $maxActualMonth,
                'rows'             => $rows,
            ];

        } catch (\Throwable $e) {
            return null;
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────────────────
    private function resolveCompany(Request $request, $user): ?Company
    {
        if ($user->is_super_admin && $request->filled('company_id')) {
            return Company::find($request->company_id);
        }
        if ($user->company_id) {
            return Company::find($user->company_id);
        }
        return null;
    }

    private function emptyPerf(): array
    {
        return [
            'current'  => 0,
            'prev'     => 0,
            'mom_pct'  => null,
            'l3'       => 0,
            'ytd'      => 0,
            'monthly'  => [],
            'has_data' => false,
        ];
    }
}