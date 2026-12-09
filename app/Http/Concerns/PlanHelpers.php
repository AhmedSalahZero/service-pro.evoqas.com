<?php

namespace App\Http\Concerns;

use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Models\PlanSelectedCustomer;
use App\Models\PlanSelectedServiceItem;
use App\Models\PlanMasterForecast;
use App\Models\PlanQ1Forecast;
use App\Models\PlanQ2Forecast;
use App\Models\PlanQ3Forecast;
use Illuminate\Support\Facades\DB;

/**
 * PlanHelpers
 *
 * Shared trait used by:
 *   FinancialAnnualPlanController  — plan CRUD + entity management
 *   PlanProjectionController       — customer / service item projections
 *   PlanStatusController           — status overview pages
 *
 * Contains ALL private/protected helpers so they are written once
 * and available across every plan controller.
 */
trait PlanHelpers
{
    // ─────────────────────────────────────────────────────────────────
    // AUTHORIZATION
    // ─────────────────────────────────────────────────────────────────

    protected function authorizeCompany(Company $company): void
    {
        $user = auth()->user();
        if (!$user->is_super_admin && $user->company_id !== $company->id) {
            abort(403);
        }
    }

    protected function authorizePlan(Company $company, FinancialAnnualPlan $plan): void
    {
        $this->authorizeCompany($company);
        if ((int) $plan->company_id !== (int) $company->id) {
            abort(404);
        }
    }

    // ─────────────────────────────────────────────────────────────────
    // STAGE & FORECAST MODEL RESOLUTION
    // ─────────────────────────────────────────────────────────────────

    protected function resolveStage(FinancialAnnualPlan $plan): string
    {
        if (PlanQ3Forecast::where('plan_id', $plan->id)->exists()) return 'q3';
        if (PlanQ2Forecast::where('plan_id', $plan->id)->exists()) return 'q2';
        if (PlanQ1Forecast::where('plan_id', $plan->id)->exists()) return 'q1';
        return 'master';
    }

    protected function forecastModel(string $stage): string
    {
        return match ($stage) {
            'q1'    => PlanQ1Forecast::class,
            'q2'    => PlanQ2Forecast::class,
            'q3'    => PlanQ3Forecast::class,
            default => PlanMasterForecast::class,
        };
    }

    protected function lockedMonthsForStage(string $stage): array
    {
        return match ($stage) {
            'q1'    => range(0, 2),
            'q2'    => range(0, 5),
            'q3'    => range(0, 8),
            default => [],
        };
    }

    // ─────────────────────────────────────────────────────────────────
    // PROJECTION EXISTENCE CHECKS
    // ─────────────────────────────────────────────────────────────────

    protected function hasProjection(int $planId, ?int $customerId, ?int $serviceItemId, bool $isNew = false): bool
    {
        // Must query the correct forecast table for this plan's stage.
        // A Modified Plan stores its data in plan_q1/q2/q3_forecasts — not plan_master_forecasts.
        $stage = $this->resolveStageByPlanId($planId);
        $model = $this->forecastModel($stage);

        return $model::where('plan_id', $planId)
            ->where('customer_id', $customerId)
            ->where('service_item_id', $serviceItemId)
            ->where('is_new_customer', $isNew)
            ->exists();
    }

    protected function hasNewCustomerSlotProjection(int $planId, int $slot): bool
    {
        // Same fix — must use the plan's actual forecast model.
        $stage = $this->resolveStageByPlanId($planId);
        $model = $this->forecastModel($stage);

        return $model::where('plan_id', $planId)
            ->where('is_new_customer', true)
            ->where('new_customer_slot', $slot)
            ->exists();
    }

    /**
     * Resolve stage by planId directly (without needing a full plan object).
     * Used by hasProjection / hasNewCustomerSlotProjection.
     */
    protected function resolveStageByPlanId(int $planId): string
    {
        if (PlanQ3Forecast::where('plan_id', $planId)->exists()) return 'q3';
        if (PlanQ2Forecast::where('plan_id', $planId)->exists()) return 'q2';
        if (PlanQ1Forecast::where('plan_id', $planId)->exists()) return 'q1';
        return 'master';
    }

    // ─────────────────────────────────────────────────────────────────
    // MONTHLY VALUE EXTRACTION
    // ─────────────────────────────────────────────────────────────────

    protected function extractMonthlyValues($row): array
    {
        $values = [];
        for ($m = 1; $m <= 12; $m++) {
            $values[] = (float) ($row->{"month{$m}"} ?? 0);
        }
        return $values;
    }

    // ─────────────────────────────────────────────────────────────────
    // SALES PROJECTION FLAG
    // ─────────────────────────────────────────────────────────────────

