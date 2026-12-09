<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Models\PlanMasterForecast;
use App\Models\PlanQ1Forecast;
use App\Models\PlanQ2Forecast;
use App\Models\PlanQ3Forecast;
use App\Models\PlanSelectedCustomer;
use App\Models\PlanSelectedServiceItem;
use App\Models\PlanOtherRevenue;
use App\Models\PlanOtherRevenueCost;
use App\Models\ServiceItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class OtherRevenuesController extends Controller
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

    /**
     * Resolve which stage table to read from based on which forecast table has rows for this plan.
     * A Modified Plan (Q1/Q2/Q3) only has rows in its own forecast table.
     */
    private function resolveStage(FinancialAnnualPlan $plan): string
    {
        if (PlanQ3Forecast::where('plan_id', $plan->id)->exists()) return 'q3';
        if (PlanQ2Forecast::where('plan_id', $plan->id)->exists()) return 'q2';
        if (PlanQ1Forecast::where('plan_id', $plan->id)->exists()) return 'q1';
        return 'master';
    }

    /**
     * Return the correct forecast model class for a stage.
     */
    private function forecastModel(string $stage): string
    {
        return match ($stage) {
            'q1'    => PlanQ1Forecast::class,
            'q2'    => PlanQ2Forecast::class,
            'q3'    => PlanQ3Forecast::class,
            default => PlanMasterForecast::class,
        };
    }

    /**
     * Extract month1–month12 values from a forecast row into a 12-element array.
     */
    private function extractMonthlyValues(mixed $forecast): array
    {
        if (!$forecast) return array_fill(0, 12, 0.0);
        return array_map(
            fn($m) => (float) ($forecast->{"month{$m}"} ?? 0),
            range(1, 12)
        );
    }

    /**
     * Build the 12-month revenue array for a service item from the forecast table.
     * Works for both by_customer (aggregated across all customers/slots) and
     * by_service (single row, no customer_id) modes.
     */
    private function serviceItemMonthlyRevenue(
        FinancialAnnualPlan $plan,
        int                 $serviceItemId,
        string              $forecastModel
    ): array {
        $rows = $forecastModel::where('plan_id', $plan->id)
            ->where('service_item_id', $serviceItemId)
            ->get();

        $totals = array_fill(0, 12, 0.0);
        foreach ($rows as $row) {
            for ($m = 1; $m <= 12; $m++) {
                $totals[$m - 1] += (float) ($row->{"month{$m}"} ?? 0);
            }
        }
        return $totals;
    }

    // ─────────────────────────────────────────────────────────────────
    // GET — Show the Other Revenues page
    // ─────────────────────────────────────────────────────────────────
    public function index(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $stage         = $this->resolveStage($plan);
        $forecastModel = $this->forecastModel($stage);

        // ── 1. Resolve selected service items for this plan ────────────
        if ($plan->plan_basis === 'by_service') {
            $selectedIds = PlanSelectedServiceItem::where('plan_id', $plan->id)
                ->pluck('service_item_id')
                ->toArray();
        } else {
            // by_customer — collect all distinct service_item_ids
            $selectedIds = PlanSelectedCustomer::where('plan_id', $plan->id)
                ->whereNotNull('service_item_id')
                ->pluck('service_item_id')
                ->unique()
                ->values()
                ->toArray();
        }

        // ── 2. Load service item details + their monthly revenues ──────
        $serviceItems = ServiceItem::whereIn('id', $selectedIds)
            ->with('category')
            ->orderBy('business_unit_name')
            ->orderBy('sort_order')
            ->get()
            ->map(fn($si) => [
                'id'                => $si->id,
                'item_name'         => $si->item_name,
                'business_unit'     => $si->business_unit_name ?? 'Other',
                'category_name'     => $si->category?->category_name,
                'monthly_revenue'   => $this->serviceItemMonthlyRevenue($plan, $si->id, $forecastModel),
            ])
            ->values();

        // ── 3. Load existing Other Revenues with their costs ──────────
        $otherRevenues = PlanOtherRevenue::where('plan_id', $plan->id)
            ->with('costs')
            ->orderBy('sort_order')
            ->get()
            ->map(fn($or) => [
                'id'               => $or->id,
                'name'             => $or->name,
                'service_item_ids' => $or->service_item_ids,
                'pct_values'       => $or->pct_values,
                'collection_terms' => $or->collection_terms,
                'costs'            => $or->costs->map(fn($c) => [
                    'id'            => $c->id,
                    'name'          => $c->name,
                    'pct_values'    => $c->pct_values,
                    'payment_terms' => $c->payment_terms,
                ])->values(),
            ])
            ->values();

        // ── 4. Compute month labels ────────────────────────────────────
        $startDate   = $plan->start_date;
        $monthNames  = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        $monthLabels = [];
        for ($i = 0; $i < 12; $i++) {
            $month         = (($startDate->month - 1 + $i) % 12);
            $yearOffset    = intdiv($startDate->month - 1 + $i, 12);
            $monthLabels[] = $monthNames[$month] . " '" . substr((string)($startDate->year + $yearOffset), 2);
        }

        return Inertia::render('FinancialPlan/OtherRevenues', [
            'company'       => $company->only('id', 'name', 'currency'),
            'plan'          => [
                'id'         => $plan->id,
                'name'       => $plan->name,
                'plan_basis' => $plan->plan_basis,
                'start_date' => $plan->start_date->format('Y-m-d'),
                'end_date'   => $plan->end_date->format('Y-m-d'),
                'stage'      => $stage,
                'currency'   => $plan->study_currency ?? $company->currency ?? 'EGP',
            ],
        
            'serviceItems'  => $serviceItems,   // for summary table + multi-select dropdown
            'otherRevenues' => $otherRevenues,  // saved rows
            'monthLabels'   => $monthLabels,
            'planNav'           => $this->buildPlanNav($company, $plan, 'other_revenues'),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // POST — Save all Other Revenues (full replace per plan)
    // ─────────────────────────────────────────────────────────────────
    public function save(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $rows = $request->input('other_revenues', []);

        DB::transaction(function () use ($plan, $rows) {

            // Collect IDs that are in the submitted payload (existing rows)
            $submittedIds = array_filter(array_column($rows, 'id'));

            // Delete rows that were removed by the user
            PlanOtherRevenue::where('plan_id', $plan->id)
                ->whereNotIn('id', $submittedIds)
                ->delete();

            foreach ($rows as $sortIdx => $row) {
                $pctValues = array_map('floatval', array_slice(array_pad($row['pct_values'] ?? [], 12, 0), 0, 12));

                if (!empty($row['id'])) {
                    // Update existing
                    $or = PlanOtherRevenue::find($row['id']);
                    if (!$or || $or->plan_id !== $plan->id) continue;
                    $or->update([
                        'name'             => $row['name']             ?? '',
                        'service_item_ids' => $row['service_item_ids'] ?? [],
                        'pct_values'       => $pctValues,
                        'collection_terms' => $row['collection_terms'] ?? null,
                        'sort_order'       => $sortIdx,
                    ]);
                } else {
                    // Create new
                    $or = PlanOtherRevenue::create([
                        'plan_id'          => $plan->id,
                        'name'             => $row['name']             ?? '',
                        'service_item_ids' => $row['service_item_ids'] ?? [],
                        'pct_values'       => $pctValues,
                        'collection_terms' => $row['collection_terms'] ?? null,
                        'sort_order'       => $sortIdx,
                    ]);
                }

                // ── Costs for this Other Revenue ────────────────────
                $costs = $row['costs'] ?? [];
                $submittedCostIds = array_filter(array_column($costs, 'id'));

                PlanOtherRevenueCost::where('plan_other_revenue_id', $or->id)
                    ->whereNotIn('id', $submittedCostIds)
                    ->delete();

                foreach ($costs as $cIdx => $cost) {
                    $costPct = array_map('floatval', array_slice(array_pad($cost['pct_values'] ?? [], 12, 0), 0, 12));

                    if (!empty($cost['id'])) {
                        $c = PlanOtherRevenueCost::find($cost['id']);
                        if (!$c || $c->plan_other_revenue_id !== $or->id) continue;
                        $c->update([
                            'name'          => $cost['name']          ?? '',
                            'pct_values'    => $costPct,
                            'payment_terms' => $cost['payment_terms'] ?? null,
                            'sort_order'    => $cIdx,
                        ]);
                    } else {
                        PlanOtherRevenueCost::create([
                            'plan_other_revenue_id' => $or->id,
                            'plan_id'               => $plan->id,
                            'name'                  => $cost['name']          ?? '',
                            'pct_values'            => $costPct,
                            'payment_terms'         => $cost['payment_terms'] ?? null,
                            'sort_order'            => $cIdx,
                        ]);
                    }
                }
            }
        });

        // ZSP-018: switch on the "Other Revenues saved" dot
        $plan->update(['has_other_revenues' => true]);

        return response()->json(['success' => true]);
    }

    private function buildPlanNav(Company $company, FinancialAnnualPlan $plan, string $currentPage): array
    {
        $base = "/companies/{$company->id}/plans/{$plan->id}";

        // Sales nav items — mode-aware
        $salesItems = [];
        if ($plan->plan_basis === 'by_customer') {
            $customerGroups = \App\Models\PlanSelectedCustomer::where('plan_id', $plan->id)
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
                $salesItems[] = [
                    'key'     => "sales_customer_{$customerId}",
                    'label'   => $customerName,
                    'href'    => "{$base}/projection/customer/{$customerId}",
                    'is_done' => $hasForecast,
                ];
            }

            for ($slot = 1; $slot <= (int) $plan->new_customer_count; $slot++) {
                $isDone = PlanMasterForecast::where('plan_id', $plan->id)
                    ->where('is_new_customer', true)
                    ->where('new_customer_slot', $slot)
                    ->exists();
                $salesItems[] = [
                    'key'     => "sales_slot_{$slot}",
                    'label'   => "New Customer {$slot}",
                    'href'    => "{$base}/projection/new-customer/{$slot}",
                    'is_done' => $isDone,
                ];
            }
        } else {
            $salesItems = \App\Models\PlanSelectedServiceItem::where('plan_id', $plan->id)
                ->with('serviceItem')
                ->orderBy('sort_order')
                ->get()
                ->map(fn($row) => [
                    'key'     => "sales_service_{$row->service_item_id}",
                    'label'   => $row->serviceItem?->item_name ?? "Item {$row->service_item_id}",
                    'href'    => "{$base}/projection/service-item/{$row->service_item_id}",
                    'is_done' => PlanMasterForecast::where('plan_id', $plan->id)
                        ->where('service_item_id', $row->service_item_id)
                        ->exists(),
                ])
                ->values()
                ->toArray();
        }

        return [
            'companyId'   => $company->id,
            'planId'      => $plan->id,
            'masterPlanId' => $this->resolveMasterPlanId($plan),
            'planBasis'   => $plan->plan_basis,
            'currentPage' => $currentPage,
            'salesItems'  => $salesItems,
            'statuses'    => [
                'setup'                    => ['is_saved' => true],
                'other_revenues'           => ['is_saved' => (bool) ($plan->has_other_revenues ?? false)],
                'manpower'                 => ['is_saved' => (bool) $plan->has_manpower],
                'expenses'                 => ['is_saved' => (bool) $plan->has_expenses],
                'fixed_assets_general'     => ['is_saved' => (bool) $plan->has_fixed_assets],
                'fixed_assets_per_employee'=> ['is_saved' => (bool) ($plan->has_fixed_assets_per_employee ?? false)],
                'opening_balance'          => ['is_saved' => (bool) $plan->has_opening_balance],
                'results'                  => ['is_saved' => false],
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