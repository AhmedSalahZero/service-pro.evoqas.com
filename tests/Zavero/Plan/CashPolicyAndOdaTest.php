<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  CashPolicyAndOdaTest
//
//  Locked rules covered (Cash Flow - Minimum Cash Balance Policy):
//    1. Net Cash Before Policy      = opening cash + inflows - outflows
//    2. Minimum Cash Required       = manual input per month
//    3. Extra Cash Injections Req.  = MAX(0, Minimum Required - Net Before)
//    4. Extra Equity Injection      = manual input per month (adds cash and equity)
//    5. Net Cash After Policy       -> if still negative, the ODA (overdraft)
//                                      funds the gap automatically
//    6. Cumulative Cash Balance     = ending cash, never negative
//
//  ODA rules: always on; rate comes from plan.oda_interest_rate (yearly);
//  interest each month = opening ODA balance x rate / 12, paid in cash;
//  positive cash repays the ODA first.
// ══════════════════════════════════════════════════════════════════

use Tests\Zavero\ZaveroTestCase;

class CashPolicyAndOdaTest extends ZaveroTestCase
{
    /**
     * Opening cash 100,000, a supplier balance of 600,000 paid in January,
     * then 50,000 of cash revenue a month (no VAT / WHT / tax).
     */
    private function overdraftPlan(float $odaRate, array $extra = []): array
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(array_merge(['tax' => 0, 'oda_rate' => $odaRate, 'oda_limit' => 2000000], $extra));
        $this->scn->forecast($plan, $si, $this->flat(50000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, [
            'cash' => 100000, 'ap' => 600000, 'retained' => -500000,
            'ap_schedule' => $this->scn->sched([0 => 600000]),
        ]);

        return $this->scn->results($plan);
    }

    public function test_a_cash_shortfall_is_funded_by_the_overdraft_exactly(): void
    {
        $r = $this->overdraftPlan(12);
        $oda = $r['oda'];

        // January: 100,000 + 50,000 - 600,000 = -450,000 -> overdraft draws 450,000.
        $this->assertMoney(-450000, $oda['net_cash_before_policy'][0]);
        $this->assertMoney(450000, $oda['oda_drawdown'][0]);
        $this->assertMoney(0, $oda['ending_cash'][0], 'cash is back to zero, never negative');
        $this->assertMoney(450000, $oda['oda_balance'][0]);

        // February: interest 12% / 12 = 1% of 450,000 = 4,500, paid in cash.
        // Cash 0 + 50,000 - 4,500 = 45,500, which repays the overdraft.
        $this->assertMoney(450000, $oda['oda_opening'][1]);
        $this->assertMoney(4500, $oda['oda_interest'][1]);
        $this->assertMoney(45500, $oda['oda_settlement'][1]);
        $this->assertMoney(404500, $oda['oda_balance'][1]);
        $this->assertMoney(0, $oda['ending_cash'][1]);
    }

    public function test_overdraft_follows_the_documented_rule_all_year(): void
    {
        $r = $this->overdraftPlan(12);
        $oda = $r['oda'];

        // Independent re-computation of the rule, month by month.
        $cash = 100000.0;
        $odaBal = 0.0;
        for ($m = 0; $m < 12; $m++) {
            $interest = round($odaBal * 0.12 / 12, 2);
            $net = $cash + 50000 - ($m === 0 ? 600000 : 0) - $interest;
            $draw = $settle = 0.0;
            if ($net < 0) {
                $draw = -$net;
                $odaBal += $draw;
                $net = 0.0;
            } elseif ($net > 0 && $odaBal > 0) {
                $settle = min($net, $odaBal);
                $odaBal -= $settle;
                $net -= $settle;
            }
            $cash = $net;

            $n = $m + 1;
            $this->assertMoney($interest, $oda['oda_interest'][$m], "interest, month $n");
            $this->assertMoney($draw, $oda['oda_drawdown'][$m], "drawdown, month $n");
            $this->assertMoney($settle, $oda['oda_settlement'][$m], "settlement, month $n");
            $this->assertMoney($odaBal, $oda['oda_balance'][$m], "overdraft balance, month $n");
            $this->assertMoney($cash, $oda['ending_cash'][$m], "ending cash, month $n");
            $this->assertGreaterThanOrEqual(0.0, $oda['ending_cash'][$m], "cash never negative, month $n");
            $this->assertGreaterThanOrEqual(0.0, $oda['oda_balance'][$m], "overdraft never negative, month $n");
        }
    }

    public function test_overdraft_interest_follows_the_plan_rate(): void
    {
        $zero  = $this->overdraftPlan(0);
        $high  = $this->overdraftPlan(24);

        $this->assertMonths($this->flat(0), $zero['oda']['oda_interest'], 'interest at 0%');
        // February at 24%: 2% of 450,000 = 9,000
        $this->assertMoney(9000, $high['oda']['oda_interest'][1]);
        $this->assertMoney(0, $zero['pl']['annual']['oda_interest']);
    }

    public function test_overdraft_interest_is_a_finance_cost_in_the_pl_and_reduces_profit(): void
    {
        $r = $this->overdraftPlan(12);

        $interestYear = array_sum($r['oda']['oda_interest']);
        $this->assertGreaterThan(0, $interestYear);

        $this->assertMoney($interestYear, $r['pl']['annual']['oda_interest']);
        $this->assertMoney($interestYear, $r['pl']['annual']['total_interest']);
        // Operating result is 600,000 (12 x 50,000); profit = that less interest (no tax in this plan).
        $this->assertMoney(600000, $r['pl']['annual']['ebit']);
        $this->assertMoney(600000 - $interestYear, $r['pl']['annual']['net_income']);
    }