    protected function refreshSalesProjectionFlag(FinancialAnnualPlan $plan): void
    {
        if ($plan->plan_basis !== 'by_customer') return;

        $forecastModel = $this->forecastModel($this->resolveStage($plan));

        $totalPairs = PlanSelectedCustomer::where('plan_id', $plan->id)
            ->whereNotNull('customer_id')
            ->count();

        $plannedPairs = $forecastModel::where('plan_id', $plan->id)
            ->whereNotNull('customer_id')
            ->where('is_new_customer', false)
            ->distinct()
            ->count(DB::raw('CONCAT(customer_id, "-", service_item_id)'));

        if ($totalPairs > 0 && $plannedPairs >= $totalPairs) {
            $plan->update(['has_sales_projection' => true]);
        }
    }

    // ─────────────────────────────────────────────────────────────────
    // PLAN NAV BUILDER
    // ─────────────────────────────────────────────────────────────────

    /**
     * Returns the full planNav prop array for any plan page.
     * Pass $currentPage matching the PlanNav key convention:
     *   'setup' | 'sales_status' | 'sales_customer_{id}' | 'sales_slot_{n}'
     *   | 'sales_service_{id}' | 'other_revenues' | 'manpower'
     *   | 'expenses' | 'fixed_assets_general' | 'fixed_assets_per_employee'
     *   | 'opening_balance' | 'results'
     */
    protected function buildPlanNav(Company $company, FinancialAnnualPlan $plan, string $currentPage): array
    {
        // For Modified Plans the "Enter Actuals" button must navigate to the ROOT MASTER
        // plan's actuals page, because actuals are always stored against the master plan ID.
        $masterPlanId = $this->resolveMasterPlanId($plan);

        return [
            'companyId'    => $company->id,
            'planId'       => $plan->id,
            'masterPlanId' => $masterPlanId,
            'planBasis'    => $plan->plan_basis,
            'currentPage'  => $currentPage,
            'salesItems'   => $this->buildSalesNavItems($company, $plan),
            'statuses'     => [
                'setup' => [
                    'is_saved' => true,
                ],
                'other_revenues' => [
                    'is_saved' => (bool) ($plan->has_other_revenues ?? false),
                ],
                'manpower' => [
                    'is_saved' => (bool) $plan->has_manpower,
                ],
                'expenses' => [
                    'is_saved' => (bool) $plan->has_expenses,
                ],
                'fixed_assets_general' => [
                    'is_saved' => (bool) $plan->has_fixed_assets,
                ],
                'fixed_assets_per_employee' => [
                    'is_saved' => (bool) ($plan->has_fixed_assets_per_employee ?? false),
                ],
                'opening_balance' => [
                    'is_saved' => (bool) $plan->has_opening_balance,
                ],
                // optional step: the income statement of the 12 months before the plan (master plan's own)
                'prior_income_statement' => [
                    'is_saved' => \Illuminate\Support\Facades\DB::table('plan_prior_income_statements')
                        ->where('plan_id', $masterPlanId)->exists(),
                ],
                'results' => [
                    'is_saved' => false,
                ],
                'bu_pl' => [
                    'is_saved' => false,
                ],
            ],
        ];
    }

    /**
     * Walk up parent_plan_id chain to find the root master plan ID.
     * For a master plan returns its own ID.
     * For Modified Q1/Q2/Q3 returns the master plan ID.
     */
    protected function resolveMasterPlanId(FinancialAnnualPlan $plan): int
    {
        $current = $plan;
        while ($current->parent_plan_id !== null) {
            $current = FinancialAnnualPlan::find($current->parent_plan_id);
            if (!$current) break;
        }
        return $current ? $current->id : $plan->id;
    }

    /**
     * Builds the salesItems array for PlanNav.vue — mode-aware.
     *
     * by_customer → one item per real customer + one per new-customer slot
     * by_service  → one item per selected service item
     */
    protected function buildSalesNavItems(Company $company, FinancialAnnualPlan $plan): array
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

            $stage         = $this->resolveStage($plan);
            $forecastModel = $this->forecastModel($stage);

            foreach ($customerGroups as $customerId => $rows) {
                $customerName = $rows->first()->customer?->customer_name ?? "Customer {$customerId}";
                $hasForecast  = $forecastModel::where('plan_id', $plan->id)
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
                $items[] = [
                    'key'     => "sales_slot_{$slot}",
                    'label'   => "New Customer {$slot}",
                    'href'    => "{$base}/projection/new-customer/{$slot}",
                    'is_done' => $this->hasNewCustomerSlotProjection($plan->id, $slot),
                ];
            }

