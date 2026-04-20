<?php

namespace App\Http\Controllers;

use App\Http\Concerns\PlanHelpers;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Models\PlanSelectedCustomer;
use App\Models\PlanSelectedServiceItem;
use Inertia\Inertia;

/**
 * PlanStatusController
 *
 * Handles the planning status overview pages:
 *   customerStatus    — By Customer mode: grid of customer × service with progress dots
 *   serviceItemStatus — By Service mode:  flat list of service items with progress dots
 *
 * Routes (no change needed in web.php):
 *   GET /{plan}/customers/status     → company.plans.customers.status
 *   GET /{plan}/service-items/status → company.plans.service-items.status
 */
class PlanStatusController extends Controller
{
    use PlanHelpers;

    // ─────────────────────────────────────────────────────────────────
    // CUSTOMER PLANNING STATUS
    // ─────────────────────────────────────────────────────────────────
    public function customerStatus(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $selected = PlanSelectedCustomer::where('plan_id', $plan->id)
            ->with(['customer', 'serviceItem'])
            ->orderBy('sort_order')
            ->get();

        $customers = $selected->filter(fn($r) => $r->customer_id !== null)
            ->groupBy('customer_id')
            ->map(function ($rows) use ($plan) {
                $customer     = $rows->first()->customer;
                $serviceItems = $rows->map(fn($r) => [
                    'service_item_id'   => $r->service_item_id,
                    'service_item_name' => $r->serviceItem?->item_name,
                    'has_projection'    => $this->hasProjection($plan->id, $r->customer_id, $r->service_item_id),
                ])->values();

                return [
                    'customer_id'   => $customer->id,
                    'customer_name' => $customer->customer_name,
                    'sector'        => $customer->business_sector,
                    'service_items' => $serviceItems,
                    'all_planned'   => $serviceItems->every(fn($s) => $s['has_projection']),
                ];
            })->values();

        $newCustomerSlots = [];
        if ($plan->new_customer_count > 0) {
            for ($slot = 1; $slot <= $plan->new_customer_count; $slot++) {
                $newCustomerSlots[] = [
                    'slot'           => $slot,
                    'label'          => "New Customer {$slot}",
                    'has_projection' => $this->hasNewCustomerSlotProjection($plan->id, $slot),
                ];
            }
        }

        return Inertia::render('FinancialPlan/CustomerStatus', [
            'company'          => $company->only('id', 'name'),
            'plan'             => $plan->only('id', 'name', 'plan_basis', 'start_date', 'study_currency', 'new_customer_count'),
            'customers'        => $customers,
            'newCustomerSlots' => $newCustomerSlots,
            'planNav'          => $this->buildPlanNav($company, $plan, 'sales_status'),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // SERVICE ITEM PLANNING STATUS
    // ─────────────────────────────────────────────────────────────────
    public function serviceItemStatus(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $selected = PlanSelectedServiceItem::where('plan_id', $plan->id)
            ->with('serviceItem.category')
            ->orderBy('sort_order')
            ->get()
            ->map(fn($row) => [
                'service_item_id'       => $row->service_item_id,
                'service_item_name'     => $row->serviceItem?->item_name,
                'service_category_name' => $row->serviceItem?->serviceCategory?->category_name,
                'business_unit'         => $row->serviceItem?->business_unit_name,
                'has_projection'        => $this->hasProjection($plan->id, null, $row->service_item_id),
            ]);

        return Inertia::render('FinancialPlan/ServiceItemStatus', [
            'company'      => $company->only('id', 'name'),
            'plan'         => $plan->only('id', 'name', 'plan_basis', 'start_date', 'study_currency'),
            'serviceItems' => $selected,
            'planNav'      => $this->buildPlanNav($company, $plan, 'sales_status'),
        ]);
    }
}