    public function test_no_overdraft_and_no_interest_when_cash_is_positive(): void
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0, 'oda_rate' => 18]);
        $this->scn->forecast($plan, $si, $this->flat(50000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 100000, 'equity' => 100000]);

        $r = $this->scn->results($plan);

        $this->assertMonths($this->flat(0), $r['oda']['oda_drawdown'], 'drawdown');
        $this->assertMonths($this->flat(0), $r['oda']['oda_interest'], 'interest');
        $this->assertMoney(0, $r['oda']['annual_drawdown']);
    }

    public function test_opening_overdraft_is_repaid_from_cash_and_charges_interest_first(): void
    {
        // Opening: cash 0, overdraft 120,000, equity -120,000. 50,000 revenue a month, rate 12%.
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0, 'oda_rate' => 12]);
        $this->scn->forecast($plan, $si, $this->flat(50000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 0, 'oda' => 120000, 'retained' => -120000]);

        $r = $this->scn->results($plan)['oda'];

        // Jan: interest 1% x 120,000 = 1,200. Cash 50,000 - 1,200 = 48,800 repays the overdraft.
        $this->assertMoney(1200, $r['oda_interest'][0]);
        $this->assertMoney(48800, $r['oda_settlement'][0]);
        $this->assertMoney(71200, $r['oda_balance'][0]);
        $this->assertMoney(0, $r['ending_cash'][0]);
    }

    public function test_minimum_cash_policy_reports_the_top_up_needed(): void
    {
        // Cash 100,000 + 10,000 a month, no costs. Minimum required 150,000 every month.
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0, 'min_cash' => $this->flat(150000)]);
        $this->scn->forecast($plan, $si, $this->flat(10000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 100000, 'equity' => 100000]);

        $oda = $this->scn->results($plan)['oda'];

        // Net before policy grows 110k, 120k, ... 210k. Shortfall vs 150k = MAX(0, 150k - net).
        $before = [];
        $needed = [];
        for ($m = 0; $m < 12; $m++) {
            $before[] = 100000 + 10000 * ($m + 1);
            $needed[] = max(0, 150000 - $before[$m]);
        }
        $this->assertMonths($before, $oda['net_cash_before_policy'], 'net cash before policy');
        $this->assertMonths($needed, $oda['extra_cash_injections_required'], 'extra cash injections required');
        $this->assertMoney(40000, $oda['extra_cash_injections_required'][0]);
        $this->assertMoney(0, $oda['extra_cash_injections_required'][11]);

        // The policy only REPORTS the need; it does not inject money by itself.
        $this->assertMonths($before, $oda['ending_cash'], 'ending cash');
        $this->assertMonths($this->flat(0), $oda['extra_equity_injection'], 'extra equity injected');
    }

    public function test_manual_extra_equity_adds_cash_and_equity_and_still_balances(): void
    {
        // 50,000 of new equity in March (index 2).
        $equity = array_fill(0, 12, 0);
        $equity[2] = 50000;

        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0, 'extra_equity' => $equity]);
        $this->scn->forecast($plan, $si, $this->flat(10000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 100000, 'equity' => 100000]);

        $r = $this->scn->results($plan);

        // Cash: Jan 110k, Feb 120k, Mar 130k + 50k = 180k, then +10k a month.
        $this->assertMoney(110000, $r['oda']['ending_cash'][0]);
        $this->assertMoney(180000, $r['oda']['ending_cash'][2]);
        $this->assertMoney(270000, $r['oda']['ending_cash'][11]);

        // Balance sheet: equity line is cumulative, starting in March.
        $bs = $r['balance_sheet']['months'];
        $this->assertMoney(0, $bs[1]['extra_equity_injection']);
        $this->assertMoney(50000, $bs[2]['extra_equity_injection']);
        $this->assertMoney(50000, $bs[11]['extra_equity_injection']);

        // It is capital, not income: profit is unchanged by it.
        $this->assertMoney(120000, $r['pl']['annual']['net_income']);

        foreach ($bs as $i => $m) {
            $this->assertEqualsWithDelta(0.0, $m['total_assets'] - $m['total_liabilities'] - $m['total_equity'], 0.005, 'balanced, month '.($i + 1));
        }
    }

    public function test_enough_extra_equity_avoids_the_overdraft(): void
    {
        // Same shortfall as the overdraft plan (-450,000 in January) but
        // 450,000 of equity is injected in January: no overdraft is needed.
        $equity = array_fill(0, 12, 0);
        $equity[0] = 450000;

        $r = $this->overdraftPlan(12, ['extra_equity' => $equity])['oda'];

        $this->assertMonths($this->flat(0), $r['oda_drawdown'], 'drawdown');
        $this->assertMonths($this->flat(0), $r['oda_interest'], 'interest');
        $this->assertMoney(0, $r['ending_cash'][0]);
        // Then 50,000 builds up every month.
        $this->assertMoney(50000, $r['ending_cash'][1]);
        $this->assertMoney(550000, $r['ending_cash'][11]);
    }
}
