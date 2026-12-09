<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\ContractData;
use App\Models\ContractFieldMapping;
use App\Models\Company;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ContractDashboardController extends Controller
{
    private const FIELDS = [
        // Customer
        'customer_name'               => 'Customer Name',
        'customer_business_sector'    => 'Customer Business Sector',
        // Contract identity
        'contract_name'               => 'Contract Name',
        'contract_code'               => 'Contract Code',
        // Dates & duration
        'contract_start_date'         => 'Contract Start Date',
        'contract_end_date'           => 'Contract End Date',
        'contract_duration_months'    => 'Contract Duration (Months)',
        // Sales info
        'sales_order_number'          => 'Sales Order Number',
        'sales_rep'                   => 'Sales Rep',
        // Classification
        'contract_nature'             => 'Contract Nature',
        'service_category'            => 'Service Category',
        'service_subcategory'         => 'Service Sub-Category',
        'service_name'                => 'Service Name',
        // Financials
        'value'                       => 'Value',
        'currency'                    => 'Currency',
        'fx_rate'                     => 'FX Rate @ Main Currency',
        'value_main_currency'         => 'Value in Main Currency',
        // Terms
        'invoicing_cycle'             => 'Invoicing Cycle',
        'expected_gross_margin_rate'  => 'Expected Gross Margin Rate (%)',
        // Renewal
        'renewal_flag'                => 'Renewal Flag',
        'renewal_count'               => 'Renewal Count',
        // Status
        'contract_status'             => 'Contract Status',
    ];

    private const NON_DIMENSION_FIELDS = [
        'value', 'value_main_currency', 'fx_rate',
        'expected_gross_margin_rate',
        'contract_duration_months', 'renewal_count',
        'contract_start_date', 'contract_end_date',
    ];

    private const ACHIEVER_FIELDS = [
        'sales_rep', 'customer_name', 'service_category',
        'contract_nature', 'customer_business_sector',
    ];

    // ── Helpers ──────────────────────────────────────────────

    private function getActiveFields($companyId): array
    {
        $active = ContractFieldMapping::where('company_id', $companyId)
            ->where('is_active', true)->orderBy('sort_order')
            ->pluck('field_key')->toArray();
        return empty($active) ? array_keys(self::FIELDS) : $active;
    }

    private function getActiveDimensionFields($companyId): array
    {
        $active = $this->getActiveFields($companyId);
        return array_values(array_filter($active, fn($k) => !in_array($k, self::NON_DIMENSION_FIELDS)));
    }

    // ── Dashboard Page ────────────────────────────────────────

    public function dashboardPage($companyId)
    {
        $company = Company::findOrFail($companyId);
        $hasData = ContractData::where('company_id', $companyId)->exists();

        if (!$hasData) {
            return redirect()->route('company.contracts.field-mapping', ['company' => $companyId]);
        }

        $dimensionKeys   = $this->getActiveDimensionFields($companyId);
        $dimensionFields = array_intersect_key(self::FIELDS, array_flip($dimensionKeys));

        $dateRange = ContractData::where('company_id', $companyId)
            ->selectRaw('MIN(`contract_start_date`) as min_date, MAX(`contract_start_date`) as max_date')
            ->first();

        $dateFrom = $dateRange?->max_date
            ? Carbon::parse($dateRange->max_date)->startOfYear()->format('Y-m-d')
            : Carbon::now()->startOfYear()->format('Y-m-d');

        $dateTo = $dateRange?->max_date
            ? Carbon::parse($dateRange->max_date)->format('Y-m-d')
            : Carbon::now()->format('Y-m-d');

        return Inertia::render('Contracts/Dashboard', [
            'company'         => ['id' => $company->id, 'name' => $company->name],
            'defaultDateFrom' => $dateFrom,
            'defaultDateTo'   => $dateTo,
            'dimensionFields' => $dimensionFields,
        ]);
    }

    // ── Dashboard Data API ────────────────────────────────────

    public function dashboardData(Request $request, $companyId)
    {
        $request->validate([
            'date_from' => ['required', 'date'],
            'date_to'   => ['required', 'date'],
        ]);

        $dateFrom = $request->date_from;
        $dateTo   = $request->date_to;

        return response()->json([
            'kpis'            => $this->buildKpis($companyId, $dateFrom, $dateTo),
            'monthly_trend'   => $this->buildMonthlyTrend($companyId, $dateFrom, $dateTo),
            'breakdowns'      => $this->buildBreakdowns($companyId, $dateFrom, $dateTo),
            'top_achievers'   => $this->buildTopAchievers($companyId, $dateFrom, $dateTo),
            'customer_nature' => $this->buildCustomerNature($companyId, $dateFrom, $dateTo),
            'insights'        => $this->buildInsights($companyId, $dateFrom, $dateTo),
        ]);
    }

    // ── KPI Cards ─────────────────────────────────────────────

    private function buildKpis($companyId, $dateFrom, $dateTo): array
    {
        $from = Carbon::parse($dateFrom);
        $to   = Carbon::parse($dateTo);

        $periodQuery = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$dateFrom, $dateTo]);

        $totalValue     = (clone $periodQuery)->sum('value_main_currency');
        $totalContracts = (clone $periodQuery)->count();
        $avgContractVal = $totalContracts > 0 ? $totalValue / $totalContracts : 0;

        // Last month within the selected range
        $lastMonthInRange = $to->copy()->startOfMonth();
        $prevMonthInRange = $lastMonthInRange->copy()->subMonth();

        $currentMonthValue = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [
                $lastMonthInRange->format('Y-m-d'),
                $to->format('Y-m-d'),
            ])->sum('value_main_currency');

        $lastMonthValue = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [
                $prevMonthInRange->format('Y-m-d'),
                $prevMonthInRange->copy()->endOfMonth()->format('Y-m-d'),
            ])->sum('value_main_currency');

        $currentMonthGr    = $lastMonthValue > 0
            ? round(($currentMonthValue - $lastMonthValue) / $lastMonthValue * 100, 1) : 0;
        $currentMonthLabel = $lastMonthInRange->format('M Y');

        // Last 3 months
        $last3To   = $to->copy()->endOfMonth();
        $last3From = $to->copy()->subMonthsNoOverflow(2)->startOfMonth();
        if ($last3From->lt($from)) $last3From = $from->copy();

        $prior3To   = $last3From->copy()->subDay()->endOfMonth();
        $prior3From = $prior3To->copy()->subMonthsNoOverflow(2)->startOfMonth();
        if ($prior3From->lt($from)) $prior3From = $from->copy();

        $last3Value  = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$last3From->format('Y-m-d'), $last3To->format('Y-m-d')])
            ->sum('value_main_currency');

        $prior3Value = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$prior3From->format('Y-m-d'), $prior3To->format('Y-m-d')])
            ->sum('value_main_currency');

        $last3Gr = $prior3Value > 0
            ? round(($last3Value - $prior3Value) / $prior3Value * 100, 1) : 0;

        // YTD
        $ytdFrom = Carbon::create($to->year, 1, 1)->format('Y-m-d');
        $ytdTo   = $dateTo;
        if ($from->gt(Carbon::parse($ytdFrom))) $ytdFrom = $dateFrom;

        $ytd       = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$ytdFrom, $ytdTo])
            ->sum('value_main_currency');
        $ytdMonths  = max(1, (int) Carbon::parse($ytdFrom)->startOfMonth()->diffInMonths(Carbon::parse($ytdTo)->startOfMonth(), true) + 1);
        $avgMonthly = $ytd / $ytdMonths;

        // Active customers in period
        $activeCustomers = (clone $periodQuery)->whereNotNull('customer_name')
            ->distinct('customer_name')->count('customer_name');

        $totalCustomers = ContractData::where('company_id', $companyId)
            ->whereNotNull('customer_name')->distinct('customer_name')->count('customer_name');

        // Best / worst month
        $monthlyRows = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
            ->selectRaw("DATE_FORMAT(`contract_start_date`,'%Y-%b') as period, SUM(value_main_currency) as value")
            ->groupBy('period')->orderByDesc('value')->get();

        $bestMonth  = $monthlyRows->first();
        $worstMonth = $monthlyRows->last();

        // Renewal rate
        $renewedCount = (clone $periodQuery)->where('renewal_flag', true)->count();
        $renewalRate  = $totalContracts > 0 ? round($renewedCount / $totalContracts * 100, 1) : 0;

        // Active contracts (status = active) in period
        $activeContracts = (clone $periodQuery)->where('contract_status', 'active')->count();

        return [
            'current_month'        => (float) $currentMonthValue,
            'current_month_gr'     => $currentMonthGr,
            'current_month_label'  => $currentMonthLabel,
            'last_3_months'        => (float) $last3Value,
            'last_3_months_gr'     => $last3Gr,
            'last_3_label'         => $last3From->format('M Y') . ' → ' . $last3To->format('M Y'),
            'ytd'                  => (float) $ytd,
            'ytd_label'            => Carbon::parse($ytdFrom)->format('M Y') . ' → ' . Carbon::parse($ytdTo)->format('M Y'),
            'avg_monthly'          => round($avgMonthly, 2),
            'avg_contract_value'   => round($avgContractVal, 2),
            'total_contracts'      => $totalContracts,
            'active_contracts'     => $activeContracts,
            'active_customers'     => $activeCustomers,
            'total_customers'      => $totalCustomers,
            'renewal_rate'         => $renewalRate,
            'best_month_label'     => $bestMonth?->period,
            'best_month_value'     => (float)($bestMonth?->value ?? 0),
            'worst_month_label'    => $worstMonth?->period,
            'worst_month_value'    => (float)($worstMonth?->value ?? 0),
        ];
    }

    // ── Monthly Trend ─────────────────────────────────────────

    private function buildMonthlyTrend($companyId, $dateFrom, $dateTo): array
    {
        $rows = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
            ->selectRaw("DATE_FORMAT(`contract_start_date`,'%Y-%b') as period, DATE_FORMAT(`contract_start_date`,'%Y%m')+0 as sort_key, SUM(value_main_currency) as value")
            ->groupBy('period', 'sort_key')
            ->orderBy('sort_key')
            ->get();

        return $rows->map(fn($r) => [
            'period' => $r->period,
            'value'  => (float) $r->value,
        ])->values()->toArray();
    }

    // ── Breakdowns ────────────────────────────────────────────

    private function buildBreakdowns($companyId, $dateFrom, $dateTo): array
    {
        $dimFields = $this->getActiveDimensionFields($companyId);

        $excludeFromBreakdown = ['customer_name', 'service_subcategory', 'service_name', 'contract_code', 'sales_order_number'];
        $dimFields = array_filter($dimFields, fn($f) => !in_array($f, $excludeFromBreakdown));

        $breakdowns = [];
        foreach ($dimFields as $field) {
            $label = self::FIELDS[$field] ?? $field;

            $rows = ContractData::where('company_id', $companyId)
                ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
                ->whereNotNull($field)->where($field, '!=', '')
                ->selectRaw("`$field` as label, SUM(value_main_currency) as value")
                ->groupBy($field)->orderByDesc('value')->limit(15)->get();

            $total = $rows->sum('value');
            $accum = 0;
            $rowsData = $rows->map(function ($r) use ($total, &$accum) {
                $pct   = $total > 0 ? round($r->value / $total * 100, 1) : 0;
                $accum += $pct;
                return [
                    'label' => $r->label,
                    'value' => (float) $r->value,
                    'pct'   => $pct,
                    'accum' => round($accum, 1),
                ];
            })->values()->toArray();

            if (empty($rowsData)) continue;

            $breakdowns[] = ['field' => $field, 'label' => $label, 'rows' => $rowsData];
        }

        return $breakdowns;
    }

    // ── Top Achievers ─────────────────────────────────────────

    private function buildTopAchievers($companyId, $dateFrom, $dateTo): array
    {
        $activeFields   = $this->getActiveFields($companyId);
        $achieverFields = array_intersect(self::ACHIEVER_FIELDS, $activeFields);

        $achievers = [];
        foreach ($achieverFields as $field) {
            $label = self::FIELDS[$field] ?? $field;

            $rows = ContractData::where('company_id', $companyId)
                ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
                ->whereNotNull($field)->where($field, '!=', '')
                ->selectRaw("`$field` as label, SUM(value_main_currency) as value")
                ->groupBy($field)->orderByDesc('value')->get();

            if ($rows->isEmpty()) continue;

            $top   = $rows->first();
            $total = $rows->sum('value');

            $achievers[] = [
                'field'       => $field,
                'label'       => $label,
                'top_label'   => $top->label,
                'top_value'   => (float) $top->value,
                'total_items' => $rows->count(),
                'total_value' => (float) $total,
            ];
        }

        return $achievers;
    }

    // ── Customer Nature ───────────────────────────────────────

    private function buildCustomerNature($companyId, $dateFrom, $dateTo): array
    {
        $currentYear = Carbon::parse($dateTo)->year;
        $lastYear    = $currentYear - 1;
        $twoYearsAgo = $currentYear - 2;

        $thisYear = ContractData::where('company_id', $companyId)
            ->whereYear('contract_start_date', $currentYear)->whereNotNull('customer_name')
            ->pluck('customer_name')->unique();

        $prevYear = ContractData::where('company_id', $companyId)
            ->whereYear('contract_start_date', $lastYear)->whereNotNull('customer_name')
            ->pluck('customer_name')->unique();

        $twoYears = ContractData::where('company_id', $companyId)
            ->whereYear('contract_start_date', $twoYearsAgo)->whereNotNull('customer_name')
            ->pluck('customer_name')->unique();

        $active = ContractData::where('company_id', $companyId)
            ->whereNotNull('customer_name')
            ->selectRaw('customer_name, COUNT(DISTINCT YEAR(`contract_start_date`)) as year_count')
            ->groupBy('customer_name')->having('year_count', '>=', 3)
            ->pluck('customer_name')->unique();

        $buckets = [
            'new'              => $thisYear->diff($prevYear)->diff($twoYears)->values(),
            'repeating'        => $thisYear->intersect($prevYear)->diff($twoYears)->values(),
            'active'           => $thisYear->intersect($active)->values(),
            'stop'             => $prevYear->diff($thisYear)->values(),
            'dead'             => $twoYears->diff($prevYear)->diff($thisYear)->values(),
            'stop_reactivated' => $thisYear->intersect($twoYears)->diff($prevYear)->values(),
        ];

        $salesByCustomer = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
            ->whereNotNull('customer_name')->where('customer_name', '!=', '')
            ->selectRaw('customer_name, SUM(value_main_currency) as total_sales')
            ->groupBy('customer_name')->get()->keyBy('customer_name');

        $grandTotal = $salesByCustomer->sum('total_sales');

        $categories = collect($buckets)->map(function ($customers, $key) use ($salesByCustomer, $grandTotal) {
            $rows = $customers->map(function ($name) use ($salesByCustomer, $grandTotal) {
                $sales = (float)($salesByCustomer[$name]->total_sales ?? 0);
                return [
                    'name'       => $name,
                    'sales'      => $sales,
                    'percentage' => $grandTotal > 0 ? round($sales / $grandTotal * 100, 2) : 0,
                ];
            })->sortByDesc('sales')->values();

            return [
                'label'       => $key,
                'count'       => $customers->count(),
                'total_sales' => $rows->sum('sales'),
                'customers'   => $rows->take(100)->values(),
            ];
        });

        return [
            'year'        => $currentYear,
            'grand_total' => (float) $grandTotal,
            'categories'  => $categories,
        ];
    }

    // ── Takeaway Popup ────────────────────────────────────────

    public function takeaway(Request $request, $companyId)
    {
        $request->validate([
            'field'          => ['required', 'string', 'in:' . implode(',', array_keys(self::FIELDS))],
            'date_from'      => ['required', 'date'],
            'date_to'        => ['required', 'date'],
            'selected_value' => ['nullable', 'string'],
        ]);

        $field         = $request->field;
        $dateFrom      = $request->date_from;
        $dateTo        = $request->date_to;
        $selectedValue = $request->selected_value;
        $activeFields  = $this->getActiveFields($companyId);

        $rankingRows = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
            ->whereNotNull($field)->where($field, '!=', '')
            ->selectRaw("`$field` as label, SUM(value_main_currency) as value")
            ->groupBy($field)->orderByDesc('value')->get();

        $totalAll = $rankingRows->sum('value');

        $ranking = $rankingRows->map(fn($r) => [
            'label' => $r->label,
            'value' => (float) $r->value,
            'pct'   => $totalAll > 0 ? round($r->value / $totalAll * 100, 1) : 0,
        ])->values()->toArray();

        $statLabel = $selectedValue ?? ($rankingRows->first()?->label ?? '');

        $statQuery = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
            ->where($field, $statLabel);

        $stats = [];

        $itemValue = (float)(clone $statQuery)->sum('value_main_currency');
        $stats[] = ['label' => 'Total Contract Value',   'value' => number_format($itemValue, 0, '.', ',')];
        $stats[] = ['label' => '% of Total Portfolio',   'value' => $totalAll > 0 ? round($itemValue / $totalAll * 100, 1) . '%' : '—'];

        if (in_array('customer_name', $activeFields)) {
            $stats[] = ['label' => 'Unique Customers', 'value' => (clone $statQuery)->whereNotNull('customer_name')->distinct('customer_name')->count('customer_name')];
        }

        $stats[] = ['label' => 'Contract Count', 'value' => (clone $statQuery)->count()];

        if (in_array('service_category', $activeFields) && $field !== 'service_category') {
            $stats[] = ['label' => 'Service Categories', 'value' => (clone $statQuery)->whereNotNull('service_category')->distinct('service_category')->count('service_category')];
        }

        if (in_array('sales_rep', $activeFields) && $field !== 'sales_rep') {
            $stats[] = ['label' => 'Sales Reps', 'value' => (clone $statQuery)->whereNotNull('sales_rep')->distinct('sales_rep')->count('sales_rep')];
        }

        if (in_array('contract_nature', $activeFields) && $field !== 'contract_nature') {
            $retainerCount = (clone $statQuery)->where('contract_nature', 'retainer')->count();
            $stats[] = ['label' => 'Retainer Contracts', 'value' => $retainerCount];
        }

        if (in_array('renewal_flag', $activeFields)) {
            $renewalCount = (clone $statQuery)->where('renewal_flag', true)->count();
            $stats[] = ['label' => 'Renewals', 'value' => $renewalCount];
        }

        return response()->json([
            'ranking'        => $ranking,
            'stats'          => $stats,
            'selected_value' => $statLabel,
        ]);
    }

    // ── Auto Insights ─────────────────────────────────────────

    private function buildInsights($companyId, $dateFrom, $dateTo): array
    {
        $insights = [];

        $monthlyRows = ContractData::where('company_id', $companyId)
            ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
            ->selectRaw("DATE_FORMAT(`contract_start_date`,'%Y-%b') as period, DATE_FORMAT(`contract_start_date`,'%Y%m')+0 as sort_key, SUM(value_main_currency) as value")
            ->groupBy('period', 'sort_key')->orderBy('sort_key')->get();

        if ($monthlyRows->count() >= 2) {
            $values = $monthlyRows->pluck('value')->map(fn($v) => (float)$v);
            $last   = $values->last();
            $prev   = $values->slice(-2, 1)->first();
            $mom    = $prev > 0 ? round(($last - $prev) / $prev * 100, 1) : 0;
            $lastPeriod = $monthlyRows->last()->period;

            if ($mom >= 20) {
                $insights[] = ['type' => 'positive', 'icon' => '🚀', 'title' => 'Strong Contract Growth',      'body' => "$lastPeriod showed {$mom}% growth vs previous month — exceptional performance."];
            } elseif ($mom >= 5) {
                $insights[] = ['type' => 'positive', 'icon' => '📈', 'title' => 'Positive Momentum',          'body' => "$lastPeriod grew {$mom}% month-over-month — steady upward trend."];
            } elseif ($mom <= -20) {
                $insights[] = ['type' => 'danger',   'icon' => '🚨', 'title' => 'Sharp Contract Value Drop',  'body' => "$lastPeriod dropped {$mom}% vs previous month — requires immediate attention."];
            } elseif ($mom <= -5) {
                $insights[] = ['type' => 'warning',  'icon' => '⚠️', 'title' => 'Declining Trend',            'body' => "$lastPeriod declined {$mom}% month-over-month — monitor closely."];
            }

            $max = $values->max();
            $min = $values->min();
            if ($max > 0 && $min > 0) {
                $spread = round(($max - $min) / $max * 100, 1);
                if ($spread > 60) {
                    $bestPeriod = $monthlyRows->firstWhere('value', $max)?->period;
                    $insights[] = ['type' => 'warning', 'icon' => '📊', 'title' => 'High Contract Value Volatility', 'body' => "Contract values fluctuated {$spread}% between best and worst months. Best month: $bestPeriod."];
                }
            }
        }

        // New customer acquisition
        if (in_array('customer_name', $this->getActiveFields($companyId))) {
            $totalCustomers = ContractData::where('company_id', $companyId)
                ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
                ->whereNotNull('customer_name')->distinct('customer_name')->count('customer_name');

            $newCustomers = ContractData::where('company_id', $companyId)
                ->whereYear('contract_start_date', Carbon::parse($dateTo)->year)
                ->whereNotNull('customer_name')->distinct('customer_name')
                ->whereNotIn('customer_name', function ($q) use ($companyId, $dateTo) {
                    $q->select('customer_name')->from('contract_data')
                      ->where('company_id', $companyId)
                      ->whereYear('contract_start_date', Carbon::parse($dateTo)->year - 1);
                })->count();

            if ($totalCustomers > 0) {
                $newPct = round($newCustomers / $totalCustomers * 100, 1);
                if ($newPct >= 30) {
                    $insights[] = ['type' => 'positive', 'icon' => '🌱', 'title' => 'Strong New Customer Acquisition', 'body' => "{$newPct}% of customers are new this year ({$newCustomers} customers) — healthy growth pipeline."];
                }
            }
        }

        // Concentration risk
        $activeFields = $this->getActiveDimensionFields($companyId);
        $checkFields  = array_intersect($activeFields, ['customer_name', 'service_category', 'contract_nature']);
        foreach ($checkFields as $field) {
            $topRow = ContractData::where('company_id', $companyId)
                ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
                ->whereNotNull($field)->where($field, '!=', '')
                ->selectRaw("`$field` as label, SUM(value_main_currency) as value")
                ->groupBy($field)->orderByDesc('value')->first();

            $totalValue = ContractData::where('company_id', $companyId)
                ->whereBetween('contract_start_date', [$dateFrom, $dateTo])
                ->sum('value_main_currency');

            if ($topRow && $totalValue > 0) {
                $pct        = round($topRow->value / $totalValue * 100, 1);
                $fieldLabel = self::FIELDS[$field] ?? $field;
                if ($pct >= 50) {
                    $insights[] = ['type' => 'danger',  'icon' => '⚡', 'title' => "High Concentration Risk — {$fieldLabel}",  'body' => "{$topRow->label} accounts for {$pct}% of total contract value. Heavy dependence on a single {$fieldLabel} is a portfolio risk."];
                } elseif ($pct >= 35) {
                    $insights[] = ['type' => 'warning', 'icon' => '🎯', 'title' => "Concentration Watch — {$fieldLabel}", 'body' => "{$topRow->label} represents {$pct}% of contract value. Consider diversifying your {$fieldLabel} mix."];
                }
            }
        }

        // Renewal rate insight
        $totalContracts  = ContractData::where('company_id', $companyId)->whereBetween('contract_start_date', [$dateFrom, $dateTo])->count();
        $renewedContracts = ContractData::where('company_id', $companyId)->whereBetween('contract_start_date', [$dateFrom, $dateTo])->where('renewal_flag', true)->count();
        if ($totalContracts > 0) {
            $renewalRate = round($renewedContracts / $totalContracts * 100, 1);
            if ($renewalRate >= 60) {
                $insights[] = ['type' => 'positive', 'icon' => '🔄', 'title' => 'Strong Renewal Rate', 'body' => "{$renewalRate}% of contracts in this period are renewals — excellent customer retention."];
            } elseif ($renewalRate < 20 && $totalContracts >= 5) {
                $insights[] = ['type' => 'warning', 'icon' => '🔄', 'title' => 'Low Renewal Rate', 'body' => "Only {$renewalRate}% of contracts are renewals — focus on retention strategies."];
            }
        }

        // Total value context
        $totalValue = ContractData::where('company_id', $companyId)->whereBetween('contract_start_date', [$dateFrom, $dateTo])->sum('value_main_currency');
        if ($totalValue > 0 && $monthlyRows->count() > 0) {
            $avgMonthly = $totalValue / $monthlyRows->count();
            $lastVal    = (float)($monthlyRows->last()?->value ?? 0);
            if ($lastVal > $avgMonthly * 1.3) {
                $insights[] = ['type' => 'positive', 'icon' => '⭐', 'title' => 'Above-Average Recent Contracts', 'body' => 'Last month was ' . round(($lastVal / $avgMonthly - 1) * 100, 1) . '% above the period monthly average.'];
            } elseif ($lastVal < $avgMonthly * 0.7) {
                $insights[] = ['type' => 'warning', 'icon' => '📉', 'title' => 'Below-Average Recent Contracts', 'body' => 'Last month was ' . round((1 - $lastVal / $avgMonthly) * 100, 1) . '% below the period monthly average — needs attention.'];
            }
        }

        return $insights;
    }

    // ── Save Note ─────────────────────────────────────────────

    public function saveNote(Request $request, $companyId)
    {
        $request->validate([
            'date_from' => ['required', 'date'],
            'date_to'   => ['required', 'date'],
            'note'      => ['required', 'string', 'max:50000'],
        ]);

        DB::table('contract_dashboard_notes')->updateOrInsert(
            [
                'company_id' => $companyId,
                'date_from'  => $request->date_from,
                'date_to'    => $request->date_to,
                'created_by' => Auth::id(),
            ],
            [
                'note'       => \App\Support\HtmlSanitizer::clean($request->note),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return response()->json(['success' => true]);
    }

    // ── Get Notes ─────────────────────────────────────────────

    public function getNotes(Request $request, $companyId)
    {
        $request->validate([
            'date_from' => ['required', 'date'],
            'date_to'   => ['required', 'date'],
        ]);

        $notes = DB::table('contract_dashboard_notes')
            ->where('contract_dashboard_notes.company_id', $companyId)
            ->where('contract_dashboard_notes.date_from', $request->date_from)
            ->where('contract_dashboard_notes.date_to', $request->date_to)
            ->join('users', 'users.id', '=', 'contract_dashboard_notes.created_by')
            ->select(
                'contract_dashboard_notes.id',
                'contract_dashboard_notes.company_id',
                'contract_dashboard_notes.date_from',
                'contract_dashboard_notes.date_to',
                'contract_dashboard_notes.note',
                'contract_dashboard_notes.created_by',
                'contract_dashboard_notes.created_at',
                'contract_dashboard_notes.updated_at',
                'users.name as author'
            )
            ->orderByDesc('contract_dashboard_notes.updated_at')
            ->get();

        return response()->json(['notes' => $notes]);
    }

    public function updateNote(Request $request, $companyId, $noteId)
    {
        $request->validate(['note' => ['required', 'string', 'max:50000']]);

        DB::table('contract_dashboard_notes')
            ->where('id', $noteId)
            ->where('company_id', $companyId)
            ->where('created_by', Auth::id())
            ->update(['note' => \App\Support\HtmlSanitizer::clean($request->note), 'updated_at' => now()]);

        return response()->json(['success' => true]);
    }

    public function deleteNote($companyId, $noteId)
    {
        DB::table('contract_dashboard_notes')
            ->where('id', $noteId)
            ->where('company_id', $companyId)
            ->where('created_by', Auth::id())
            ->delete();

        return response()->json(['success' => true]);
    }
}