<?php

namespace Tests\Zavero\Phase3;

// ══════════════════════════════════════════════════════════════════
//  SettingsOwnershipTest  (finding F1 - Company Settings)
//
//  The attack: a user of Company B opens THEIR OWN company's Settings
//  address, but types a record number that belongs to Company A.
//  The app must refuse (not found / forbidden) and must leave Company A's
//  record exactly as it was. This is the same attack for every kind of
//  Settings record: customers, service categories and items, departments,
//  titles, expense categories and items, fixed assets.
//
//  Also proves the fix did not break normal use: a user can still change
//  and delete their OWN records.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class SettingsOwnershipTest extends ZaveroTestCase
{
    private PlanScenario $victim;     // Company A - owns the records being attacked
    private PlanScenario $attacker;   // Company B - the intruder's own company

    protected function setUp(): void
    {
        parent::setUp();
        $this->victim   = $this->scn;
        $this->attacker = new PlanScenario();
        $this->actingAs(User::findOrFail($this->attacker->userId));   // company_admin of Company B
    }

    /** The intruder's address: their OWN company, then the victim's record. */
    private function settingsUrl(string $path): string
    {
        return "/companies/{$this->attacker->companyId}/settings/{$path}";
    }

    private function assertRefused(int $status, string $what): void
    {
        $this->assertContains($status, [403, 404], "$what was NOT refused (status $status) - another company's record can be changed.");
    }

    private function titleId(PlanScenario $c): int
    {
        return DB::table('manpower_titles')->insertGetId([
            'company_id' => $c->companyId, 'manpower_department_id' => $c->department('Dept ' . uniqid(), 'opex'),
            'title_name' => 'Analyst', 'cost_center' => 'opex', 'sort_order' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function assetId(PlanScenario $c): int
    {
        return DB::table('fixed_asset_settings')->insertGetId([
            'company_id' => $c->companyId, 'asset_name' => 'Laptop', 'asset_type' => 'general',
            'is_employee_asset' => 0, 'is_active' => 1, 'sort_order' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ── The attack: every record type, change and delete ─────────────

    public function test_customer_of_another_company_cannot_be_changed_or_deleted(): void
    {
        $id = $this->victim->customer('Real Customer');

        $this->assertRefused($this->put($this->settingsUrl("customers/$id"), ['customer_name' => 'HACKED'])->getStatusCode(), 'Change customer');
        $this->assertRefused($this->delete($this->settingsUrl("customers/$id"))->getStatusCode(), 'Delete customer');

        $this->assertSame('Real Customer', DB::table('customers')->where('id', $id)->value('customer_name'));
    }

    public function test_service_category_of_another_company_cannot_be_changed_or_deleted(): void
    {
        $id = $this->victim->categoryId;

        $this->assertRefused($this->put($this->settingsUrl("service-categories/$id"), ['category_name' => 'HACKED'])->getStatusCode(), 'Change service category');
        $this->assertRefused($this->delete($this->settingsUrl("service-categories/$id"))->getStatusCode(), 'Delete service category');

        $this->assertSame('Consulting', DB::table('service_categories')->where('id', $id)->value('category_name'));
    }

    public function test_service_item_of_another_company_cannot_be_changed_or_deleted(): void
    {
        $id = $this->victim->serviceItem('Real Service');

        $this->assertRefused($this->put($this->settingsUrl("service-items/$id"), ['item_name' => 'HACKED'])->getStatusCode(), 'Change service item');
        $this->assertRefused($this->delete($this->settingsUrl("service-items/$id"))->getStatusCode(), 'Delete service item');

        $this->assertSame('Real Service', DB::table('service_items')->where('id', $id)->value('item_name'));
    }

    public function test_department_of_another_company_cannot_be_changed_or_deleted(): void
    {
        $id = $this->victim->department('Real Dept', 'opex');

        $this->assertRefused($this->put($this->settingsUrl("departments/$id"), ['department_name' => 'HACKED', 'cost_center' => 'opex'])->getStatusCode(), 'Change department');
        $this->assertRefused($this->delete($this->settingsUrl("departments/$id"))->getStatusCode(), 'Delete department');

        $this->assertSame('Real Dept', DB::table('manpower_departments')->where('id', $id)->value('department_name'));
    }

    public function test_title_of_another_company_cannot_be_changed_or_deleted(): void
    {
        $id = $this->titleId($this->victim);

        $this->assertRefused($this->put($this->settingsUrl("titles/$id"), ['title_name' => 'HACKED', 'cost_center' => 'opex'])->getStatusCode(), 'Change title');
        $this->assertRefused($this->delete($this->settingsUrl("titles/$id"))->getStatusCode(), 'Delete title');

        $this->assertSame('Analyst', DB::table('manpower_titles')->where('id', $id)->value('title_name'));
    }

    public function test_expense_category_of_another_company_cannot_be_changed_or_deleted(): void
    {
        $id = $this->victim->expenseCategory('Real Category', 'admin_general');

        $this->assertRefused($this->put($this->settingsUrl("expense-categories/$id"), ['category_name' => 'HACKED', 'cost_center' => 'opex'])->getStatusCode(), 'Change expense category');
        $this->assertRefused($this->delete($this->settingsUrl("expense-categories/$id"))->getStatusCode(), 'Delete expense category');

        $this->assertSame('Real Category', DB::table('expense_categories')->where('id', $id)->value('category_name'));
    }

    public function test_expense_item_of_another_company_cannot_be_changed_or_deleted(): void
    {
        $cat = $this->victim->expenseCategory('Premises', 'admin_general');
        $id  = $this->victim->expenseItem($cat, 'Rent');

        $this->assertRefused($this->put($this->settingsUrl("expense-items/$id"), ['item_name' => 'HACKED'])->getStatusCode(), 'Change expense item');
        $this->assertRefused($this->delete($this->settingsUrl("expense-items/$id"))->getStatusCode(), 'Delete expense item');

        $this->assertSame('Rent', DB::table('expense_items')->where('id', $id)->value('item_name'));
    }

    public function test_fixed_asset_of_another_company_cannot_be_changed_or_deleted(): void
    {
        $id = $this->assetId($this->victim);

        $this->assertRefused($this->put($this->settingsUrl("fixed-assets/$id"), ['asset_name' => 'HACKED'])->getStatusCode(), 'Change fixed asset');
        $this->assertRefused($this->delete($this->settingsUrl("fixed-assets/$id"))->getStatusCode(), 'Delete fixed asset');

        $this->assertSame('Laptop', DB::table('fixed_asset_settings')->where('id', $id)->value('asset_name'));
    }

    // ── The attack: adding an item under another company's category ──

    public function test_cannot_add_a_service_item_under_another_companys_category(): void
    {
        $cat = $this->victim->categoryId;
        $before = DB::table('service_items')->where('service_category_id', $cat)->count();

        $this->assertRefused($this->post($this->settingsUrl("service-categories/$cat/items"), ['item_name' => 'PLANTED'])->getStatusCode(), 'Add service item under foreign category');

        $this->assertSame($before, DB::table('service_items')->where('service_category_id', $cat)->count());
    }

    public function test_cannot_add_an_expense_item_under_another_companys_category(): void
    {
        $cat = $this->victim->expenseCategory('Premises', 'admin_general');

        $this->assertRefused($this->post($this->settingsUrl("expense-categories/$cat/items"), ['item_name' => 'PLANTED'])->getStatusCode(), 'Add expense item under foreign category');

        $this->assertSame(0, DB::table('expense_items')->where('expense_category_id', $cat)->count());
    }

    // ── Normal use still works ───────────────────────────────────────

    public function test_a_user_can_still_change_and_delete_their_own_records(): void
    {
        $customer = $this->attacker->customer('Mine');
        $item     = $this->attacker->serviceItem('Mine Service');

        $this->put($this->settingsUrl("customers/$customer"), ['customer_name' => 'Renamed'])->assertRedirect();
        $this->assertSame('Renamed', DB::table('customers')->where('id', $customer)->value('customer_name'));

        $this->put($this->settingsUrl("service-items/$item"), ['item_name' => 'Renamed Service'])->assertRedirect();
        $this->assertSame('Renamed Service', DB::table('service_items')->where('id', $item)->value('item_name'));

        $this->delete($this->settingsUrl("customers/$customer"))->assertRedirect();
        $this->assertSame(0, DB::table('customers')->where('id', $customer)->count());
    }
}
