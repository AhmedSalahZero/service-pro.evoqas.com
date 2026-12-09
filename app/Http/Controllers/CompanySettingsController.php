<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerCreditCriteriaSetting;
use App\Models\ServiceCategory;
use App\Models\ServiceItem;
use App\Models\ManpowerDepartment;
use App\Models\ManpowerTitle;
use App\Models\ExpenseCategory;
use App\Models\ExpenseItem;
use App\Models\FixedAssetSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CompanySettingsController extends Controller
{
    // ═══════════════════════════════════════════════════════════════════
    // MAIN PAGE — load all settings for a company
    // ═══════════════════════════════════════════════════════════════════
    public function index(Company $company)
    {
        $this->authorizeCompany($company);

        // Seed the 8 default credit criteria if this company has none yet
        CustomerCreditCriteriaSetting::seedDefaults($company->id);

        // Distinct business unit names from service items — used as the BU
        // dropdown source when creating/editing a Cost of Service department.
        $businessUnits = ServiceItem::where('company_id', $company->id)
            ->whereNotNull('business_unit_name')
            ->where('business_unit_name', '!=', '')
            ->distinct()
            ->orderBy('business_unit_name')
            ->pluck('business_unit_name');

        return Inertia::render('CompanySettings/Index', [
            'company' => $company,

            // ── Customers ────────────────────────────────────────────
            'customers' => Customer::where('company_id', $company->id)
                ->orderBy('sort_order')
                ->orderBy('customer_name')
                ->get(['id', 'customer_name', 'business_sector', 'source', 'is_active']),

            // ── Company Services ─────────────────────────────────────
            'serviceCategories' => ServiceCategory::where('company_id', $company->id)
                ->with(['items' => fn($q) => $q->orderBy('sort_order')->orderBy('id')])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),

            // ── Manpower — HQ only (no branch titles) ────────────────
            'departments' => ManpowerDepartment::where('company_id', $company->id)
                ->with(['titles' => fn($q) => $q->where('is_branch_title', false)->orderBy('sort_order')])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),

            // ── Costs & Expenses ─────────────────────────────────────
            'expenseCategories' => ExpenseCategory::where('company_id', $company->id)
                ->with('items')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),

            // ── Fixed Assets ─────────────────────────────────────────
            'fixedAssets' => FixedAssetSetting::where('company_id', $company->id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),

            // ── Shared helpers ───────────────────────────────────────
            'costCenters'  => $this->costCenters(),
            'businessUnits' => $businessUnits,   // distinct BU names from service items

            // ── Customer Credit Rating — 8 agreed criteria ────────────
            'creditCriteria' => CustomerCreditCriteriaSetting::where('company_id', $company->id)
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    // ═══════════════════════════════════════════════════════════════════
    // CUSTOMERS — CRUD
    // ═══════════════════════════════════════════════════════════════════
    public function storeCustomer(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'customer_name'   => 'required|string|max:255',
            'business_sector' => 'nullable|string|max:150',
        ]);

        // Prevent duplicates silently
        $exists = Customer::where('company_id', $company->id)
            ->where('customer_name', $data['customer_name'])
            ->exists();

        if ($exists) {
            return back()->with('success', 'Customer already exists.');
        }

        Customer::create([
            'company_id'      => $company->id,
            'customer_name'   => $data['customer_name'],
            'business_sector' => $data['business_sector'] ?? null,
            'source'          => Customer::SOURCE_MANUAL,
            'is_active'       => true,
            'sort_order'      => Customer::where('company_id', $company->id)->max('sort_order') + 1,
        ]);

        return back()->with('success', 'Customer added.');
    }

    public function updateCustomer(Request $request, Company $company, Customer $customer)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($customer, $company);

        $data = $request->validate([
            'customer_name'   => 'required|string|max:255',
            'business_sector' => 'nullable|string|max:150',
        ]);

        $customer->update($data);

        return back()->with('success', 'Customer updated.');
    }

    public function destroyCustomer(Company $company, Customer $customer)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($customer, $company);
        $customer->delete();
        return back()->with('success', 'Customer removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // CUSTOMERS — IMPORT FROM SALES DATA
    // ═══════════════════════════════════════════════════════════════════
    public function importCustomers(Company $company)
    {
        $this->authorizeCompany($company);

        $count = Customer::importFromSalesData($company->id);

        return back()->with('success', $count > 0
            ? "{$count} new customer(s) imported from Sales Data."
            : 'No new customers found in Sales Data.'
        )->with('importCount', $count);
    }

    // ═══════════════════════════════════════════════════════════════════
    // COMPANY SERVICES — CATEGORIES
    // ═══════════════════════════════════════════════════════════════════
    public function storeServiceCategory(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'category_name' => 'required|string|max:255',
        ]);

        ServiceCategory::create([
            'company_id'    => $company->id,
            'category_name' => $data['category_name'],
            'sort_order'    => ServiceCategory::where('company_id', $company->id)->max('sort_order') + 1,
        ]);

        return back()->with('success', 'Service category added.');
    }

    public function updateServiceCategory(Request $request, Company $company, ServiceCategory $category)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($category, $company);

        $data = $request->validate([
            'category_name' => 'required|string|max:255',
        ]);

        $category->update($data);

        return back()->with('success', 'Service category updated.');
    }

    public function destroyServiceCategory(Company $company, ServiceCategory $category)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($category, $company);
        $category->delete();
        return back()->with('success', 'Service category removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // COMPANY SERVICES — ITEMS
    // ═══════════════════════════════════════════════════════════════════
    public function storeServiceItem(Request $request, Company $company, ServiceCategory $category)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($category, $company);

        $data = $request->validate([
            'item_name'          => 'required|string|max:255',
            'business_unit_name' => 'nullable|string|max:255',
        ]);

        ServiceItem::create([
            'company_id'          => $company->id,
            'service_category_id' => $category->id,
            'item_name'           => $data['item_name'],
            'business_unit_name'  => $data['business_unit_name'] ?? null,
            'sort_order'          => ServiceItem::where('service_category_id', $category->id)->max('sort_order') + 1,
        ]);

        return back()->with('success', 'Service item added.');
    }

    public function updateServiceItem(Request $request, Company $company, ServiceItem $item)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($item, $company);

        $data = $request->validate([
            'item_name'          => 'required|string|max:255',
            'business_unit_name' => 'nullable|string|max:255',
            'is_active'          => 'boolean',
        ]);

        $item->update($data);

        return back()->with('success', 'Service item updated.');
    }

    public function destroyServiceItem(Company $company, ServiceItem $item)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($item, $company);
        $item->delete();
        return back()->with('success', 'Service item removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // MANPOWER — DEPARTMENTS
    // ═══════════════════════════════════════════════════════════════════
    public function storeDepartment(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'department_name'   => 'required|string|max:255',
            'cost_center'       => 'required|in:cost_of_service,opex,sales_marketing,admin_general',
            // Optional — only meaningful when cost_center = cost_of_service
            'business_unit_name' => 'nullable|string|max:255',
        ]);

        ManpowerDepartment::create(['company_id' => $company->id] + $data);

        return back()->with('success', 'Department added.');
    }

    public function updateDepartment(Request $request, Company $company, ManpowerDepartment $department)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($department, $company);

        $data = $request->validate([
            'department_name'    => 'required|string|max:255',
            'cost_center'        => 'required|in:cost_of_service,opex,sales_marketing,admin_general',
            // Clear the BU when switching away from cost_of_service
            'business_unit_name' => 'nullable|string|max:255',
        ]);

        $department->update($data);

        return back()->with('success', 'Department updated.');
    }

    public function destroyDepartment(Company $company, ManpowerDepartment $department)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($department, $company);
        $department->delete();
        return back()->with('success', 'Department removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // MANPOWER — TITLES  (HQ only — is_branch_title always false)
    // ═══════════════════════════════════════════════════════════════════
    public function storeTitle(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'title_name'             => 'required|string|max:255',
            'cost_center'            => 'required|in:cost_of_service,opex,sales_marketing,admin_general',
            // the department must belong to THIS company (not any company)
            'manpower_department_id' => ['nullable', \Illuminate\Validation\Rule::exists('manpower_departments', 'id')->where('company_id', $company->id)],
        ]);

        ManpowerTitle::create([
            'company_id'      => $company->id,
            'is_branch_title' => false,
        ] + $data);

        return back()->with('success', 'Title added.');
    }

    public function updateTitle(Request $request, Company $company, ManpowerTitle $title)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($title, $company);

        $data = $request->validate([
            'title_name'  => 'required|string|max:255',
            'cost_center' => 'required|in:cost_of_service,opex,sales_marketing,admin_general',
        ]);

        $title->update($data);

        return back()->with('success', 'Title updated.');
    }

    public function destroyTitle(Company $company, ManpowerTitle $title)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($title, $company);
        $title->delete();
        return back()->with('success', 'Title removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // EXPENSE CATEGORIES
    // ═══════════════════════════════════════════════════════════════════
    public function storeExpenseCategory(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'category_name' => 'required|string|max:255',
            'cost_center'   => 'required|in:cost_of_service,opex,sales_marketing,admin_general',
        ]);

        ExpenseCategory::create(['company_id' => $company->id] + $data);

        return back()->with('success', 'Expense category added.');
    }

    public function updateExpenseCategory(Request $request, Company $company, ExpenseCategory $category)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($category, $company);

        $data = $request->validate([
            'category_name' => 'required|string|max:255',
            'cost_center'   => 'required|in:cost_of_service,opex,sales_marketing,admin_general',
        ]);

        $category->update($data);

        return back()->with('success', 'Expense category updated.');
    }

    public function destroyExpenseCategory(Company $company, ExpenseCategory $category)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($category, $company);
        $category->delete();
        return back()->with('success', 'Expense category removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // EXPENSE ITEMS  (is_branch_expense removed)
    // ═══════════════════════════════════════════════════════════════════
    public function storeExpenseItem(Request $request, Company $company, ExpenseCategory $category)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($category, $company);

        $data = $request->validate([
            'item_name'           => 'required|string|max:255',
            'coa_code'            => 'nullable|string|max:100',
            'is_employee_expense' => 'boolean',
        ]);

        ExpenseItem::create([
            'company_id'          => $company->id,
            'expense_category_id' => $category->id,
            'item_name'           => $data['item_name'],
            'coa_code'            => $data['coa_code'] ?? null,
            'is_employee_expense' => $data['is_employee_expense'] ?? false,
        ]);

        return back()->with('success', 'Expense item added.');
    }

    public function updateExpenseItem(Request $request, Company $company, ExpenseItem $item)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($item, $company);

        $data = $request->validate([
            'item_name'           => 'required|string|max:255',
            'coa_code'            => 'nullable|string|max:100',
            'is_active'           => 'boolean',
            'is_employee_expense' => 'boolean',
        ]);

        $item->update($data);

        return back()->with('success', 'Expense item updated.');
    }

    public function destroyExpenseItem(Company $company, ExpenseItem $item)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($item, $company);
        $item->delete();
        return back()->with('success', 'Expense item removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // FIXED ASSETS  (is_branch_asset removed)
    // ═══════════════════════════════════════════════════════════════════
    public function storeFixedAsset(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'asset_name'        => 'required|string|max:255',
            'is_employee_asset' => 'boolean',
        ]);

        FixedAssetSetting::create([
            'company_id'        => $company->id,
            'asset_name'        => $data['asset_name'],
            'asset_type'        => 'general',
            'is_employee_asset' => $data['is_employee_asset'] ?? false,
            'sort_order'        => FixedAssetSetting::where('company_id', $company->id)->max('sort_order') + 1,
        ]);

        return back()->with('success', 'Fixed asset added.');
    }

    public function updateFixedAsset(Request $request, Company $company, FixedAssetSetting $asset)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($asset, $company);

        $data = $request->validate([
            'asset_name'        => 'required|string|max:255',
            'is_employee_asset' => 'boolean',
            'is_active'         => 'boolean',
        ]);

        $asset->update($data);

        return back()->with('success', 'Fixed asset updated.');
    }

    public function destroyFixedAsset(Company $company, FixedAssetSetting $asset)
    {
        $this->authorizeCompany($company);
        $this->ensureBelongsToCompany($asset, $company);
        $asset->delete();
        return back()->with('success', 'Fixed asset removed.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // CUSTOMER CREDIT RATING — CRITERIA SETTINGS
    // Replaces the old saveCustomerCreditWeights + saveCustomerCreditKpis
    // ═══════════════════════════════════════════════════════════════════
    public function saveCustomerCreditCriteria(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'criteria'                           => 'required|array',
            'criteria.*.criterion_key'           => 'required|string|max:80',
            'criteria.*.criterion_label'         => 'required|string|max:255',
            'criteria.*.criterion_type'          => 'required|in:qualitative,quantitative',
            'criteria.*.weight'                  => 'required|numeric|min:0|max:100',
            'criteria.*.is_active'               => 'boolean',
            // Qualitative
            'criteria.*.options'                 => 'nullable|array',
            'criteria.*.options.*.label'         => 'required_with:criteria.*.options|string|max:150',
            'criteria.*.options.*.score'         => 'required_with:criteria.*.options|numeric|min:0|max:100',
            // Quantitative
            'criteria.*.threshold_operator'      => 'nullable|in:gte,lte',
            'criteria.*.threshold_value'         => 'nullable|numeric',
            'criteria.*.unit'                    => 'nullable|string|max:50',
        ]);

        foreach ($data['criteria'] as $i => $criterion) {
            CustomerCreditCriteriaSetting::updateOrCreate(
                [
                    'company_id'    => $company->id,
                    'criterion_key' => $criterion['criterion_key'],
                ],
                [
                    'criterion_label'    => $criterion['criterion_label'],
                    'criterion_type'     => $criterion['criterion_type'],
                    'weight'             => $criterion['weight'],
                    'is_active'          => $criterion['is_active'] ?? true,
                    'options'            => $criterion['options'] ?? null,
                    'threshold_operator' => $criterion['threshold_operator'] ?? null,
                    'threshold_value'    => $criterion['threshold_value'] ?? null,
                    'unit'               => $criterion['unit'] ?? null,
                    'sort_order'         => $i,
                ]
            );
        }

        return back()->with('success', 'Credit rating criteria saved.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════════════
    /**
     * The record in the address must belong to the company in the address.
     * Without this, a user of company A could change company B's data by
     * typing B's record number into their own company's address.
     * A record of another company is reported as "not found" (404).
     */
    private function ensureBelongsToCompany(\Illuminate\Database\Eloquent\Model $record, Company $company): void
    {
        if ((int) $record->company_id !== (int) $company->id) {
            abort(404);
        }
    }

    private function authorizeCompany(Company $company): void
    {
        $user = auth()->user();
        if (! $user->is_super_admin && $user->company_id !== $company->id) {
            abort(403);
        }
    }

    public function costCenters(): array
    {
        return [
            ['value' => 'cost_of_service', 'label' => 'Cost of Service'],
            ['value' => 'opex',            'label' => 'OPEX'],
            ['value' => 'sales_marketing', 'label' => 'Sales & Marketing'],
            ['value' => 'admin_general',   'label' => 'Administration & General'],
        ];
    }
}