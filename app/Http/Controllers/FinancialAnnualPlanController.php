<?php

namespace App\Http\Controllers;

use App\Http\Concerns\PlanHelpers;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Models\ServiceCategory;
use App\Models\Customer;
use App\Models\PlanSelectedCustomer;
use App\Models\PlanSelectedServiceItem;
use App\Models\PlanMasterForecast;
use App\Models\PlanQ1Forecast;
use App\Models\PlanQ2Forecast;
use App\Models\PlanQ3Forecast;
use App\Models\PlanCollectionTerm;
use App\Models\PlanCustomerDirectExpense;
use App\Models\PlanActual;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * FinancialAnnualPlanController
 *
 * Handles plan lifecycle only:
 *   index              — list all plans for a company
 *   create             — show create form
 *   store              — save new plan + entity selections
 *   edit               — show edit form (pre-populated with current selections)
 *   update             — save plan changes + cascade delete removed entities
 *   destroy            — delete plan and all child data
 *   setActive          — mark one plan as the active dashboard plan
 *   createModifiedPlan — create a Modified Q1/Q2/Q3 plan from master
 *
 * All shared helpers live in PlanHelpers trait.
 * Projections live in PlanProjectionController.
 * Status pages live in PlanStatusController.
 */
class FinancialAnnualPlanController extends Controller
{
    use PlanHelpers;

    // ─────────────────────────────────────────────────────────────────
    // INDEX
    // ─────────────────────────────────────────────────────────────────
    public function index(Company $company)
    {
        $this->authorizeCompany($company);

        $plans = FinancialAnnualPlan::forCompany($company->id)
            ->with('creator')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn($p) => [
                'id'                   => $p->id,
                'name'                 => $p->name,
                'plan_basis'           => $p->plan_basis,
                'study_currency'       => $p->study_currency,
                'start_date'           => $p->start_date->format('Y-m-d'),
                'end_date'             => $p->end_date->format('Y-m-d'),
                'plan_year'            => $p->plan_year,
                'stage'                => $p->stage,
                'progress'             => $p->progress,
                'has_sales_projection' => $p->has_sales_projection,
                'has_manpower'         => $p->has_manpower,
                'has_expenses'         => $p->has_expenses,
                'has_fixed_assets'     => $p->has_fixed_assets,
                'has_opening_balance'  => $p->has_opening_balance,
                'has_actuals'          => $p->has_actuals,
                'is_active'            => (bool) $p->is_active,
                'created_by_name'      => $p->creator?->name ?? '—',
                'created_at'           => $p->created_at?->toIso8601String(),
                'updated_at'           => $p->updated_at?->toIso8601String(),
                // NEW — needed by Index.vue to show child rows
                'parent_plan_id'       => $p->parent_plan_id,
                'modified_stage'       => $p->modified_stage,
            ]);

