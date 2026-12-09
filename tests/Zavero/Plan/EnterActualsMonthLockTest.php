<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  EnterActualsMonthLockTest
//
//  Rules (requested 8 Dec 2026):
//   - Actuals can only be entered for months that have ENDED.
//     "Today" is frozen at 8 Dec 2026, so Jan-Nov 2026 are open and
//     December 2026 is locked.
//   - The Balance Sheet part of Enter Actuals lists all the opening-balance
//     positions (LT investments, ROU, other LT assets, notes receivable,
//     lease liability, notes payable).
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Zavero\ZaveroTestCase;

class EnterActualsMonthLockTest extends ZaveroTestCase
{
    private int $si;
    private FinancialAnnualPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 12, 0, 0));

        $this->si   = $this->scn->serviceItem('Audit');
        $this->plan = $this->scn->plan(['tax' => 0]);
        $this->scn->forecast($this->plan, $this->si, $this->flat(100000));
        $this->scn->collectionTerm($this->plan, $this->si, 'cash');
        $this->scn->openingBalance($this->plan, ['cash' => 100000, 'equity' => 100000]);

        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function url(): string
    {
        return route('company.plans.actuals', [$this->scn->companyId, $this->plan->id]);
    }

    private function saveUrl(): string
    {
        return route('company.plans.actuals.save', [$this->scn->companyId, $this->plan->id]);
    }

    /** One revenue row, 12 months, with the given values (index 0 = Jan). */
    private function revenuePayload(array $values): array
    {
        $months = [];
        for ($i = 0; $i < 12; $i++) {
            $months[$i] = ['quantity' => 0, 'value' => $values[$i] ?? 0];
        }

        return ['revenue' => [[
            'service_item_id' => $this->si, 'customer_id' => null,
            'is_new_customer' => false, 'new_customer_slot' => 0, 'months' => $months,
        ]]];
    }

    public function test_the_page_tells_the_screen_which_months_are_open(): void
    {
        $this->get($this->url())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('FinancialPlan/EnterActuals')
            ->where('openMonths', [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10])
        );
    }

    public function test_a_month_that_has_ended_can_be_saved(): void
    {
        $this->post($this->saveUrl(), $this->revenuePayload([0 => 88000, 10 => 91000]))->assertSessionHasNoErrors();

        $this->assertEquals(2, DB::table('plan_actuals')->where('plan_id', $this->plan->id)->where('value', '>', 0)->count());
    }

    public function test_december_cannot_receive_a_real_number(): void
    {
        $this->post($this->saveUrl(), $this->revenuePayload([11 => 50000]))
            ->assertSessionHasErrors(['revenue.0.months.11']);

        $this->assertEquals(0, DB::table('plan_actuals')->where('plan_id', $this->plan->id)->count());
    }

    public function test_zeros_in_a_closed_month_are_ignored_not_refused(): void
    {
        // The screen always sends all 12 months - the locked ones arrive as 0.
        $this->post($this->saveUrl(), $this->revenuePayload([0 => 70000]))->assertSessionHasNoErrors();

        $this->assertEquals(0, DB::table('plan_actuals')->where(['plan_id' => $this->plan->id, 'month' => 12])->count());
        $this->assertEquals(1, DB::table('plan_actuals')->where(['plan_id' => $this->plan->id, 'month' => 1])->count());
    }

    public function test_one_bad_month_stops_the_whole_save(): void
    {
        $this->post($this->saveUrl(), $this->revenuePayload([0 => 70000, 11 => 1]))
            ->assertSessionHasErrors(['revenue.0.months.11']);

        $this->assertEquals(0, DB::table('plan_actuals')->where('plan_id', $this->plan->id)->count());
    }

    public function test_section_entries_expense_manpower_cash_and_balance_sheet_follow_the_same_rule(): void
    {
        $months = fn (array $v) => array_replace(array_fill(0, 12, 0), $v);

        $this->post($this->saveUrl(), ['sections' => [
            ['section_id' => 40, 'entity_key' => 'bs_cash', 'months' => $months([10 => 12345])],
        ]])->assertSessionHasNoErrors();

        $this->post($this->saveUrl(), ['sections' => [
            ['section_id' => 40, 'entity_key' => 'bs_cash', 'months' => $months([11 => 12345])],
        ]])->assertSessionHasErrors(['sections.0.months.11']);
    }

    public function test_when_december_has_ended_it_opens(): void
    {
        Carbon::setTestNow(Carbon::create(2027, 1, 2, 9, 0, 0));

        $this->get($this->url())->assertInertia(fn (Assert $page) => $page
            ->where('openMonths', [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11])
        );
        $this->post($this->saveUrl(), $this->revenuePayload([11 => 50000]))->assertSessionHasNoErrors();
    }

    public function test_the_last_day_of_a_month_is_still_open_the_next_day_it_has_ended(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 30, 23, 0, 0));
        $this->get($this->url())->assertInertia(fn (Assert $page) => $page
            ->where('openMonths', [0, 1, 2, 3, 4, 5, 6, 7, 8, 9]));

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 0, 30, 0));
        $this->get($this->url())->assertInertia(fn (Assert $page) => $page
            ->where('openMonths', [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10]));
    }

    public function test_the_balance_sheet_part_lists_every_opening_balance_position(): void
    {
        $res  = $this->get($this->url())->assertOk();
        $keys = array_column($res->viewData('page')['props']['bsRows'], 'entity_key');

        foreach (['bs_lt_investments', 'bs_rou_assets', 'bs_other_lt_assets', 'bs_notes_receivable',
                  'bs_lease_liability', 'bs_notes_payable', 'bs_cash', 'bs_ar', 'bs_ap', 'bs_other_lt'] as $k) {
            $this->assertContains($k, $keys, "Balance Sheet actuals is missing the row $k");
        }
    }
}
