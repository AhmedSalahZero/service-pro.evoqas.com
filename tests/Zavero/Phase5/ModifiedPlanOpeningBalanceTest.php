<?php

namespace Tests\Zavero\Phase5;

// ══════════════════════════════════════════════════════════════════
//  ModifiedPlanOpeningBalanceTest
//
//  The Opening Balance is entered ONCE, on the Master plan. A Modified
//  plan (Q1 / Q2 / Q3) has no Opening Balance of its own and must use the
//  master's. These tests prove that everything that depends on the
//  Opening Balance works the same on a Modified plan:
//
//    F17  existing fixed assets keep depreciating on a Modified plan
//         (the depreciation engine used to look for the Opening Balance
//          under the Modified plan's own id, found none, and charged 0)
//    F17  the Business Unit P&L finance costs read the master's Opening
//         Balance too
//    F19  lease interest typed on the Opening Balances screen
//         (months saved as "2026-03") reaches the unit finance costs
//         (it used to be read as the number 2026 and thrown away)
//
//  Existing server: cost 120,000, accumulated 20,000, depreciating
//  1,000 a month for 8 more months (Jan - Aug).
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Zavero\ZaveroTestCase;

class ModifiedPlanOpeningBalanceTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $master;
    private FinancialAnnualPlan $q1;
    private int $si;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->si = $this->scn->serviceItem('Audit');
        DB::table('service_items')->where('id', $this->si)->update(['business_unit_name' => 'Advisory']);
        DB::table('manpower_departments')->insert([
            'company_id' => $this->scn->companyId, 'department_name' => 'Audit Dept', 'cost_center' => 'cost_of_service',
            'business_unit_name' => 'Advisory', 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->master = $this->scn->plan(['tax' => 0, 'name' => 'Master']);
        $this->scn->forecast($this->master, $this->si, $this->flat(100000));
        $this->scn->collectionTerm($this->master, $this->si, 'cash');
        $this->scn->openingBalance($this->master, [
            'cash' => 50000, 'equity' => 150000, 'net_fa' => 100000,
            'fixed_assets' => [['name' => 'Servers', 'gross_amount' => 120000, 'accum_dep' => 20000,
                                'monthly_dep_amount' => 1000, 'dep_months_remaining' => 8]],
            'lease' => [['name' => 'Office lease', 'interest_schedule' => $this->scn->sched([0 => 500, 1 => 480])]],
        ]);

        for ($m = 1; $m <= 3; $m++) {
            $this->scn->actual($this->master, $this->si, $m, 90000);
        }
        $this->q1 = $this->scn->plan(['tax' => 0, 'parent' => $this->master->id, 'stage' => 'q1', 'name' => 'Modified Q1']);
        $this->scn->forecast($this->q1, $this->si, $this->flat(100000), 0, 0, null, 'plan_q1_forecasts');
        $this->scn->collectionTerm($this->q1, $this->si, 'cash');

        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function near(float $expected): \Closure
    {
        return fn ($v) => abs((float) $v - $expected) < 0.02;
    }

    // ── Financial Results ────────────────────────────────────────────

    public function test_existing_fixed_assets_depreciate_on_a_modified_plan(): void
    {
        $r = $this->scn->results($this->q1);

        $this->assertMonths([1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 0, 0, 0, 0], $r['pl']['depreciation'], 'Modified Q1 P&L depreciation');
        $this->assertMoney(8000, $r['pl']['annual']['depreciation']);
        $this->assertMoney(120000, $r['depreciation']['ob_gross_fa']);
        $this->assertMoney(20000, $r['depreciation']['ob_accum_dep']);
    }

    public function test_a_modified_plan_depreciates_exactly_like_its_master(): void
    {
        $master = $this->scn->results($this->master);
        $q1     = $this->scn->results($this->q1);

        $this->assertMonths($master['pl']['depreciation'], $q1['pl']['depreciation'], 'depreciation');
        $this->assertMonths($master['depreciation']['net_fa'], $q1['depreciation']['net_fa'], 'net fixed assets');
    }

    public function test_the_modified_plan_balance_sheet_still_balances(): void
    {
        $r = $this->scn->results($this->q1);

        // net book value falls 1,000 a month: 100,000 -> 99,000 -> ... -> 92,000 and stays
        $this->assertMoney(99000, $r['depreciation']['net_fa'][0]);
        $this->assertMoney(92000, $r['depreciation']['net_fa'][11]);

        foreach ($r['balance_sheet']['months'] as $i => $m) {
            $this->assertEqualsWithDelta(0.0, $m['total_assets'] - $m['total_liabilities'] - $m['total_equity'], 0.005, 'balanced, month '.($i + 1));
        }
    }

    public function test_the_results_page_of_a_modified_plan_shows_the_depreciation(): void
    {
        $this->get(route('company.plans.results', [$this->scn->companyId, $this->q1->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('results.pl.depreciation.0', $this->near(1000))
                ->where('results.pl.annual.depreciation', $this->near(8000))
            );
    }

    // ── Business Unit P&L ────────────────────────────────────────────

    public function test_the_unit_pl_of_a_modified_plan_shows_the_depreciation(): void
    {
        $this->get(route('company.plans.bu-pl', [$this->scn->companyId, $this->q1->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('companyDepreciation.0', $this->near(1000))
                ->where('companyDepreciation.8', $this->near(0))
                ->where('buData.Advisory.annual.depreciation', $this->near(8000))
            );
    }

    public function test_lease_interest_typed_on_the_opening_balance_reaches_the_unit_finance_costs(): void
    {
        // F19 - months are saved by the screen as "2026-01", "2026-02" ...
        $this->get(route('company.plans.bu-pl', [$this->scn->companyId, $this->master->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('companyFinanceCosts.0', $this->near(500))
                ->where('companyFinanceCosts.1', $this->near(480))
                ->where('companyFinanceCosts.2', $this->near(0))
                // one unit carries 100% of the revenue, so it carries all the finance cost
                ->where('buData.Advisory.finance_costs.0', $this->near(500))
                ->where('buData.Advisory.annual.finance_costs', $this->near(980))
            );
    }

    public function test_the_unit_finance_costs_of_a_modified_plan_use_the_masters_opening_balance(): void
    {
        // F17 + F19 together
        $this->get(route('company.plans.bu-pl', [$this->scn->companyId, $this->q1->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('companyFinanceCosts.0', $this->near(500))
                ->where('companyFinanceCosts.1', $this->near(480))
                ->where('buData.Advisory.annual.finance_costs', $this->near(980))
            );
    }

    public function test_lease_interest_in_the_other_month_format_also_counts(): void
    {
        // the engine also accepts {"month_index": n}
        DB::table('plan_opening_balances')->where('plan_id', $this->master->id)->update([
            'lease_rent_liabilities' => json_encode([['name' => 'Office lease', 'interest_schedule' => $this->scn->schedByIndex([3 => 700])]]),
        ]);

        $this->get(route('company.plans.bu-pl', [$this->scn->companyId, $this->master->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('companyFinanceCosts.3', $this->near(700))
                ->where('companyFinanceCosts.0', $this->near(0))
            );
    }

    public function test_lease_interest_outside_the_plan_year_is_ignored(): void
    {
        DB::table('plan_opening_balances')->where('plan_id', $this->master->id)->update([
            'lease_rent_liabilities' => json_encode([['name' => 'Office lease', 'interest_schedule' => [
                ['month' => '2025-11', 'amount' => 900],
                ['month' => '2027-02', 'amount' => 900],
                ['month' => 'garbage', 'amount' => 900],
            ]]]),
        ]);

        $this->get(route('company.plans.bu-pl', [$this->scn->companyId, $this->master->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('buData.Advisory.annual.finance_costs', $this->near(0)));
    }
}
