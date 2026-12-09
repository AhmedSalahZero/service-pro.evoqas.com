<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  CompanySettingsTest  (Phase 5, Step 2)
//
//  Company Settings is the master data every analysis and plan is built on:
//  customers, services, departments and titles, expense categories and items,
//  fixed assets. Covers every address of the page:
//   - the page shows this company's lists and never another company's
//   - every record type can be added, changed and removed
//   - the rules (name required, cost centre must be one of the four, ...)
//   - customers can be imported from Sales data (new names only, once)
//   - a title can only be placed under THIS company's department (F10)
//   - who may do what: Viewer/Analyst read only, Manager full, Super Admin any company
//  (The other-company attack on these addresses is in SettingsOwnershipTest.)
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class CompanySettingsTest extends ZaveroTestCase
{
    private PlanScenario $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->other = new PlanScenario();
        PermissionService::flush();
        $this->actingAs(User::findOrFail($this->scn->userId));   // the company's Company Admin
    }

    private function url(string $path = '', ?int $company = null): string
    {
        return '/companies/' . ($company ?? $this->scn->companyId) . '/settings' . ($path === '' ? '' : "/$path");
    }

    private function props(): array
    {
        $p = $this->withoutVite()->get($this->url())->assertOk()->viewData('page')['props'];
        return json_decode(json_encode($p), true);
    }

    private function userOf(string $role, ?PlanScenario $c = null): User
    {
        $c ??= $this->scn;
        $id = DB::table('users')->insertGetId([
            'company_id' => $c->companyId, 'is_super_admin' => 0, 'role' => $role, 'is_active' => 1,
            'name' => "Settings {$role}", 'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'),
            'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::findOrFail($id);
    }

    private function uploadId(int $company): int
    {
        return DB::table('sales_uploads')->insertGetId([
            'company_id' => $company, 'file_path' => 'sales-uploads/x.xlsx', 'stored_filename' => 'sales-uploads/x.xlsx',
            'original_filename' => 'x.xlsx', 'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD',
            'status' => 'completed', 'row_count' => 0, 'uploaded_by' => $this->scn->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function sale(int $company, int $upload, ?string $customer, ?string $sector = null): void
    {
        DB::table('sales_data')->insert([
            'company_id' => $company, 'upload_id' => $upload, 'date' => '2026-03-10', 'document_number' => 'INV-' . uniqid(),
            'customer_name' => $customer, 'business_sector' => $sector, 'branch' => 'Cairo', 'service_category' => 'Audit',
            'net_sales_value' => 1000, 'sales_value' => 1000, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ── The page ─────────────────────────────────────────────────────

    public function test_the_page_shows_this_companys_lists_only(): void
    {
        $this->scn->customer('Alpha');
        $item = $this->scn->serviceItem('Audit work');
        DB::table('service_items')->where('id', $item)->update(['business_unit_name' => 'Advisory BU']);
        $dept = $this->scn->department('Finance', 'admin_general');
        $cat  = $this->scn->expenseCategory('Premises', 'admin_general');
        $this->scn->expenseItem($cat, 'Rent');

        $this->other->customer('SecretCustomer');
        $this->other->serviceItem('SecretService');
        $this->other->department('SecretDept', 'opex');

        $p = $this->props();

        $this->assertSame(['Alpha'], array_column($p['customers'], 'customer_name'));
        $this->assertSame(['Consulting'], array_column($p['serviceCategories'], 'category_name'));
        $this->assertSame(['Audit work'], array_column($p['serviceCategories'][0]['items'], 'item_name'));
        $this->assertSame(['Finance'], array_column($p['departments'], 'department_name'));
        $this->assertSame(['Premises'], array_column($p['expenseCategories'], 'category_name'));
        $this->assertSame(['Rent'], array_column($p['expenseCategories'][0]['items'], 'item_name'));
        $this->assertStringNotContainsString('Secret', json_encode($p), 'Another company\'s data appears on this company\'s Settings page.');
    }

    public function test_business_units_are_the_distinct_names_used_by_service_items(): void
    {
        foreach (['Zeta BU', 'Alpha BU', 'Alpha BU', ''] as $i => $bu) {
            DB::table('service_items')->insert([
                'company_id' => $this->scn->companyId, 'service_category_id' => $this->scn->categoryId, 'item_name' => "S$i",
                'business_unit_name' => $bu === '' ? null : $bu, 'is_active' => 1, 'sort_order' => $i, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->assertSame(['Alpha BU', 'Zeta BU'], $this->props()['businessUnits']);
    }

    public function test_opening_the_page_sets_up_the_20_appraisal_criteria_once(): void
    {
        $this->assertCount(20, $this->props()['creditCriteria']);
        $this->assertCount(20, $this->props()['creditCriteria'], 'Opening twice must not duplicate the criteria.');
    }

    public function test_the_four_cost_centres_are_offered(): void
    {
        $values = array_column($this->props()['costCenters'], 'value');
        $this->assertSame(['cost_of_service', 'opex', 'sales_marketing', 'admin_general'], $values);
    }

    // ── Customers ────────────────────────────────────────────────────

    public function test_a_customer_is_added_and_goes_to_the_end_of_the_list(): void
    {
        $this->post($this->url('customers'), ['customer_name' => 'First', 'business_sector' => 'Banking'])->assertRedirect();
        $this->post($this->url('customers'), ['customer_name' => 'Second'])->assertRedirect();

        $rows = DB::table('customers')->where('company_id', $this->scn->companyId)->orderBy('sort_order')->get();
        $this->assertSame(['First', 'Second'], $rows->pluck('customer_name')->all());
        $this->assertSame('Banking', $rows[0]->business_sector);
        $this->assertSame('manual', $rows[0]->source);
        $this->assertSame(1, (int) $rows[0]->is_active);
        $this->assertGreaterThan((int) $rows[0]->sort_order, (int) $rows[1]->sort_order);
    }

    public function test_adding_the_same_customer_twice_creates_one_row(): void
    {
        $this->post($this->url('customers'), ['customer_name' => 'Alpha']);
        $this->post($this->url('customers'), ['customer_name' => 'Alpha'])->assertRedirect();

        $this->assertSame(1, DB::table('customers')->where('company_id', $this->scn->companyId)->where('customer_name', 'Alpha')->count());
    }

    public function test_two_companies_may_have_a_customer_with_the_same_name(): void
    {
        $this->other->customer('Alpha');
        $this->post($this->url('customers'), ['customer_name' => 'Alpha'])->assertRedirect();

        $this->assertSame(1, DB::table('customers')->where('company_id', $this->scn->companyId)->where('customer_name', 'Alpha')->count());
    }

    public function test_customer_rules(): void
    {
        $this->post($this->url('customers'), ['customer_name' => ''])->assertSessionHasErrors('customer_name');
        $this->post($this->url('customers'), [])->assertSessionHasErrors('customer_name');
        $this->post($this->url('customers'), ['customer_name' => str_repeat('x', 256)])->assertSessionHasErrors('customer_name');
        $this->post($this->url('customers'), ['customer_name' => 'Ok', 'business_sector' => str_repeat('x', 151)])->assertSessionHasErrors('business_sector');

        $this->assertSame(0, DB::table('customers')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_a_customer_can_be_renamed_and_removed(): void
    {
        $id = $this->scn->customer('Old name');

        $this->put($this->url("customers/$id"), ['customer_name' => 'New name', 'business_sector' => 'Retail'])->assertRedirect();
        $row = DB::table('customers')->where('id', $id)->first();
        $this->assertSame('New name', $row->customer_name);
        $this->assertSame('Retail', $row->business_sector);

        $this->put($this->url("customers/$id"), ['customer_name' => ''])->assertSessionHasErrors('customer_name');

        $this->delete($this->url("customers/$id"))->assertRedirect();
        $this->assertSame(0, DB::table('customers')->where('id', $id)->count());
    }

    public function test_customers_are_imported_from_sales_data_once_and_only_new_names(): void
    {
        $up = $this->uploadId($this->scn->companyId);
        $this->sale($this->scn->companyId, $up, 'Alpha', 'Banking');
        $this->sale($this->scn->companyId, $up, 'Alpha', 'Banking');       // same name again
        $this->sale($this->scn->companyId, $up, '  Beta  ');               // spaces are trimmed
        $this->sale($this->scn->companyId, $up, null);                     // no name: ignored
        $this->sale($this->scn->companyId, $up, '');                       // empty name: ignored
        $this->scn->customer('Gamma');                                     // already a customer
        $this->sale($this->scn->companyId, $up, 'Gamma');
        $otherUp = $this->uploadId($this->other->companyId);
        $this->sale($this->other->companyId, $otherUp, 'OtherCompanyCustomer');

        $this->post($this->url('customers/import'))->assertRedirect()->assertSessionHas('importCount', 2);

        $names = DB::table('customers')->where('company_id', $this->scn->companyId)->orderBy('customer_name')->pluck('customer_name')->all();
        $this->assertSame(['Alpha', 'Beta', 'Gamma'], $names);
        $this->assertSame('imported', DB::table('customers')->where('company_id', $this->scn->companyId)->where('customer_name', 'Alpha')->value('source'));
        $this->assertSame('Banking', DB::table('customers')->where('company_id', $this->scn->companyId)->where('customer_name', 'Alpha')->value('business_sector'));
        $this->assertSame(0, DB::table('customers')->where('customer_name', 'OtherCompanyCustomer')->where('company_id', $this->scn->companyId)->count());

        $this->post($this->url('customers/import'))->assertSessionHas('importCount', 0);
        $this->assertSame(3, DB::table('customers')->where('company_id', $this->scn->companyId)->count());
    }

    // ── Services ─────────────────────────────────────────────────────

    public function test_service_categories_and_items_can_be_added_changed_and_removed(): void
    {
        $this->post($this->url('service-categories'), ['category_name' => 'Tax'])->assertRedirect();
        $cat = DB::table('service_categories')->where('company_id', $this->scn->companyId)->where('category_name', 'Tax')->value('id');
        $this->assertNotNull($cat);

        $this->post($this->url("service-categories/$cat/items"), ['item_name' => 'VAT return', 'business_unit_name' => 'Tax BU'])->assertRedirect();
        $this->post($this->url("service-categories/$cat/items"), ['item_name' => 'Zakat'])->assertRedirect();
        $items = DB::table('service_items')->where('service_category_id', $cat)->orderBy('sort_order')->get();
        $this->assertSame(['VAT return', 'Zakat'], $items->pluck('item_name')->all());
        $this->assertSame('Tax BU', $items[0]->business_unit_name);
        $this->assertSame($this->scn->companyId, (int) $items[0]->company_id);

        $this->put($this->url("service-items/{$items[1]->id}"), ['item_name' => 'Zakat filing', 'is_active' => false])->assertRedirect();
        $row = DB::table('service_items')->where('id', $items[1]->id)->first();
        $this->assertSame('Zakat filing', $row->item_name);
        $this->assertSame(0, (int) $row->is_active);

        $this->put($this->url("service-categories/$cat"), ['category_name' => 'Taxation'])->assertRedirect();
        $this->assertSame('Taxation', DB::table('service_categories')->where('id', $cat)->value('category_name'));

        $this->delete($this->url("service-items/{$items[0]->id}"))->assertRedirect();
        $this->assertSame(0, DB::table('service_items')->where('id', $items[0]->id)->count());

        $this->delete($this->url("service-categories/$cat"))->assertRedirect();
        $this->assertSame(0, DB::table('service_categories')->where('id', $cat)->count());
    }

    public function test_service_rules(): void
    {
        $this->post($this->url('service-categories'), ['category_name' => ''])->assertSessionHasErrors('category_name');
        $this->post($this->url("service-categories/{$this->scn->categoryId}/items"), ['item_name' => ''])->assertSessionHasErrors('item_name');
        $item = $this->scn->serviceItem('X');
        $this->put($this->url("service-items/$item"), ['item_name' => ''])->assertSessionHasErrors('item_name');
        $this->put($this->url("service-categories/{$this->scn->categoryId}"), ['category_name' => ''])->assertSessionHasErrors('category_name');
    }

    // ── Manpower: departments and titles ─────────────────────────────

    public function test_a_department_is_added_changed_and_removed(): void
    {
        $this->post($this->url('departments'), ['department_name' => 'Delivery', 'cost_center' => 'cost_of_service', 'business_unit_name' => 'Advisory BU'])->assertRedirect();
        $row = DB::table('manpower_departments')->where('company_id', $this->scn->companyId)->where('department_name', 'Delivery')->first();
        $this->assertNotNull($row);
        $this->assertSame('cost_of_service', $row->cost_center);
        $this->assertSame('Advisory BU', $row->business_unit_name);

        $this->put($this->url("departments/{$row->id}"), ['department_name' => 'Delivery team', 'cost_center' => 'opex', 'business_unit_name' => null])->assertRedirect();
        $row = DB::table('manpower_departments')->where('id', $row->id)->first();
        $this->assertSame('Delivery team', $row->department_name);
        $this->assertSame('opex', $row->cost_center);
        $this->assertNull($row->business_unit_name);

        $this->delete($this->url("departments/{$row->id}"))->assertRedirect();
        $this->assertSame(0, DB::table('manpower_departments')->where('id', $row->id)->count());
    }

    public function test_department_and_title_rules(): void
    {
        $this->post($this->url('departments'), ['department_name' => 'X', 'cost_center' => 'nonsense'])->assertSessionHasErrors('cost_center');
        $this->post($this->url('departments'), ['department_name' => '', 'cost_center' => 'opex'])->assertSessionHasErrors('department_name');
        $this->post($this->url('titles'), ['title_name' => 'X', 'cost_center' => 'nonsense'])->assertSessionHasErrors('cost_center');
        $this->post($this->url('titles'), ['title_name' => '', 'cost_center' => 'opex'])->assertSessionHasErrors('title_name');
        $this->post($this->url('titles'), ['title_name' => 'X', 'cost_center' => 'opex', 'manpower_department_id' => 999999])->assertSessionHasErrors('manpower_department_id');
    }

    public function test_a_title_is_added_under_the_companys_own_department_and_is_never_a_branch_title(): void
    {
        $dept = $this->scn->department('Finance', 'admin_general');

        $this->post($this->url('titles'), ['title_name' => 'Accountant', 'cost_center' => 'admin_general', 'manpower_department_id' => $dept])->assertRedirect();

        $row = DB::table('manpower_titles')->where('company_id', $this->scn->companyId)->where('title_name', 'Accountant')->first();
        $this->assertNotNull($row);
        $this->assertSame($dept, (int) $row->manpower_department_id);
        $this->assertSame(0, (int) $row->is_branch_title);

        $this->put($this->url("titles/{$row->id}"), ['title_name' => 'Senior Accountant', 'cost_center' => 'admin_general'])->assertRedirect();
        $this->assertSame('Senior Accountant', DB::table('manpower_titles')->where('id', $row->id)->value('title_name'));

        $this->delete($this->url("titles/{$row->id}"))->assertRedirect();
        $this->assertSame(0, DB::table('manpower_titles')->where('id', $row->id)->count());
    }

    public function test_a_title_cannot_be_placed_under_another_companys_department(): void
    {
        $foreignDept = $this->other->department('Their Finance', 'admin_general');

        $this->post($this->url('titles'), ['title_name' => 'Planted', 'cost_center' => 'admin_general', 'manpower_department_id' => $foreignDept])
            ->assertSessionHasErrors('manpower_department_id');

        $this->assertSame(0, DB::table('manpower_titles')->where('title_name', 'Planted')->count());
    }

    // ── Expenses: categories and items ───────────────────────────────

    public function test_expense_categories_and_items_can_be_added_changed_and_removed(): void
    {
        $this->post($this->url('expense-categories'), ['category_name' => 'Premises', 'cost_center' => 'admin_general'])->assertRedirect();
        $cat = DB::table('expense_categories')->where('company_id', $this->scn->companyId)->where('category_name', 'Premises')->first();
        $this->assertNotNull($cat);
        $this->assertSame('admin_general', $cat->cost_center);

        $this->post($this->url("expense-categories/{$cat->id}/items"), ['item_name' => 'Rent', 'coa_code' => '5101', 'is_employee_expense' => false])->assertRedirect();
        $this->post($this->url("expense-categories/{$cat->id}/items"), ['item_name' => 'Training', 'is_employee_expense' => true])->assertRedirect();
        $items = DB::table('expense_items')->where('expense_category_id', $cat->id)->orderBy('id')->get();
        $this->assertSame(['Rent', 'Training'], $items->pluck('item_name')->all());
        $this->assertSame('5101', $items[0]->coa_code);
        $this->assertSame(1, (int) $items[1]->is_employee_expense);
        $this->assertSame($this->scn->companyId, (int) $items[0]->company_id);

        $this->put($this->url("expense-items/{$items[0]->id}"), ['item_name' => 'Office rent', 'is_active' => false])->assertRedirect();
        $row = DB::table('expense_items')->where('id', $items[0]->id)->first();
        $this->assertSame('Office rent', $row->item_name);
        $this->assertSame(0, (int) $row->is_active);

        $this->put($this->url("expense-categories/{$cat->id}"), ['category_name' => 'Premises and utilities', 'cost_center' => 'opex'])->assertRedirect();
        $row = DB::table('expense_categories')->where('id', $cat->id)->first();
        $this->assertSame('Premises and utilities', $row->category_name);
        $this->assertSame('opex', $row->cost_center);

        $this->delete($this->url("expense-items/{$items[1]->id}"))->assertRedirect();
        $this->assertSame(0, DB::table('expense_items')->where('id', $items[1]->id)->count());

        $this->delete($this->url("expense-categories/{$cat->id}"))->assertRedirect();
        $this->assertSame(0, DB::table('expense_categories')->where('id', $cat->id)->count());
    }

    public function test_expense_rules(): void
    {
        $this->post($this->url('expense-categories'), ['category_name' => 'X', 'cost_center' => 'nonsense'])->assertSessionHasErrors('cost_center');
        $this->post($this->url('expense-categories'), ['category_name' => '', 'cost_center' => 'opex'])->assertSessionHasErrors('category_name');
        $cat = $this->scn->expenseCategory('Premises', 'admin_general');
        $this->post($this->url("expense-categories/$cat/items"), ['item_name' => ''])->assertSessionHasErrors('item_name');
        $this->post($this->url("expense-categories/$cat/items"), ['item_name' => 'X', 'coa_code' => str_repeat('9', 101)])->assertSessionHasErrors('coa_code');
    }

    // ── Fixed assets ─────────────────────────────────────────────────

    public function test_a_fixed_asset_type_is_added_changed_and_removed(): void
    {
        $this->post($this->url('fixed-assets'), ['asset_name' => 'Servers'])->assertRedirect();
        $this->post($this->url('fixed-assets'), ['asset_name' => 'Laptops', 'is_employee_asset' => true])->assertRedirect();

        $rows = DB::table('fixed_asset_settings')->where('company_id', $this->scn->companyId)->orderBy('sort_order')->get();
        $this->assertSame(['Servers', 'Laptops'], $rows->pluck('asset_name')->all());
        $this->assertSame('general', $rows[1]->asset_type);
        $this->assertSame(0, (int) $rows[0]->is_employee_asset);
        $this->assertSame(1, (int) $rows[1]->is_employee_asset);

        $this->put($this->url("fixed-assets/{$rows[0]->id}"), ['asset_name' => 'Data servers', 'is_employee_asset' => false, 'is_active' => false])->assertRedirect();
        $row = DB::table('fixed_asset_settings')->where('id', $rows[0]->id)->first();
        $this->assertSame('Data servers', $row->asset_name);
        $this->assertSame(0, (int) $row->is_active);

        $this->post($this->url('fixed-assets'), ['asset_name' => ''])->assertSessionHasErrors('asset_name');

        $this->delete($this->url("fixed-assets/{$rows[1]->id}"))->assertRedirect();
        $this->assertSame(0, DB::table('fixed_asset_settings')->where('id', $rows[1]->id)->count());
    }

    // ── Who may do what ──────────────────────────────────────────────

    public function test_a_viewer_and_an_analyst_can_look_but_not_change_settings(): void
    {
        foreach (['viewer', 'analyst'] as $role) {
            $this->actingAs($this->userOf($role));
            $this->get($this->url())->assertOk();
            $this->post($this->url('customers'), ['customer_name' => "By $role"])->assertForbidden();
            $this->post($this->url('departments'), ['department_name' => 'X', 'cost_center' => 'opex'])->assertForbidden();
            $this->post($this->url('customers/import'))->assertForbidden();
        }

        $this->assertSame(0, DB::table('customers')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_a_manager_can_change_settings(): void
    {
        $this->actingAs($this->userOf('manager'));

        $this->post($this->url('customers'), ['customer_name' => 'By manager'])->assertRedirect();

        $this->assertSame(1, DB::table('customers')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_a_super_admin_can_manage_any_companys_settings(): void
    {
        $id = DB::table('users')->insertGetId([
            'company_id' => null, 'is_super_admin' => 1, 'role' => 'company_admin', 'is_active' => 1, 'name' => 'Super',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::findOrFail($id));

        $this->post($this->url('customers'), ['customer_name' => 'By super admin'])->assertRedirect();

        $this->assertSame(1, DB::table('customers')->where('company_id', $this->scn->companyId)->count());
    }
}
