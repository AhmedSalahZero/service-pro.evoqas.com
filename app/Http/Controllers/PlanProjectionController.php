<?php

namespace App\Http\Controllers;

use App\Http\Concerns\PlanHelpers;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\FinancialAnnualPlan;
use App\Models\PlanCollectionTerm;
use App\Models\PlanCustomerDirectExpense;
use App\Models\PlanSelectedCustomer;
use App\Models\PlanSelectedServiceItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * PlanProjectionController
 *
 * Handles all Sales Projection pages and save/calculate endpoints:
 *
 *   customerProjection        GET  /{plan}/projection/customer/{customer}
 *   saveCustomerProjection    POST /{plan}/projection/customer/{customer}
 *   newCustomerProjection     GET  /{plan}/projection/new-customer/{slot}
 *   saveNewCustomerProjection POST /{plan}/projection/new-customer/{slot}
 *   serviceItemProjection     GET  /{plan}/projection/service-item/{serviceItem}
 *   saveServiceItemProjection POST /{plan}/projection/service-item/{serviceItem}
 *
 * All shared helpers live in PlanHelpers trait.
 * Calculation engines (buildCalculationResult, buildServiceItemCalculationResult)
 * also live in PlanHelpers trait.
 */
class PlanProjectionController extends Controller
{
    use PlanHelpers;

