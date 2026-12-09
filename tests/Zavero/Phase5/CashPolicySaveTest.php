<?php

namespace Tests\Zavero\Phase5;

// ══════════════════════════════════════════════════════════════════
//  CashPolicySaveTest
//
//  The Financial Results screen lets the user type, for each month:
//    - the MINIMUM CASH the company wants to keep
//    - EXTRA EQUITY the owners will put in
//  and the overdraft (ODA) interest rate. "Save and recalculate" stores
//  them on the plan and the results change.
//
//  Checked here:
//    - the saved policy really reaches the results
//    - it is stored as a clean list of 12 numbers (finding F15: it used
//      to be stored twice-encoded, as text)
//    - a rate that is not sent keeps the saved rate (it used to reset to 0)
//    - bad input is refused; each plan keeps its own policy
//    - old plans saved the old way still open and calculate
//    - other companies and viewers cannot change it
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class CashPolicySaveTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // 10,000 revenue a month, opening cash 100,000, no costs, no tax.
        $si         = $this->scn->serviceItem();
        $this->plan = $this->scn->plan(['tax' => 0, 'oda_rate' => 12, 'oda_limit' => 500000]);
        $this->scn->forecast($this->plan, $si, $this->flat(10000));
        $this->scn->collectionTerm($this->plan, $si, 'cash');
        $this->scn->openingBalance($this->plan, ['cash' => 100000, 'equity' => 100000]);

        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function url(?FinancialAnnualPlan $plan = null, ?PlanScenario $as = null): string
    {
        return route('company.plans.results.cash-policy', [($as ?? $this->scn)->companyId, ($plan ?? $this->plan)->id]);
    }

    private function payload(array $o = []): array
    {
        return array_merge([
            'oda_interest_rate'      => 12,
            'min_cash_balance'       => $this->flat(150000),
            'extra_equity_injection' => array_fill(0, 12, 0),
        ], $o);
    }

    private function rawColumn(string $col, ?FinancialAnnualPlan $plan = null): mixed
    {
        return DB::table('financial_annual_plans')->where('id', ($plan ?? $this->plan)->id)->value($col);
    }

    // ── Saving ───────────────────────────────────────────────────────

    public function test_saving_sends_you_back_to_the_results(): void
    {
        $this->post($this->url(), $this->payload())
            ->assertRedirect(route('company.plans.results', [$this->scn->companyId, $this->plan->id]))
            ->assertSessionHas('success');
    }

    public function test_the_saved_minimum_cash_reaches_the_results(): void
    {
        $this->post($this->url(), $this->payload())->assertRedirect();

        $oda = $this->scn->results($this->plan)['oda'];

        // Cash before policy: 110k, 120k ... 210k. Shortfall against 150k = MAX(0, 150k - cash).
        $this->assertMoney(40000, $oda['extra_cash_injections_required'][0]);
        $this->assertMoney(0, $oda['extra_cash_injections_required'][11]);
    }

    public function test_the_saved_extra_equity_reaches_the_results_and_the_sheet_still_balances(): void
    {
        $equity = array_fill(0, 12, 0);
        $equity[2] = 50000;
        $this->post($this->url(), $this->payload(['min_cash_balance' => array_fill(0, 12, 0), 'extra_equity_injection' => $equity]))->assertRedirect();

        $r = $this->scn->results($this->plan);
        $this->assertMoney(130000 + 50000, $r['oda']['ending_cash'][2]);
        $this->assertMoney(50000, $r['balance_sheet']['months'][11]['extra_equity_injection']);
        foreach ($r['balance_sheet']['months'] as $i => $m) {
            $this->assertEqualsWithDelta(0.0, $m['total_assets'] - $m['total_liabilities'] - $m['total_equity'], 0.005, 'balanced, month '.($i + 1));
        }
    }

    public function test_the_policy_is_stored_as_a_clean_list_of_twelve_numbers(): void
    {
        // F15: json_encode() was applied on top of the model's own JSON storage.
        $this->post($this->url(), $this->payload(['extra_equity_injection' => array_merge([0, 0, 25000], array_fill(0, 9, 0))]))->assertRedirect();

        foreach (['min_cash_balance', 'extra_equity_injection'] as $col) {
            $stored = json_decode((string) $this->rawColumn($col), true);
            $this->assertIsArray($stored, "$col must be a list, not text");
            $this->assertCount(12, $stored);
            $this->assertIsArray($this->plan->fresh()->$col);
        }
        $this->assertEquals(25000.0, json_decode((string) $this->rawColumn('extra_equity_injection'), true)[2]);
        $this->assertEquals(150000.0, json_decode((string) $this->rawColumn('min_cash_balance'), true)[11]);
    }

    public function test_the_saved_policy_is_shown_back_on_the_page(): void
    {
        $this->post($this->url(), $this->payload())->assertRedirect();

        $this->get(route('company.plans.results', [$this->scn->companyId, $this->plan->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('FinancialPlan/FinancialResults')
                ->where('results.plan.min_cash_balance', function ($v) {
                    $v = collect($v)->values()->all();
                    return count($v) === 12 && abs($v[0] - 150000) < 0.01 && abs($v[11] - 150000) < 0.01;
                })
                ->where('results.plan.extra_equity_injection', function ($v) {
                    $v = collect($v)->values()->all();
                    return count($v) === 12 && abs(array_sum($v)) < 0.01;
                })
            );
    }

    public function test_saving_again_replaces_the_policy(): void
    {
        $this->post($this->url(), $this->payload())->assertRedirect();
        $this->post($this->url(), $this->payload(['min_cash_balance' => $this->flat(1000)]))->assertRedirect();

        $this->assertEquals(1000.0, json_decode((string) $this->rawColumn('min_cash_balance'), true)[0]);
        $this->assertSame(1, DB::table('financial_annual_plans')->where('id', $this->plan->id)->count());
    }

    public function test_a_list_that_is_not_sent_is_saved_as_twelve_zeros(): void
    {
        $this->post($this->url(), ['oda_interest_rate' => 12])->assertRedirect();

        $this->assertSame(array_fill(0, 12, 0.0), array_map('floatval', json_decode((string) $this->rawColumn('min_cash_balance'), true)));
    }

    // ── The overdraft rate ───────────────────────────────────────────

    public function test_the_overdraft_rate_is_saved(): void
    {
        $this->post($this->url(), $this->payload(['oda_interest_rate' => 17.5]))->assertRedirect();
        $this->assertEqualsWithDelta(17.5, (float) $this->plan->fresh()->oda_interest_rate, 0.001);
    }

    public function test_a_rate_that_is_not_sent_keeps_the_saved_rate(): void
    {
        $payload = $this->payload();
        unset($payload['oda_interest_rate']);

        $this->post($this->url(), $payload)->assertRedirect();

        $this->assertEqualsWithDelta(12.0, (float) $this->plan->fresh()->oda_interest_rate, 0.001, 'the rate must not be wiped to 0');
    }

    public function test_a_rate_of_zero_typed_on_purpose_is_saved_as_zero(): void
    {
        $this->post($this->url(), $this->payload(['oda_interest_rate' => 0]))->assertRedirect();
        $this->assertEqualsWithDelta(0.0, (float) $this->plan->fresh()->oda_interest_rate, 0.001);
    }

    // ── Bad input ────────────────────────────────────────────────────

    public function test_bad_input_is_refused_and_nothing_changes(): void
    {
        $before = $this->plan->fresh()->only(['oda_interest_rate', 'min_cash_balance', 'extra_equity_injection']);

        $this->post($this->url(), $this->payload(['oda_interest_rate' => -1]))->assertSessionHasErrors('oda_interest_rate');
        $this->post($this->url(), $this->payload(['oda_interest_rate' => 101]))->assertSessionHasErrors('oda_interest_rate');
        $this->post($this->url(), $this->payload(['oda_interest_rate' => 'abc']))->assertSessionHasErrors('oda_interest_rate');
        $this->post($this->url(), $this->payload(['min_cash_balance' => array_fill(0, 11, 1)]))->assertSessionHasErrors('min_cash_balance');
        $this->post($this->url(), $this->payload(['min_cash_balance' => array_fill(0, 13, 1)]))->assertSessionHasErrors('min_cash_balance');
        $this->post($this->url(), $this->payload(['min_cash_balance' => array_merge([-5], array_fill(0, 11, 0))]))->assertSessionHasErrors('min_cash_balance.0');
        $this->post($this->url(), $this->payload(['extra_equity_injection' => array_merge(['text'], array_fill(0, 11, 0))]))->assertSessionHasErrors('extra_equity_injection.0');

        $this->assertEquals($before, $this->plan->fresh()->only(['oda_interest_rate', 'min_cash_balance', 'extra_equity_injection']));
    }

    // ── Each plan keeps its own policy ───────────────────────────────

    public function test_a_modified_plan_keeps_its_own_policy_and_the_master_is_untouched(): void
    {
        $mod = $this->scn->plan(['parent' => $this->plan->id, 'stage' => 'q1', 'name' => 'Modified Q1', 'oda_rate' => 12]);

        $this->post($this->url($mod), $this->payload(['min_cash_balance' => $this->flat(222)]))->assertRedirect();

        $this->assertEquals(222.0, json_decode((string) $this->rawColumn('min_cash_balance', $mod), true)[0]);
        $this->assertNull($this->rawColumn('min_cash_balance'), 'the master plan was not touched');
    }

    public function test_a_plan_saved_the_old_way_still_opens_and_calculates(): void
    {
        // Older saves stored the list as TEXT inside the JSON column ("[1,2,...]").
        DB::table('financial_annual_plans')->where('id', $this->plan->id)->update([
            'min_cash_balance'       => json_encode(json_encode($this->flat(150000))),
            'extra_equity_injection' => json_encode(json_encode(array_fill(0, 12, 0))),
        ]);

        $oda = $this->scn->results($this->plan)['oda'];
        $this->assertMoney(40000, $oda['extra_cash_injections_required'][0]);

        $this->get(route('company.plans.results', [$this->scn->companyId, $this->plan->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('results.plan.min_cash_balance', fn ($v) => count($v) === 12 && abs($v[0] - 150000) < 0.01));
    }

    // ── Who may save ─────────────────────────────────────────────────

    public function test_another_companys_user_cannot_change_the_policy(): void
    {
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->post($this->url(), $this->payload(['min_cash_balance' => $this->flat(1)]))->assertForbidden();
        // through the attacker's OWN company address the plan does not exist for them
        $this->post($this->url($this->plan, $other), $this->payload())->assertNotFound();

        $this->assertNull($this->rawColumn('min_cash_balance'));
    }

    public function test_a_viewer_can_read_the_results_but_cannot_save_the_policy(): void
    {
        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($viewer));

        $this->get(route('company.plans.results', [$this->scn->companyId, $this->plan->id]))->assertOk();
        $this->post($this->url(), $this->payload(['min_cash_balance' => $this->flat(1)]))->assertForbidden();
        $this->assertNull($this->rawColumn('min_cash_balance'));
    }
}
