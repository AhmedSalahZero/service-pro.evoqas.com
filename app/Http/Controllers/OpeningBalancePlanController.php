<?php

namespace App\Http\Controllers;

use App\Models\FinancialAnnualPlan;
use App\Models\PlanOpeningBalance;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class OpeningBalancePlanController extends Controller
{
    // ─────────────────────────────────────────────────────────────────────
    //  GET  /companies/{company}/plans/{plan}/opening-balance
    // ─────────────────────────────────────────────────────────────────────
    public function index(\App\Models\Company $company, FinancialAnnualPlan $plan)
    {
        abort_unless($plan->company_id === $company->id, 404);

        // ── As-of date = plan start date − 1 day ─────────────────────
        $asOfDate = $plan->start_date
            ? Carbon::parse($plan->start_date)->subDay()->format('Y-m-d')
            : null;

        // ── Plan months for schedule modal ────────────────────────────
        $planMonths = $this->buildPlanMonths($plan);

        // ── Fixed asset options from company settings ─────────────────
        $fixedAssetOptions = DB::table('fixed_asset_settings')
            ->where('company_id', $company->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('asset_name')
            ->toArray();

        // ── PlanNav props ─────────────────────────────────────────────
        $planNavProps = $this->buildPlanNav($company, $plan);

        // ── Previously saved opening balance ─────────────────────────
        $saved    = PlanOpeningBalance::where('plan_id', $plan->id)->first();
        $savedData = null;

        if ($saved) {
            $savedData = [
                'as_of_date'             => $saved->as_of_date?->format('Y-m-d'),
                'notes'                  => $saved->notes,
                // Assets — Non-Current
                'fixed_assets'           => $saved->fixed_assets           ?? [],
                'lt_investments'         => $saved->lt_investments          ?? [],
                'other_lt_assets'        => $saved->other_lt_assets         ?? [],
                'rou_assets'             => $saved->rou_assets              ?? [],
                // Assets — Current
                'cash_bank'              => (float) ($saved->cash_bank      ?? 0),
                'accounts_receivable'    => $saved->accounts_receivable     ?? ['amount' => 0, 'settlement_schedule' => []],
                'notes_receivable'       => $saved->notes_receivable        ?? ['amount' => 0, 'settlement_schedule' => []],
                'other_debtors'          => $saved->other_debtors           ?? [],
                // Liabilities — Current
                'oda_amount'             => (float) ($saved->oda_amount     ?? 0),
                'accounts_payable'       => $saved->accounts_payable        ?? ['amount' => 0, 'settlement_schedule' => []],
                'notes_payable'          => $saved->notes_payable           ?? ['amount' => 0, 'settlement_schedule' => []],
                'other_creditors'        => $saved->other_creditors         ?? [],
                // Liabilities — Non-Current
                'lease_rent_liabilities' => $saved->lease_rent_liabilities  ?? [],
                'lt_bank_loans'          => $saved->lt_bank_loans           ?? [],
                'other_lt_liabilities'   => $saved->other_lt_liabilities    ?? [],
                // Equity
                'equity'                 => $saved->equity_data             ?? [
                    'paid_up_capital'                     => 0,
                    'legal_reserve'                       => 0,
                    'general_reserve'                     => 0,
                    'retained_earnings'                   => 0,
                    'retained_earnings_dividend_schedule' => [],
                ],
                'is_balanced'            => (bool) ($saved->is_balanced     ?? false),
            ];
        }

        return Inertia::render('FinancialPlan/OpeningBalances', [
            'company'          => ['id' => $company->id, 'name' => $company->name],
            'plan'             => [
                'id'         => $plan->id,
                'name'       => $plan->name,
                'start_date' => $plan->start_date,
                'plan_year'  => $plan->plan_year,
                'plan_basis' => $plan->plan_basis,
            ],
            'asOfDate'         => $asOfDate,
            'planMonths'       => $planMonths,
            'fixedAssetOptions'=> $fixedAssetOptions,
            'savedData'        => $savedData,
            ...$planNavProps,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  POST  /companies/{company}/plans/{plan}/opening-balance
    // ─────────────────────────────────────────────────────────────────────
    public function store(Request $request, \App\Models\Company $company, FinancialAnnualPlan $plan)
    {
        abort_unless($plan->company_id === $company->id, 404);

        $request->validate([
            'notes'                  => 'nullable|string|max:500',
            'fixed_assets'           => 'nullable|array',
            'lt_investments'         => 'nullable|array',
            'other_lt_assets'        => 'nullable|array',
            'rou_assets'             => 'nullable|array',
            'cash_bank'              => 'nullable|numeric|min:0',
            'accounts_receivable'    => 'nullable|array',
            'notes_receivable'       => 'nullable|array',
            'other_debtors'          => 'nullable|array',
            'oda_amount'             => 'nullable|numeric|min:0',
            'accounts_payable'       => 'nullable|array',
            'notes_payable'          => 'nullable|array',
            'other_creditors'        => 'nullable|array',
            'lease_rent_liabilities' => 'nullable|array',
            'lt_bank_loans'          => 'nullable|array',
            'other_lt_liabilities'   => 'nullable|array',
            'equity'                 => 'nullable|array',
            'totals'                 => 'nullable|array',
            'is_balanced'            => 'nullable|boolean',
        ]);

        // as_of_date is always auto-computed — never trusted from client
        $asOfDate = $plan->start_date
            ? Carbon::parse($plan->start_date)->subDay()->format('Y-m-d')
            : null;

        $ob = PlanOpeningBalance::firstOrNew([
            'plan_id'    => $plan->id,
            'company_id' => $company->id,
        ]);

        $ob->plan_id    = $plan->id;
        $ob->company_id = $company->id;
        $ob->as_of_date = $asOfDate;
        $ob->notes      = $request->notes ?: null;

        // Assets — Non-Current
        $ob->fixed_assets    = $request->fixed_assets    ?? [];
        $ob->lt_investments  = $request->lt_investments  ?? [];
        $ob->other_lt_assets = $request->other_lt_assets ?? [];
        $ob->rou_assets      = $request->rou_assets      ?? [];

        // Assets — Current
        $ob->cash_bank           = (float) ($request->cash_bank ?? 0);
        $ob->accounts_receivable = $request->accounts_receivable ?? ['amount' => 0, 'settlement_schedule' => []];
        $ob->notes_receivable    = $request->notes_receivable    ?? ['amount' => 0, 'settlement_schedule' => []];
        $ob->other_debtors       = $request->other_debtors       ?? [];

        // Liabilities — Current
        $ob->oda_amount      = (float) ($request->oda_amount ?? 0);
        $ob->accounts_payable = $request->accounts_payable ?? ['amount' => 0, 'settlement_schedule' => []];
        $ob->notes_payable    = $request->notes_payable    ?? ['amount' => 0, 'settlement_schedule' => []];
        $ob->other_creditors  = $request->other_creditors  ?? [];

        // Liabilities — Non-Current
        $ob->lease_rent_liabilities = $request->lease_rent_liabilities ?? [];
        $ob->lt_bank_loans          = $request->lt_bank_loans          ?? [];
        $ob->other_lt_liabilities   = $request->other_lt_liabilities   ?? [];

        // Equity
        $ob->equity_data = $request->equity ?? [];

        // Computed totals
        $totals              = $request->totals ?? [];
        $ob->total_assets      = (float) ($totals['total_assets']      ?? 0);
        $ob->total_liabilities = (float) ($totals['total_liabilities'] ?? 0);
        $ob->total_equity      = (float) ($totals['total_equity']      ?? 0);
        $ob->total_net_fa      = (float) ($totals['total_net_fa']      ?? 0);
        $ob->is_balanced       = (bool)  ($request->is_balanced        ?? false);

        $ob->save();

        // ── Mark the Opening Balance step as done (plan list dashes, PlanNav dot, progress) ──
        // The Opening Balance belongs to the master plan, so its Modified plans are complete too.
        $familyIds = [$plan->id];
        do {
            $children = DB::table('financial_annual_plans')->whereIn('parent_plan_id', $familyIds)->pluck('id')->all();
            $new      = array_diff($children, $familyIds);
            $familyIds = array_merge($familyIds, $new);
        } while (! empty($new));

        DB::table('financial_annual_plans')
            ->whereIn('id', $familyIds)
            ->update(['has_opening_balance' => true, 'updated_at' => now()]);

        return response()->json([
            'success'  => true,
            'redirect' => route('company.plans.results', [
                'company' => $company->id,
                'plan'    => $plan->id,
            ]),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Private helpers
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Build YYYY-MM month strings for the plan year (12 months).
     * Uses plan start_date if available, else Jan of plan_year.
     */
    private function buildPlanMonths(FinancialAnnualPlan $plan): array
    {
        $months  = [];
        $start   = $plan->start_date
            ? Carbon::parse($plan->start_date)->startOfMonth()
            : Carbon::create($plan->plan_year, 1, 1);

        for ($i = 0; $i < 12; $i++) {
            $months[] = $start->copy()->addMonths($i)->format('Y-m');
        }

        return $months;
    }

    /**
     * Build the props array needed by PlanNav component.
     * Mirrors the pattern used in FinancialAnnualPlanController.
     */
    private function buildPlanNav(\App\Models\Company $company, FinancialAnnualPlan $plan): array
    {
        // Sales items for nav dropdown
        $salesItems = [];
        if ($plan->plan_basis === 'by_customer') {
            $salesItems = DB::table('plan_selected_customers')
                ->where('plan_id', $plan->id)
                ->join('customers', 'plan_selected_customers.customer_id', '=', 'customers.id')
                ->join('service_items', 'plan_selected_customers.service_item_id', '=', 'service_items.id')
                ->select('plan_selected_customers.customer_id',
                        'customers.customer_name',
                        'plan_selected_customers.service_item_id',
                        'service_items.item_name')
                ->orderBy('customers.customer_name')
                ->get()
                ->toArray();
        } else {
            $salesItems = DB::table('plan_selected_service_items')
                ->where('plan_id', $plan->id)
                ->join('service_items', 'plan_selected_service_items.service_item_id', '=', 'service_items.id')
                ->select('plan_selected_service_items.service_item_id', 'service_items.item_name')
                ->orderBy('service_items.item_name')
                ->get()
                ->toArray();
        }

        // Status dots — which pages have been saved
        $statuses = [
            'opening_balance' => [
                'is_saved' => PlanOpeningBalance::where('plan_id', $plan->id)->exists(),
            ],
            'prior_income_statement' => [
                'is_saved' => DB::table('plan_prior_income_statements')->where('plan_id', $plan->id)->exists(),
            ],
        ];

        return [
            'planNav' => [
                'companyId'   => $company->id,
                'planId'      => $plan->id,
            'masterPlanId' => $this->resolveMasterPlanId($plan),
                'planBasis'   => $plan->plan_basis,
                'currentPage' => 'opening_balance',
                'salesItems'  => $salesItems,
                'statuses'    => $statuses,
            ],
        ];
    }
    /**
     * Walk up parent_plan_id chain to find the root master plan ID.
     * Returns the plan's own ID if it has no parent (it IS the master).
     */
    private function resolveMasterPlanId(\App\Models\FinancialAnnualPlan $plan): int
    {
        $current = $plan;
        while ($current->parent_plan_id !== null) {
            $parent = \App\Models\FinancialAnnualPlan::find($current->parent_plan_id);
            if (!$parent) break;
            $current = $parent;
        }
        return $current ? $current->id : $plan->id;
    }

}