    // ─────────────────────────────────────────────────────────────────
    // CUSTOMER PROJECTION — GET
    // ─────────────────────────────────────────────────────────────────
    public function customerProjection(Company $company, FinancialAnnualPlan $plan, Customer $customer)
    {
        $this->authorizePlan($company, $plan);

        $selected = PlanSelectedCustomer::where('plan_id', $plan->id)
            ->where('customer_id', $customer->id)
            ->with('serviceItem.category')
            ->orderBy('sort_order')
            ->get();

        abort_if($selected->isEmpty(), 404, 'Customer not found in this plan.');

        $serviceItems = $selected->map(fn($r) => [
            'service_item_id'   => $r->service_item_id,
            'service_item_name' => $r->serviceItem?->item_name,
            'category_name'     => $r->serviceItem?->category?->category_name,
        ])->values();

        $stage        = $this->resolveStage($plan);
        $lockedMonths = $this->lockedMonthsForStage($stage);

        $forecastModel = $this->forecastModel($stage);
        $forecasts     = $forecastModel::where('plan_id', $plan->id)
            ->where('customer_id', $customer->id)
            ->get()
            ->keyBy('service_item_id');

        $collectionTerms = PlanCollectionTerm::where('plan_id', $plan->id)
            ->where('customer_id', $customer->id)
            ->get()
            ->keyBy('service_item_id');

        $directExpensesRaw = PlanCustomerDirectExpense::where('plan_id', $plan->id)
            ->where('customer_id', $customer->id)
            ->orderBy('sort_order')
            ->get();

        $directExpenses = $directExpensesRaw->map(fn($e) => [
            'expense_type'        => $e->expense_type,
            'expense_name'        => $e->expense_name,
            'expense_item_id'     => $e->expense_item_id ?? null,
            'applied_service_ids' => $e->applied_service_ids ?? [],
            'rate_pct'            => $e->rate_pct,
            'monthly_amount'      => $e->monthly_amount,
            'start_month'         => $e->start_month,
            'end_month'           => $e->end_month,
            'monthly_values'      => $e->monthly_values ?? array_fill(0, 12, 0),
            'payment_terms'       => $e->payment_terms  ?? ['preset' => 'cash', 'advance_pct' => 0, 'tranches' => [['pct' => 100, 'days' => 0]]],
        ]);

        $services = [];
        foreach ($serviceItems as $svc) {
            $sid      = $svc['service_item_id'];
            $forecast = $forecasts->get($sid);
            $terms    = $collectionTerms->get($sid);

            $services[$sid] = [
                'contract_type' => $forecast?->contract_type ?? 'retainer',
                'retainer' => [
                    'start_date'              => $forecast?->retainer_start_date?->format('Y-m-d'),
                    'end_date'                => $forecast?->retainer_end_date?->format('Y-m-d'),
                    'monthly_amount'          => $forecast ? (float) ($forecast->month1 ?? 0) : 0,
                    'vat_pct'                 => $forecast?->vat_pct ?? 0,
                    'withholding_pct'         => $forecast?->withholding_pct ?? 0,
                    'to_be_renewed'           => (bool) ($forecast?->to_be_renewed ?? false),
                    'renewal_duration_months' => $forecast?->renewal_duration_months ?? 12,
                    'renewal_increase_pct'    => $forecast?->renewal_increase_pct ?? 0,
                    'monthly_values'          => $forecast ? $this->extractMonthlyValues($forecast) : array_fill(0, 12, 0),
                ],
                'upon_completion' => [
                    'start_date'      => $forecast?->uc_start_date?->format('Y-m-d'),
                    'contract_amount' => $forecast?->uc_contract_amount ?? 0,
                    'vat_pct'         => $forecast?->vat_pct ?? 0,
                    'withholding_pct' => $forecast?->withholding_pct ?? 0,
                    'monthly_values'  => $forecast ? $this->extractMonthlyValues($forecast) : array_fill(0, 12, 0),
                ],
                'collection_terms' => [
                    'preset'      => $terms?->term_type ?? 'cash',
                    'advance_pct' => $terms?->advance_pct ?? 0,
                    'tranches'    => $terms?->custom_splits ?? [],
                ],
            ];
        }

        $expenseItems      = $this->loadExpenseItems($company);
        $calculationResult = $forecasts->isNotEmpty()
            ? $this->buildCalculationResult($serviceItems->toArray(), $services, $directExpenses->toArray(), $plan)
            : null;

        return Inertia::render('FinancialPlan/CustomerProjection', [
            'company' => $company->only('id', 'name', 'currency'),
            'plan'    => [
                'id'         => $plan->id,
                'name'       => $plan->name,
                'start_date' => $plan->start_date->format('Y-m-d'),
                'end_date'   => $plan->end_date->format('Y-m-d'),
                'stage'      => $stage,
                'currency'   => $plan->study_currency,
            ],
            'customer' => [
                'customer_id'     => $customer->id,
                'customer_name'   => $customer->customer_name,
                'business_sector' => $customer->business_sector,
                'service_items'   => $serviceItems,
            ],
            'savedData'         => ['services' => $services, 'direct_expenses' => $directExpenses],
            'lockedMonths'      => $lockedMonths,
            'expenseItems'      => $expenseItems,
            'calculationResult' => $calculationResult,
            'planNav'           => $this->buildPlanNav($company, $plan, 'sales_customer_' . $customer->id),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // CUSTOMER PROJECTION — POST (save + calculate)
    // ─────────────────────────────────────────────────────────────────
    public function saveCustomerProjection(Request $request, Company $company, FinancialAnnualPlan $plan, Customer $customer)
    {
        $this->authorizePlan($company, $plan);

        abort_unless(
            PlanSelectedCustomer::where('plan_id', $plan->id)->where('customer_id', $customer->id)->exists(),
            404
        );

        $stage         = $this->resolveStage($plan);
        $forecastModel = $this->forecastModel($stage);
        $lockedMonths  = $this->lockedMonthsForStage($stage);
        $services       = $request->input('services', []);
        $directExpenses = $request->input('direct_expenses', []);

        DB::transaction(function () use ($plan, $customer, $forecastModel, $lockedMonths, $services, $directExpenses) {

            foreach ($services as $serviceItemId => $data) {
                $contractType  = $data['contract_type'] ?? 'retainer';
                $src           = $contractType === 'retainer' ? ($data['retainer'] ?? []) : ($data['upon_completion'] ?? []);
                $monthlyValues = $src['monthly_values'] ?? array_fill(0, 12, 0);

                $existing = $forecastModel::where('plan_id', $plan->id)
                    ->where('customer_id', $customer->id)
                    ->where('service_item_id', $serviceItemId)
                    ->first();

                if ($existing) {
                    $existingValues = $this->extractMonthlyValues($existing);
                    foreach ($lockedMonths as $mi) {
                        $monthlyValues[$mi] = $existingValues[$mi] ?? 0;
                    }
                }

                $match = [
                    'plan_id'         => $plan->id,
                    'customer_id'     => $customer->id,
                    'service_item_id' => $serviceItemId,
                    'is_new_customer' => false,
                ];

                $fill = array_merge($match, [
                    'contract_type'           => $contractType,
                    'vat_pct'                 => $src['vat_pct']         ?? 0,
                    'withholding_pct'         => $src['withholding_pct'] ?? 0,
                    'retainer_start_date'     => $contractType === 'retainer' ? ($src['start_date']              ?? null) : null,
                    'retainer_end_date'       => $contractType === 'retainer' ? ($src['end_date']                ?? null) : null,
                    'to_be_renewed'           => $contractType === 'retainer' ? (bool)($src['to_be_renewed']     ?? false) : false,
                    'renewal_duration_months' => $contractType === 'retainer' ? ($src['renewal_duration_months'] ?? 12)   : null,
                    'renewal_increase_pct'    => $contractType === 'retainer' ? ($src['renewal_increase_pct']   ?? 0)    : null,
                    'uc_start_date'           => $contractType === 'upon_completion' ? ($src['start_date']      ?? null) : null,
                    'uc_contract_amount'      => $contractType === 'upon_completion' ? ($src['contract_amount'] ?? 0)    : null,
                ]);

                for ($m = 1; $m <= 12; $m++) {
                    $fill["month{$m}"] = $monthlyValues[$m - 1] ?? 0;
                }

                $forecastModel::updateOrCreate($match, $fill);

                $terms = $data['collection_terms'] ?? [];
                PlanCollectionTerm::updateOrCreate(
                    [
                        'plan_id'         => $plan->id,
                        'customer_id'     => $customer->id,
                        'service_item_id' => $serviceItemId,
                        'is_new_customer' => false,
                    ],
                    [
                        'term_type'     => $terms['preset']      ?? 'cash',
                        'advance_pct'   => $terms['advance_pct'] ?? 0,
                        'custom_splits' => $terms['tranches']    ?? [],
                    ]
                );
            }

            PlanCustomerDirectExpense::where('plan_id', $plan->id)->where('customer_id', $customer->id)->delete();

            foreach (array_values($directExpenses) as $idx => $exp) {
                PlanCustomerDirectExpense::create([
                    'plan_id'             => $plan->id,
                    'customer_id'         => $customer->id,
                    'sort_order'          => $idx,
                    'expense_type'        => $exp['expense_type']        ?? 'fixed',
                    'expense_name'        => $exp['expense_name']        ?? '',
                    'expense_item_id'     => $exp['expense_item_id']     ?? null,
                    'applied_service_ids' => $exp['applied_service_ids'] ?? [],
                    'rate_pct'            => $exp['rate_pct']            ?? 0,
                    'monthly_amount'      => $exp['monthly_amount']      ?? 0,
                    'start_month'         => $exp['start_month']         ?? null,
                    'end_month'           => $exp['end_month']           ?? null,
                    'monthly_values'      => $exp['monthly_values']      ?? array_fill(0, 12, 0),
                    'payment_terms'       => $exp['payment_terms']       ?? [],
                ]);
            }

            $this->refreshSalesProjectionFlag($plan);
        });

        $serviceItemsForCalc = PlanSelectedCustomer::where('plan_id', $plan->id)
            ->where('customer_id', $customer->id)
            ->with('serviceItem')->orderBy('sort_order')->get()
            ->map(fn($r) => ['service_item_id' => $r->service_item_id, 'service_item_name' => $r->serviceItem?->item_name])
            ->toArray();

        $calculationResult = $this->buildCalculationResult($serviceItemsForCalc, $services, $directExpenses, $plan);

        return response()->json(['success' => true, 'calculationResult' => $calculationResult]);
    }

    // ─────────────────────────────────────────────────────────────────
    // NEW CUSTOMER PROJECTION — GET
    // ─────────────────────────────────────────────────────────────────
    public function newCustomerProjection(Company $company, FinancialAnnualPlan $plan, int $slot)
    {
        $this->authorizePlan($company, $plan);

        abort_if($slot < 1 || $slot > $plan->new_customer_count, 404, 'New customer slot out of range.');

        $selected = PlanSelectedCustomer::where('plan_id', $plan->id)
            ->where('is_new_customer', true)
            ->with('serviceItem.category')->orderBy('sort_order')->get();

        abort_if($selected->isEmpty(), 404, 'No service items assigned to new customers in this plan.');

        $serviceItems = $selected->map(fn($r) => [
            'service_item_id'   => $r->service_item_id,
            'service_item_name' => $r->serviceItem?->item_name,
            'category_name'     => $r->serviceItem?->category?->category_name,
        ])->values();

        $stage        = $this->resolveStage($plan);
        $lockedMonths = $this->lockedMonthsForStage($stage);

        $forecastModel   = $this->forecastModel($stage);
        $forecasts       = $forecastModel::where('plan_id', $plan->id)
            ->where('is_new_customer', true)->where('new_customer_slot', $slot)
            ->get()->keyBy('service_item_id');

        $collectionTerms = PlanCollectionTerm::where('plan_id', $plan->id)
            ->where('is_new_customer', true)->where('new_customer_slot', $slot)
            ->get()->keyBy('service_item_id');

        $directExpensesRaw = PlanCustomerDirectExpense::where('plan_id', $plan->id)
            ->whereNull('customer_id')->where('new_customer_slot', $slot)
            ->orderBy('sort_order')->get();

        $directExpenses = $directExpensesRaw->map(fn($e) => [
            'expense_type'        => $e->expense_type,
            'expense_name'        => $e->expense_name,
            'expense_item_id'     => $e->expense_item_id ?? null,
            'applied_service_ids' => $e->applied_service_ids ?? [],
            'rate_pct'            => $e->rate_pct,
            'monthly_amount'      => $e->monthly_amount,
            'start_month'         => $e->start_month,
            'end_month'           => $e->end_month,
            'monthly_values'      => $e->monthly_values ?? array_fill(0, 12, 0),
            'payment_terms'       => $e->payment_terms  ?? ['preset' => 'cash', 'advance_pct' => 0, 'tranches' => [['pct' => 100, 'days' => 0]]],
        ]);

        $services = [];
        foreach ($serviceItems as $svc) {
            $sid      = $svc['service_item_id'];
            $forecast = $forecasts->get($sid);
            $terms    = $collectionTerms->get($sid);

            $services[$sid] = [
                'contract_type' => $forecast?->contract_type ?? 'retainer',
                'retainer' => [
                    'start_date'              => $forecast?->retainer_start_date?->format('Y-m-d'),
                    'end_date'                => $forecast?->retainer_end_date?->format('Y-m-d'),
                    'monthly_amount'          => $forecast ? (float) ($forecast->month1 ?? 0) : 0,
                    'vat_pct'                 => $forecast?->vat_pct ?? 0,
                    'withholding_pct'         => $forecast?->withholding_pct ?? 0,
                    'to_be_renewed'           => (bool) ($forecast?->to_be_renewed ?? false),
                    'renewal_duration_months' => $forecast?->renewal_duration_months ?? 12,
                    'renewal_increase_pct'    => $forecast?->renewal_increase_pct ?? 0,
                    'monthly_values'          => $forecast ? $this->extractMonthlyValues($forecast) : array_fill(0, 12, 0),
                ],
                'upon_completion' => [
                    'start_date'      => $forecast?->uc_start_date?->format('Y-m-d'),
                    'contract_amount' => $forecast?->uc_contract_amount ?? 0,
                    'vat_pct'         => $forecast?->vat_pct ?? 0,
                    'withholding_pct' => $forecast?->withholding_pct ?? 0,
                    'monthly_values'  => $forecast ? $this->extractMonthlyValues($forecast) : array_fill(0, 12, 0),
                ],
                'collection_terms' => [
                    'preset'      => $terms?->term_type ?? 'cash',
                    'advance_pct' => $terms?->advance_pct ?? 0,
                    'tranches'    => $terms?->custom_splits ?? [],
                ],
            ];
        }

        $calculationResult = $forecasts->isNotEmpty()
            ? $this->buildCalculationResult($serviceItems->toArray(), $services, $directExpenses->toArray(), $plan)
            : null;

        $prevSlot = $slot > 1 ? $slot - 1 : null;
        $nextSlot = $slot < $plan->new_customer_count ? $slot + 1 : null;

        return Inertia::render('FinancialPlan/CustomerProjection', [
            'company' => $company->only('id', 'name', 'currency'),
            'plan'    => [
                'id'         => $plan->id,
                'name'       => $plan->name,
                'start_date' => $plan->start_date->format('Y-m-d'),
                'end_date'   => $plan->end_date->format('Y-m-d'),
                'stage'      => $stage,
                'currency'   => $plan->study_currency,
            ],
            'customer' => [
                'customer_id'     => null,
                'customer_name'   => "New Customer {$slot}",
                'business_sector' => null,
                'is_new_customer' => true,
                'slot'            => $slot,
                'service_items'   => $serviceItems,
            ],
            'savedData'         => ['services' => $services, 'direct_expenses' => $directExpenses],
            'lockedMonths'      => $lockedMonths,
            'expenseItems'      => $this->loadExpenseItems($company),
            'calculationResult' => $calculationResult,
            'prevSlot'          => $prevSlot,
            'nextSlot'          => $nextSlot,
            'planNav'           => $this->buildPlanNav($company, $plan, 'sales_slot_' . $slot),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // NEW CUSTOMER PROJECTION — POST (save + calculate)
    // ─────────────────────────────────────────────────────────────────
    public function saveNewCustomerProjection(Request $request, Company $company, FinancialAnnualPlan $plan, int $slot)
    {
        $this->authorizePlan($company, $plan);

        abort_if($slot < 1 || $slot > $plan->new_customer_count, 404, 'New customer slot out of range.');

        $stage         = $this->resolveStage($plan);
        $forecastModel = $this->forecastModel($stage);
        $lockedMonths  = $this->lockedMonthsForStage($stage);
        $services       = $request->input('services', []);
        $directExpenses = $request->input('direct_expenses', []);

        DB::transaction(function () use ($plan, $slot, $forecastModel, $lockedMonths, $services, $directExpenses) {

            foreach ($services as $serviceItemId => $data) {
                $contractType  = $data['contract_type'] ?? 'retainer';
                $src           = $contractType === 'retainer' ? ($data['retainer'] ?? []) : ($data['upon_completion'] ?? []);
                $monthlyValues = $src['monthly_values'] ?? array_fill(0, 12, 0);

                $existing = $forecastModel::where('plan_id', $plan->id)
                    ->where('is_new_customer', true)->where('new_customer_slot', $slot)
                    ->where('service_item_id', $serviceItemId)->first();

                if ($existing) {
                    $existingValues = $this->extractMonthlyValues($existing);
                    foreach ($lockedMonths as $mi) {
                        $monthlyValues[$mi] = $existingValues[$mi] ?? 0;
                    }
                }

                $match = [
                    'plan_id'           => $plan->id,
                    'customer_id'       => null,
                    'service_item_id'   => $serviceItemId,
                    'is_new_customer'   => true,
                    'new_customer_slot' => $slot,
                ];

                $fill = array_merge($match, [
                    'contract_type'           => $contractType,
                    'vat_pct'                 => $src['vat_pct']         ?? 0,
                    'withholding_pct'         => $src['withholding_pct'] ?? 0,
                    'retainer_start_date'     => $contractType === 'retainer' ? ($src['start_date']              ?? null) : null,
                    'retainer_end_date'       => $contractType === 'retainer' ? ($src['end_date']                ?? null) : null,
                    'to_be_renewed'           => $contractType === 'retainer' ? (bool)($src['to_be_renewed']     ?? false) : false,
                    'renewal_duration_months' => $contractType === 'retainer' ? ($src['renewal_duration_months'] ?? 12)   : null,
                    'renewal_increase_pct'    => $contractType === 'retainer' ? ($src['renewal_increase_pct']   ?? 0)    : null,
                    'uc_start_date'           => $contractType === 'upon_completion' ? ($src['start_date']      ?? null) : null,
                    'uc_contract_amount'      => $contractType === 'upon_completion' ? ($src['contract_amount'] ?? 0)    : null,
                ]);

                for ($m = 1; $m <= 12; $m++) {
                    $fill["month{$m}"] = $monthlyValues[$m - 1] ?? 0;
                }

                $forecastModel::updateOrCreate($match, $fill);

                $terms = $data['collection_terms'] ?? [];
                PlanCollectionTerm::updateOrCreate(
                    [
                        'plan_id'           => $plan->id,
                        'customer_id'       => null,
                        'service_item_id'   => $serviceItemId,
                        'is_new_customer'   => true,
                        'new_customer_slot' => $slot,
                    ],
                    [
                        'term_type'     => $terms['preset']      ?? 'cash',
                        'advance_pct'   => $terms['advance_pct'] ?? 0,
                        'custom_splits' => $terms['tranches']    ?? [],
                    ]
                );
            }

            PlanCustomerDirectExpense::where('plan_id', $plan->id)->whereNull('customer_id')->where('new_customer_slot', $slot)->delete();

            foreach (array_values($directExpenses) as $idx => $exp) {
                PlanCustomerDirectExpense::create([
                    'plan_id'             => $plan->id,
                    'customer_id'         => null,
                    'new_customer_slot'   => $slot,
                    'sort_order'          => $idx,
                    'expense_type'        => $exp['expense_type']        ?? 'fixed',
                    'expense_name'        => $exp['expense_name']        ?? '',
                    'expense_item_id'     => $exp['expense_item_id']     ?? null,
                    'applied_service_ids' => $exp['applied_service_ids'] ?? [],
                    'rate_pct'            => $exp['rate_pct']            ?? 0,
                    'monthly_amount'      => $exp['monthly_amount']      ?? 0,
                    'start_month'         => $exp['start_month']         ?? null,
                    'end_month'           => $exp['end_month']           ?? null,
                    'monthly_values'      => $exp['monthly_values']      ?? array_fill(0, 12, 0),
                    'payment_terms'       => $exp['payment_terms']       ?? [],
                ]);
            }

            $this->refreshSalesProjectionFlag($plan);
        });

        $serviceItemsForCalc = PlanSelectedCustomer::where('plan_id', $plan->id)
            ->where('is_new_customer', true)->with('serviceItem')->orderBy('sort_order')->get()
            ->map(fn($r) => ['service_item_id' => $r->service_item_id, 'service_item_name' => $r->serviceItem?->item_name])
            ->toArray();

        $calculationResult = $this->buildCalculationResult($serviceItemsForCalc, $services, $directExpenses, $plan);

        return response()->json(['success' => true, 'calculationResult' => $calculationResult]);
    }

    // ─────────────────────────────────────────────────────────────────
    // SERVICE ITEM PROJECTION — GET
    // ─────────────────────────────────────────────────────────────────
    public function serviceItemProjection(Company $company, FinancialAnnualPlan $plan, \App\Models\ServiceItem $serviceItem)
    {
        $this->authorizePlan($company, $plan);

        abort_unless(
            PlanSelectedServiceItem::where('plan_id', $plan->id)->where('service_item_id', $serviceItem->id)->exists(),
            404, 'Service item not found in this plan.'
        );

        $stage        = $this->resolveStage($plan);
        $lockedMonths = $this->lockedMonthsForStage($stage);

        $forecastModel  = $this->forecastModel($stage);
        $forecast       = $forecastModel::where('plan_id', $plan->id)
            ->where('service_item_id', $serviceItem->id)->whereNull('customer_id')->first();

        $collectionTerm = PlanCollectionTerm::where('plan_id', $plan->id)
            ->where('service_item_id', $serviceItem->id)->whereNull('customer_id')->first();

        // Resolve projection mode — stored in the forecast row's JSON column.
        // Defaults to 'delivery' so existing plans with no mode field keep working.
        $projectionMode = $forecast ? ($forecast->projection_mode ?? 'delivery') : 'delivery';

        // Base fields common to both modes
        $savedData = [
            'projection_mode'  => $projectionMode,
            'vat_pct'          => (float) ($forecast?->vat_pct ?? 0),
            'withholding_pct'  => (float) ($forecast?->withholding_pct ?? 0),
            'monthly_revenue'  => $forecast ? $this->extractMonthlyValues($forecast) : array_fill(0, 12, 0),
            'collection_terms' => [
                'preset'      => $collectionTerm?->term_type ?? 'cash',
                'advance_pct' => (float) ($collectionTerm?->advance_pct ?? 0),
                'tranches'    => $collectionTerm?->custom_splits ?? [],
            ],
        ];

        // Mode-specific fields
        if ($projectionMode === 'contract') {
            $savedData['contract_execution_duration'] = (int) ($forecast->contract_execution_duration ?? 1);
            $savedData['contract_counts']             = $forecast->contract_counts          ?? array_fill(0, 12, 0);
            $savedData['contract_values']             = $forecast->contract_values          ?? array_fill(0, 12, 0);
            $savedData['contract_execution_rates']    = $forecast->contract_execution_rates ?? (object) [];
        } else {
            $savedData['unit_price_values'] = $forecast ? ($forecast->unit_price_values ?? array_fill(0, 12, 0)) : array_fill(0, 12, 0);
            $savedData['quantity_values']   = $forecast ? ($forecast->quantity_values   ?? array_fill(0, 12, 0)) : array_fill(0, 12, 0);
        }

        $allItemIds   = PlanSelectedServiceItem::where('plan_id', $plan->id)->orderBy('sort_order')->pluck('service_item_id')->values();
        $currentIndex = $allItemIds->search($serviceItem->id);
        $nextItemId   = ($currentIndex !== false && $currentIndex < $allItemIds->count() - 1)
            ? $allItemIds[$currentIndex + 1]
            : null;

        return Inertia::render('FinancialPlan/ServiceItemProjection', [
            'company' => $company->only('id', 'name', 'currency'),
            'plan'    => [
                'id'         => $plan->id,
                'name'       => $plan->name,
                'start_date' => $plan->start_date->format('Y-m-d'),
                'end_date'   => $plan->end_date->format('Y-m-d'),
                'stage'      => $stage,
                'currency'   => $plan->study_currency,
            ],
            'serviceItem' => [
                'service_item_id'   => $serviceItem->id,
                'service_item_name' => $serviceItem->item_name,
                'category_name'     => $serviceItem->category?->category_name ?? null,
            ],
            'savedData'         => $savedData,
            'lockedMonths'      => $lockedMonths,
            'expenseItems'      => $this->loadExpenseItems($company),
            'nextServiceItemId' => $nextItemId,
            'planNav'           => $this->buildPlanNav($company, $plan, 'sales_service_' . $serviceItem->id),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // SERVICE ITEM PROJECTION — POST (save + calculate)
    // ─────────────────────────────────────────────────────────────────
    public function saveServiceItemProjection(Request $request, Company $company, FinancialAnnualPlan $plan, \App\Models\ServiceItem $serviceItem)
    {
        $this->authorizePlan($company, $plan);

        abort_unless(
            PlanSelectedServiceItem::where('plan_id', $plan->id)->where('service_item_id', $serviceItem->id)->exists(),
            404
        );

        // Only the two real methods are accepted. Before, any other text was
        // silently treated as "contract" and stored as the mode.
        $request->validate([
            'projection_mode'             => ['nullable', 'in:delivery,contract'],
            'contract_execution_duration' => ['nullable', 'integer', 'min:1', 'max:12'],
            'contract_counts'             => ['nullable', 'array'],
            'contract_counts.*'           => ['nullable', 'numeric', 'min:0'],
            'contract_values'             => ['nullable', 'array'],
            'contract_values.*'           => ['nullable', 'numeric', 'min:0'],
        ]);

        $stage           = $this->resolveStage($plan);
        $forecastModel   = $this->forecastModel($stage);
        $lockedMonths    = $this->lockedMonthsForStage($stage);
        $projectionMode  = $request->input('projection_mode') ?: 'delivery';
        $vatPct          = (float) $request->input('vat_pct', 0);
        $withholdingPct  = (float) $request->input('withholding_pct', 0);
        $collectionTerms = $request->input('collection_terms', []);

        // Fetch existing row once — used to preserve locked months in both modes
        $existing = $forecastModel::where('plan_id', $plan->id)
            ->where('service_item_id', $serviceItem->id)->whereNull('customer_id')->first();

        // ── DELIVERY MODE ─────────────────────────────────────────────
        if ($projectionMode === 'delivery') {

            $unitPriceValues = $request->input('unit_price_values', array_fill(0, 12, 0));
            $quantityValues  = $request->input('quantity_values',   array_fill(0, 12, 0));

            // Server-side revenue recompute (delivery = qty × price)
            $monthlyRevenue = array_fill(0, 12, 0.0);
            for ($mi = 0; $mi < 12; $mi++) {
                $monthlyRevenue[$mi] = round((float)($quantityValues[$mi] ?? 0) * (float)($unitPriceValues[$mi] ?? 0), 4);
            }

            // Preserve locked months from existing row
            if ($existing) {
                $existingRevenue = $this->extractMonthlyValues($existing);
                $existingQty     = $existing->quantity_values   ?? array_fill(0, 12, 0);
                $existingPrices  = $existing->unit_price_values ?? array_fill(0, 12, 0);
                foreach ($lockedMonths as $mi) {
                    $monthlyRevenue[$mi]  = $existingRevenue[$mi] ?? 0;
                    $quantityValues[$mi]  = $existingQty[$mi]     ?? 0;
                    $unitPriceValues[$mi] = $existingPrices[$mi]  ?? 0;
                }
            }

            DB::transaction(function () use (
                $plan, $serviceItem, $forecastModel,
                $projectionMode, $unitPriceValues, $vatPct, $withholdingPct,
                $quantityValues, $monthlyRevenue, $collectionTerms
            ) {
                $match = [
                    'plan_id'         => $plan->id,
                    'customer_id'     => null,
                    'service_item_id' => $serviceItem->id,
                    'is_new_customer' => false,
                ];

                $fill = array_merge($match, [
                    'projection_mode'  => $projectionMode,
                    'unit_price_values' => $unitPriceValues,
                    'quantity_values'   => $quantityValues,
                    'vat_pct'           => $vatPct,
                    'withholding_pct'   => $withholdingPct,
                    // Clear contract fields in case mode was switched
                    'contract_counts'             => null,
                    'contract_values'             => null,
                    'contract_execution_duration' => null,
                    'contract_execution_rates'    => null,
                ]);

                for ($m = 1; $m <= 12; $m++) {
                    $fill["month{$m}"] = $monthlyRevenue[$m - 1] ?? 0;
                }

                $forecastModel::updateOrCreate($match, $fill);

                PlanCollectionTerm::updateOrCreate(
                    [
                        'plan_id'         => $plan->id,
                        'customer_id'     => null,
                        'service_item_id' => $serviceItem->id,
                        'is_new_customer' => false,
                    ],
                    [
                        'term_type'     => $collectionTerms['preset']      ?? 'cash',
                        'advance_pct'   => $collectionTerms['advance_pct'] ?? 0,
                        'custom_splits' => $collectionTerms['tranches']    ?? [],
                    ]
                );

                $this->refreshServiceItemSalesFlag($plan, $forecastModel);
            });

        // ── CONTRACT MODE ─────────────────────────────────────────────
        } else {

            $contractCounts   = array_pad(array_values((array) $request->input('contract_counts', [])), 12, 0);
            $contractValues   = array_pad(array_values((array) $request->input('contract_values', [])), 12, 0);
            $execDuration     = max(1, (int) $request->input('contract_execution_duration', 1));
            $execRates        = (array) $request->input('contract_execution_rates', []);

            // Locked months (Modified plans): the signing months that are already
            // closed keep their saved counts, values and execution rates.
            if ($existing) {
                $existingCounts    = $existing->contract_counts ?? array_fill(0, 12, 0);
                $existingValues    = $existing->contract_values ?? array_fill(0, 12, 0);
                $existingExecRates = $existing->contract_execution_rates ?? [];
                foreach ($lockedMonths as $mi) {
                    $contractCounts[$mi] = $existingCounts[$mi] ?? 0;
                    $contractValues[$mi] = $existingValues[$mi] ?? 0;
                    $miStr = (string) $mi;
                    if (isset($existingExecRates[$miStr])) {
                        $execRates[$miStr] = $existingExecRates[$miStr];
                    }
                }
            }

            // The revenue is ALWAYS worked out here from counts x values x
            // execution rates. The figure the browser sends is ignored, so a
            // screen bug or an edited request cannot change revenue silently.
            $monthlyRevenue = $this->computeContractRevenue($contractCounts, $contractValues, $execDuration, $execRates);

            // Closed calendar months keep the revenue already saved.
            if ($existing) {
                $existingRevenue = $this->extractMonthlyValues($existing);
                foreach ($lockedMonths as $mi) {
                    $monthlyRevenue[$mi] = $existingRevenue[$mi] ?? 0;
                }
            }

            DB::transaction(function () use (
                $plan, $serviceItem, $forecastModel,
                $projectionMode, $vatPct, $withholdingPct,
                $contractCounts, $contractValues, $execDuration, $execRates,
                $monthlyRevenue, $collectionTerms
            ) {
                $match = [
                    'plan_id'         => $plan->id,
                    'customer_id'     => null,
                    'service_item_id' => $serviceItem->id,
                    'is_new_customer' => false,
                ];

                $fill = array_merge($match, [
                    'projection_mode'             => $projectionMode,
                    'vat_pct'                     => $vatPct,
                    'withholding_pct'             => $withholdingPct,
                    'contract_counts'             => $contractCounts,
                    'contract_values'             => $contractValues,
                    'contract_execution_duration' => $execDuration,
                    'contract_execution_rates'    => $execRates,
                    // Clear delivery fields in case mode was switched
                    'unit_price_values' => null,
                    'quantity_values'   => null,
                ]);

                for ($m = 1; $m <= 12; $m++) {
                    $fill["month{$m}"] = $monthlyRevenue[$m - 1] ?? 0;
                }

                $forecastModel::updateOrCreate($match, $fill);

                PlanCollectionTerm::updateOrCreate(
                    [
                        'plan_id'         => $plan->id,
                        'customer_id'     => null,
                        'service_item_id' => $serviceItem->id,
                        'is_new_customer' => false,
                    ],
                    [
                        'term_type'     => $collectionTerms['preset']      ?? 'cash',
                        'advance_pct'   => $collectionTerms['advance_pct'] ?? 0,
                        'custom_splits' => $collectionTerms['tranches']    ?? [],
                    ]
                );

                $this->refreshServiceItemSalesFlag($plan, $forecastModel);
            });
        }

        return response()->json(['success' => true]);
    }

    // ─────────────────────────────────────────────────────────────────
    // PRIVATE HELPER — contract-base revenue, worked out on the server
    //
    //   amount signed in month s  = contract count x contract value
    //   lands in month s + k      = amount x execution rate k / 100
    //   anything after December is dropped (no carry forward)
    // ─────────────────────────────────────────────────────────────────
    private function computeContractRevenue(array $counts, array $values, int $duration, array $rates): array
    {
        $revenue = array_fill(0, 12, 0.0);

        for ($signed = 0; $signed < 12; $signed++) {
            $count = (float) ($counts[$signed] ?? 0);
            if ($count <= 0) {
                continue;
            }

            $total     = $count * (float) ($values[$signed] ?? 0);
            $slotRates = $rates[(string) $signed] ?? $rates[$signed] ?? [];
            if (! is_array($slotRates)) {
                $slotRates = [];
            }

            for ($k = 0; $k < $duration; $k++) {
                $calendarMonth = $signed + $k;
                if ($calendarMonth >= 12) {
                    break;
                }
                $revenue[$calendarMonth] += round($total * (float) ($slotRates[$k] ?? 0) / 100, 2);
            }
        }

        return array_map(fn ($v) => round($v, 2), $revenue);
    }

    // ─────────────────────────────────────────────────────────────────
    // PRIVATE HELPER — update has_sales_projection flag for by_service plans
    // ─────────────────────────────────────────────────────────────────
    private function refreshServiceItemSalesFlag(FinancialAnnualPlan $plan, string $forecastModel): void
    {
        $totalItems   = PlanSelectedServiceItem::where('plan_id', $plan->id)->count();
        $plannedItems = $forecastModel::where('plan_id', $plan->id)->whereNull('customer_id')->count();

        if ($totalItems > 0 && $plannedItems >= $totalItems) {
            $plan->update(['has_sales_projection' => true]);
        }
    }

    // ─────────────────────────────────────────────────────────────────
    // PRIVATE HELPER — shared expense item loader
    // ─────────────────────────────────────────────────────────────────
    private function loadExpenseItems(Company $company): \Illuminate\Support\Collection
    {
        return ExpenseCategory::where('company_id', $company->id)
            ->with(['items' => fn($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get()
            ->map(fn($cat) => [
                'category_id'   => $cat->id,
                'category_name' => $cat->category_name,
                'cost_center'   => $cat->cost_center,
                'items'         => $cat->items->map(fn($i) => ['id' => $i->id, 'item_name' => $i->item_name]),
            ]);
    }
}