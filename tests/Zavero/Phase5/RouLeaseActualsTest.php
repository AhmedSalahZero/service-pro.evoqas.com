<?php

namespace Tests\Zavero\Phase5;

// ══════════════════════════════════════════════════════════════════
//  RouLeaseActualsTest
//
//  ROU amortization and lease interest can be typed in Enter Actuals:
//   - the two rows only appear when the company has ROU assets / leases
//     in its Opening Balances
//   - on a Modified plan, the months already closed use the typed numbers
//     in Financial Results (the schedule keeps the remaining months)
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Zavero\ZaveroTestCase;

class RouLeaseActualsTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $master;
    private int $si;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::create(2026, 12, 8, 12, 0, 0));

        $this->si     = $this->scn->serviceItem('Audit');
        $this->master = $this->scn->plan(['tax' => 0, 'name' => 'Master']);
        $this->scn->forecast($this->master, $this->si, $this->flat(100000));
        $this->scn->collectionTerm($this->master, $this->si, 'cash');
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function withRouAndLease(): void
    {
        $this->scn->openingBalance($this->master, [
            'cash' => 100000, 'equity' => 230000, 'net_fa' => 0,
            'rou_assets' => [['label' => 'Office', 'amount' => 130000, 'amortization_schedule' => $this->scn->schedRange(0, 11, 10000)]],
            'lease'      => [['name' => 'Office lease', 'amount' => 0, 'interest_schedule' => $this->scn->schedRange(0, 11, 500)]],
        ]);
    }

    private function typed(int $section, string $key, array $byMonth): void
    {
        foreach ($byMonth as $month => $value) {
            DB::table('plan_actuals')->insert([
                'plan_id' => $this->master->id, 'customer_id' => null, 'service_item_id' => null, 'is_new_customer' => 0,
                'new_customer_slot' => $section, 'new_customer_name' => $key,
                'month' => $month, 'quantity' => 0, 'value' => $value, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function modifiedQ1(): FinancialAnnualPlan
    {
        $q1 = $this->scn->plan(['tax' => 0, 'parent' => $this->master->id, 'stage' => 'q1', 'name' => 'Modified Q1']);
        $this->scn->forecast($q1, $this->si, $this->flat(100000), 0, 0, null, 'plan_q1_forecasts');
        $this->scn->collectionTerm($q1, $this->si, 'cash');
        return $q1;
    }

    private function actualsUrl(): string
    {
        return route('company.plans.actuals', [$this->scn->companyId, $this->master->id]);
    }

    // ── Hidden when the company has none ─────────────────────────────

    public function test_the_rows_are_hidden_when_the_company_has_no_rou_assets_or_leases(): void
    {
        $this->scn->openingBalance($this->master, ['cash' => 100000, 'equity' => 100000]);

        $this->get($this->actualsUrl())->assertOk()->assertInertia(function (Assert $page) {
            $page->where('hasRouAssets', false)->where('hasLeases', false);
            $keys = collect($page->toArray()['props']['cashRows'])->pluck('entity_key')->all();
            $this->assertNotContains('cash_lease_rent_paid', $keys);
            $this->assertNotContains('cash_lease_interest', $keys);
            return $page;
        });
    }

    public function test_the_rows_appear_when_the_company_has_rou_assets_and_a_lease(): void
    {
        $this->withRouAndLease();

        $this->get($this->actualsUrl())->assertOk()->assertInertia(function (Assert $page) {
            $page->where('hasRouAssets', true)->where('hasLeases', true);
            $keys = collect($page->toArray()['props']['cashRows'])->pluck('entity_key')->all();
            $this->assertContains('cash_lease_rent_paid', $keys);
            $this->assertContains('cash_lease_interest', $keys);
            return $page;
        });
    }

    public function test_a_company_with_only_a_lease_gets_the_lease_rows_but_not_the_rou_row(): void
    {
        $this->scn->openingBalance($this->master, [
            'cash' => 100000, 'equity' => 100000,
            'lease' => [['name' => 'Office lease', 'amount' => 0, 'interest_schedule' => $this->scn->schedRange(0, 11, 500)]],
        ]);

        $this->get($this->actualsUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('hasRouAssets', false)->where('hasLeases', true));
    }

    public function test_a_modified_plan_is_sent_to_the_masters_form_which_decides_the_rows(): void
    {
        $this->withRouAndLease();
        $q1 = $this->modifiedQ1();

        // the Modified plan's address sends the user to the master's form, which decides the rows
        $this->get(route('company.plans.actuals', [$this->scn->companyId, $q1->id]))
            ->assertRedirect($this->actualsUrl());

        $this->get($this->actualsUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('hasRouAssets', true)->where('hasLeases', true));
    }

    // ── Financial Results on a Modified plan ─────────────────────────

    public function test_closed_months_of_a_modified_plan_use_the_typed_rou_and_lease_interest(): void
    {
        $this->withRouAndLease();
        $this->typed(20, 'exp_rou_amortization', [1 => 12000, 2 => 12000, 3 => 12000]);
        $this->typed(30, 'cash_lease_interest',  [1 => 600,   2 => 600,   3 => 600]);

        $r = $this->scn->results($this->modifiedQ1());

        $this->assertMonths([12000, 12000, 12000, 10000, 10000, 10000, 10000, 10000, 10000, 10000, 10000, 10000], $r['pl']['rou_amortization'], 'ROU amortization');
        $this->assertMonths([600, 600, 600, 500, 500, 500, 500, 500, 500, 500, 500, 500], $r['pl']['lease_interest'], 'lease interest');
    }

    public function test_the_master_plan_keeps_its_schedule_whatever_was_typed(): void
    {
        $this->withRouAndLease();
        $this->typed(20, 'exp_rou_amortization', [1 => 12000]);
        $this->typed(30, 'cash_lease_interest',  [1 => 600]);

        $r = $this->scn->results($this->master);

        $this->assertMoney(10000, $r['pl']['rou_amortization'][0]);
        $this->assertMoney(500, $r['pl']['lease_interest'][0]);
    }

    public function test_months_with_nothing_typed_stay_on_the_schedule(): void
    {
        $this->withRouAndLease();
        $this->typed(20, 'exp_rou_amortization', [1 => 12000]);   // only January typed

        $r = $this->scn->results($this->modifiedQ1());

        $rou = $r['pl']['rou_amortization'];
        $this->assertEqualsWithDelta(12000, $rou[0], 0.01, 'January was typed');
        $this->assertEqualsWithDelta(10000, $rou[1], 0.01, 'February stays on the schedule');
        $this->assertEqualsWithDelta(10000, $rou[2], 0.01, 'March stays on the schedule');
    }

    public function test_the_balance_sheet_of_the_modified_plan_still_balances_with_typed_rou_and_lease(): void
    {
        $this->withRouAndLease();
        $this->typed(20, 'exp_rou_amortization', [1 => 12000, 2 => 12000, 3 => 12000]);
        $this->typed(30, 'cash_lease_interest',  [1 => 600,   2 => 600,   3 => 600]);

        $r = $this->scn->results($this->modifiedQ1());

        foreach ($r['balance_sheet']['months'] as $i => $m) {
            $this->assertEqualsWithDelta($m['total_assets'], $m['total_liabilities_equity'], 1.0, 'balance sheet, month ' . ($i + 1));
        }
    }
}
