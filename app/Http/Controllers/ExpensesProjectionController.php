<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\ExpenseCategory;
use App\Models\FinancialAnnualPlan;
use App\Models\PlanExpenseRow;
use App\Models\PlanExpenseResult;
use App\Models\PlanMasterForecast;
use App\Models\PlanQ1Forecast;
use App\Models\PlanQ2Forecast;
use App\Models\PlanQ3Forecast;
use App\Models\PlanManpowerRow;
use App\Models\PlanManpowerResult;
use App\Models\ServiceItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ExpensesProjectionController extends Controller
{
    // ─────────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────────

    private function authorizePlan(Company $company, FinancialAnnualPlan $plan): void
    {
        abort_unless($plan->company_id === $company->id, 404);
        abort_unless(
            Auth::user()->company_id === $company->id || Auth::user()->is_super_admin,
            403
        );
    }

    /** Return the active stage forecast model class string */
    private function forecastModel(string $stage): string
    {
        return match ($stage) {
            'q1'     => PlanQ1Forecast::class,
            'q2'     => PlanQ2Forecast::class,
            'q3'     => PlanQ3Forecast::class,
            default  => PlanMasterForecast::class,
        };
    }

    /** Resolve which stage is active based on which Modified Plans exist */
    private function resolveStage(FinancialAnnualPlan $plan): string
    {
        if (PlanQ3Forecast::where('plan_id', $plan->id)->exists()) return 'q3';
        if (PlanQ2Forecast::where('plan_id', $plan->id)->exists()) return 'q2';
        if (PlanQ1Forecast::where('plan_id', $plan->id)->exists()) return 'q1';
        return 'master';
    }

    /** 12 month labels from plan start_date */
    /**
     * Months (0-based) already closed as actuals in a Modified plan:
     * Q1 = Jan-Mar, Q2 = Jan-Jun, Q3 = Jan-Sep. Master = none.
     * The pages show them greyed out and read-only.
     */
    private function lockedMonthIndexes(FinancialAnnualPlan $plan): array
    {
        if (\App\Models\PlanQ3Forecast::where('plan_id', $plan->id)->exists()) return range(0, 8);
        if (\App\Models\PlanQ2Forecast::where('plan_id', $plan->id)->exists()) return range(0, 5);
        if (\App\Models\PlanQ1Forecast::where('plan_id', $plan->id)->exists()) return range(0, 2);
        return [];
    }

    private function monthLabels(FinancialAnnualPlan $plan): array
    {
        $start  = Carbon::parse($plan->start_date)->startOfMonth();
        $labels = [];
        for ($m = 0; $m < 12; $m++) {
            $labels[] = $start->copy()->addMonths($m)->format('M y');
        }
        return $labels;
    }

    /** Get distinct Business Unit names from manpower_departments for this company */
    private function businessUnits(Company $company): array
    {
        return DB::table('manpower_departments')
            ->where('company_id', $company->id)
            ->where('cost_center', 'cost_of_service')
            ->whereNotNull('business_unit_name')
            ->where('business_unit_name', '!=', '')
            ->distinct()
            ->orderBy('business_unit_name')
            ->pluck('business_unit_name')
            ->values()
            ->toArray();
    }

    /** Get total monthly revenue from active stage forecast, indexed [1..12] */
    private function monthlyRevenue(FinancialAnnualPlan $plan, string $stage): array
    {
        $model    = $this->forecastModel($stage);
        $rows     = $model::where('plan_id', $plan->id)->get();
        $totals   = array_fill(1, 12, 0.0);
        foreach ($rows as $row) {
            for ($m = 1; $m <= 12; $m++) {
                $totals[$m] += (float) ($row->{"month{$m}"} ?? 0);
            }
        }
        return $totals;
    }

    /**
     * Monthly revenue per service item from the active forecast table.
     * Returns [service_item_id => [1..12 => amount]]
     */
    private function monthlyRevenuePerServiceItem(FinancialAnnualPlan $plan, string $stage): array
    {
        $model  = $this->forecastModel($stage);
        $rows   = $model::where('plan_id', $plan->id)->get();
        $result = [];
        foreach ($rows as $row) {
            $sid = $row->service_item_id;
            if (!$sid) continue;
            if (!isset($result[$sid])) {
                $result[$sid] = array_fill(1, 12, 0.0);
            }
            for ($m = 1; $m <= 12; $m++) {
                $result[$sid][$m] += (float) ($row->{"month{$m}"} ?? 0);
            }
        }
        return $result;
    }

    /**
     * Monthly GROSS cash collected per service item (before WHT deduction).
     * Gross cash = (Revenue + VAT) × collection term schedule.
     * Returns [service_item_id => [1..12 => gross_cash]]
     */
    private function monthlyGrossCashPerServiceItem(FinancialAnnualPlan $plan, string $stage): array
    {
        $model = $this->forecastModel($stage);
        $rows  = $model::where('plan_id', $plan->id)->get();

        // Load collection terms — one term per service item (first match wins)
        $termBySi = [];
        DB::table('plan_collection_terms')
            ->where('plan_id', $plan->id)
            ->get()
            ->each(function ($term) use (&$termBySi) {
                $sid = $term->service_item_id;
                if ($sid && !isset($termBySi[$sid])) {
                    $termBySi[$sid] = $term;
                }
            });

        $result = [];

        foreach ($rows as $row) {
            $sid   = $row->service_item_id;
            if (!$sid) continue;

            $vatPct  = (float) ($row->vat_pct ?? 0);
            $monthly = [];
            for ($m = 0; $m < 12; $m++) {
                $rev         = (float) ($row->{"month" . ($m + 1)} ?? 0);
                $vat         = round($rev * $vatPct / 100, 4);
                $monthly[$m] = $rev + $vat; // gross invoiced (Revenue + VAT)
            }

            $term      = $termBySi[$sid] ?? null;
            $collected = $this->applyTermForCash($monthly, $term);

            if (!isset($result[$sid])) {
                $result[$sid] = array_fill(1, 12, 0.0);
            }
            for ($m = 0; $m < 12; $m++) {
                $result[$sid][$m + 1] += $collected[$m];
            }
        }

        return $result;
    }

    /**
     * Apply a collection term to a 0-indexed monthly gross-invoiced array.
     * Returns 0-indexed monthly gross-cash-collected.
     * Mirrors CashCollectionsBuilder::applyTerm() but works on gross amounts.
     */
    private function applyTermForCash(array $monthly, ?object $term): array
    {
        if (!$term) {
            return $monthly; // default: cash same month
        }

        $cleared      = array_fill(0, 12, 0.0);
        $type         = $term->term_type   ?? 'cash';
        $advancePct   = (float) ($term->advance_pct ?? 0);
        $customSplits = json_decode($term->custom_splits ?? '[]', true) ?: [];

        if (in_array($type, ['quarterly', 'semi_annually', 'annually'])) {
            $periodSize = match ($type) {
                'quarterly'     => 3,
                'semi_annually' => 6,
                'annually'      => 12,
            };
            for ($m = 0; $m < 12; $m++) {
                if ($monthly[$m] == 0) continue;
                $cleared[(int) floor($m / $periodSize) * $periodSize] += $monthly[$m];
            }
            return $cleared;
        }

        for ($m = 0; $m < 12; $m++) {
            $due = $monthly[$m];
            if ($due == 0) continue;

            switch ($type) {
                case 'cash':
                case 'monthly':
                    $cleared[$m] += $due;
                    break;

                case 'advance':
                    $advAmt  = ($advancePct > 0) ? round($due * $advancePct / 100, 4) : 0.0;
                    $balance = round($due - $advAmt, 4);
                    if ($advAmt > 0 && $m > 0) $cleared[$m - 1] += $advAmt;
                    elseif ($advAmt > 0)        $cleared[0]      += $advAmt;
                    if ($balance > 0)            $cleared[$m]     += $balance;
                    break;

                case 'net30':
                    if ($m + 1 < 12) $cleared[$m + 1] += $due;
                    break;
                case 'net60':
                    if ($m + 2 < 12) $cleared[$m + 2] += $due;
                    break;
                case 'net90':
                    if ($m + 3 < 12) $cleared[$m + 3] += $due;
                    break;

                case 'custom':
                    foreach ($customSplits as $split) {
                        $pct    = (float) ($split['pct']  ?? 0);
                        $offset = (int)   ($split['days'] ?? $split['month_offset'] ?? 0);
                        if ($offset >= 30 && isset($split['days'])) $offset = (int) round($offset / 30);
                        $target = $m + $offset;
                        if ($target < 12) $cleared[$target] += round($due * $pct / 100, 4);
                    }
                    break;

                default:
                    $cleared[$m] += $due;
            }
        }

        return $cleared;
    }

    /** Monthly revenue per Business Unit — for 'by_revenue' allocation */
    private function monthlyRevenuePerBu(FinancialAnnualPlan $plan, string $stage, array $businessUnits): array
    {
        if (empty($businessUnits)) return [];

        $model  = $this->forecastModel($stage);
        $buData = [];

        foreach ($businessUnits as $buName) {
            $buData[$buName] = array_fill(1, 12, 0.0);
        }

        if ($plan->plan_basis === 'by_service') {
            // Join service_items → manpower_departments via business_unit_name on service categories
            // Simpler approach: load service items, get their business_unit from service_categories
            $rows = $model::where('plan_id', $plan->id)->get();
            foreach ($rows as $row) {
                $si     = ServiceItem::find($row->service_item_id);
                $buName = $si?->serviceCategory?->business_unit_name ?? null;
                if ($buName && isset($buData[$buName])) {
                    for ($m = 1; $m <= 12; $m++) {
                        $buData[$buName][$m] += (float) ($row->{"month{$m}"} ?? 0);
                    }
                }
            }
        } else {
            // by_customer: group by customer's business_unit if available
            // Fall back to equal split across BUs when no mapping
            $totalRevenue = $this->monthlyRevenue($plan, $stage);
            $buCount      = count($businessUnits);
            if ($buCount > 0) {
                foreach ($businessUnits as $buName) {
                    for ($m = 1; $m <= 12; $m++) {
                        $buData[$buName][$m] = ($totalRevenue[$m] ?? 0) / $buCount;
                    }
                }
            }
        }

        return $buData;
    }

    /** Monthly headcount per BU from plan_manpower_rows */
    private function monthlyHeadcountPerBu(FinancialAnnualPlan $plan, array $businessUnits): array
    {
        if (empty($businessUnits)) return [];

        $buData = [];
        foreach ($businessUnits as $buName) {
            $buData[$buName] = array_fill(1, 12, 0.0);
        }

        // Get departments belonging to each BU
        $deptBuMap = DB::table('manpower_departments')
            ->where('company_id', $plan->company_id)
            ->whereIn('business_unit_name', $businessUnits)
            ->pluck('business_unit_name', 'id')
            ->toArray();

        $rows = DB::table('plan_manpower_rows')
            ->where('plan_id', $plan->id)
            ->get();

        foreach ($rows as $row) {
            $deptId = $row->manpower_department_id;
            $buName = $deptBuMap[$deptId] ?? null;
            if (!$buName || !isset($buData[$buName])) continue;

            $counts = json_decode($row->monthly_count ?? '[]', true) ?? [];
            for ($m = 1; $m <= 12; $m++) {
                $buData[$buName][$m] += (float) ($counts[$m - 1] ?? 0);
            }
        }

        return $buData;
    }

    /** Compute BU allocation splits for a row given method + available data */
    private function computeAllocationSplits(
        array  $allocConfig,
        array  $businessUnits,
        array  $buRevenue,   // [buName => [1..12 => amount]]
        array  $buHeadcount, // [buName => [1..12 => count]]
        int    $month
    ): array {
        if (empty($businessUnits)) return [];

        $method = $allocConfig['method'] ?? 'equally';
        $splits = [];

        if ($method === 'equally') {
            $pct = count($businessUnits) > 0 ? 100.0 / count($businessUnits) : 0;
            foreach ($businessUnits as $bu) {
                $splits[$bu] = $pct;
            }

        } elseif ($method === 'by_revenue') {
            $total = array_sum(array_column(array_map(fn($d) => [$d[$month] ?? 0], $buRevenue), 0));
            foreach ($businessUnits as $bu) {
                $rev        = $buRevenue[$bu][$month] ?? 0;
                $splits[$bu] = $total > 0 ? ($rev / $total) * 100 : 0;
            }

        } elseif ($method === 'by_manpower') {
            $total = array_sum(array_map(fn($d) => $d[$month] ?? 0, $buHeadcount));
            foreach ($businessUnits as $bu) {
                $hc         = $buHeadcount[$bu][$month] ?? 0;
                $splits[$bu] = $total > 0 ? ($hc / $total) * 100 : 0;
            }

        } elseif ($method === 'custom') {
            $customSplits = $allocConfig['splits'] ?? [];
            foreach ($businessUnits as $bu) {
                $splits[$bu] = (float) ($customSplits[$bu] ?? 0);
            }
        }

        return $splits;
    }

    /** Resolve the monthly amount for a fixed_recurring row in a given month (1-indexed) */
    private function fixedRecurringMonthlyAmount(array $row, int $monthIndex, string $planStartYM): float
    {
        $amount    = (float) ($row['amount'] ?? 0);
        $frequency = $row['frequency'] ?? 'monthly';
        $startYM   = $row['start_month'] ?? $planStartYM;
        $endYM     = $row['end_month']   ?? null;

        // Compute the actual calendar YYYY-MM for this month index
        $monthYM = Carbon::parse($planStartYM . '-01')->addMonths($monthIndex - 1)->format('Y-m');

        if ($monthYM < $startYM) return 0;
        if ($endYM && $monthYM > $endYM) return 0;

        // How many months since start?
        $startCarbon = Carbon::parse($startYM . '-01');
        $thisCarbon  = Carbon::parse($monthYM . '-01');
        $diff        = (int) $startCarbon->diffInMonths($thisCarbon);

        // Year number (0-indexed) for annual increase
        $yearNum    = (int) floor($diff / 12);
        $multiplier = pow(1 + ($row['annual_increase_pct'] ?? 0) / 100, $yearNum);

        $baseAmount = $amount * $multiplier;

        return match ($frequency) {
            'monthly'    => $baseAmount,
            'quarterly'  => ($diff % 3  === 0) ? $baseAmount : 0,
            'semi_annual'=> ($diff % 6  === 0) ? $baseAmount : 0,
            'annual'     => ($diff % 12 === 0) ? $baseAmount : 0,
            default      => $baseAmount,
        };
    }

    /** Resolve the monthly amount for a one_time row */
    private function oneTimeMonthlyAmount(array $row, int $monthIndex, string $planStartYM): float
    {
        $amount    = (float) ($row['amount'] ?? 0);
        $amMonths  = max(1, (int) ($row['amortization_months'] ?? 1));
        $startYM   = $row['start_month'] ?? $planStartYM;
        $monthYM   = Carbon::parse($planStartYM . '-01')->addMonths($monthIndex - 1)->format('Y-m');
        $startDate = Carbon::parse($startYM . '-01');
        $thisDate  = Carbon::parse($monthYM . '-01');

        if ($thisDate < $startDate) return 0;
        $diff = (int) $startDate->diffInMonths($thisDate);
        if ($diff >= $amMonths) return 0;

        return $amount / $amMonths;
    }

    // ─────────────────────────────────────────────────────────────────
    // INDEX — render the Expenses Projection page
    // ─────────────────────────────────────────────────────────────────

    public function index(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        // ── Service categories + their selected service items ────────
        // Only service items that are selected in this plan
        $selectedServiceItemIds = $plan->plan_basis === 'by_service'
            ? DB::table('plan_selected_service_items')->where('plan_id', $plan->id)->pluck('service_item_id')->toArray()
            : DB::table('plan_selected_customers')->where('plan_id', $plan->id)->whereNotNull('service_item_id')->pluck('service_item_id')->unique()->toArray();

        $rawServiceItems = DB::table('service_items as si')
            ->join('service_categories as sc', 'sc.id', '=', 'si.service_category_id')
            ->whereIn('si.id', $selectedServiceItemIds)
            ->orderBy('sc.sort_order')->orderBy('si.sort_order')
            ->select('sc.id as cat_id', 'sc.category_name', 'si.id as item_id', 'si.item_name')
            ->get();

        $serviceCategories = $rawServiceItems->groupBy('cat_id')->map(fn($items, $catId) => [
            'id'    => $catId,
            'name'  => $items->first()->category_name,
            'items' => $items->map(fn($i) => ['id' => $i->item_id, 'name' => $i->item_name])->values()->toArray(),
        ])->values()->toArray();

        // ── Expense categories + items ───────────────────────────────
        $expenseCategories = ExpenseCategory::where('company_id', $company->id)
            ->with(['items' => fn($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn($cat) => [
                'id'          => $cat->id,
                'name'        => $cat->category_name,
                'cost_center' => $cat->cost_center,
                'items'       => $cat->items->map(fn($i) => [
                    'id'                  => $i->id,
                    'name'                => $i->item_name,
                    'is_employee_expense' => (bool) $i->is_employee_expense,
                ])->values()->toArray(),
            ])->values()->toArray();

        // ── Departments + titles for per_employee + employee_bonus ───
        $deptRows   = DB::table('manpower_departments')
            ->where('company_id', $company->id)
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        $titleRows  = DB::table('manpower_titles')
            ->where('company_id', $company->id)
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->groupBy('manpower_department_id');

        $departments = $deptRows->map(fn($d) => [
            'id'              => $d->id,
            'department_name' => $d->department_name,
            'cost_center'     => $d->cost_center,
            'business_unit'   => $d->business_unit_name,
            'titles'          => ($titleRows->get($d->id) ?? collect())->map(fn($t) => [
                'id'         => $t->id,
                'title_name' => $t->title_name,
            ])->values()->toArray(),
        ])->values()->toArray();

        // ── Business Units ───────────────────────────────────────────
        $businessUnits = $this->businessUnits($company);

        // ── Saved rows ───────────────────────────────────────────────
        $savedRows = PlanExpenseRow::where('plan_id', $plan->id)
            ->orderBy('row_order')
            ->orderBy('id')
            ->get()
            ->map(fn($r) => [
                'id'                     => $r->id,
                'tab_type'               => $r->tab_type,
                'expense_category_id'    => $r->expense_category_id,
                'expense_item_id'        => $r->expense_item_id,
                // Restore the service category filter for Variable % rows.
                // If service_category_id is set but service_item_id is null
                // → user chose "All items in category" → send sentinel 'all_in_category'
                'service_category_id'    => $r->service_category_id,
                'service_item_id'        => ($r->service_category_id && !$r->service_item_id)
                                               ? 'all_in_category'
                                               : $r->service_item_id,
                'start_month'            => $r->start_month,
                'end_month'              => $r->end_month,
                'pct_basis'              => $r->pct_basis,
                'rate'                   => (float) $r->rate,
                'frequency'              => $r->frequency,
                'amount'                 => (float) $r->amount,
                'amortization_months'    => (int)   $r->amortization_months,
                'annual_increase_pct'    => (float) $r->annual_increase_pct,
                'payment_policy'         => $r->payment_policy ?? ['preset' => 'immediate', 'tranches' => []],
                'applied_department_ids' => $r->applied_department_ids ?? [],
                'applied_title_ids'      => $r->applied_title_ids      ?? [],
                'manpower_department_id' => $r->manpower_department_id,
                'department_name'        => $r->department_name,
                'manpower_title_id'      => $r->manpower_title_id,
                'title_name'             => $r->title_name,
                'fixed_bonus_months'     => (float) $r->fixed_bonus_months,
                'variable_bonus_config'  => $r->variable_bonus_config ?? [
                    'enabled'            => false,
                    'pct'                => 0,
                    'basis'              => 'revenues',
                    'scope'              => 'total',
                    'business_unit_name' => null,
                ],
                'allocation_config'      => $r->allocation_config ?? [
                    'method' => 'equally',
                    'splits' => (object)[],
                ],
            ])->values()->toArray();

        // ── Saved results ────────────────────────────────────────────
        $savedResults = PlanExpenseResult::where('plan_id', $plan->id)
            ->orderBy('month_index')
            ->get()
            ->map(fn($r) => [
                'month'                  => $r->month_label,
                'month_index'            => (int) $r->month_index,
                'total_percentage'       => (float) $r->total_percentage,
                'total_fixed_recurring'  => (float) $r->total_fixed_recurring,
                'total_one_time'         => (float) $r->total_one_time,
                'total_per_employee'     => (float) $r->total_per_employee,
                'total_employee_bonus'   => (float) $r->total_employee_bonus,
                'total_opex'             => (float) $r->total_opex,
                'bu_breakdown'           => $r->bu_breakdown   ?? [],
                'row_breakdown'          => $r->row_breakdown  ?? [],
            ])->values()->toArray();

        // ── Month labels ─────────────────────────────────────────────
        $monthLabels = $this->monthLabels($plan);

        // ── Build planNav ────────────────────────────────────────────
        $planNav = $this->buildPlanNav($company, $plan, 'expenses');

        // ── Saved bonus payment months (stored as plan meta JSON) ────
        $savedBonusPayment = [];
        $bonusMeta = DB::table('plan_expense_rows')
            ->where('plan_id', $plan->id)
            ->where('tab_type', 'employee_bonus')
            ->value('payment_policy');
        if ($bonusMeta) {
            // bonus_payment stored on the plan itself via a dedicated approach:
            // We store it in financial_annual_plans as a JSON column — or read from first bonus row's payment_policy
            // For now, read from a plan-level JSON flag stored as 'bonus_payment' in plan meta
            $savedBonusPayment = json_decode($bonusMeta, true) ?? [];
        }
        // Also check plan-level bonus_payment JSON if stored there
        $planBonusPayment = DB::table('financial_annual_plans')
            ->where('id', $plan->id)
            ->value('bonus_payment_config');
        if ($planBonusPayment) {
            $savedBonusPayment = json_decode($planBonusPayment, true) ?? [];
        }

        return Inertia::render('FinancialPlan/ExpensesProjection', [
            'company'           => $company->only('id', 'name'),
            'plan'              => [
                'id'             => $plan->id,
                'name'           => $plan->name,
                'study_currency' => $plan->study_currency,
                'start_month'    => Carbon::parse($plan->start_date)->format('Y-m'),
                'has_expenses'   => (bool) $plan->has_expenses,
            ],
            'expenseCategories' => $expenseCategories,
            'serviceCategories' => $serviceCategories,
            'departments'       => $departments,
            'businessUnits'     => $businessUnits,
            'savedRows'         => $savedRows,
            'savedResults'      => $savedResults,
            'monthLabels'       => $monthLabels,
            'lockedMonths'      => $this->lockedMonthIndexes($plan),
            'savedBonusPayment' => $savedBonusPayment,
            'planNav'           => $planNav,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // SAVE — persist rows + mark has_expenses = true
    // ─────────────────────────────────────────────────────────────────

    public function save(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $rows         = $request->input('rows', []);
        $bonusPayment = $request->input('bonus_payment', ['fixed_months' => [], 'variable_months' => []]);

        DB::transaction(function () use ($plan, $company, $rows, $bonusPayment) {
            // Clean replace
            DB::table('plan_expense_rows')
                ->where('plan_id', $plan->id)
                ->delete();

            foreach ($rows as $i => $row) {
                DB::table('plan_expense_rows')->insert([
                    'plan_id'                => $plan->id,
                    'company_id'             => $company->id,
                    'tab_type'               => $row['tab_type']              ?? 'fixed_recurring',
                    'expense_category_id'    => $row['expense_category_id']   ?? null,
                    'expense_item_id'        => $row['expense_item_id']        ?? null,
                    // Variable % rows: store both category and item.
                    // 'all_in_category' sentinel means user chose the whole category → save item as null.
                    'service_category_id'    => $row['service_category_id']   ?? null,
                    'service_item_id'        => (isset($row['service_item_id']) && $row['service_item_id'] !== 'all_in_category')
                                                   ? (int) $row['service_item_id']
                                                   : null,
                    'start_month'            => $row['start_month']            ?? null,
                    'end_month'              => $row['end_month']              ?? null,
                    'pct_basis'              => $row['pct_basis']              ?? null,
                    'rate'                   => (float) ($row['rate']          ?? 0),
                    'frequency'              => $row['frequency']              ?? null,
                    'amount'                 => (float) ($row['amount']        ?? 0),
                    'amortization_months'    => (int)   ($row['amortization_months'] ?? 1),
                    'annual_increase_pct'    => max(0.0, min(100.0, (float) ($row['annual_increase_pct'] ?? 0))), // ZSP-036: applied by the calculation
                    'payment_policy'         => is_array($row['payment_policy'] ?? null) ? json_encode($row['payment_policy']) : json_encode(['preset' => 'cash', 'tranches' => []]),
                    'applied_department_ids' => json_encode($row['applied_department_ids'] ?? []),
                    'applied_title_ids'      => json_encode($row['applied_title_ids']      ?? []),
                    'manpower_department_id' => $row['manpower_department_id'] ?? null,
                    'department_name'        => $row['department_name']        ?? null,
                    'manpower_title_id'      => $row['manpower_title_id']      ?? null,
                    'title_name'             => $row['title_name']             ?? null,
                    'fixed_bonus_months'     => (float) ($row['fixed_bonus_months'] ?? 0),
                    'variable_bonus_config'  => json_encode($row['variable_bonus_config'] ?? ['enabled' => false]),
                    'allocation_config'      => json_encode($row['allocation_config']     ?? ['method' => 'equally', 'splits' => []]),
                    'row_order'              => $i,
                    'created_at'             => now(),
                    'updated_at'             => now(),
                ]);
            }

            // Mark has_expenses = true
            $plan->update(['has_expenses' => true]);

            // Persist bonus payment config at plan level
            // Store in a JSON column on financial_annual_plans — add migration if not exists
            // For now store safely via DB::table with graceful ignore if column missing
            try {
                DB::table('financial_annual_plans')
                    ->where('id', $plan->id)
                    ->update(['bonus_payment_config' => json_encode($bonusPayment)]);
            } catch (\Exception $e) {
                // Column may not exist yet — migration needed (see note below)
            }
        });

        return response()->json(['success' => true]);
    }

    /**
     * Monthly revenue per service category — sum of all service items in that category.
     * Returns [service_category_id => [1..12 => amount]]
     */
    private function monthlyRevenuePerCategory(array $monthlyRevPerSi, FinancialAnnualPlan $plan, string $stage): array
    {
        // Build service_item_id → service_category_id map from plan's selected items
        $model = $this->forecastModel($stage);
        $siIds = $model::where('plan_id', $plan->id)
            ->whereNotNull('service_item_id')
            ->pluck('service_item_id')
            ->unique()
            ->toArray();

        $siToCat = DB::table('service_items')
            ->whereIn('id', $siIds)
            ->pluck('service_category_id', 'id')
            ->toArray();

        $result = [];
        foreach ($monthlyRevPerSi as $siId => $monthly) {
            $catId = $siToCat[$siId] ?? null;
            if (!$catId) continue;
            if (!isset($result[$catId])) {
                $result[$catId] = array_fill(1, 12, 0.0);
            }
            for ($m = 1; $m <= 12; $m++) {
                $result[$catId][$m] += $monthly[$m] ?? 0;
            }
        }
        return $result;
    }

    /**
     * Monthly gross cash per service category — sum of all service items in that category.
     * Returns [service_category_id => [1..12 => gross_cash]]
     */
    private function monthlyGrossCashPerCategory(array $monthlyCashPerSi, FinancialAnnualPlan $plan, string $stage): array
    {
        $model = $this->forecastModel($stage);
        $siIds = $model::where('plan_id', $plan->id)
            ->whereNotNull('service_item_id')
            ->pluck('service_item_id')
            ->unique()
            ->toArray();

        $siToCat = DB::table('service_items')
            ->whereIn('id', $siIds)
            ->pluck('service_category_id', 'id')
            ->toArray();

        $result = [];
        foreach ($monthlyCashPerSi as $siId => $monthly) {
            $catId = $siToCat[$siId] ?? null;
            if (!$catId) continue;
            if (!isset($result[$catId])) {
                $result[$catId] = array_fill(1, 12, 0.0);
            }
            for ($m = 1; $m <= 12; $m++) {
                $result[$catId][$m] += $monthly[$m] ?? 0;
            }
        }
        return $result;
    }

    // ─────────────────────────────────────────────────────────────────
    // CALCULATE — compute 12-month expense schedule + persist results
    //
    // Note: employee_bonus amounts are NOT computed here.
    // They are computed in Financial Results when the income statement
    // is generated, using the user's chosen % of GP / EBITDA / etc.
    // This method computes all other tabs and stores zeros for bonus.
    // ─────────────────────────────────────────────────────────────────

    public function calculate(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        // ── Load rows ────────────────────────────────────────────────
        $rows = PlanExpenseRow::where('plan_id', $plan->id)
            ->orderBy('row_order')
            ->get()
            ->map(fn($r) => $r->toArray())
            ->toArray();

        $stage       = $this->resolveStage($plan);
        $planStartYM = Carbon::parse($plan->start_date)->format('Y-m');
        $monthLabels = $this->monthLabels($plan);

        // ── Revenue data for % and allocation ────────────────────────
        $monthlyRev       = $this->monthlyRevenue($plan, $stage);
        $monthlyRevPerSi  = $this->monthlyRevenuePerServiceItem($plan, $stage);
        $monthlyCashPerSi = $this->monthlyGrossCashPerServiceItem($plan, $stage);
        $monthlyRevPerCat  = $this->monthlyRevenuePerCategory($monthlyRevPerSi, $plan, $stage);
        $monthlyCashPerCat = $this->monthlyGrossCashPerCategory($monthlyCashPerSi, $plan, $stage);
        $businessUnits = $this->businessUnits($company);
        $buRevenue     = $this->monthlyRevenuePerBu($plan, $stage, $businessUnits);
        $buHeadcount   = $this->monthlyHeadcountPerBu($plan, $businessUnits);

        // ── Manpower headcount per title for per_employee calculation ─
        $manpowerRows = DB::table('plan_manpower_rows')
            ->where('plan_id', $plan->id)
            ->get()
            ->keyBy('manpower_title_id');

        // ── Build 12-month results ────────────────────────────────────
        $results = [];

        for ($m = 1; $m <= 12; $m++) {
            $totPct      = 0.0;
            $totFixed    = 0.0;
            $totOneTime  = 0.0;
            $totPerEmp   = 0.0;
            $totBonus    = 0.0; // computed at income statement time
            $buBreakdown = [];  // [buName => [tab => amount]]
            $rowBreakdown = [];

            foreach ($rows as $row) {
                $tab = $row['tab_type'];
                $amt = 0.0;

                // ── percentage ────────────────────────────────────────
                if ($tab === 'percentage') {
                    $pctBasis  = $row['pct_basis'] ?? 'pct_revenue';
                    $siId      = isset($row['service_item_id']) && $row['service_item_id']
                                     ? (int) $row['service_item_id']
                                     : null;
                    $catId     = isset($row['service_category_id']) && $row['service_category_id']
                                     ? (int) $row['service_category_id']
                                     : null;

                    if ($pctBasis === 'pct_collection') {
                        if ($siId && isset($monthlyCashPerSi[$siId])) {
                            // Specific service item → that item's gross cash only
                            $base = $monthlyCashPerSi[$siId][$m] ?? 0;
                        } elseif ($catId && isset($monthlyCashPerCat[$catId])) {
                            // All items in category → sum of gross cash for that category
                            $base = $monthlyCashPerCat[$catId][$m] ?? 0;
                        } else {
                            // Nothing selected → total gross cash across all items
                            $base = 0;
                            foreach ($monthlyCashPerSi as $siCash) {
                                $base += $siCash[$m] ?? 0;
                            }
                        }
                    } else {
                        // pct_revenue
                        if ($siId && isset($monthlyRevPerSi[$siId])) {
                            // Specific service item → that item's revenue only
                            $base = $monthlyRevPerSi[$siId][$m] ?? 0;
                        } elseif ($catId && isset($monthlyRevPerCat[$catId])) {
                            // All items in category → sum of revenue for that category
                            $base = $monthlyRevPerCat[$catId][$m] ?? 0;
                        } else {
                            // Nothing selected → total revenue
                            $base = $monthlyRev[$m] ?? 0;
                        }
                    }

                    $amt     = ($base * (float) $row['rate']) / 100;
                    $totPct += $amt;
                }

                // ── fixed_recurring ───────────────────────────────────
                if ($tab === 'fixed_recurring') {
                    $amt      = $this->fixedRecurringMonthlyAmount($row, $m, $planStartYM);
                    $totFixed += $amt;

                    // BU allocation
                    if ($amt > 0) {
                        $allocConfig = $row['allocation_config'] ?? ['method' => 'equally', 'splits' => []];
                        $splits      = $this->computeAllocationSplits($allocConfig, $businessUnits, $buRevenue, $buHeadcount, $m);
                        foreach ($splits as $buName => $pct) {
                            $buAmt = $amt * $pct / 100;
                            $buBreakdown[$buName]['fixed_recurring'] = ($buBreakdown[$buName]['fixed_recurring'] ?? 0) + $buAmt;
                        }
                    }
                }

                // ── one_time ──────────────────────────────────────────
                if ($tab === 'one_time') {
                    $amt          = $this->oneTimeMonthlyAmount($row, $m, $planStartYM);
                    $totOneTime   += $amt;

                    if ($amt > 0) {
                        $allocConfig = $row['allocation_config'] ?? ['method' => 'equally', 'splits' => []];
                        $splits      = $this->computeAllocationSplits($allocConfig, $businessUnits, $buRevenue, $buHeadcount, $m);
                        foreach ($splits as $buName => $pct) {
                            $buAmt = $amt * $pct / 100;
                            $buBreakdown[$buName]['one_time'] = ($buBreakdown[$buName]['one_time'] ?? 0) + $buAmt;
                        }
                    }
                }

                // ── per_employee ──────────────────────────────────────
                if ($tab === 'per_employee') {
                    // Determine headcount for this row's applied departments/titles
                    $appliedDepts   = $row['applied_department_ids'] ?? [];
                    $appliedTitles  = $row['applied_title_ids']      ?? [];
                    $headcount      = 0.0;

                    $mpRows = DB::table('plan_manpower_rows')
                        ->where('plan_id', $plan->id)
                        ->when(!empty($appliedDepts),  fn($q) => $q->whereIn('manpower_department_id', $appliedDepts))
                        ->when(!empty($appliedTitles), fn($q) => $q->whereIn('manpower_title_id', $appliedTitles))
                        ->get();

                    foreach ($mpRows as $mpRow) {
                        $counts    = json_decode($mpRow->monthly_count ?? '[]', true) ?? [];
                        $headcount += (float) ($counts[$m - 1] ?? 0);
                    }

                    $startYM  = $row['start_month'] ?? $planStartYM;
                    $endYM    = $row['end_month']   ?? null;
                    $monthYM  = Carbon::parse($planStartYM . '-01')->addMonths($m - 1)->format('Y-m');
                    $inRange  = $monthYM >= $startYM && (!$endYM || $monthYM <= $endYM);
                    $amt      = $inRange ? (float) $row['amount'] * $headcount : 0.0;

                    // Apply annual increase
                    if ($amt > 0 && ($row['annual_increase_pct'] ?? 0) > 0) {
                        $diff    = (int) Carbon::parse($startYM . '-01')->diffInMonths(Carbon::parse($monthYM . '-01'));
                        $yearNum = (int) floor($diff / 12);
                        $amt    *= pow(1 + $row['annual_increase_pct'] / 100, $yearNum);
                    }

                    $totPerEmp += $amt;
                }

                // ── employee_bonus ────────────────────────────────────
                // Stored as zero here — computed in Financial Results
                if ($tab === 'employee_bonus') {
                    $amt = 0.0;
                }

                // Row-level breakdown for drill-down
                if ($amt > 0) {
                    $rowBreakdown[] = [
                        'row_id'   => $row['id'] ?? null,
                        'tab_type' => $tab,
                        'label'    => $this->rowLabel($row),
                        'amount'   => round($amt, 2),
                    ];
                }
            }

            $totalOpex = $totPct + $totFixed + $totOneTime + $totPerEmp;

            $results[] = [
                'plan_id'                => $plan->id,
                'month_index'            => $m,
                'month_label'            => $monthLabels[$m - 1],
                'total_percentage'       => round($totPct, 2),
                'total_fixed_recurring'  => round($totFixed, 2),
                'total_one_time'         => round($totOneTime, 2),
                'total_per_employee'     => round($totPerEmp, 2),
                'total_employee_bonus'   => 0.0,
                'total_opex'             => round($totalOpex, 2),
                'bu_breakdown'           => json_encode($buBreakdown),
                'row_breakdown'          => json_encode($rowBreakdown),
                'payment_schedule'       => json_encode([]),
                'created_at'             => now(),
                'updated_at'             => now(),
            ];
        }

        DB::transaction(function () use ($plan, $results) {
            DB::table('plan_expense_results')->where('plan_id', $plan->id)->delete();
            DB::table('plan_expense_results')->insert($results);
        });

        // Return results for immediate Vue update
        $formatted = collect($results)->map(fn($r) => [
            'month'                 => $r['month_label'],
            'month_index'           => $r['month_index'],
            'total_percentage'      => $r['total_percentage'],
            'total_fixed_recurring' => $r['total_fixed_recurring'],
            'total_one_time'        => $r['total_one_time'],
            'total_per_employee'    => $r['total_per_employee'],
            'total_employee_bonus'  => $r['total_employee_bonus'],
            'total_opex'            => $r['total_opex'],
            'bu_breakdown'          => json_decode($r['bu_breakdown'], true) ?? [],
            'row_breakdown'         => json_decode($r['row_breakdown'], true) ?? [],
        ])->values()->toArray();

        return response()->json([
            'success' => true,
            'results' => $formatted,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // HELPERS — row label for drill-down
    // ─────────────────────────────────────────────────────────────────

    private function rowLabel(array $row): string
    {
        if (!empty($row['expense_item_id'])) {
            $item = DB::table('expense_items')->find($row['expense_item_id']);
            if ($item) return $item->item_name;
        }
        if (!empty($row['expense_category_id'])) {
            $cat = DB::table('expense_categories')->find($row['expense_category_id']);
            if ($cat) return $cat->category_name;
        }
        if (!empty($row['title_name'])) return $row['title_name'];

        return match ($row['tab_type']) {
            'percentage'      => 'Variable Expense',
            'fixed_recurring' => 'Fixed Expense',
            'one_time'        => 'One-Time Expense',
            'per_employee'    => 'Per-Employee Expense',
            'employee_bonus'  => 'Employee Bonus',
            default           => 'Expense',
        };
    }

    // ─────────────────────────────────────────────────────────────────
    // BUILD PLAN NAV — delegate to FinancialAnnualPlanController logic
    // ─────────────────────────────────────────────────────────────────

    private function buildPlanNav(Company $company, FinancialAnnualPlan $plan, string $currentPage): array
    {
        // Re-use the same nav builder from FinancialAnnualPlanController
        $controller = app(\App\Http\Controllers\FinancialAnnualPlanController::class);
        $reflection = new \ReflectionMethod($controller, 'buildPlanNav');
        $reflection->setAccessible(true);
        return $reflection->invoke($controller, $company, $plan, $currentPage);
    }
}