            return $items;
        }

        // by_service mode
        return PlanSelectedServiceItem::where('plan_id', $plan->id)
            ->with('serviceItem')
            ->orderBy('sort_order')
            ->get()
            ->map(fn($row) => [
                'key'     => "sales_service_{$row->service_item_id}",
                'label'   => $row->serviceItem?->item_name ?? "Item {$row->service_item_id}",
                'href'    => "{$base}/projection/service-item/{$row->service_item_id}",
                'is_done' => $this->hasProjection($plan->id, null, $row->service_item_id),
            ])
            ->values()
            ->toArray();
    }

    // ─────────────────────────────────────────────────────────────────
    // CASCADE DELETE HELPERS (used by FinancialAnnualPlanController::update)
    // ─────────────────────────────────────────────────────────────────

    /**
     * Delete ALL data for one service item in a by_service plan.
     */
    protected function deleteServiceItemData(int $planId, int $serviceItemId): void
    {
        PlanSelectedServiceItem::where('plan_id', $planId)
            ->where('service_item_id', $serviceItemId)
            ->delete();

        foreach (['plan_master_forecasts', 'plan_q1_forecasts', 'plan_q2_forecasts', 'plan_q3_forecasts'] as $table) {
            DB::table($table)
                ->where('plan_id', $planId)
                ->whereNull('customer_id')
                ->where('service_item_id', $serviceItemId)
                ->delete();
        }

        DB::table('plan_collection_terms')
            ->where('plan_id', $planId)
            ->whereNull('customer_id')
            ->where('service_item_id', $serviceItemId)
            ->delete();

        DB::table('plan_actuals')
            ->where('plan_id', $planId)
            ->whereNull('customer_id')
            ->where('service_item_id', $serviceItemId)
            ->delete();
    }

    /**
     * Delete ALL data for an entire customer in a by_customer plan.
     */
    protected function deleteCustomerData(int $planId, int $customerId): void
    {
        PlanSelectedCustomer::where('plan_id', $planId)
            ->where('customer_id', $customerId)
            ->delete();

        foreach (['plan_master_forecasts', 'plan_q1_forecasts', 'plan_q2_forecasts', 'plan_q3_forecasts'] as $table) {
            DB::table($table)
                ->where('plan_id', $planId)
                ->where('customer_id', $customerId)
                ->delete();
        }

        DB::table('plan_collection_terms')
            ->where('plan_id', $planId)
            ->where('customer_id', $customerId)
            ->delete();

        DB::table('plan_customer_direct_expenses')
            ->where('plan_id', $planId)
            ->where('customer_id', $customerId)
            ->delete();

        DB::table('plan_actuals')
            ->where('plan_id', $planId)
            ->where('customer_id', $customerId)
            ->delete();
    }

    /**
     * Delete data for ONE service of an existing customer.
     */
    protected function deleteCustomerServiceData(int $planId, int $customerId, int $serviceItemId): void
    {
        PlanSelectedCustomer::where('plan_id', $planId)
            ->where('customer_id', $customerId)
            ->where('service_item_id', $serviceItemId)
            ->delete();

        foreach (['plan_master_forecasts', 'plan_q1_forecasts', 'plan_q2_forecasts', 'plan_q3_forecasts'] as $table) {
            DB::table($table)
                ->where('plan_id', $planId)
                ->where('customer_id', $customerId)
                ->where('service_item_id', $serviceItemId)
                ->delete();
        }

        DB::table('plan_collection_terms')
            ->where('plan_id', $planId)
            ->where('customer_id', $customerId)
            ->where('service_item_id', $serviceItemId)
            ->delete();

        // Direct expenses belong to the customer and list the services they apply to
        // (applied_service_ids). Take this service off each list; an expense left with
        // no service at all is removed.
        $expenses = DB::table('plan_customer_direct_expenses')
            ->where('plan_id', $planId)
            ->where('customer_id', $customerId)
            ->get(['id', 'applied_service_ids']);

        foreach ($expenses as $exp) {
            $ids = json_decode((string) $exp->applied_service_ids, true);
            if (!is_array($ids) || !in_array($serviceItemId, array_map('intval', $ids), true)) {
                continue;
            }
            $remaining = array_values(array_filter($ids, fn($v) => (int) $v !== $serviceItemId));
            if (empty($remaining)) {
                DB::table('plan_customer_direct_expenses')->where('id', $exp->id)->delete();
            } else {
                DB::table('plan_customer_direct_expenses')->where('id', $exp->id)
                    ->update(['applied_service_ids' => json_encode($remaining), 'updated_at' => now()]);
            }
        }

        DB::table('plan_actuals')
            ->where('plan_id', $planId)
            ->where('customer_id', $customerId)
            ->where('service_item_id', $serviceItemId)
            ->delete();
    }

    // ─────────────────────────────────────────────────────────────────
    // CALCULATION ENGINES
    // Used by PlanProjectionController for both customer + service modes
    // ─────────────────────────────────────────────────────────────────

    protected function buildCalculationResult(
        array $serviceItems,
        array $services,
        array $directExpenses,
        FinancialAnnualPlan $plan
    ): array {
        $months = 12;

        $revenueByService = [];
        $totalRevenue     = array_fill(0, $months, 0.0);
        $totalVat         = array_fill(0, $months, 0.0);
        $totalWht         = array_fill(0, $months, 0.0);

        foreach ($serviceItems as $svc) {
            $sid     = $svc['service_item_id'];
            $svcData = $services[$sid] ?? null;
            if (!$svcData) continue;

            $contractType  = $svcData['contract_type'] ?? 'retainer';
            $src           = $contractType === 'retainer'
                ? ($svcData['retainer']       ?? [])
                : ($svcData['upon_completion'] ?? []);

            $monthlyValues = $src['monthly_values'] ?? array_fill(0, $months, 0);
            $vatPct        = (float) ($src['vat_pct']         ?? 0);
            $whtPct        = (float) ($src['withholding_pct'] ?? 0);

            $revRow = [];
            $vatRow = [];
            $whtRow = [];

            for ($mi = 0; $mi < $months; $mi++) {
                $rev = (float) ($monthlyValues[$mi] ?? 0);
                $vat = round($rev * $vatPct / 100, 2);
                $wht = round($rev * $whtPct / 100, 2);

                $revRow[] = $rev;
                $vatRow[] = $vat;
                $whtRow[] = $wht;

                $totalRevenue[$mi] += $rev;
                $totalVat[$mi]     += $vat;
                $totalWht[$mi]     += $wht;
            }

            $revenueByService[] = [
                'service_item_id'   => $sid,
                'service_item_name' => $svc['service_item_name'],
                'revenue'           => $revRow,
                'vat'               => $vatRow,
                'wht'               => $whtRow,
                'vat_pct'           => $vatPct,
                'wht_pct'           => $whtPct,
            ];
        }

        $netDues = array_fill(0, $months, 0.0);
        for ($mi = 0; $mi < $months; $mi++) {
            $netDues[$mi] = round($totalRevenue[$mi] + $totalVat[$mi] - $totalWht[$mi], 2);
        }

        $expenseRows   = [];
        $totalExpenses = array_fill(0, $months, 0.0);

        foreach ($directExpenses as $exp) {
            $expMonthly = array_fill(0, $months, 0.0);

            if (($exp['expense_type'] ?? 'fixed') === 'percentage') {
                $applicable = !empty($exp['applied_service_ids'])
                    ? array_filter($revenueByService, fn($r) => in_array($r['service_item_id'], $exp['applied_service_ids']))
                    : $revenueByService;

                for ($mi = 0; $mi < $months; $mi++) {
                    $base = 0;
                    foreach ($applicable as $r) {
                        $base += $r['revenue'][$mi] ?? 0;
                    }
                    $expMonthly[$mi] = round($base * (float)($exp['rate_pct'] ?? 0) / 100, 2);
                }
            } else {
                $vals = $exp['monthly_values'] ?? array_fill(0, $months, 0);
                for ($mi = 0; $mi < $months; $mi++) {
                    $expMonthly[$mi] = (float) ($vals[$mi] ?? 0);
                }
            }

            for ($mi = 0; $mi < $months; $mi++) {
                $totalExpenses[$mi] += $expMonthly[$mi];
            }

            $expenseRows[] = [
                'expense_name' => $exp['expense_name'] ?? '—',
                'expense_type' => $exp['expense_type'] ?? 'fixed',
                'monthly'      => $expMonthly,
                'annual'       => array_sum($expMonthly),
            ];
        }

        $grossProfit = array_fill(0, $months, 0.0);
        for ($mi = 0; $mi < $months; $mi++) {
            $grossProfit[$mi] = round($totalRevenue[$mi] - $totalExpenses[$mi], 2);
        }

        $endBalance = array_fill(0, $months, 0.0);
        $runningBal = 0.0;
        for ($mi = 0; $mi < $months; $mi++) {
            $runningBal      += $netDues[$mi];
            $endBalance[$mi]  = $runningBal;
        }

        return [
            'revenue_by_service' => $revenueByService,
            'total_revenue'      => $totalRevenue,
            'total_vat'          => $totalVat,
            'total_wht'          => $totalWht,
            'net_dues'           => $netDues,
            'expense_rows'       => $expenseRows,
            'total_expenses'     => $totalExpenses,
            'gross_profit'       => $grossProfit,
            'end_balance'        => $endBalance,
            'annual' => [
                'revenue'      => array_sum($totalRevenue),
                'vat'          => array_sum($totalVat),
                'wht'          => array_sum($totalWht),
                'net_dues'     => array_sum($netDues),
                'expenses'     => array_sum($totalExpenses),
                'gross_profit' => array_sum($grossProfit),
            ],
        ];
    }

    protected function buildServiceItemCalculationResult(
        \App\Models\ServiceItem $serviceItem,
        array $savedData,
        FinancialAnnualPlan $plan
    ): array {
        $months  = 12;
        $mode    = $savedData['projection_mode'] ?? 'delivery';
        $vatPct  = (float) ($savedData['vat_pct']         ?? 0);
        $whtPct  = (float) ($savedData['withholding_pct'] ?? 0);

        // monthly_revenue is always the authoritative revenue array regardless of mode.
        // In delivery mode  → Qty × Unit Price (computed in Vue, stored in JSON).
        // In contract mode  → sum of execution amounts per calendar month (computed in Vue, stored in JSON).
        $monthlyRevenue = $savedData['monthly_revenue'] ?? array_fill(0, $months, 0);

        $totalRevenue = array_fill(0, $months, 0.0);
        $totalVat     = array_fill(0, $months, 0.0);
        $totalWht     = array_fill(0, $months, 0.0);
        $netDues      = array_fill(0, $months, 0.0);
        $endBalance   = array_fill(0, $months, 0.0);

        for ($mi = 0; $mi < $months; $mi++) {
            $rev = (float) ($monthlyRevenue[$mi] ?? 0);
            $vat = round($rev * $vatPct / 100, 2);
            $wht = round($rev * $whtPct / 100, 2);

            $totalRevenue[$mi] = $rev;
            $totalVat[$mi]     = $vat;
            $totalWht[$mi]     = $wht;
            $netDues[$mi]      = round($rev + $vat - $wht, 2);
        }

        $running = 0.0;
        for ($mi = 0; $mi < $months; $mi++) {
            $running        += $netDues[$mi];
            $endBalance[$mi] = $running;
        }

        // ── Build mode-specific fields for the result ─────────────────
        if ($mode === 'contract') {
            $contractCounts   = $savedData['contract_counts']   ?? array_fill(0, $months, 0);
            $contractValues   = $savedData['contract_values']   ?? array_fill(0, $months, 0);
            $execDuration     = (int) ($savedData['contract_execution_duration'] ?? 1);
            $execRates        = $savedData['contract_execution_rates'] ?? [];

            $modeFields = [
                'projection_mode'              => 'contract',
                'contract_counts'              => array_map('floatval', $contractCounts),
                'contract_values'              => array_map('floatval', $contractValues),
                'contract_execution_duration'  => $execDuration,
                'contract_execution_rates'     => $execRates,
                // annual helpers
                'annual_contract_count'        => array_sum(array_map('floatval', $contractCounts)),
                'annual_contract_value'        => (function () use ($contractCounts, $contractValues, $months) {
                    $total = 0.0;
                    for ($mi = 0; $mi < $months; $mi++) {
                        $total += (float)($contractCounts[$mi] ?? 0) * (float)($contractValues[$mi] ?? 0);
                    }
                    return $total;
                })(),
            ];
        } else {
            // delivery mode
            $unitPriceValues = $savedData['unit_price_values'] ?? array_fill(0, $months, 0);
            $quantityValues  = $savedData['quantity_values']   ?? array_fill(0, $months, 0);

            $modeFields = [
                'projection_mode'   => 'delivery',
                'unit_price_values' => array_map('floatval', $unitPriceValues),
                'quantity_values'   => array_map('floatval', $quantityValues),
                'annual_quantity'   => array_sum(array_map('floatval', $quantityValues)),
            ];
        }

        return array_merge([
            'service_item_name' => $serviceItem->item_name,
            'total_revenue'     => $totalRevenue,
            'total_vat'         => $totalVat,
            'total_wht'         => $totalWht,
            'net_dues'          => $netDues,
            'end_balance'       => $endBalance,
            'annual' => [
                'revenue'  => array_sum($totalRevenue),
                'vat'      => array_sum($totalVat),
                'wht'      => array_sum($totalWht),
                'net_dues' => array_sum($netDues),
            ],
        ], $modeFields);
    }
}