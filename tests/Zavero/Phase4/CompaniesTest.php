<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  CompaniesTest  (Step 2 - the Super Admin's company management)
//
//  The sales process runs through this screen: create a client company,
//  choose its modules, set its subscription, switch it off. Proves:
//   - only the Super Admin can do any of it
//   - a company is created with the data typed and rules are enforced
//   - the subscription END DATE is calculated from start date + months
//   - module switches accept only real modules and replace the old list
//   - switching a company off, soft-deleting it
//   - who may open a company's profile page
// ══════════════════════════════════════════════════════════════════

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class CompaniesTest extends ZaveroTestCase
{
    private PlanScenario $other;
    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->other = new PlanScenario();
        $id = DB::table('users')->insertGetId([
            'company_id' => null, 'is_super_admin' => 1, 'role' => 'company_admin', 'is_active' => 1, 'name' => 'Super',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->super = User::findOrFail($id);
        $this->actingAs($this->super);
    }

    private function body(array $o = []): array
    {
        return $o + ['name' => 'Client ' . uniqid(), 'currency' => 'EGP', 'country' => 'Egypt'];
    }

    private function row(string $name): ?object
    {
        return DB::table('companies')->where('name', $name)->first();
    }

    private function props(string $url): array
    {
        return json_decode(json_encode($this->withoutVite()->get($url)->assertOk()->viewData('page')['props']), true);
    }

    // ── Only the Super Admin ─────────────────────────────────────────

    public function test_only_the_super_admin_can_manage_companies(): void
    {
        foreach (['company_admin', 'manager', 'analyst', 'viewer'] as $role) {
            $id = DB::table('users')->insertGetId([
                'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => $role, 'is_active' => 1, 'name' => $role,
                'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->actingAs(User::findOrFail($id));
            $cid = $this->scn->companyId;

            $this->get('/companies')->assertForbidden();
            $this->get('/companies/create')->assertForbidden();
            $this->post('/companies', $this->body(['name' => "By $role"]))->assertForbidden();
            $this->get("/companies/$cid/edit")->assertForbidden();
            $this->put("/companies/$cid", $this->body())->assertForbidden();
            $this->delete("/companies/$cid")->assertForbidden();
            $this->patch("/companies/$cid/toggle-active")->assertForbidden();
            $this->patch("/companies/$cid/modules", ['enabled_modules' => []])->assertForbidden();
        }

        $this->assertSame(0, DB::table('companies')->where('name', 'like', 'By %')->count());
        $this->assertNull(Company::find($this->scn->companyId)->deleted_at);
    }

    // ── The list ─────────────────────────────────────────────────────

    public function test_the_list_shows_every_company_with_its_user_count_and_subscription_status(): void
    {
        DB::table('companies')->where('id', $this->scn->companyId)->update([
            'subscription_start_date' => now()->subMonths(2)->toDateString(), 'subscription_duration_months' => 12,
            'subscription_end_date' => now()->addDays(10)->toDateString(),
        ]);

        $p = $this->props('/companies');
        $mine = collect($p['companies'])->firstWhere('id', $this->scn->companyId);

        $this->assertNotNull($mine);
        $this->assertSame(1, $mine['users_count']);
        $this->assertEquals(10, $mine['remaining_days']);
        $this->assertTrue($mine['is_expiring_soon']);
        $this->assertFalse($mine['is_expired']);
        $this->assertNotNull(collect($p['companies'])->firstWhere('id', $this->other->companyId));
        $this->assertSame(30, $p['warningDays']);
    }

    public function test_the_create_page_lists_the_modules_and_the_active_top_level_companies(): void
    {
        $child = $this->other->companyId;
        DB::table('companies')->where('id', $child)->update(['parent_id' => $this->scn->companyId]);
        $off = $this->scn->companyId;
        DB::table('companies')->where('id', $off)->update(['is_active' => 0]);

        $p = $this->props('/companies/create');

        $this->assertSame(array_keys(Company::MODULES), array_keys($p['modules']));
        $parentIds = array_column($p['parents'], 'id');
        $this->assertNotContains($child, $parentIds, 'A company that already has a parent cannot be offered as a parent.');
        $this->assertNotContains($off, $parentIds, 'A switched-off company cannot be offered as a parent.');
    }

    // ── Creating ─────────────────────────────────────────────────────

    public function test_a_company_is_created_with_the_data_typed(): void
    {
        $this->post('/companies', $this->body([
            'name' => 'Nile Advisory', 'trade_name' => 'Nile', 'tax_id' => '123-456', 'city' => 'Cairo', 'email' => 'info@nile.test',
            'website' => 'https://nile.test', 'fiscal_year_start' => '07', 'tax_type' => 'zakat', 'currency' => 'SAR',
            'enabled_modules' => ['sales_analysis', 'profitability'], 'parent_id' => $this->scn->companyId,
        ]))->assertRedirect(route('companies.index'));

        $c = Company::where('name', 'Nile Advisory')->first();
        $this->assertNotNull($c);
        $this->assertSame('Nile', $c->trade_name);
        $this->assertSame('SAR', $c->currency);
        $this->assertSame('07', $c->fiscal_year_start);
        $this->assertTrue($c->usesZakat());
        $this->assertSame(['sales_analysis', 'profitability'], $c->enabled_modules);
        $this->assertTrue($c->hasModule('sales_analysis'));
        $this->assertFalse($c->hasModule('statistica'));
        $this->assertSame($this->scn->companyId, (int) $c->parent_id);
        $this->assertNull($c->subscription_end_date);
    }

    public function test_company_rules(): void
    {
        $this->post('/companies', $this->body(['name' => '']))->assertSessionHasErrors('name');
        $this->post('/companies', $this->body(['name' => str_repeat('x', 256)]))->assertSessionHasErrors('name');
        $this->post('/companies', $this->body(['email' => 'not-an-email']))->assertSessionHasErrors('email');
        $this->post('/companies', $this->body(['website' => 'not a url']))->assertSessionHasErrors('website');
        $this->post('/companies', $this->body(['tax_type' => 'vat']))->assertSessionHasErrors('tax_type');
        $this->post('/companies', $this->body(['fiscal_year_start' => '13']))->assertSessionHasErrors('fiscal_year_start');
        $this->post('/companies', $this->body(['parent_id' => 999999]))->assertSessionHasErrors('parent_id');
        $this->post('/companies', $this->body(['established_year' => 1800]))->assertSessionHasErrors('established_year');
        $this->post('/companies', $this->body(['enabled_modules' => ['not_a_module']]))->assertSessionHasErrors('enabled_modules.0');
    }

    public function test_the_subscription_end_date_is_start_plus_the_months(): void
    {
        $this->post('/companies', $this->body(['name' => 'Twelve', 'subscription_start_date' => '2026-01-01', 'subscription_duration_months' => 12]))->assertRedirect();
        $this->post('/companies', $this->body(['name' => 'JanEnd', 'subscription_start_date' => '2026-01-31', 'subscription_duration_months' => 1]))->assertRedirect();
        $this->post('/companies', $this->body(['name' => 'LeapEnd', 'subscription_start_date' => '2028-01-31', 'subscription_duration_months' => 1]))->assertRedirect();

        $this->assertSame('2027-01-01', substr($this->row('Twelve')->subscription_end_date, 0, 10));
        $this->assertSame('2026-02-28', substr($this->row('JanEnd')->subscription_end_date, 0, 10), '31 Jan + 1 month must stop at the end of February, not spill into March.');
        $this->assertSame('2028-02-29', substr($this->row('LeapEnd')->subscription_end_date, 0, 10));
        $this->assertSame(12, (int) $this->row('Twelve')->subscription_duration_months);
    }

    public function test_subscription_start_and_months_must_be_given_together_and_within_range(): void
    {
        $this->post('/companies', $this->body(['subscription_start_date' => '2026-01-01']))->assertSessionHasErrors('subscription_duration_months');
        $this->post('/companies', $this->body(['subscription_duration_months' => 12]))->assertSessionHasErrors('subscription_start_date');
        $this->post('/companies', $this->body(['subscription_start_date' => '2026-01-01', 'subscription_duration_months' => 0]))->assertSessionHasErrors('subscription_duration_months');
        $this->post('/companies', $this->body(['subscription_start_date' => '2026-01-01', 'subscription_duration_months' => 121]))->assertSessionHasErrors('subscription_duration_months');
        $this->post('/companies', $this->body(['subscription_start_date' => 'garbage', 'subscription_duration_months' => 12]))->assertSessionHasErrors('subscription_start_date');
    }

    // ── Editing ──────────────────────────────────────────────────────

    public function test_the_edit_page_does_not_offer_the_company_as_its_own_parent(): void
    {
        $p = $this->props("/companies/{$this->scn->companyId}/edit");

        $this->assertSame($this->scn->companyId, $p['company']['id']);
        $this->assertNotContains($this->scn->companyId, array_column($p['parents'], 'id'));
        $this->assertContains($this->other->companyId, array_column($p['parents'], 'id'));
    }

    public function test_a_company_is_updated_and_the_end_date_is_recalculated(): void
    {
        $c = $this->scn->companyId;

        $this->put("/companies/$c", $this->body(['name' => 'Renamed Co', 'subscription_start_date' => '2026-03-01', 'subscription_duration_months' => 6]))
            ->assertRedirect(route('companies.show', $c));

        $row = DB::table('companies')->where('id', $c)->first();
        $this->assertSame('Renamed Co', $row->name);
        $this->assertSame('2026-09-01', substr($row->subscription_end_date, 0, 10));

        $this->put("/companies/$c", $this->body(['name' => 'Renamed Co']))->assertRedirect();
        $row = DB::table('companies')->where('id', $c)->first();
        $this->assertNull($row->subscription_end_date, 'Clearing the subscription fields must clear the end date.');
        $this->assertNull($row->subscription_start_date);
        $this->assertNull($row->subscription_duration_months);
    }

    public function test_update_rules(): void
    {
        $c = $this->scn->companyId;
        $this->put("/companies/$c", $this->body(['name' => '']))->assertSessionHasErrors('name');
        $this->put("/companies/$c", $this->body(['tax_type' => 'x']))->assertSessionHasErrors('tax_type');
    }

    // ── Modules ──────────────────────────────────────────────────────

    public function test_the_module_list_is_replaced_and_can_be_emptied(): void
    {
        $c = $this->scn->companyId;

        $this->patch("/companies/$c/modules", ['enabled_modules' => ['statistica', 'loan_calculator']])->assertRedirect();
        $this->assertSame(['statistica', 'loan_calculator'], Company::find($c)->enabled_modules);

        $this->patch("/companies/$c/modules", ['enabled_modules' => ['profitability']])->assertRedirect();
        $this->assertSame(['profitability'], Company::find($c)->enabled_modules);

        $this->patch("/companies/$c/modules", [])->assertRedirect();
        $this->assertSame([], Company::find($c)->enabled_modules);
        $this->assertFalse(Company::find($c)->hasModule('profitability'));
    }

    public function test_an_unknown_module_is_refused_and_nothing_changes(): void
    {
        $c = $this->scn->companyId;
        $before = Company::find($c)->enabled_modules;

        $this->patch("/companies/$c/modules", ['enabled_modules' => ['statistica', 'hacking_tools']])->assertSessionHasErrors('enabled_modules.1');

        $this->assertSame($before, Company::find($c)->enabled_modules);
    }

    public function test_a_module_switched_off_here_closes_the_screen_for_the_company(): void
    {
        $c = $this->scn->companyId;
        $this->patch("/companies/$c/modules", ['enabled_modules' => ['statistica']])->assertRedirect();

        $this->actingAs(User::findOrFail($this->scn->userId));

        $this->get("/companies/$c/statistica")->assertOk();
        $this->get("/companies/$c/sales")->assertForbidden();
    }

    // ── Switching off and deleting ───────────────────────────────────

    public function test_a_company_can_be_switched_off_and_on(): void
    {
        $c = $this->scn->companyId;

        $this->patch("/companies/$c/toggle-active")->assertRedirect();
        $this->assertFalse((bool) Company::find($c)->is_active);

        $this->patch("/companies/$c/toggle-active")->assertRedirect();
        $this->assertTrue((bool) Company::find($c)->is_active);
    }

    public function test_deleting_a_company_keeps_the_row_but_hides_it(): void
    {
        $c = $this->other->companyId;

        $this->delete("/companies/$c")->assertRedirect(route('companies.index'));

        $this->assertNull(Company::find($c));
        $this->assertNotNull(DB::table('companies')->where('id', $c)->value('deleted_at'), 'Company deletion must be recoverable (soft delete).');
        $this->assertNotContains($c, array_column($this->props('/companies')['companies'], 'id'));
    }

    // ── The profile page ─────────────────────────────────────────────

    public function test_the_profile_page_shows_the_user_and_admin_counts(): void
    {
        DB::table('users')->insert([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'V',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $p = $this->props("/companies/{$this->scn->companyId}");

        $this->assertSame(2, $p['userCount']);
        $this->assertSame(1, $p['adminCount']);
    }

    public function test_a_user_can_open_their_own_companys_profile_but_not_another(): void
    {
        $this->actingAs(User::findOrFail($this->scn->userId));

        $this->get("/companies/{$this->scn->companyId}")->assertOk();
        $this->get("/companies/{$this->other->companyId}")->assertForbidden();
    }
}
