<?php

namespace Tests\Zavero\Phase5;

// ══════════════════════════════════════════════════════════════════
//  OpeningBalanceSaveTest  (the Opening Balances screen)
//
//  Where the company types what it owns and owes on the day before the
//  plan starts: cash, receivables, fixed assets, loans, equity ...
//
//  Checked:
//    - the page: as-of date = day before the plan starts, 12 plan months,
//      the company's own fixed-asset types, nothing saved yet
//    - saving stores every block, once per plan (never a second row)
//    - the as-of date is worked out by the server (a typed one is ignored)
//    - what was saved is shown back
//    - what was saved is what the results then use
//    - bad numbers and wrong types are refused
//    - other companies cannot read or change it; a viewer can only look
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class OpeningBalanceSaveTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->plan = $this->scn->plan(['tax' => 0]);
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function pageUrl(?FinancialAnnualPlan $plan = null, ?PlanScenario $as = null): string
    {
        return route('company.plans.opening-balance', [($as ?? $this->scn)->companyId, ($plan ?? $this->plan)->id]);
    }

    private function saveUrl(?FinancialAnnualPlan $plan = null, ?PlanScenario $as = null): string
    {
        return route('company.plans.opening-balance.save', [($as ?? $this->scn)->companyId, ($plan ?? $this->plan)->id]);
    }

    private function payload(array $o = []): array
    {
        return array_merge([
            'cash_bank'           => 100000,
            'oda_amount'          => 0,
            'fixed_assets'        => [['name' => 'Servers', 'gross_amount' => 120000, 'accum_dep' => 20000,
                                       'monthly_dep_amount' => 1000, 'dep_months_remaining' => 8]],
            'accounts_receivable' => ['amount' => 30000, 'settlement_schedule' => [['month' => '2026-02', 'amount' => 30000]]],
            'accounts_payable'    => ['amount' => 10000, 'settlement_schedule' => [['month' => '2026-01', 'amount' => 10000]]],
            'equity'              => ['paid_up_capital' => 220000, 'retained_earnings' => 0],
            'totals'              => ['total_assets' => 250000, 'total_liabilities' => 10000, 'total_equity' => 240000, 'total_net_fa' => 100000],
            'is_balanced'         => true,
            'notes'               => 'Audited figures',
        ], $o);
    }

    private function row(?FinancialAnnualPlan $plan = null): ?object
    {
        return DB::table('plan_opening_balances')->where('plan_id', ($plan ?? $this->plan)->id)->first();
    }

    // ── The page ─────────────────────────────────────────────────────

    public function test_the_page_opens_with_the_day_before_the_plan_and_twelve_months(): void
    {
        DB::table('fixed_asset_settings')->insert([
            'company_id' => $this->scn->companyId, 'asset_name' => 'Laptops', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $other = new PlanScenario();
        DB::table('fixed_asset_settings')->insert([
            'company_id' => $other->companyId, 'asset_name' => 'Their Crane', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get($this->pageUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('FinancialPlan/OpeningBalances')
            ->where('asOfDate', '2025-12-31')
            ->where('planMonths', ['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'])
            ->where('fixedAssetOptions', ['Laptops'])
            ->where('savedData', null)
        );
    }

    public function test_a_plan_starting_in_april_has_months_from_april_and_an_as_of_date_of_march_31(): void
    {
        $this->plan->update(['start_date' => '2026-04-01', 'end_date' => '2027-03-31']);

        $this->get($this->pageUrl())->assertInertia(fn (Assert $page) => $page
            ->where('asOfDate', '2026-03-31')
            ->where('planMonths.0', '2026-04')
            ->where('planMonths.11', '2027-03')
        );
    }

    // ── Saving ───────────────────────────────────────────────────────

    public function test_saving_stores_every_block_and_points_to_the_results(): void
    {
        $this->postJson($this->saveUrl(), $this->payload())
            ->assertOk()
            ->assertJson(['success' => true, 'redirect' => route('company.plans.results', [$this->scn->companyId, $this->plan->id])]);

        $row = $this->row();
        $this->assertEquals(100000.0, (float) $row->cash_bank);
        $this->assertEquals(0.0, (float) $row->oda_amount);
        $this->assertSame('Audited figures', $row->notes);
        $this->assertSame('Servers', json_decode($row->fixed_assets, true)[0]['name']);
        $this->assertEquals(30000.0, json_decode($row->accounts_receivable, true)['amount']);
        $this->assertSame('2026-02', json_decode($row->accounts_receivable, true)['settlement_schedule'][0]['month']);
        $this->assertEquals(10000.0, json_decode($row->accounts_payable, true)['amount']);
        $this->assertEquals(220000.0, json_decode($row->equity_data, true)['paid_up_capital']);
        $this->assertEquals(250000.0, (float) $row->total_assets);
        $this->assertEquals(10000.0, (float) $row->total_liabilities);
        $this->assertEquals(240000.0, (float) $row->total_equity);
        $this->assertEquals(100000.0, (float) $row->total_net_fa);
        $this->assertTrue((bool) $row->is_balanced);
        $this->assertSame($this->scn->companyId, (int) $row->company_id);
    }

    public function test_the_as_of_date_is_worked_out_by_the_server(): void
    {
        $this->postJson($this->saveUrl(), $this->payload(['as_of_date' => '1999-01-01']))->assertOk();

        $this->assertSame('2025-12-31', substr((string) $this->row()->as_of_date, 0, 10));
    }

    public function test_saving_again_updates_the_same_row(): void
    {
        $this->postJson($this->saveUrl(), $this->payload())->assertOk();
        $this->postJson($this->saveUrl(), $this->payload(['cash_bank' => 555, 'notes' => '']))->assertOk();

        $this->assertSame(1, DB::table('plan_opening_balances')->where('plan_id', $this->plan->id)->count());
        $this->assertEquals(555.0, (float) $this->row()->cash_bank);
        $this->assertNull($this->row()->notes, 'an empty note is stored as nothing');
    }

    public function test_an_empty_save_stores_zeros_and_empty_lists(): void
    {
        $this->postJson($this->saveUrl(), [])->assertOk();

        $row = $this->row();
        $this->assertEquals(0.0, (float) $row->cash_bank);
        $this->assertEquals(0.0, (float) $row->oda_amount);
        $this->assertSame([], json_decode($row->fixed_assets, true));
        $this->assertEquals(0.0, json_decode($row->accounts_receivable, true)['amount']);
        $this->assertSame([], json_decode($row->other_debtors, true));
        $this->assertFalse((bool) $row->is_balanced);
    }

    public function test_what_was_saved_is_shown_back_on_the_page(): void
    {
        $this->postJson($this->saveUrl(), $this->payload())->assertOk();

        $this->get($this->pageUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('savedData.cash_bank', fn ($v) => abs($v - 100000) < 0.01)
            ->where('savedData.notes', 'Audited figures')
            ->where('savedData.fixed_assets.0.name', 'Servers')
            ->where('savedData.accounts_receivable.amount', fn ($v) => abs($v - 30000) < 0.01)
            ->where('savedData.equity.paid_up_capital', fn ($v) => abs($v - 220000) < 0.01)
            ->where('savedData.as_of_date', '2025-12-31')
            ->where('savedData.is_balanced', true)
            ->where('planNav.statuses.opening_balance.is_saved', true)
        );
    }

    public function test_the_saved_opening_balance_is_what_the_results_use(): void
    {
        $si = $this->scn->serviceItem('Audit');
        $this->scn->forecast($this->plan, $si, $this->flat(10000));
        $this->scn->collectionTerm($this->plan, $si, 'cash');

        $this->postJson($this->saveUrl(), $this->payload())->assertOk();
        $r = $this->scn->results($this->plan);

        // existing server: 1,000 a month for 8 months
        $this->assertMonths([1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 0, 0, 0, 0], $r['pl']['depreciation']);
        $this->assertMoney(120000, $r['depreciation']['ob_gross_fa']);
        // opening receivable 30,000 arrives in February, payable 10,000 is paid in January:
        // January cash = 100,000 + 10,000 revenue - 10,000 paid; February adds 30,000 + 10,000
        $this->assertMoney(100000, $r['oda']['ending_cash'][0]);
        $this->assertMoney(140000, $r['oda']['ending_cash'][1]);
    }

    // ── Bad input ────────────────────────────────────────────────────

    public function test_bad_numbers_and_types_are_refused_and_nothing_is_saved(): void
    {
        $this->postJson($this->saveUrl(), $this->payload(['cash_bank' => -1]))->assertStatus(422)->assertJsonValidationErrors('cash_bank');
        $this->postJson($this->saveUrl(), $this->payload(['cash_bank' => 'lots']))->assertStatus(422)->assertJsonValidationErrors('cash_bank');
        $this->postJson($this->saveUrl(), $this->payload(['oda_amount' => -5]))->assertStatus(422)->assertJsonValidationErrors('oda_amount');
        $this->postJson($this->saveUrl(), $this->payload(['notes' => str_repeat('x', 501)]))->assertStatus(422)->assertJsonValidationErrors('notes');
        $this->postJson($this->saveUrl(), $this->payload(['fixed_assets' => 'not a list']))->assertStatus(422)->assertJsonValidationErrors('fixed_assets');
        $this->postJson($this->saveUrl(), $this->payload(['equity' => 'none']))->assertStatus(422)->assertJsonValidationErrors('equity');
        $this->postJson($this->saveUrl(), $this->payload(['is_balanced' => 'maybe']))->assertStatus(422)->assertJsonValidationErrors('is_balanced');

        $this->assertNull($this->row());
    }

    // ── Plans ────────────────────────────────────────────────────────

    public function test_each_plan_keeps_its_own_opening_balance(): void
    {
        $second = $this->scn->plan(['tax' => 0, 'name' => 'Second']);

        $this->postJson($this->saveUrl($this->plan), $this->payload(['cash_bank' => 1]))->assertOk();
        $this->postJson($this->saveUrl($second), $this->payload(['cash_bank' => 2]))->assertOk();

        $this->assertEquals(1.0, (float) $this->row($this->plan)->cash_bank);
        $this->assertEquals(2.0, (float) $this->row($second)->cash_bank);
    }

    // ── Who may use it ───────────────────────────────────────────────

    public function test_another_companys_user_cannot_read_or_change_it(): void
    {
        $this->postJson($this->saveUrl(), $this->payload(['cash_bank' => 777]))->assertOk();

        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->get($this->pageUrl())->assertForbidden();
        $this->postJson($this->saveUrl(), $this->payload(['cash_bank' => 1]))->assertForbidden();
        $this->get($this->pageUrl($this->plan, $other))->assertNotFound();
        $this->postJson($this->saveUrl($this->plan, $other), $this->payload(['cash_bank' => 1]))->assertNotFound();

        $this->assertEquals(777.0, (float) $this->row()->cash_bank);
        $this->assertSame(0, DB::table('plan_opening_balances')->where('company_id', $other->companyId)->count());
    }

    public function test_a_viewer_can_look_but_not_save(): void
    {
        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($viewer));

        $this->get($this->pageUrl())->assertOk();
        $this->postJson($this->saveUrl(), $this->payload())->assertForbidden();
        $this->assertNull($this->row());
    }

    // ── The "Opening Balance" step in the plan list ──────────────────

    public function test_saving_the_opening_balance_marks_the_step_as_done(): void
    {
        // the test scenario builds plans with the step already ticked - start from "not done"
        $this->plan->update(['has_opening_balance' => false]);
        $this->assertFalse((bool) $this->plan->fresh()->has_opening_balance);

        $this->postJson($this->saveUrl(), $this->payload())->assertOk();

        $fresh = $this->plan->fresh();
        $this->assertTrue((bool) $fresh->has_opening_balance, 'the dash in the plan list turns blue');
        $this->assertSame('Ready for Results', $fresh->stage);
    }

    public function test_the_plan_list_reports_the_step_as_done_after_saving(): void
    {
        $this->postJson($this->saveUrl(), $this->payload())->assertOk();

        $this->get(route('company.plans.index', $this->scn->companyId))
            ->assertOk()->assertInertia(function (Assert $page) {
                $plans = collect($page->toArray()['props']['plans']);
                $this->assertTrue((bool) $plans->firstWhere('id', $this->plan->id)['has_opening_balance']);
                return $page;
            });
    }

    public function test_the_modified_plans_of_that_master_are_complete_too(): void
    {
        $q1 = $this->scn->plan(['tax' => 0, 'parent' => $this->plan->id, 'stage' => 'q1', 'name' => 'Modified Q1']);
        $q2 = $this->scn->plan(['tax' => 0, 'parent' => $q1->id, 'stage' => 'q2', 'name' => 'Modified Q2']);
        foreach ([$this->plan, $q1, $q2] as $p) {
            $p->update(['has_opening_balance' => false]);
        }

        $this->postJson($this->saveUrl(), $this->payload())->assertOk();

        $this->assertTrue((bool) $q1->fresh()->has_opening_balance);
        $this->assertTrue((bool) $q2->fresh()->has_opening_balance);
    }

    public function test_saving_one_plan_does_not_mark_another_masters_plan(): void
    {
        $other = $this->scn->plan(['tax' => 0, 'name' => 'Another plan']);
        $other->update(['has_opening_balance' => false]);
        $this->plan->update(['has_opening_balance' => false]);

        $this->postJson($this->saveUrl(), $this->payload())->assertOk();

        $this->assertFalse((bool) $other->fresh()->has_opening_balance);
    }
}
