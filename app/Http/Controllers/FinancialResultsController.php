<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Models\PlanOpeningBalance;
use App\Models\PlanSelectedCustomer;
use App\Models\PlanSelectedServiceItem;
use App\Models\PlanMasterForecast;
use App\Services\FinancialResults\FinancialResultsAggregator;
use App\Services\FinancialResults\FinancialResultsExporter;
use App\Services\FinancialResults\PriorComparisonBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class FinancialResultsController extends Controller
{
    // ─────────────────────────────────────────────────────────────────
    //  GET  /companies/{company}/plans/{plan}/results
    // ─────────────────────────────────────────────────────────────────
    public function index(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        // Run the full aggregation engine
        $results = (new FinancialResultsAggregator($plan))->build();

        return Inertia::render('FinancialPlan/FinancialResults', [
            'company' => [
                'id'   => $company->id,
                'name' => $company->name,
            ],
            'plan'    => [
                'id'                     => $plan->id,
                'name'                   => $plan->name,
                'plan_year'              => $plan->plan_year,
                'plan_basis'             => $plan->plan_basis,
                'study_currency'         => $plan->study_currency ?? 'EGP',
                'has_oda_facility'       => (bool) $plan->has_oda_facility,
                'oda_interest_rate'      => (float) $plan->oda_interest_rate,
                'oda_credit_limit'       => (float) $plan->oda_credit_limit,
                'corporate_tax_rate'     => (float) ($plan->corporate_tax_rate ?? 0),
                'start_date'             => $plan->start_date,
                'min_cash_balance'       => $plan->min_cash_balance       ?? array_fill(0, 12, 0),
                'extra_equity_injection' => $plan->extra_equity_injection ?? array_fill(0, 12, 0),
            ],
            'results'  => $results,
            'priorComparison' => PriorComparisonBuilder::build(
                $this->masterIdOf($plan), $company->id, $results['pl'] ?? [], $results['revenue']['revenue_tree'] ?? []
            ),
            'planNav'  => $this->buildPlanNav($company, $plan),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    //  POST  /companies/{company}/plans/{plan}/results/cash-policy
    // ─────────────────────────────────────────────────────────────────
    public function saveCashPolicy(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $request->validate([
            'oda_interest_rate'        => ['nullable', 'numeric', 'min:0', 'max:100'],
            'min_cash_balance'         => ['nullable', 'array', 'size:12'],
            'min_cash_balance.*'       => ['nullable', 'numeric', 'min:0'],
            'extra_equity_injection'   => ['nullable', 'array', 'size:12'],
            'extra_equity_injection.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        $minCash     = array_map('floatval', array_pad(
            (array) $request->input('min_cash_balance', []), 12, 0
        ));
        $extraEquity = array_map('floatval', array_pad(
            (array) $request->input('extra_equity_injection', []), 12, 0
        ));

        // The model stores these two lists as JSON by itself. They used to be
        // json_encode()d here as well, so they were stored twice-encoded as text.
        // A rate that is not sent keeps its saved value (it used to reset to 0).
        $plan->update([
            'oda_interest_rate'      => $request->filled('oda_interest_rate')
                ? (float) $request->input('oda_interest_rate')
                : (float) $plan->oda_interest_rate,
            'min_cash_balance'       => array_values($minCash),
            'extra_equity_injection' => array_values($extraEquity),
        ]);

        return redirect()->route('company.plans.results', [
            'company' => $company->id,
            'plan'    => $plan->id,
        ])->with('success', 'Cash policy saved and results recalculated.');
    }

    // ─────────────────────────────────────────────────────────────────
    //  PRIVATE HELPERS
    // ─────────────────────────────────────────────────────────────────
    private function masterIdOf(FinancialAnnualPlan $plan): int
    {
        $root = $plan;
        while ($root->parent_plan_id !== null && ($p = FinancialAnnualPlan::find($root->parent_plan_id))) {
            $root = $p;
        }
        return (int) $root->id;
    }

    private function authorizePlan(Company $company, FinancialAnnualPlan $plan): void
    {
        abort_unless($plan->company_id === $company->id, 404);
        abort_unless(
            Auth::user()->company_id === $company->id || Auth::user()->is_super_admin,
            403
        );
    }

    private function buildPlanNav(Company $company, FinancialAnnualPlan $plan): array
    {
        $salesItems = $this->buildSalesNavItems($company, $plan);

        $statuses = [
            'opening_balance' => [
                'is_saved' => PlanOpeningBalance::where('plan_id', $plan->id)->exists(),
            ],
        ];

        return [
            'companyId'   => $company->id,
            'planId'      => $plan->id,
            'masterPlanId' => $this->resolveMasterPlanId($plan),
            'planBasis'   => $plan->plan_basis,
            'currentPage' => 'results',
            'salesItems'  => $salesItems,
            'statuses'    => $statuses,
        ];
    }

    private function buildSalesNavItems(Company $company, FinancialAnnualPlan $plan): array
    {
        $base = "/companies/{$company->id}/plans/{$plan->id}";

        if ($plan->plan_basis === 'by_customer') {
            $items = [];

            $customerGroups = PlanSelectedCustomer::where('plan_id', $plan->id)
                ->where('is_new_customer', false)
                ->whereNotNull('customer_id')
                ->with('customer')
                ->orderBy('sort_order')
                ->get()
                ->groupBy('customer_id');

            foreach ($customerGroups as $customerId => $rows) {
                $customerName = $rows->first()->customer?->customer_name ?? "Customer {$customerId}";
                $hasForecast  = PlanMasterForecast::where('plan_id', $plan->id)
                    ->where('customer_id', $customerId)
                    ->where('is_new_customer', false)
                    ->exists();

                $items[] = [
                    'key'     => "sales_customer_{$customerId}",
                    'label'   => $customerName,
                    'href'    => "{$base}/projection/customer/{$customerId}",
                    'is_done' => $hasForecast,
                ];
            }

            for ($slot = 1; $slot <= (int) $plan->new_customer_count; $slot++) {
                $hasForecast = PlanMasterForecast::where('plan_id', $plan->id)
                    ->where('is_new_customer', true)
                    ->where('new_customer_slot', $slot)
                    ->exists();

                $items[] = [
                    'key'     => "sales_slot_{$slot}",
                    'label'   => "New Customer {$slot}",
                    'href'    => "{$base}/projection/new-customer/{$slot}",
                    'is_done' => $hasForecast,
                ];
            }

            return $items;
        }

        return PlanSelectedServiceItem::where('plan_id', $plan->id)
            ->with('serviceItem')
            ->orderBy('sort_order')
            ->get()
            ->map(fn($row) => [
                'key'     => "sales_service_{$row->service_item_id}",
                'label'   => $row->serviceItem?->item_name ?? "Item {$row->service_item_id}",
                'href'    => "{$base}/projection/service-item/{$row->service_item_id}",
                'is_done' => PlanMasterForecast::where('plan_id', $plan->id)
                                ->whereNull('customer_id')
                                ->where('service_item_id', $row->service_item_id)
                                ->exists(),
            ])
            ->values()
            ->toArray();
    }


                /**
             * GET /companies/{company}/plans/{plan}/results/export
             * Route name: company.plans.results.export
             *
             * Streams the Financial Results workbook as an Excel download.
             */
            public function export(Company $company, FinancialAnnualPlan $plan)
            {
                $this->authorizePlan($company, $plan);
            
                $results  = (new FinancialResultsAggregator($plan))->build();
                $exporter = new FinancialResultsExporter($company, $plan, $results);
            
                return $exporter->download();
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