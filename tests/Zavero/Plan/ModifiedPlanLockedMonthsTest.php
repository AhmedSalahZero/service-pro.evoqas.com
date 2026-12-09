<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  ModifiedPlanLockedMonthsTest
//
//  Locked rules covered (Modified Plans):
//    Modified Q1  -> Jan-Mar are ACTUALS,  Apr-Dec come from the Q1 forecast
//    Modified Q2  -> Jan-Jun are ACTUALS,  Jul-Dec come from the Q2 forecast
//    Modified Q3  -> Jan-Sep are ACTUALS,  Oct-Dec come from the Q3 forecast
//    - Financial Results always show the full 12 months.
//    - Actuals are always stored against the ROOT MASTER plan.
//    - The Opening Balance belongs to the master plan and is inherited.
//    - A locked month with no actual entered is 0 - the old forecast is NOT
//      used as a fallback inside Financial Results.
//    - The master plan itself is never affected.
// ══════════════════════════════════════════════════════════════════

use Tests\Zavero\ZaveroTestCase;

class ModifiedPlanLockedMonthsTest extends ZaveroTestCase
{
    private const TABLE = ['q1' => 'plan_q1_forecasts', 'q2' => 'plan_q2_forecasts', 'q3' => 'plan_q3_forecasts'];
    private const LOCKED = ['q1' => 3, 'q2' => 6, 'q3' => 9];

    public static function stages(): array
    {
        return ['Modified Q1' => ['q1'], 'Modified Q2' => ['q2'], 'Modified Q3' => ['q3']];
    }

    /** Master: 100,000 a month forecast, opening cash 100,000. */
    private function master(): array
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0, 'name' => 'Master']);
        $this->scn->forecast($plan, $si, $this->flat(100000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 100000, 'equity' => 100000]);

        return [$plan, $si];
    }

    private function modified(object $master, int $si, string $stage, array $forecast): object
    {
        $mod = $this->scn->plan(['tax' => 0, 'parent' => $master->id, 'stage' => $stage, 'name' => "Modified $stage"]);
        $this->scn->forecast($mod, $si, $forecast, 0, 0, null, self::TABLE[$stage]);
        $this->scn->collectionTerm($mod, $si, 'cash');

        return $mod;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('stages')]
    public function test_locked_months_use_actuals_and_open_months_use_the_forecast(string $stage): void
    {
        [$master, $si] = $this->master();
        $locked = self::LOCKED[$stage];

        // Actuals for every locked month: 60,000 + 1,000 x month number.
        $actuals = [];
        for ($m = 1; $m <= $locked; $m++) {
            $actuals[$m] = 60000 + 1000 * $m;
            $this->scn->actual($master, $si, $m, $actuals[$m]);
        }

        // The modified forecast has a loud value in locked months (must be ignored)
        // and 70,000 in the open months.
        $forecast = [];
        for ($m = 1; $m <= 12; $m++) {
            $forecast[] = $m <= $locked ? 999999 : 70000;
        }
        $mod = $this->modified($master, $si, $stage, $forecast);

        $r = $this->scn->results($mod);

        $expected = [];
        for ($m = 1; $m <= 12; $m++) {
            $expected[] = $m <= $locked ? $actuals[$m] : 70000;
        }
        $this->assertMonths($expected, $r['revenue']['gross_revenue'], "$stage revenue");
        $this->assertMoney(array_sum($expected), $r['pl']['annual']['gross_revenue']);
        $this->assertSame($stage, $r['plan']['stage']);
    }

    public function test_a_locked_month_without_an_actual_is_zero_not_the_forecast(): void
    {
        [$master, $si] = $this->master();
        // Actuals entered for January and March only.
        $this->scn->actual($master, $si, 1, 80000);
        $this->scn->actual($master, $si, 3, 90000);
        $mod = $this->modified($master, $si, 'q1', $this->flat(70000));

        $r = $this->scn->results($mod);

        $this->assertMoney(80000, $r['revenue']['gross_revenue'][0]);
        $this->assertMoney(0, $r['revenue']['gross_revenue'][1], 'February has no actual');
        $this->assertMoney(90000, $r['revenue']['gross_revenue'][2]);
        $this->assertMoney(70000, $r['revenue']['gross_revenue'][3]);
    }

    public function test_master_plan_is_not_affected_by_actuals_or_modified_plans(): void
    {
        [$master, $si] = $this->master();
        $this->scn->actual($master, $si, 1, 5);
        $this->modified($master, $si, 'q1', $this->flat(70000));

        $r = $this->scn->results($master);

        $this->assertMonths($this->flat(100000), $r['revenue']['gross_revenue'], 'master revenue');
        $this->assertSame('master', $r['plan']['stage']);
    }

    public function test_modified_plan_inherits_the_masters_opening_balance(): void
    {
        [$master, $si] = $this->master();
        $this->scn->actual($master, $si, 1, 100000);
        $this->scn->actual($master, $si, 2, 100000);
        $this->scn->actual($master, $si, 3, 100000);
        $mod = $this->modified($master, $si, 'q1', $this->flat(100000));

        $r = $this->scn->results($mod);

        // Opening cash 100,000 (stored on the master only) + 100,000 a month.
        $this->assertMoney(200000, $r['oda']['ending_cash'][0]);
        $this->assertMoney(1300000, $r['oda']['ending_cash'][11]);
        foreach ($r['balance_sheet']['months'] as $i => $m) {
            $this->assertEqualsWithDelta(0.0, $m['total_assets'] - $m['total_liabilities'] - $m['total_equity'], 0.005, 'balanced, month '.($i + 1));
        }
    }

    public function test_by_customer_actuals_are_matched_to_the_right_customer(): void
    {
        $svc = $this->scn->serviceItem();
        $c1  = $this->scn->customer('Alpha');
        $c2  = $this->scn->customer('Beta');
        $master = $this->scn->plan(['basis' => 'by_customer', 'tax' => 0]);
        $this->scn->forecast($master, $svc, $this->flat(40000), 0, 0, $c1);
        $this->scn->forecast($master, $svc, $this->flat(10000), 0, 0, $c2);
        $this->scn->openingBalance($master);

        // Actuals for the first three months, per customer.
        for ($m = 1; $m <= 3; $m++) {
            $this->scn->actual($master, $svc, $m, 45000, $c1);
            $this->scn->actual($master, $svc, $m, 8000, $c2);
        }

        $mod = $this->scn->plan(['basis' => 'by_customer', 'tax' => 0, 'parent' => $master->id, 'stage' => 'q1']);
        $this->scn->forecast($mod, $svc, $this->flat(42000), 0, 0, $c1, 'plan_q1_forecasts');
        $this->scn->forecast($mod, $svc, $this->flat(9000), 0, 0, $c2, 'plan_q1_forecasts');
        $this->scn->collectionTerm($mod, $svc, 'cash', $c1);
        $this->scn->collectionTerm($mod, $svc, 'cash', $c2);

        $r = $this->scn->results($mod);

        $customers = collect($r['revenue']['revenue_tree'][0]['customers'])->keyBy('name');
        $this->assertMonths(array_merge([45000, 45000, 45000], array_fill(0, 9, 42000)), $customers['Alpha']['monthly'], 'Alpha');
        $this->assertMonths(array_merge([8000, 8000, 8000], array_fill(0, 9, 9000)), $customers['Beta']['monthly'], 'Beta');
        $this->assertMoney(53000, $r['revenue']['gross_revenue'][0]);
        $this->assertMoney(51000, $r['revenue']['gross_revenue'][5]);
    }
}
