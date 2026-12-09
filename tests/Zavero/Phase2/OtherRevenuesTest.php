<?php

namespace Tests\Zavero\Phase2;

// ══════════════════════════════════════════════════════════════════
//  OtherRevenuesTest
//
//  "Other Revenues" are extra income lines worked out as a percentage of
//  one or more service items' revenue (for example a 5% commission), each
//  with its own cost lines (a % of that other revenue) and its own
//  collection terms (revenue) and payment terms (costs).
//
//  Rules checked (all calculated by hand):
//    - other revenue = pct x the chosen service items' revenue, month by month
//    - it is ADDED to total revenue; its costs are Cost of Service
//      (so they reduce Gross Profit), never an operating expense
//    - collection / payment terms move cash and the balance sheet only,
//      never the P&L, and the books always balance
//    - Modified plans copy everything, and locked months use ACTUALS
//
//  Findings (ZSP-018, 019, 020 FIXED)
//    ZSP-018  The plan flag behind the "Other Revenues saved" dot on the plan
//             navigation does not exist on the plan table, so the dot can
//             never turn on.
//    ZSP-019  FIXED. Modified plans now use the ACTUAL other revenue and
//             other-revenue costs typed for the locked months (the right
//             section is read and copied rows are mapped back to the master).
//    ZSP-020  FIXED. Other revenue recognised but not yet collected is now a
//             receivable (or deferred revenue if collected in advance).
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class OtherRevenuesTest extends ZaveroTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function url(FinancialAnnualPlan $plan, string $name = 'other-revenues'): string
    {
        return route("company.plans.$name", [$this->scn->companyId, $plan->id]);
    }

    /** Plan with one service item at 100,000 a month, collected in cash. Returns [plan, serviceItemId]. */
    private function plan(): array
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0]);
        $this->scn->forecast($plan, $si, $this->flat(100000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 5000000, 'equity' => 5000000]);

        return [$plan, $si];
    }

    private function pct(float $p): array
    {
        return array_fill(0, 12, $p);
    }

    private function save(FinancialAnnualPlan $plan, array $rows)
    {
        return $this->postJson($this->url($plan), ['other_revenues' => $rows])->assertOk();
    }

    /** A "Commission" other revenue: 5% of the service item, cash, with one 20% cost paid in cash. */
    private function commission(int $si, array $o = []): array
    {
        return $o + [
            'name' => 'Commission', 'service_item_ids' => [$si], 'pct_values' => $this->pct(5),
            'collection_terms' => ['term_type' => 'cash'],
            'costs' => [['name' => 'Referral fee', 'pct_values' => $this->pct(20), 'payment_terms' => ['preset' => 'cash']]],
        ];
    }

    private function assertBalanced(array $r): void
    {
        foreach ($r['balance_sheet']['months'] as $i => $m) {
            $this->assertTrue($m['is_balanced'], 'balance sheet balanced in month '.($i + 1));
        }
    }

    // ── The amount ───────────────────────────────────────────────────

    public function test_other_revenue_is_a_percentage_of_the_chosen_service_item(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si)]);

        $r = $this->scn->results($plan);
        $this->assertMonths($this->flat(5000), $r['other_rev']['other_revenue_gross'], '5% of 100,000');
        $this->assertMoney(60000, $r['other_rev']['annual_gross']);
    }

    public function test_it_follows_a_percentage_that_changes_by_month(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si, ['pct_values' => [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11]])]);

        $r = $this->scn->results($plan);
        $this->assertMonths([0, 1000, 2000, 3000, 4000, 5000, 6000, 7000, 8000, 9000, 10000, 11000], $r['other_rev']['other_revenue_gross'], 'month by month');
    }

    public function test_it_adds_up_several_service_items(): void
    {
        [$plan, $si1] = $this->plan();
        $si2 = $this->scn->serviceItem('Training');
        $this->scn->forecast($plan, $si2, $this->flat(40000));
        $this->scn->collectionTerm($plan, $si2, 'cash');

        $this->save($plan, [$this->commission($si1, ['service_item_ids' => [$si1, $si2]])]);

        // 5% of (100,000 + 40,000).
        $this->assertMonths($this->flat(7000), $this->scn->results($plan)['other_rev']['other_revenue_gross'], 'both items');
    }

    public function test_a_service_item_not_chosen_does_not_count(): void
    {
        [$plan, $si1] = $this->plan();
        $si2 = $this->scn->serviceItem('Training');
        $this->scn->forecast($plan, $si2, $this->flat(40000));
        $this->scn->collectionTerm($plan, $si2, 'cash');

        $this->save($plan, [$this->commission($si1, ['service_item_ids' => [$si2]])]);
        $this->assertMonths($this->flat(2000), $this->scn->results($plan)['other_rev']['other_revenue_gross'], '5% of Training only');
    }

    public function test_two_other_revenues_are_reported_separately_and_added(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [
            $this->commission($si, ['name' => 'Commission', 'costs' => []]),
            $this->commission($si, ['name' => 'Licence fee', 'pct_values' => $this->pct(2), 'costs' => []]),
        ]);

        $o = $this->scn->results($plan)['other_rev'];
        $this->assertCount(2, $o['lines']);
        $this->assertSame(['Commission', 'Licence fee'], array_column($o['lines'], 'name'));
        $this->assertMonths($this->flat(7000), $o['other_revenue_gross'], 'total');
    }

    public function test_only_the_months_filled_in_count_a_short_list_is_padded_with_zeros(): void
    {
        [$plan, $si] = $this->plan();
        // The screen always sends 12 values; a short list means "these first months only".
        $this->save($plan, [$this->commission($si, ['pct_values' => [5, 5, 5]])]);

        $this->assertMonths([5000, 5000, 5000, 0, 0, 0, 0, 0, 0, 0, 0, 0], $this->scn->results($plan)['other_rev']['other_revenue_gross'], 'first three months');
        $this->assertCount(12, DB::table('plan_other_revenues')->where('plan_id', $plan->id)->get()->map(fn ($r) => json_decode($r->pct_values))->first());
    }

    // ── Costs ────────────────────────────────────────────────────────

    public function test_costs_are_a_percentage_of_the_other_revenue_not_of_the_service_item(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si)]);

        // 20% of the 5,000 commission = 1,000.
        $this->assertMonths($this->flat(1000), $this->scn->results($plan)['other_rev']['other_revenue_costs'], 'costs');
    }

    public function test_several_cost_lines_add_up(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si, ['costs' => [
            ['name' => 'Referral fee', 'pct_values' => $this->pct(20), 'payment_terms' => ['preset' => 'cash']],
            ['name' => 'Platform fee', 'pct_values' => $this->pct(10), 'payment_terms' => ['preset' => 'cash']],
        ]])]);

        $this->assertMonths($this->flat(1500), $this->scn->results($plan)['other_rev']['other_revenue_costs'], '30% of 5,000');
    }

    // ── Into the P&L ─────────────────────────────────────────────────

    public function test_other_revenue_adds_to_total_revenue_and_its_costs_are_cost_of_service(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si)]);

        $pl = $this->scn->results($plan)['pl'];

        $this->assertMonths($this->flat(100000), $pl['gross_revenue'], 'service revenue');
        $this->assertMonths($this->flat(5000), $pl['other_rev_gross'], 'other revenue');
        $this->assertMonths($this->flat(105000), $pl['total_revenue'], 'total revenue');
        $this->assertMonths($this->flat(1000), $pl['other_rev_costs_cos'], 'its costs');
        $this->assertMonths($this->flat(1000), $pl['cost_of_service'], 'sit in cost of service');
        $this->assertMonths($this->flat(104000), $pl['gross_profit'], 'gross profit = 105,000 - 1,000');
        $this->assertMonths($this->flat(104000), $pl['ebitda'], 'EBITDA');
    }

    public function test_no_other_revenue_changes_nothing(): void
    {
        [$plan] = $this->plan();
        $pl = $this->scn->results($plan)['pl'];

        $this->assertMonths($this->flat(0), $pl['other_rev_gross'], 'none');
        $this->assertMonths($this->flat(100000), $pl['total_revenue'], 'just the service revenue');
    }

    // ── Cash and balance sheet ───────────────────────────────────────

    private function net60Plan(): FinancialAnnualPlan
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si, ['collection_terms' => ['term_type' => 'net60'], 'costs' => []])]);

        return $plan;
    }

    public function test_revenue_collected_after_60_days_is_recognised_at_once_and_arrives_two_months_later(): void
    {
        $r = $this->scn->results($this->net60Plan());

        $this->assertMonths($this->flat(5000), $r['pl']['other_rev_gross'], 'recognised at once');
        $this->assertMonths([0, 0, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000], $r['cash_flow']['other_rev_cash'], 'cash two months later');
    }

    /** Gap between assets and liabilities + equity for each month - must be zero. */
    private function gap(array $r): array
    {
        return array_map(fn ($m) => round($m['total_assets'] - $m['total_liabilities_equity'], 2), $r['balance_sheet']['months']);
    }

    public function test_uncollected_other_revenue_is_a_receivable_and_the_sheet_balances(): void
    {
        // ZSP-020 (fixed): revenue recognised but not yet collected is a receivable.
        $r = $this->scn->results($this->net60Plan());

        $this->assertMonths($this->flat(0), $this->gap($r), 'gap to the cent');
        $this->assertBalanced($r);
    }

    public function test_the_receivable_is_what_is_billed_and_not_yet_collected(): void
    {
        // 5,000 a month collected after 60 days: Jan 5,000 owed, then two months (10,000) owed from Feb to Dec.
        $r = $this->scn->results($this->net60Plan());

        $ar = array_map(fn ($m) => $m['accounts_receivable'], $r['balance_sheet']['months']);
        $this->assertMonths([5000, 10000, 10000, 10000, 10000, 10000, 10000, 10000, 10000, 10000, 10000, 10000], $ar, 'receivable');
    }

    public function test_other_revenue_collected_in_cash_leaves_no_receivable(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si, ['costs' => []])]);
        $r = $this->scn->results($plan);

        $this->assertMonths($this->flat(0), array_map(fn ($m) => $m['accounts_receivable'], $r['balance_sheet']['months']));
        $this->assertMonths($this->flat(0), $this->gap($r));
    }

    public function test_other_revenue_collected_in_advance_is_deferred_revenue_and_balances(): void
    {
        // Quarterly in advance: all three months are collected in the first month of the quarter.
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si, ['collection_terms' => ['term_type' => 'quarterly'], 'costs' => []])]);
        $r = $this->scn->results($plan);

        $deferred = array_map(fn ($m) => $m['deferred_revenue'], $r['balance_sheet']['months']);
        $this->assertMonths([10000, 5000, 0, 10000, 5000, 0, 10000, 5000, 0, 10000, 5000, 0], $deferred, 'collected but not yet earned');
        $this->assertMonths($this->flat(0), $this->gap($r), 'gap to the cent');
    }

    public function test_a_receivable_and_costs_owed_together_still_balance(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si, [
            'collection_terms' => ['term_type' => 'net30'],
            'costs' => [['name' => 'Referral fee', 'pct_values' => $this->pct(20), 'payment_terms' => ['preset' => 'net60']]],
        ])]);
        $r = $this->scn->results($plan);

        $this->assertMonths($this->flat(0), $this->gap($r), 'gap to the cent');
    }

    public function test_deferred_service_revenue_and_an_other_revenue_receivable_are_not_netted(): void
    {
        // Service revenue collected quarterly in advance (deferred revenue) while other revenue is
        // collected after 60 days (receivable). Each is shown on its own side - they do not cancel.
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0]);
        $this->scn->forecast($plan, $si, $this->flat(100000));
        $this->scn->collectionTerm($plan, $si, 'quarterly');
        $this->scn->openingBalance($plan, ['cash' => 5000000, 'equity' => 5000000]);
        $this->save($plan, [$this->commission($si, ['collection_terms' => ['term_type' => 'net60'], 'costs' => []])]);

        $r = $this->scn->results($plan);

        $this->assertMonths($this->flat(0), $this->gap($r), 'gap to the cent');
        $this->assertMoney(5000,   $r['balance_sheet']['months'][0]['accounts_receivable'], 'Jan receivable = other revenue only');
        $this->assertMoney(200000, $r['balance_sheet']['months'][0]['deferred_revenue'], 'Jan deferred = service revenue only');
        $this->assertMoney(10000,  $r['balance_sheet']['months'][5]['accounts_receivable'], 'Jun');
    }

    public function test_a_custom_collection_split_follows_its_percentages_and_days(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si, [
            'collection_terms' => ['term_type' => 'custom', 'custom_split' => [['pct' => 40, 'days' => 0], ['pct' => 60, 'days' => 30]]],
            'costs' => [],
        ])]);

        $c = $this->scn->results($plan)['cash_flow']['other_rev_cash'];
        // Jan: 40% of 5,000; Feb..Dec: 60% of last month + 40% of this month = 5,000; and no month-13.
        $this->assertMonths([2000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000], $c, 'cash');
    }

    public function test_costs_paid_after_30_days_leave_cash_a_month_later_and_show_as_owed(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si, ['costs' => [['name' => 'Referral fee', 'pct_values' => $this->pct(20), 'payment_terms' => ['preset' => 'net30']]]])]);

        $r = $this->scn->results($plan);
        $this->assertMonths([0, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000], $r['cash_flow']['other_rev_cost_paid'], 'paid a month later');
        $this->assertMonths($this->flat(1000), $r['other_rev']['total_cost_accrual'], 'always one month owed');
        $this->assertBalanced($r);
    }

    public function test_costs_paid_a_quarter_in_advance_create_a_prepaid_asset(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si, ['costs' => [['name' => 'Referral fee', 'pct_values' => $this->pct(20), 'payment_terms' => ['preset' => 'quarterly']]]])]);

        $r = $this->scn->results($plan);
        $this->assertMonths([3000, 0, 0, 3000, 0, 0, 3000, 0, 0, 3000, 0, 0], $r['cash_flow']['other_rev_cost_paid'], 'paid at quarter start');
        $this->assertMonths([2000, 1000, 0, 2000, 1000, 0, 2000, 1000, 0, 2000, 1000, 0], $r['other_rev']['total_cost_prepaid'], 'prepaid');
        $this->assertBalanced($r);
    }

    public function test_payment_and_collection_terms_never_change_the_profit(): void
    {
        [$planA, $siA] = $this->plan();
        [$planB, $siB] = $this->plan();
        $this->save($planA, [$this->commission($siA)]);
        $this->save($planB, [$this->commission($siB, [
            'collection_terms' => ['term_type' => 'net90'],
            'costs' => [['name' => 'Referral fee', 'pct_values' => $this->pct(20), 'payment_terms' => ['preset' => 'net60']]],
        ])]);

        $this->assertMonths($this->scn->results($planA)['pl']['net_income'], $this->scn->results($planB)['pl']['net_income'], 'net income');
    }

    // ── Save mechanics ───────────────────────────────────────────────

    public function test_saving_updates_in_place_and_removes_rows_and_costs_that_were_dropped(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [
            $this->commission($si, ['name' => 'A', 'costs' => [
                ['name' => 'c1', 'pct_values' => $this->pct(1), 'payment_terms' => ['preset' => 'cash']],
                ['name' => 'c2', 'pct_values' => $this->pct(2), 'payment_terms' => ['preset' => 'cash']],
            ]]),
            $this->commission($si, ['name' => 'B', 'costs' => []]),
        ]);
        $a  = DB::table('plan_other_revenues')->where('plan_id', $plan->id)->where('name', 'A')->first();
        $c1 = DB::table('plan_other_revenue_costs')->where('plan_other_revenue_id', $a->id)->where('name', 'c1')->first();

        // Re-save: keep A (renamed, keep only c1), drop B.
        $this->save($plan, [[
            'id' => $a->id, 'name' => 'A renamed', 'service_item_ids' => [$si], 'pct_values' => $this->pct(9),
            'collection_terms' => ['term_type' => 'cash'],
            'costs' => [['id' => $c1->id, 'name' => 'c1 renamed', 'pct_values' => $this->pct(3), 'payment_terms' => ['preset' => 'cash']]],
        ]]);

        $rows = DB::table('plan_other_revenues')->where('plan_id', $plan->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame($a->id, $rows[0]->id);
        $this->assertSame('A renamed', $rows[0]->name);

        $costs = DB::table('plan_other_revenue_costs')->where('plan_id', $plan->id)->get();
        $this->assertCount(1, $costs);
        $this->assertSame($c1->id, $costs[0]->id);
        $this->assertSame('c1 renamed', $costs[0]->name);
    }

    public function test_saving_an_empty_list_removes_everything(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si)]);
        $this->save($plan, []);

        $this->assertSame(0, DB::table('plan_other_revenues')->where('plan_id', $plan->id)->count());
        $this->assertSame(0, DB::table('plan_other_revenue_costs')->where('plan_id', $plan->id)->count());
        $this->assertMonths($this->flat(0), $this->scn->results($plan)['pl']['other_rev_gross'], 'nothing left');
    }

    public function test_a_row_id_from_another_plan_is_ignored(): void
    {
        [$plan, $si] = $this->plan();
        $other = new PlanScenario();
        $theirPlan = $other->plan();
        $theirId = DB::table('plan_other_revenues')->insertGetId([
            'plan_id' => $theirPlan->id, 'name' => 'Theirs', 'service_item_ids' => '[]', 'pct_values' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->save($plan, [$this->commission($si, ['id' => $theirId, 'name' => 'HACKED'])]);

        $this->assertSame('Theirs', DB::table('plan_other_revenues')->where('id', $theirId)->value('name'));
        $this->assertSame(0, DB::table('plan_other_revenues')->where('plan_id', $plan->id)->where('name', 'HACKED')->count());
    }

    public function test_extra_months_in_the_percentage_list_are_cut_to_twelve(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si, ['pct_values' => array_fill(0, 20, 5)])]);

        $stored = json_decode(DB::table('plan_other_revenues')->where('plan_id', $plan->id)->value('pct_values'), true);
        $this->assertCount(12, $stored);
    }

    // ── The flag ─────────────────────────────────────────────────────

    public function test_ZSP018_FIXED_the_saved_dot_turns_on_once_other_revenues_are_saved(): void
    {
        [$plan, $si] = $this->plan();
        $this->withoutVite()->get($this->url($plan))->assertOk()
            ->assertInertia(fn ($p) => $p->where('planNav.statuses.other_revenues.is_saved', false));

        $this->save($plan, [$this->commission($si)]);
        $this->assertTrue((bool) $plan->fresh()->has_other_revenues);

        $this->withoutVite()->get($this->url($plan))->assertOk()
            ->assertInertia(fn ($p) => $p->where('planNav.statuses.other_revenues.is_saved', true));
    }

    // ── Modified plans ───────────────────────────────────────────────

    private function modified(FinancialAnnualPlan $master): FinancialAnnualPlan
    {
        $this->postJson(route('company.plans.create-modified', [$this->scn->companyId, $master->id]), ['name' => 'Q1'])->assertSessionHasNoErrors();

        return FinancialAnnualPlan::where('parent_plan_id', $master->id)->firstOrFail();
    }

    public function test_a_modified_plan_gets_its_own_copy_with_every_term(): void
    {
        [$master, $si] = $this->plan();
        $this->save($master, [$this->commission($si, [
            'collection_terms' => ['term_type' => 'net60'],
            'costs' => [['name' => 'Referral fee', 'pct_values' => $this->pct(20), 'payment_terms' => ['preset' => 'net30']]],
        ])]);

        $q1 = $this->modified($master);

        $row  = DB::table('plan_other_revenues')->where('plan_id', $q1->id)->first();
        $cost = DB::table('plan_other_revenue_costs')->where('plan_id', $q1->id)->first();
        $this->assertNotNull($row);
        $this->assertNotNull($cost);
        $this->assertSame('net60', json_decode($row->collection_terms, true)['term_type']);
        $this->assertSame('net30', json_decode($cost->payment_terms, true)['preset']);
        $this->assertSame($row->id, $cost->plan_other_revenue_id, 'cost hangs on the copied revenue, not the master');
        $this->assertNotSame(DB::table('plan_other_revenues')->where('plan_id', $master->id)->value('id'), $row->id);
    }

    /** Master plan with a 5% commission, Q1 created, and actuals typed against the MASTER's rows. */
    private function lockedScenario(): FinancialAnnualPlan
    {
        [$master, $si] = $this->plan();
        $this->save($master, [$this->commission($si)]);
        $orId   = DB::table('plan_other_revenues')->where('plan_id', $master->id)->value('id');
        $costId = DB::table('plan_other_revenue_costs')->where('plan_id', $master->id)->value('id');

        $q1 = $this->modified($master);

        // Service revenue actually billed in Jan-Mar: 100,000 a month.
        foreach ([1, 2, 3] as $month) {
            $this->scn->actual($master, $si, $month, 100000);
        }
        // Typed on the Enter Actuals screen, exactly as the browser sends it: other revenue goes in
        // section 30, its costs in section 20, each under the MASTER row's key.
        \Illuminate\Support\Facades\Queue::fake();
        $this->post(route('company.plans.actuals.save', [$this->scn->companyId, $master->id]), ['sections' => [
            ['section_id' => 30, 'entity_key' => 'orev_'.$orId,           'months' => [4000, 4500, 6000, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
            ['section_id' => 20, 'entity_key' => 'orev_cost_'.$costId,    'months' => [900, 1000, 1200, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ]])->assertRedirect();

        return $q1;
    }

    public function test_locked_months_use_actual_other_revenue_and_actual_costs(): void
    {
        // ZSP-019 (fixed): the actuals typed on Enter Actuals are used for the locked months,
        // and the forecast percentage is used for the open months.
        $o = $this->scn->results($this->lockedScenario())['other_rev'];

        $this->assertMonths([4000, 4500, 6000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000], $o['other_revenue_gross'], 'revenue: actual then forecast');
        $this->assertMonths([900, 1000, 1200, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000], $o['other_revenue_costs'], 'costs: actual then forecast');
        $this->assertMonths([3100, 3500, 4800, 4000, 4000, 4000, 4000, 4000, 4000, 4000, 4000, 4000], $o['other_revenue_net'], 'net');
    }

    public function test_actual_other_revenue_reaches_the_pl_and_the_year_total(): void
    {
        $r = $this->scn->results($this->lockedScenario());

        $this->assertMoney(4000 + 4500 + 6000 + 9 * 5000, $r['other_rev']['annual_gross']);
        $this->assertMoney(900 + 1000 + 1200 + 9 * 1000, array_sum($r['other_rev']['other_revenue_costs']));
    }

    public function test_the_master_plan_is_not_changed_by_the_actuals(): void
    {
        $q1 = $this->lockedScenario();
        $master = FinancialAnnualPlan::findOrFail($q1->parent_plan_id);

        $o = $this->scn->results($master)['other_rev'];

        $this->assertMonths($this->flat(5000), $o['other_revenue_gross'], 'master keeps the forecast in every month');
        $this->assertMonths($this->flat(1000), $o['other_revenue_costs']);
    }

    public function test_each_other_revenue_gets_its_own_actuals(): void
    {
        // Two other revenues: the actuals must land on the right one, not be swapped or mixed.
        [$master, $si] = $this->plan();
        $this->save($master, [
            $this->commission($si, ['name' => 'Commission', 'sort_order' => 0, 'costs' => []]),
            $this->commission($si, ['name' => 'Training',   'sort_order' => 1, 'pct_values' => $this->pct(2), 'costs' => []]),
        ]);
        $ids = DB::table('plan_other_revenues')->where('plan_id', $master->id)->orderBy('sort_order')->pluck('id', 'name');
        $q1  = $this->modified($master);

        foreach ([1, 2, 3] as $month) {
            $this->scn->actual($master, $si, $month, 100000);
        }
        \Illuminate\Support\Facades\Queue::fake();
        $this->post(route('company.plans.actuals.save', [$this->scn->companyId, $master->id]), ['sections' => [
            ['section_id' => 30, 'entity_key' => 'orev_'.$ids['Commission'], 'months' => [7000, 7000, 7000, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
            ['section_id' => 30, 'entity_key' => 'orev_'.$ids['Training'],   'months' => [1500, 1500, 1500, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ]])->assertRedirect();

        $lines = collect($this->scn->results($q1)['other_rev']['lines'])->keyBy('name');

        $this->assertMonths([7000, 7000, 7000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000], $lines['Commission']['monthly']);
        $this->assertMonths([1500, 1500, 1500, 2000, 2000, 2000, 2000, 2000, 2000, 2000, 2000, 2000], $lines['Training']['monthly']);
    }

    public function test_with_no_other_revenue_actuals_typed_the_locked_months_use_the_percentage_of_actual_service_revenue(): void
    {
        [$master, $si] = $this->plan();
        $this->save($master, [$this->commission($si, ['costs' => []])]);
        $q1 = $this->modified($master);

        foreach ([1, 2, 3] as $month) {
            $this->scn->actual($master, $si, $month, 80000);   // service revenue came in lower than planned
        }

        // Nothing typed for other revenue: 5% of the ACTUAL 80,000 = 4,000, then the forecast 5% of 100,000.
        $o = $this->scn->results($q1)['other_rev'];
        $this->assertMonths([4000, 4000, 4000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000], $o['other_revenue_gross']);
    }

    public function test_a_zero_typed_as_the_actual_stays_zero(): void
    {
        // The screen saves all twelve months. A zero typed (or left blank) in a locked month is an
        // actual of zero - it is not replaced by the forecast percentage.
        [$master, $si] = $this->plan();
        $this->save($master, [$this->commission($si, ['costs' => []])]);
        $orId = DB::table('plan_other_revenues')->where('plan_id', $master->id)->value('id');
        $q1   = $this->modified($master);
        foreach ([1, 2, 3] as $month) {
            $this->scn->actual($master, $si, $month, 100000);
        }
        \Illuminate\Support\Facades\Queue::fake();
        $this->post(route('company.plans.actuals.save', [$this->scn->companyId, $master->id]), ['sections' => [
            ['section_id' => 30, 'entity_key' => 'orev_'.$orId, 'months' => [4200, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ]])->assertRedirect();

        $o = $this->scn->results($q1)['other_rev'];
        $this->assertMonths([4200, 0, 0, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000], $o['other_revenue_gross']);
    }

    public function test_a_q2_plan_copied_from_q1_still_finds_the_actuals_typed_on_the_master(): void
    {
        // Q2 is a copy of a copy. Its rows must still be matched back to the ROOT master's rows.
        [$master, $si] = $this->plan();
        $this->save($master, [$this->commission($si)]);
        $orId   = DB::table('plan_other_revenues')->where('plan_id', $master->id)->value('id');
        $costId = DB::table('plan_other_revenue_costs')->where('plan_id', $master->id)->value('id');
        $q1 = $this->modified($master);
        // Q2 is created from the master again; the system seeds it from Q1 (a copy of a copy).
        $this->postJson(route('company.plans.create-modified', [$this->scn->companyId, $master->id]), ['name' => 'Q2'])->assertSessionHasNoErrors();
        $q2 = FinancialAnnualPlan::where('parent_plan_id', $master->id)->where('modified_stage', 'q2')->firstOrFail();

        foreach ([1, 2, 3, 4, 5, 6] as $month) {
            $this->scn->actual($master, $si, $month, 100000);
        }
        \Illuminate\Support\Facades\Queue::fake();
        $this->post(route('company.plans.actuals.save', [$this->scn->companyId, $master->id]), ['sections' => [
            ['section_id' => 30, 'entity_key' => 'orev_'.$orId,        'months' => [6000, 6000, 6000, 6000, 6000, 6000, 0, 0, 0, 0, 0, 0]],
            ['section_id' => 20, 'entity_key' => 'orev_cost_'.$costId, 'months' => [800, 800, 800, 800, 800, 800, 0, 0, 0, 0, 0, 0]],
        ]])->assertRedirect();

        $o = $this->scn->results($q2)['other_rev'];

        $this->assertMonths([6000, 6000, 6000, 6000, 6000, 6000, 5000, 5000, 5000, 5000, 5000, 5000], $o['other_revenue_gross'], 'Jan-Jun actual, Jul-Dec forecast');
        $this->assertMonths([800, 800, 800, 800, 800, 800, 1000, 1000, 1000, 1000, 1000, 1000], $o['other_revenue_costs']);
    }

    public function test_actual_other_revenue_changes_the_cash_collected(): void
    {
        $o = $this->scn->results($this->lockedScenario())['other_rev'];

        // Cash terms: what was recognised in a month is collected in that month.
        $this->assertMonths([4000, 4500, 6000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000], $o['cash_collected']);
    }

    // ── Who may do this ──────────────────────────────────────────────

    public function test_another_companys_user_cannot_read_or_change_other_revenues(): void
    {
        [$plan, $si] = $this->plan();
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->postJson($this->url($plan), ['other_revenues' => [$this->commission($si)]])->assertForbidden();
        $this->get($this->url($plan))->assertForbidden();
        $this->assertSame(0, DB::table('plan_other_revenues')->where('plan_id', $plan->id)->count());
    }

    public function test_a_plan_cannot_be_reached_through_another_companys_address(): void
    {
        [$plan] = $this->plan();
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->postJson(route('company.plans.other-revenues.save', [$other->companyId, $plan->id]), ['other_revenues' => []])->assertNotFound();
    }

    // ── The page ─────────────────────────────────────────────────────

    public function test_the_page_lists_the_plans_service_items_with_their_revenue_and_the_saved_rows(): void
    {
        [$plan, $si] = $this->plan();
        $this->save($plan, [$this->commission($si)]);

        $this->withoutVite()->get($this->url($plan))->assertOk()
            ->assertInertia(fn ($p) => $p->component('FinancialPlan/OtherRevenues')
                ->where('plan.stage', 'master')
                ->has('serviceItems', 1)->where('serviceItems.0.monthly_revenue.0', 100000)
                ->has('otherRevenues', 1)->where('otherRevenues.0.name', 'Commission')
                ->has('otherRevenues.0.costs', 1)
                ->has('monthLabels', 12)->where('monthLabels.0', "Jan '26"));
    }

    public function test_the_page_of_a_modified_plan_shows_the_modified_stage_revenue(): void
    {
        [$master, $si] = $this->plan();
        $this->save($master, [$this->commission($si)]);
        $q1 = $this->modified($master);

        $this->withoutVite()->get($this->url($q1))->assertOk()
            ->assertInertia(fn ($p) => $p->where('plan.stage', 'q1')->has('otherRevenues', 1)->where('serviceItems.0.monthly_revenue.5', 100000));
    }
}