        return Inertia::render('FinancialPlan/Index', [
            'company'   => $company->only('id', 'name', 'currency'),
            'plans'     => $plans,
            'readiness' => $this->getReadiness($company),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // CREATE
    // ─────────────────────────────────────────────────────────────────
    public function create(Company $company)
    {
        $this->authorizeCompany($company);

        return Inertia::render('FinancialPlan/Create', [
            'company'           => $company->only('id', 'name', 'currency', 'tax_type'),
            'serviceCategories' => $this->loadServiceCategories($company),
            'customers'         => $this->loadCustomers($company),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // STORE
    // ─────────────────────────────────────────────────────────────────
    public function store(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        // Customers and service items must belong to THIS company
        $ownCustomer = Rule::exists('customers', 'id')->where('company_id', $company->id);
        $ownService  = Rule::exists('service_items', 'id')->where('company_id', $company->id);

        $validated = $request->validate([
            'name'                  => 'required|string|max:255',
            'study_currency'        => 'required|string|max:10',
            'start_date'            => 'required|date_format:Y-m',
            'plan_basis'            => 'required|in:by_customer,by_service',
            'corporate_tax_rate'    => 'required|numeric|min:0|max:100',
            'salary_tax_rate'       => 'required|numeric|min:0|max:100',
            'social_insurance_rate' => 'required|numeric|min:0|max:100',

            'selected_customers'                      => 'exclude_if:plan_basis,by_service|required|array|min:1',
            'selected_customers.*.customer_id'        => ['exclude_if:plan_basis,by_service', 'required', $ownCustomer],
            'selected_customers.*.service_item_ids'   => 'exclude_if:plan_basis,by_service|required|array|min:1',
            'selected_customers.*.service_item_ids.*' => ['exclude_if:plan_basis,by_service', 'required', $ownService],
            'new_customer_count'                      => 'nullable|integer|min:0|max:999',
            'new_customer_service_item_ids'           => 'nullable|array',
            'new_customer_service_item_ids.*'         => [$ownService],

            'selected_service_items'   => 'exclude_if:plan_basis,by_customer|required|array|min:1',
            'selected_service_items.*' => ['exclude_if:plan_basis,by_customer', $ownService],
        ]);

        $plan = DB::transaction(function () use ($validated, $company) {
            $startDate = \Carbon\Carbon::createFromFormat('Y-m', $validated['start_date'])->startOfMonth();
            $endDate   = $startDate->copy()->addMonths(11)->endOfMonth();

            $plan = FinancialAnnualPlan::create([
                'company_id'            => $company->id,
                'created_by'            => auth()->id(),
                'name'                  => $validated['name'],
                'study_currency'        => $validated['study_currency'],
                'start_date'            => $startDate,
                'end_date'              => $endDate,
                'plan_basis'            => $validated['plan_basis'],
                'new_customer_count'    => $validated['new_customer_count'] ?? 0,
                'corporate_tax_rate'    => $validated['corporate_tax_rate'],
                'salary_tax_rate'       => $validated['salary_tax_rate'],
                'social_insurance_rate' => $validated['social_insurance_rate'],
            ]);

            if ($validated['plan_basis'] === 'by_customer') {
                $sortOrder = 0;
                foreach ($validated['selected_customers'] as $customerEntry) {
                    foreach ($customerEntry['service_item_ids'] as $serviceItemId) {
                        PlanSelectedCustomer::create([
                            'plan_id'         => $plan->id,
                            'customer_id'     => $customerEntry['customer_id'],
                            'service_item_id' => $serviceItemId,
                            'sort_order'      => $sortOrder++,
                        ]);
                    }
                }
                if (!empty($validated['new_customer_service_item_ids'])) {
                    foreach ($validated['new_customer_service_item_ids'] as $serviceItemId) {
                        PlanSelectedCustomer::create([
                            'plan_id'         => $plan->id,
                            'customer_id'     => null,
                            'service_item_id' => $serviceItemId,
                            'sort_order'      => $sortOrder++,
                            'is_new_customer' => true,
                        ]);
                    }
                }
            } else {
                foreach ($validated['selected_service_items'] as $idx => $itemId) {
                    PlanSelectedServiceItem::create([
                        'plan_id'         => $plan->id,
                        'service_item_id' => $itemId,
                        'sort_order'      => $idx,
                    ]);
                }
            }

            return $plan;
        });

        if ($validated['plan_basis'] === 'by_customer') {
            return redirect()->route('company.plans.customers.status', [
                'company' => $company->id,
                'plan'    => $plan->id,
            ]);
        }

        return redirect()->route('company.plans.service-items.status', [
            'company' => $company->id,
            'plan'    => $plan->id,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // EDIT
    // ─────────────────────────────────────────────────────────────────
    public function edit(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        // ── Current entity selections (pre-populate form) ──────────────
        if ($plan->plan_basis === 'by_service') {
            $selectedServiceItems      = PlanSelectedServiceItem::where('plan_id', $plan->id)
                ->orderBy('sort_order')->pluck('service_item_id')->toArray();
            $selectedCustomers         = [];
            $newCustomerServiceItemIds = [];
        } else {
            $selectedServiceItems = [];

            $rows    = PlanSelectedCustomer::where('plan_id', $plan->id)
                ->whereNotNull('customer_id')->where('is_new_customer', false)
                ->orderBy('sort_order')->get();
            $grouped = [];
            foreach ($rows as $row) {
                $cid = $row->customer_id;
                if (!isset($grouped[$cid])) {
                    $grouped[$cid] = ['customer_id' => $cid, 'service_item_ids' => []];
                }
                $grouped[$cid]['service_item_ids'][] = $row->service_item_id;
            }
            $selectedCustomers = array_values($grouped);

            $newCustomerServiceItemIds = PlanSelectedCustomer::where('plan_id', $plan->id)
                ->where('is_new_customer', true)->pluck('service_item_id')->toArray();
        }

        // ── Which entities already have projection data (for red warning dots) ──
        $hasProjectionMap = [];
        if ($plan->plan_basis === 'by_service') {
            foreach (
                PlanMasterForecast::where('plan_id', $plan->id)
                    ->whereNull('customer_id')->pluck('service_item_id')->unique()
                as $id
            ) {
                $hasProjectionMap[(string) $id] = true;
            }
        } else {
            foreach (
                PlanMasterForecast::where('plan_id', $plan->id)
                    ->whereNotNull('customer_id')->where('is_new_customer', false)
                    ->select('customer_id', 'service_item_id')->distinct()->get()
                as $pair
            ) {
                $hasProjectionMap["{$pair->customer_id}_{$pair->service_item_id}"] = true;
            }
        }

        return Inertia::render('FinancialPlan/Create', [
            'company'           => $company->only('id', 'name', 'currency', 'tax_type'),
            'serviceCategories' => $this->loadServiceCategories($company),
            'customers'         => $this->loadCustomers($company),
            'plan'              => [
                'id'                            => $plan->id,
                'name'                          => $plan->name,
                'study_currency'                => $plan->study_currency,
                'start_date'                    => $plan->start_date->format('Y-m'),
                'end_date'                      => $plan->end_date->format('Y-m-d'),
                'plan_basis'                    => $plan->plan_basis,
                'new_customer_count'            => $plan->new_customer_count,
                'corporate_tax_rate'            => $plan->corporate_tax_rate,
                'salary_tax_rate'               => $plan->salary_tax_rate,
                'social_insurance_rate'         => $plan->social_insurance_rate,
                'has_expenses'                  => (bool) $plan->has_expenses,
                'selected_service_items'        => $selectedServiceItems,
                'selected_customers'            => $selectedCustomers,
                'new_customer_service_item_ids' => $newCustomerServiceItemIds,
            ],
            'hasProjectionMap'  => $hasProjectionMap,
            'planNav'           => $this->buildPlanNav($company, $plan, 'setup'),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // UPDATE
    // ─────────────────────────────────────────────────────────────────
    public function update(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $ownCustomer = Rule::exists('customers', 'id')->where('company_id', $company->id);
        $ownService  = Rule::exists('service_items', 'id')->where('company_id', $company->id);

        $validated = $request->validate([
            'name'                  => 'required|string|max:255',
            'study_currency'        => 'required|string|max:10',
            'start_date'            => 'required|date_format:Y-m',
            'corporate_tax_rate'    => 'required|numeric|min:0|max:100',
            'salary_tax_rate'       => 'required|numeric|min:0|max:100',
            'social_insurance_rate' => 'required|numeric|min:0|max:100',
            'new_customer_count'                          => 'nullable|integer|min:0|max:999',
            'selected_service_items'                      => 'nullable|array',
            'selected_service_items.*'                    => [$ownService],
            'selected_customers'                          => 'nullable|array',
            'selected_customers.*.customer_id'            => ['required', $ownCustomer],
            'selected_customers.*.service_item_ids'       => 'required|array|min:1',
            'selected_customers.*.service_item_ids.*'     => [$ownService],
            'new_customer_service_item_ids'               => 'nullable|array',
            'new_customer_service_item_ids.*'             => [$ownService],
        ]);

        $planBasis = $plan->plan_basis; // locked — never changes after creation
        $startDate = \Carbon\Carbon::createFromFormat('Y-m', $validated['start_date'])->startOfMonth();
        $endDate   = $startDate->copy()->addMonths(11)->endOfMonth();

        DB::transaction(function () use ($validated, $plan, $planBasis, $startDate, $endDate) {

            // 1. Scalar fields
            $plan->update([
                'name'                  => $validated['name'],
                'study_currency'        => $validated['study_currency'],
                'start_date'            => $startDate,
                'end_date'              => $endDate,
                'corporate_tax_rate'    => $validated['corporate_tax_rate'],
                'salary_tax_rate'       => $validated['salary_tax_rate'],
                'social_insurance_rate' => $validated['social_insurance_rate'],
                'new_customer_count'    => $validated['new_customer_count'] ?? $plan->new_customer_count,
            ]);

            $anyDeleted = false;

            // ── BY SERVICE ────────────────────────────────────────────
            if ($planBasis === 'by_service') {
                $incomingIds = collect($validated['selected_service_items'] ?? [])->map('intval')->unique()->values();
                $currentIds  = PlanSelectedServiceItem::where('plan_id', $plan->id)->pluck('service_item_id');

                foreach ($incomingIds->diff($currentIds) as $itemId) {
                    $maxOrder = PlanSelectedServiceItem::where('plan_id', $plan->id)->max('sort_order') ?? -1;
                    PlanSelectedServiceItem::create([
                        'plan_id'         => $plan->id,
                        'service_item_id' => $itemId,
                        'sort_order'      => $maxOrder + 1,
                    ]);
                }

                foreach ($currentIds->diff($incomingIds) as $itemId) {
                    $this->deleteServiceItemData($plan->id, (int) $itemId);
                    $anyDeleted = true;
                }
            }

            // ── BY CUSTOMER ───────────────────────────────────────────
            if ($planBasis === 'by_customer') {
                $incomingCustomers = collect($validated['selected_customers'] ?? [])
                    ->filter(fn($r) => !empty($r['customer_id']) && !empty($r['service_item_ids']))
                    ->keyBy(fn($r) => (int) $r['customer_id'])
                    ->map(fn($r) => collect($r['service_item_ids'])->map('intval')->unique()->values());

                $currentRows = PlanSelectedCustomer::where('plan_id', $plan->id)
                    ->whereNotNull('customer_id')->where('is_new_customer', false)
                    ->get()->groupBy('customer_id')
                    ->map(fn($rows) => $rows->pluck('service_item_id'));

                $currentCustomerIds  = $currentRows->keys()->map('intval');
                $incomingCustomerIds = $incomingCustomers->keys()->map('intval');

                // Entire customers removed
                foreach ($currentCustomerIds->diff($incomingCustomerIds) as $customerId) {
                    $this->deleteCustomerData($plan->id, (int) $customerId);
                    $anyDeleted = true;
                }

                // New customers added
                foreach ($incomingCustomerIds->diff($currentCustomerIds) as $customerId) {
                    $maxOrder = PlanSelectedCustomer::where('plan_id', $plan->id)->max('sort_order') ?? -1;
                    foreach ($incomingCustomers->get($customerId, collect()) as $serviceItemId) {
                        PlanSelectedCustomer::create([
                            'plan_id'         => $plan->id,
                            'customer_id'     => $customerId,
                            'service_item_id' => $serviceItemId,
                            'sort_order'      => ++$maxOrder,
                        ]);
                    }
                }

                // Existing customers — diff their service items
                foreach ($currentCustomerIds->intersect($incomingCustomerIds) as $customerId) {
                    $currentServices  = $currentRows->get($customerId, collect())->map('intval');
                    $incomingServices = $incomingCustomers->get($customerId, collect());

                    foreach ($currentServices->diff($incomingServices) as $serviceItemId) {
                        $this->deleteCustomerServiceData($plan->id, (int) $customerId, (int) $serviceItemId);
                        $anyDeleted = true;
                    }

                    $maxOrder = PlanSelectedCustomer::where('plan_id', $plan->id)->max('sort_order') ?? -1;
                    foreach ($incomingServices->diff($currentServices) as $serviceItemId) {
                        PlanSelectedCustomer::create([
                            'plan_id'         => $plan->id,
                            'customer_id'     => $customerId,
                            'service_item_id' => $serviceItemId,
                            'sort_order'      => ++$maxOrder,
                        ]);
                    }
                }

                // New-customer slots — diff service items
                $incomingNewSIds = collect($validated['new_customer_service_item_ids'] ?? [])
                    ->map('intval')->unique()->values();
                $currentNewSIds  = PlanSelectedCustomer::where('plan_id', $plan->id)
                    ->where('is_new_customer', true)->pluck('service_item_id')->map('intval');

                $removedNew = $currentNewSIds->diff($incomingNewSIds);
                if ($removedNew->isNotEmpty()) {
                    PlanSelectedCustomer::where('plan_id', $plan->id)
                        ->where('is_new_customer', true)
                        ->whereIn('service_item_id', $removedNew)->delete();

                    foreach ($removedNew as $siId) {
                        foreach (['plan_master_forecasts', 'plan_q1_forecasts', 'plan_q2_forecasts', 'plan_q3_forecasts'] as $table) {
                            DB::table($table)->where('plan_id', $plan->id)
                                ->where('is_new_customer', true)->where('service_item_id', $siId)->delete();
                        }
                        DB::table('plan_collection_terms')->where('plan_id', $plan->id)
                            ->where('is_new_customer', true)->where('service_item_id', $siId)->delete();
                    }
                    $anyDeleted = true;
                }

                $maxOrder = PlanSelectedCustomer::where('plan_id', $plan->id)->max('sort_order') ?? -1;
                foreach ($incomingNewSIds->diff($currentNewSIds) as $siId) {
                    PlanSelectedCustomer::create([
                        'plan_id'         => $plan->id,
                        'customer_id'     => null,
                        'service_item_id' => $siId,
                        'sort_order'      => ++$maxOrder,
                        'is_new_customer' => true,
                    ]);
                }
            }

            // 2. Reset flags if anything was deleted
            if ($anyDeleted) {
                $plan->update(['has_sales_projection' => false]);
            }

            // 3. Invalidate expense results (% of revenue rows now have wrong base)
            if ($anyDeleted && $plan->has_expenses) {
                DB::table('plan_expense_results')->where('plan_id', $plan->id)->delete();
                $plan->update(['has_expenses' => false]);
            }
        });

        return redirect()
            ->route('company.plans.index', $company->id)
            ->with('success', "Plan \"{$plan->name}\" updated successfully.");
    }

    // ─────────────────────────────────────────────────────────────────
    // DESTROY
    // ─────────────────────────────────────────────────────────────────
    public function destroy(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $planId   = $plan->id;
        $planName = $plan->name;

        DB::transaction(function () use ($plan, $planId) {
            // A master plan owns its Modified Q1/Q2/Q3 plans: clear their data too.
            $planIds = array_merge([$planId], FinancialAnnualPlan::where('parent_plan_id', $planId)->pluck('id')->all());

            DB::table('plan_master_forecasts')       ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_q1_forecasts')            ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_q2_forecasts')            ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_q3_forecasts')            ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_selected_customers')      ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_selected_service_items')  ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_collection_terms')        ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_customer_direct_expenses')->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_actuals')                 ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_other_revenue_costs')     ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_other_revenues')          ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_manpower_rows')           ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_manpower_results')        ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_expense_rows')            ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_expense_results')         ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_fixed_asset_calculations')->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_fixed_asset_rows')        ->whereIn('plan_id', $planIds)->delete();
            DB::table('plan_opening_balances')        ->whereIn('plan_id', $planIds)->delete();
            $plan->forceDelete();
        });

        return redirect()
            ->route('company.plans.index', $company->id)
            ->with('success', "Plan \"{$planName}\" and all its data have been permanently deleted.");
    }

    // ─────────────────────────────────────────────────────────────────
    // SET ACTIVE
    // ─────────────────────────────────────────────────────────────────
    public function setActive(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        FinancialAnnualPlan::where('company_id', $company->id)->update(['is_active' => false]);
        // Direct query: the model was loaded before the line above, so ->update() would see
        // "already true" and silently skip saving, leaving the company with no active plan.
        FinancialAnnualPlan::where('id', $plan->id)->update(['is_active' => true]);

        return back()->with('success', "\"{$plan->name}\" is now the active dashboard plan.");
    }

    // ─────────────────────────────────────────────────────────────────
    // CREATE MODIFIED PLAN  (Q1 / Q2 / Q3)
    // ─────────────────────────────────────────────────────────────────

    /**
     * Creates a Modified Q1 / Q2 / Q3 plan seeded from the previous stage.
     *
     * Seeding chain:
     *   Q1 ← Master   (plan_master_forecasts of master plan)
     *   Q2 ← Q1 plan  (plan_q1_forecasts of the Q1 modified plan)
     *   Q3 ← Q2 plan  (plan_q2_forecasts of the Q2 modified plan)
     *
     * Locked months use actual values from plan_actuals.
     * Open months keep the previous stage forecast values.
     *
     * Route: POST /companies/{company}/plans/{plan}/create-modified
     * Name:  company.plans.create-modified
     */
    public function createModifiedPlan(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        // Only master plans (no parent) can spawn modified plans
        if ($plan->parent_plan_id !== null) {
            return back()->with('error', 'Modified plans can only be created from the Master Plan.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
        ]);

        // Count existing modified plans (max 3)
        $existingCount = FinancialAnnualPlan::where('parent_plan_id', $plan->id)->count();

        if ($existingCount >= 3) {
            return back()->with('error', 'Maximum 3 modified plans (Q1, Q2, Q3) already exist for this plan.');
        }

        // Determine the new stage
        $newStage = match ($existingCount) {
            0 => 'q1',
            1 => 'q2',
            2 => 'q3',
        };

        // Source forecast model = what we copy FROM
        $sourceForecastModel = match ($newStage) {
            'q1' => PlanMasterForecast::class,  // Q1 ← Master
            'q2' => PlanQ1Forecast::class,       // Q2 ← Q1
            'q3' => PlanQ2Forecast::class,       // Q3 ← Q2
        };

        // Destination forecast model = what we write INTO
        $destForecastModel = match ($newStage) {
            'q1' => PlanQ1Forecast::class,
            'q2' => PlanQ2Forecast::class,
            'q3' => PlanQ3Forecast::class,
        };

        // How many months are locked (actuals replace forecast)
        $lockedMonthCount = match ($newStage) {
            'q1' => 3,   // Jan–Mar locked
            'q2' => 6,   // Jan–Jun locked
            'q3' => 9,   // Jan–Sep locked
        };

        // Q2 and Q3 source rows come from the previous modified plan, not master
        $sourcePlan = $plan;

        if ($newStage === 'q2') {
            $sourcePlan = FinancialAnnualPlan::where('parent_plan_id', $plan->id)
                ->where('modified_stage', 'q1')
                ->firstOrFail();
        } elseif ($newStage === 'q3') {
            $sourcePlan = FinancialAnnualPlan::where('parent_plan_id', $plan->id)
                ->where('modified_stage', 'q2')
                ->firstOrFail();
        }

        $modifiedPlan = null;

        DB::transaction(function () use (
            $request, $plan, $sourcePlan,
            $newStage, $sourceForecastModel, $destForecastModel, $lockedMonthCount,
            &$modifiedPlan
        ) {
            // 1. Create the new modified plan record
            $modifiedPlan = FinancialAnnualPlan::create([
                'company_id'             => $plan->company_id,
                'parent_plan_id'         => $plan->id,
                'modified_stage'         => $newStage,
                'name'                   => $request->name,
                'plan_basis'             => $plan->plan_basis,
                'study_currency'         => $plan->study_currency,
                'start_date'             => $plan->start_date,
                'end_date'               => $plan->end_date,
                'new_customer_count'     => $plan->new_customer_count,
                'corporate_tax_rate'     => $plan->corporate_tax_rate,
                'salary_tax_rate'        => $plan->salary_tax_rate,
                'social_insurance_rate'  => $plan->social_insurance_rate,
                'oda_interest_rate'      => $plan->oda_interest_rate,
                'has_oda_facility'       => $plan->has_oda_facility,
                'oda_credit_limit'       => $plan->oda_credit_limit,
                'bu_depreciation_allocation' => $plan->bu_depreciation_allocation,
                'created_by'             => auth()->id(),
                // Inherit all completion flags from master — everything already built
                'has_sales_projection'   => true,
                'has_manpower'           => $plan->has_manpower,
                'has_expenses'           => $plan->has_expenses,
                'has_fixed_assets'       => $plan->has_fixed_assets,
                'has_opening_balance'    => $plan->has_opening_balance,
                'has_other_revenues'     => $plan->has_other_revenues,
                // Cash policy settings
                'min_cash_balance'       => $plan->min_cash_balance,
                'extra_equity_injection' => $plan->extra_equity_injection,
                'bonus_payment_config'   => $plan->bonus_payment_config,
            ]);

            // 2. Copy entity selections (same customers / service items as master)
            PlanSelectedCustomer::where('plan_id', $plan->id)
                ->get()
                ->each(fn($row) => PlanSelectedCustomer::create([
                    'plan_id'          => $modifiedPlan->id,
                    'customer_id'      => $row->customer_id,
                    'service_item_id'  => $row->service_item_id,
                    'is_new_customer'  => $row->is_new_customer,
                    'sort_order'       => $row->sort_order,
                ]));

            PlanSelectedServiceItem::where('plan_id', $plan->id)
                ->get()
                ->each(fn($row) => PlanSelectedServiceItem::create([
                    'plan_id'         => $modifiedPlan->id,
                    'service_item_id' => $row->service_item_id,
                    'sort_order'      => $row->sort_order,
                ]));

            // 3. Load actuals — always from the MASTER plan
            //    Keyed by: customerId|serviceItemId|slot|month
            $actuals = PlanActual::where('plan_id', $plan->id)
                ->get()
                ->groupBy(function ($a) {
                    return implode('|', [
                        $a->customer_id   ?? 'null',
                        $a->service_item_id,
                        $a->is_new_customer ? $a->new_customer_slot : 0,
                        $a->month,
                    ]);
                });

            $getActualValue = function (object $forecastRow, int $month) use ($actuals): ?float {
                $key = implode('|', [
                    $forecastRow->customer_id    ?? 'null',
                    $forecastRow->service_item_id,
                    $forecastRow->is_new_customer ? $forecastRow->new_customer_slot : 0,
                    $month,
                ]);
                $group = $actuals->get($key);
                return ($group && $group->isNotEmpty()) ? (float) $group->first()->value : null;
            };

            // 4. Seed forecast rows from source → destination
            //    Locked months: use actual value (or forecast if no actual yet)
            //    Open months:   keep previous stage forecast value
            $sourceRows = $sourceForecastModel::where('plan_id', $sourcePlan->id)->get();

            foreach ($sourceRows as $sourceRow) {
                $fill = [
                    'plan_id'                 => $modifiedPlan->id,
                    'customer_id'             => $sourceRow->customer_id,
                    'service_item_id'         => $sourceRow->service_item_id,
                    'is_new_customer'         => $sourceRow->is_new_customer,
                    'new_customer_slot'       => $sourceRow->new_customer_slot,
                    'contract_type'           => $sourceRow->contract_type,
                    'vat_pct'                 => $sourceRow->vat_pct,
                    'withholding_pct'         => $sourceRow->withholding_pct,
                    'to_be_renewed'           => $sourceRow->to_be_renewed,
                    'renewal_duration_months' => $sourceRow->renewal_duration_months,
                    'renewal_increase_pct'    => $sourceRow->renewal_increase_pct,
                    'retainer_start_date'     => $sourceRow->retainer_start_date,
                    'retainer_end_date'       => $sourceRow->retainer_end_date,
                    'uc_start_date'           => $sourceRow->uc_start_date,
                    'uc_contract_amount'      => $sourceRow->uc_contract_amount,
                    'unit_price_values'       => $sourceRow->unit_price_values,
                    'quantity_values'         => $sourceRow->quantity_values,
                    // Contract base fields — carried forward as-is (mode + rates stay the same)
                    'projection_mode'             => $sourceRow->projection_mode,
                    'contract_counts'             => $sourceRow->contract_counts,
                    'contract_values'             => $sourceRow->contract_values,
                    'contract_execution_duration' => $sourceRow->contract_execution_duration,
                    'contract_execution_rates'    => $sourceRow->contract_execution_rates,
                ];

                for ($m = 1; $m <= 12; $m++) {
                    $forecastValue     = (float) ($sourceRow->{"month{$m}"} ?? 0);
                    $fill["month{$m}"] = ($m <= $lockedMonthCount)
                        ? ($getActualValue($sourceRow, $m) ?? $forecastValue)
                        : $forecastValue;
                }

                $destForecastModel::create($fill);
            }

            // 5. Copy collection terms
            PlanCollectionTerm::where('plan_id', $plan->id)
                ->get()
                ->each(fn($row) => PlanCollectionTerm::create([
                    'plan_id'            => $modifiedPlan->id,
                    'customer_id'        => $row->customer_id,
                    'service_item_id'    => $row->service_item_id,
                    'is_new_customer'    => $row->is_new_customer,
                    'new_customer_slot'  => $row->new_customer_slot,
                    'term_type'          => $row->term_type,
                    'advance_pct'        => $row->advance_pct,
                    'custom_splits'      => $row->custom_splits,
                ]));

            // 6. Copy customer direct expenses
            PlanCustomerDirectExpense::where('plan_id', $plan->id)
                ->get()
                ->each(fn($row) => PlanCustomerDirectExpense::create([
                    'plan_id'               => $modifiedPlan->id,
                    'customer_id'           => $row->customer_id,
                    'new_customer_slot'     => $row->new_customer_slot,
                    'sort_order'            => $row->sort_order,
                    'expense_type'          => $row->expense_type,
                    'expense_name'          => $row->expense_name,
                    'applied_service_ids'   => $row->applied_service_ids,
                    'rate_pct'              => $row->rate_pct,
                    'monthly_amount'        => $row->monthly_amount,
                    'start_month'           => $row->start_month,
                    'end_month'             => $row->end_month,
                    'monthly_values'        => $row->monthly_values,
                    // ZSP-010: keep the payment terms (stored JSON, so decode the raw value)
                    'payment_terms'         => ($raw = $row->getRawOriginal('payment_terms')) !== null
                        ? json_decode($raw, true)
                        : null,
                ]));

            // 7. Copy Other Revenues + their costs
            $otherRevenues = DB::table('plan_other_revenues')
                ->where('plan_id', $plan->id)
                ->orderBy('sort_order')
                ->get();

            foreach ($otherRevenues as $or) {
                $newOrId = DB::table('plan_other_revenues')->insertGetId([
                    'plan_id'          => $modifiedPlan->id,
                    'name'             => $or->name,
                    'service_item_ids' => $or->service_item_ids,
                    'pct_values'       => $or->pct_values,
                    'collection_terms' => $or->collection_terms,
                    'sort_order'       => $or->sort_order,
                    'created_at'       => now(),
                    'updated_at'       => now(),
                ]);

                DB::table('plan_other_revenue_costs')
                    ->where('plan_other_revenue_id', $or->id)
                    ->orderBy('sort_order')
                    ->get()
                    ->each(fn($cost) => DB::table('plan_other_revenue_costs')->insert([
                        'plan_other_revenue_id' => $newOrId,
                        'plan_id'               => $modifiedPlan->id,
                        'name'                  => $cost->name,
                        'pct_values'            => $cost->pct_values,
                        'payment_terms'         => $cost->payment_terms,
                        'sort_order'            => $cost->sort_order,
                        'created_at'            => now(),
                        'updated_at'            => now(),
                    ]));
            }

            // 8. Copy Manpower rows + results
            DB::table('plan_manpower_rows')
                ->where('plan_id', $plan->id)
                ->orderBy('row_order')
                ->get()
                ->each(fn($row) => DB::table('plan_manpower_rows')->insert([
                    'plan_id'                => $modifiedPlan->id,
                    'company_id'             => $row->company_id,
                    'manpower_title_id'      => $row->manpower_title_id,
                    'manpower_department_id' => $row->manpower_department_id,
                    'title_name'             => $row->title_name,
                    'department_name'        => $row->department_name,
                    'net_salary'             => $row->net_salary,
                    'salary_taxes_pct'       => $row->salary_taxes_pct,
                    'social_insurance_pct'   => $row->social_insurance_pct,
                    'annual_increase_pct'    => $row->annual_increase_pct,
                    'monthly_count'          => $row->monthly_count,
                    'row_order'              => $row->row_order,
                    'created_at'             => now(),
                    'updated_at'             => now(),
                ]));

            DB::table('plan_manpower_results')
                ->where('plan_id', $plan->id)
                ->orderBy('month_index')
                ->get()
                ->each(fn($row) => DB::table('plan_manpower_results')->insert([
                    'plan_id'              => $modifiedPlan->id,
                    'month_index'          => $row->month_index,
                    'month_label'          => $row->month_label,
                    'gross_salary_cost'    => $row->gross_salary_cost,
                    'net_salary_cost'      => $row->net_salary_cost,
                    'salary_taxes_expense' => $row->salary_taxes_expense,
                    'social_ins_expense'   => $row->social_ins_expense,
                    'salary_taxes_payable' => $row->salary_taxes_payable,
                    'social_ins_payable'   => $row->social_ins_payable,
                    'department_breakdown' => $row->department_breakdown,
                    'created_at'           => now(),
                    'updated_at'           => now(),
                ]));

            // 9. Copy Expense rows + results
            // CRITICAL: Build $expRowMap (old_id → new_id) so that row_breakdown JSON
            // in plan_expense_results can be rewritten with the new row IDs.
            // Without this, ExpensesAggregator's $rowMonthlyMap lookup fails because
            // the new plan's expense row IDs differ from the source plan's IDs.
            $expRowMap = []; // old plan_expense_rows.id => new plan_expense_rows.id
            $sourceExpRows = DB::table('plan_expense_rows')
                ->where('plan_id', $plan->id)
                ->orderBy('row_order')
                ->get();

            foreach ($sourceExpRows as $row) {
                $newId = DB::table('plan_expense_rows')->insertGetId([
                    'plan_id'                => $modifiedPlan->id,
                    'company_id'             => $row->company_id,
                    'tab_type'               => $row->tab_type,
                    'expense_category_id'    => $row->expense_category_id,
                    'expense_item_id'        => $row->expense_item_id,
                    'service_item_id'        => $row->service_item_id,
                    'service_category_id'    => $row->service_category_id,
                    'start_month'            => $row->start_month,
                    'end_month'              => $row->end_month,
                    'pct_basis'              => $row->pct_basis,
                    'rate'                   => $row->rate,
                    'frequency'              => $row->frequency,
                    'amount'                 => $row->amount,
                    'amortization_months'    => $row->amortization_months,
                    'annual_increase_pct'    => $row->annual_increase_pct,
                    'payment_policy'         => $row->payment_policy,
                    'applied_department_ids' => $row->applied_department_ids,
                    'applied_title_ids'      => $row->applied_title_ids,
                    'manpower_department_id' => $row->manpower_department_id,
                    'department_name'        => $row->department_name,
                    'manpower_title_id'      => $row->manpower_title_id,
                    'title_name'             => $row->title_name,
                    'fixed_bonus_months'     => $row->fixed_bonus_months,
                    'variable_bonus_config'  => $row->variable_bonus_config,
                    'allocation_config'      => $row->allocation_config,
                    'row_order'              => $row->row_order,
                    'created_at'             => now(),
                    'updated_at'             => now(),
                ]);
                $expRowMap[$row->id] = $newId;
            }

            // Copy expense results — rewrite row_breakdown with new row IDs
            DB::table('plan_expense_results')
                ->where('plan_id', $plan->id)
                ->orderBy('month_index')
                ->get()
                ->each(function ($row) use ($modifiedPlan, $expRowMap) {
                    // Rewrite row_breakdown: replace every old row_id with the new row_id
                    $breakdown = json_decode($row->row_breakdown ?? '[]', true) ?: [];
                    foreach ($breakdown as &$entry) {
                        if (isset($entry['row_id']) && isset($expRowMap[$entry['row_id']])) {
                            $entry['row_id'] = $expRowMap[$entry['row_id']];
                        }
                    }
                    unset($entry);

                    DB::table('plan_expense_results')->insert([
                        'plan_id'               => $modifiedPlan->id,
                        'month_index'           => $row->month_index,
                        'month_label'           => $row->month_label,
                        'total_percentage'      => $row->total_percentage,
                        'total_fixed_recurring' => $row->total_fixed_recurring,
                        'total_one_time'        => $row->total_one_time,
                        'total_per_employee'    => $row->total_per_employee,
                        'total_employee_bonus'  => $row->total_employee_bonus,
                        'total_opex'            => $row->total_opex,
                        'bu_breakdown'          => $row->bu_breakdown,
                        'row_breakdown'         => json_encode($breakdown),
                        'payment_schedule'      => $row->payment_schedule,
                        'created_at'            => now(),
                        'updated_at'            => now(),
                    ]);
                });

            // 10. Copy Fixed Asset rows + calculations
            // plan_fixed_asset_rows: plan_id, asset_type, fixed_asset_setting_id, asset_name,
            //   manpower_department_id, manpower_title_id, headcount, unit_cost, total_cost,
            //   depreciation_years, start_date, equity_pct, debt_pct, interest_pct, tenor_months,
            //   grace_months, payment_term, installment_config, custom_payment, sort_order
            $faRowMap = []; // old asset_row_id => new asset_row_id for FK in calculations table
            DB::table('plan_fixed_asset_rows')
                ->where('plan_id', $plan->id)
                ->orderBy('sort_order')
                ->get()
                ->each(function ($row) use ($modifiedPlan, &$faRowMap) {
                    $newId = DB::table('plan_fixed_asset_rows')->insertGetId([
                        'plan_id'                => $modifiedPlan->id,
                        'asset_type'             => $row->asset_type,
                        'fixed_asset_setting_id' => $row->fixed_asset_setting_id,
                        'asset_name'             => $row->asset_name,
                        'manpower_department_id' => $row->manpower_department_id,
                        'manpower_title_id'      => $row->manpower_title_id,
                        'headcount'              => $row->headcount,
                        'unit_cost'              => $row->unit_cost,
                        'total_cost'             => $row->total_cost,
                        'depreciation_years'     => $row->depreciation_years,
                        'start_date'             => $row->start_date,
                        'equity_pct'             => $row->equity_pct,
                        'debt_pct'               => $row->debt_pct,
                        'interest_pct'           => $row->interest_pct,
                        'tenor_months'           => $row->tenor_months,
                        'grace_months'           => $row->grace_months,
                        'installment_interval'   => $row->installment_interval ?? 'monthly',
                        'payment_term'           => $row->payment_term,
                        'installment_config'     => $row->installment_config,
                        'custom_payment'         => $row->custom_payment,
                        'sort_order'             => $row->sort_order,
                        'created_at'             => now(),
                        'updated_at'             => now(),
                    ]);
                    $faRowMap[$row->id] = $newId;
                });

            // plan_fixed_asset_calculations: plan_id, asset_row_id, dep_m1..dep_m12,
            //   pay_m1..pay_m12, loan_principal_m1..m12, loan_interest_m1..m12,
            //   total_capex, total_depreciation, total_equity_payment, total_loan_principal,
            //   total_loan_interest
            DB::table('plan_fixed_asset_calculations')
                ->where('plan_id', $plan->id)
                ->get()
                ->each(function ($row) use ($modifiedPlan, $faRowMap) {
                    $newAssetRowId = $faRowMap[$row->asset_row_id] ?? $row->asset_row_id;
                    $insert = [
                        'plan_id'               => $modifiedPlan->id,
                        'asset_row_id'          => $newAssetRowId,
                        'total_capex'           => $row->total_capex,
                        'total_depreciation'    => $row->total_depreciation,
                        'total_equity_payment'  => $row->total_equity_payment,
                        'total_loan_principal'  => $row->total_loan_principal,
                        'total_loan_interest'   => $row->total_loan_interest,
                        'loan_interest_accrued' => $row->loan_interest_accrued,
                        'created_at'            => now(),
                        'updated_at'            => now(),
                    ];
                    for ($m = 1; $m <= 12; $m++) {
                        $insert["dep_m{$m}"]            = $row->{"dep_m{$m}"};
                        $insert["pay_m{$m}"]            = $row->{"pay_m{$m}"};
                        $insert["loan_principal_m{$m}"] = $row->{"loan_principal_m{$m}"};
                        $insert["loan_interest_m{$m}"]  = $row->{"loan_interest_m{$m}"};
                    }
                    DB::table('plan_fixed_asset_calculations')->insert($insert);
                });

        }); // end DB::transaction

        return redirect()
            ->route('company.plans.index', ['company' => $plan->company_id])
            ->with('success', "Modified plan \"{$request->name}\" created successfully.");
    }

    // ─────────────────────────────────────────────────────────────────
    // PRIVATE HELPERS (this controller only)
    // ─────────────────────────────────────────────────────────────────

    private function loadServiceCategories(Company $company): \Illuminate\Support\Collection
    {
        return ServiceCategory::where('company_id', $company->id)
            ->with(['items' => fn($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get()
            ->map(fn($cat) => [
                'id'    => $cat->id,
                'name'  => $cat->category_name,
                'items' => $cat->items->map(fn($i) => [
                    'id'            => $i->id,
                    'name'          => $i->item_name,
                    'business_unit' => $i->business_unit_name,
                ]),
            ]);
    }

    private function loadCustomers(Company $company): \Illuminate\Support\Collection
    {
        return Customer::where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn($c) => [
                'id'     => $c->id,
                'name'   => $c->customer_name,
                'sector' => $c->business_sector,
                'source' => $c->source,
            ]);
    }

    private function getReadiness(Company $company): array
    {
        return [
            'has_service_items'      => \App\Models\ServiceItem::where('company_id', $company->id)->where('is_active', true)->exists(),
            'has_service_categories' => \App\Models\ServiceCategory::where('company_id', $company->id)->exists(),
            'has_manpower'           => \App\Models\ManpowerDepartment::where('company_id', $company->id)->exists(),
            'has_expense_categories' => \App\Models\ExpenseCategory::where('company_id', $company->id)->exists(),
        ];
    }
}