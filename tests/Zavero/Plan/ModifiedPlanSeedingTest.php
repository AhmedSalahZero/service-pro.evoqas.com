<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  ModifiedPlanSeedingTest
//
//  Drives the real "Create Modified Plan" web route (the button on the
//  Plan List page) and checks the SEEDING CHAIN:
//
//     Modified Q1  <- Master        (locked Jan-Mar from actuals)
//     Modified Q2  <- Modified Q1   (locked Jan-Jun from actuals)
//     Modified Q3  <- Modified Q2   (locked Jan-Sep from actuals)
//
//  Locked months take the ACTUAL when one exists (otherwise the source
//  forecast). Open months keep the source plan's forecast - including any
//  edits made to it.
//  Also: maximum 3 modified plans, only a MASTER can spawn them, a name is
//  required, and settings / collection terms are copied across.
//
//  ZSP-005 (FIXED): creating a Modified plan does NOT copy
//  the overdraft credit limit, the "has overdraft facility" flag or the
//  Business Unit depreciation allocation. One test pins today's behaviour,
//  one states the expectation and is marked "incomplete" until fixed.
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\ZaveroTestCase;

class ModifiedPlanSeedingTest extends ZaveroTestCase
{
    private int $si;
    private FinancialAnnualPlan $master;

    protected function setUp(): void
    {
        parent::setUp();

        $this->si = $this->scn->serviceItem();
        $this->master = $this->scn->plan([
            'tax' => 17.5, 'oda_rate' => 9, 'oda_limit' => 500000, 'name' => 'Master',
            'min_cash' => $this->flat(25000), 'extra_equity' => array_merge(array_fill(0, 11, 0), [5000]),
        ]);
        $this->master->update(['bu_depreciation_allocation' => ['Audit BU' => ['pct' => 100]]]);
        // Master forecast: 100,000 + 1,000 x month number.
        $this->scn->forecast($this->master, $this->si, array_map(fn ($m) => 100000 + 1000 * ($m + 1), range(0, 11)), 14, 5);
        $this->scn->collectionTerm($this->master, $this->si, 'quarterly');
        $this->scn->openingBalance($this->master, ['cash' => 10000, 'equity' => 10000]);

        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function create(FinancialAnnualPlan $from, string $name = 'Modified plan')
    {
        return $this->post(route('company.plans.create-modified', [$this->scn->companyId, $from->id]), ['name' => $name]);
    }

    private function child(string $stage): FinancialAnnualPlan
    {
        return FinancialAnnualPlan::where('parent_plan_id', $this->master->id)->where('modified_stage', $stage)->firstOrFail();
    }

    private function months(string $table, int $planId): array
    {
        $row = DB::table($table)->where('plan_id', $planId)->first();
        $this->assertNotNull($row, "no row in $table for plan $planId");

        return array_map(fn ($m) => (float) $row->{"month{$m}"}, range(1, 12));
    }

    public function test_q1_takes_actuals_for_jan_to_mar_and_the_master_forecast_after(): void
    {
        $this->scn->actual($this->master, $this->si, 1, 91000);
        $this->scn->actual($this->master, $this->si, 2, 92000);
        // March has NO actual yet.

        $this->create($this->master, 'Q1 re-forecast')->assertSessionHasNoErrors();

        $q1 = $this->child('q1');
        $this->assertSame($this->master->id, (int) $q1->parent_plan_id);
        $this->assertSame('Q1 re-forecast', $q1->name);

        $m = $this->months('plan_q1_forecasts', $q1->id);
        $this->assertSame(91000.0, $m[0], 'Jan = actual');
        $this->assertSame(92000.0, $m[1], 'Feb = actual');
        $this->assertSame(103000.0, $m[2], 'Mar has no actual yet -> master forecast');
        for ($i = 3; $i < 12; $i++) {
            $this->assertSame(100000.0 + 1000 * ($i + 1), $m[$i], 'open month '.($i + 1).' = master forecast');
        }
    }

    public function test_settings_and_collection_terms_are_copied(): void
    {
        $this->create($this->master)->assertSessionHasNoErrors();
        $q1 = $this->child('q1');

        $this->assertEquals(17.5, (float) $q1->corporate_tax_rate);
        $this->assertEquals(9.0, (float) $q1->oda_interest_rate);
        $this->assertEquals($this->master->plan_basis, $q1->plan_basis);
        $this->assertEquals($this->flat(25000), array_map('floatval', $q1->min_cash_balance));
        $this->assertSame(5000.0, (float) $q1->extra_equity_injection[11]);
        $this->assertTrue($q1->start_date->equalTo($this->master->start_date));

        $term = DB::table('plan_collection_terms')->where('plan_id', $q1->id)->first();
        $this->assertNotNull($term, 'collection term copied');
        $this->assertSame('quarterly', $term->term_type);
        $this->assertSame($this->si, (int) $term->service_item_id);

        // VAT and WHT percentages travel with the forecast rows.
        $row = DB::table('plan_q1_forecasts')->where('plan_id', $q1->id)->first();
        $this->assertEquals(14.0, (float) $row->vat_pct);
        $this->assertEquals(5.0, (float) $row->withholding_pct);
    }

    public function test_the_full_chain_q1_then_q2_then_q3(): void
    {
        // Actuals for Jan..Sep.
        for ($m = 1; $m <= 9; $m++) {
            $this->scn->actual($this->master, $this->si, $m, 50000 + $m);
        }

        // Q1 from Master
        $this->create($this->master, 'Q1')->assertSessionHasNoErrors();
        $q1 = $this->child('q1');

        // The user edits the Q1 forecast for July (a locked month in Q2, an open one in Q1)
        // and for November (open in Q1, Q2 and Q3).
        DB::table('plan_q1_forecasts')->where('plan_id', $q1->id)->update(['month7' => 123456, 'month11' => 777777]);

        // Q2 from Q1
        $this->create($this->master, 'Q2')->assertSessionHasNoErrors();
        $q2 = $this->child('q2');
        $m2 = $this->months('plan_q2_forecasts', $q2->id);
        for ($i = 0; $i < 6; $i++) {
            $this->assertSame(50000.0 + ($i + 1), $m2[$i], 'Q2 locked month '.($i + 1).' = actual');
        }
        $this->assertSame(123456.0, $m2[6], 'Q2 July keeps the edited Q1 forecast (not the master)');
        $this->assertSame(777777.0, $m2[10], 'Q2 November keeps the edited Q1 forecast');
        $this->assertSame(108000.0, $m2[7], 'Q2 August = Q1 = master forecast');

        // Q3 from Q2
        $this->create($this->master, 'Q3')->assertSessionHasNoErrors();
        $q3 = $this->child('q3');
        $m3 = $this->months('plan_q3_forecasts', $q3->id);
        for ($i = 0; $i < 9; $i++) {
            $this->assertSame(50000.0 + ($i + 1), $m3[$i], 'Q3 locked month '.($i + 1).' = actual');
        }
        $this->assertSame(777777.0, $m3[10], 'Q3 November carries the Q1 edit through Q2');
        $this->assertSame(112000.0, $m3[11], 'Q3 December = forecast');

        // Each stage has exactly one set of forecast rows in ITS OWN table.
        $this->assertSame(1, DB::table('plan_q1_forecasts')->where('plan_id', $q1->id)->count());
        $this->assertSame(1, DB::table('plan_q2_forecasts')->where('plan_id', $q2->id)->count());
        $this->assertSame(1, DB::table('plan_q3_forecasts')->where('plan_id', $q3->id)->count());
        // The master's own forecast is untouched.
        $this->assertSame(101000.0, $this->months('plan_master_forecasts', $this->master->id)[0]);
    }

    public function test_a_fourth_modified_plan_is_refused(): void
    {
        foreach (['Q1', 'Q2', 'Q3'] as $name) {
            $this->create($this->master, $name)->assertSessionHasNoErrors();
        }
        $this->assertSame(3, FinancialAnnualPlan::where('parent_plan_id', $this->master->id)->count());

        $this->create($this->master, 'Q4')->assertSessionHas('error');

        $this->assertSame(3, FinancialAnnualPlan::where('parent_plan_id', $this->master->id)->count(), 'still only three');
    }

    public function test_a_modified_plan_cannot_spawn_another_modified_plan(): void
    {
        $this->create($this->master, 'Q1')->assertSessionHasNoErrors();
        $q1 = $this->child('q1');

        $this->create($q1, 'Should not exist')->assertSessionHas('error');

        $this->assertSame(1, FinancialAnnualPlan::where('parent_plan_id', $this->master->id)->count());
        $this->assertSame(0, FinancialAnnualPlan::where('parent_plan_id', $q1->id)->count());
    }

    public function test_a_name_is_required(): void
    {
        $this->create($this->master, '')->assertSessionHasErrors('name');

        $this->assertSame(0, FinancialAnnualPlan::where('parent_plan_id', $this->master->id)->count());
    }

    public function test_the_new_plan_calculates_the_same_as_the_chain_says(): void
    {
        // End to end: seed Q1 from the master with actuals, then run the engine on it.
        $this->scn->actual($this->master, $this->si, 1, 70000);
        $this->scn->actual($this->master, $this->si, 2, 70000);
        $this->scn->actual($this->master, $this->si, 3, 70000);
        $this->create($this->master, 'Q1')->assertSessionHasNoErrors();

        $r = $this->scn->results($this->child('q1'));

        // Jan-Mar 70,000 each; Apr-Dec the master forecast 104,000 .. 112,000.
        $expected = [70000, 70000, 70000];
        for ($m = 4; $m <= 12; $m++) {
            $expected[] = 100000 + 1000 * $m;
        }
        $this->assertMonths($expected, $r['revenue']['gross_revenue'], 'Q1 revenue');
        $this->assertSame('q1', $r['plan']['stage']);
    }

    // ── ZSP-005 (fixed) ───────────────────────────────────────────────

    public function test_a_modified_plan_keeps_the_overdraft_limit_and_bu_allocation(): void
    {
        $this->create($this->master)->assertSessionHasNoErrors();
        $q1 = $this->child('q1');

        $this->assertEquals(500000.0, (float) $q1->oda_credit_limit);
        $this->assertTrue((bool) $q1->has_oda_facility);
        $this->assertSame(['Audit BU' => ['pct' => 100]], $q1->bu_depreciation_allocation);
    }
}
