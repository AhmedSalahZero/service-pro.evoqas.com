<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  CashFlowStatementTest
//
//  The Cash Flow tab is built separately from the cash engine that
//  drives the Balance Sheet. These tests make sure the two agree:
//
//    Beginning cash + total inflows - total outflows = Ending cash
//    Ending cash of one month = Beginning cash of the next month
//    Cash Flow ending cash = Cash on the Balance Sheet
//    Ending cash is never negative (an overdraft covers any gap)
//
//  They run on several different plans so every kind of inflow and
//  outflow appears at least once.
// ══════════════════════════════════════════════════════════════════

use Tests\Zavero\ZaveroTestCase;

class CashFlowStatementTest extends ZaveroTestCase
{
    private function assertCashFlowReconciles(array $r, string $scenario): void
    {
        $cf = $r['cash_flow'];
        $bs = $r['balance_sheet']['months'];

        for ($m = 0; $m < 12; $m++) {
            $n = $m + 1;
            $calc = round($cf['beginning_cash'][$m] + $cf['total_inflow'][$m] - $cf['total_outflow'][$m], 2);
            $this->assertEqualsWithDelta(
                $cf['ending_cash'][$m], $calc, 0.005,
                "$scenario: month $n - beginning {$cf['beginning_cash'][$m]} + inflows {$cf['total_inflow'][$m]} - outflows {$cf['total_outflow'][$m]} should equal ending cash {$cf['ending_cash'][$m]}"
            );
            if ($m > 0) {
                $this->assertEqualsWithDelta(
                    $cf['ending_cash'][$m - 1], $cf['beginning_cash'][$m], 0.005,
                    "$scenario: month $n beginning cash must equal last month's ending cash"
                );
            }
            $this->assertEqualsWithDelta(
                $cf['ending_cash'][$m], $bs[$m]['cash_bank'], 0.005,
                "$scenario: month $n Cash Flow ending cash must equal Balance Sheet cash"
            );
            $this->assertGreaterThanOrEqual(0.0, $cf['ending_cash'][$m], "$scenario: month $n cash is negative");
        }
    }

    public function test_simple_cash_business(): void
    {
        $si = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 20]);
        $this->scn->forecast($plan, $si, $this->flat(100000), 14, 5);
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 500000, 'equity' => 500000]);

        $r = $this->scn->results($plan);
        $this->assertCashFlowReconciles($r, 'simple');

        // January by hand: 500,000 + (100,000 + 14,000 VAT - 5,000 WHT) = 609,000; no VAT paid yet.
        $this->assertMoney(500000, $r['cash_flow']['beginning_cash'][0]);
        $this->assertMoney(109000, $r['cash_flow']['total_inflow'][0]);
        $this->assertMoney(0, $r['cash_flow']['total_outflow'][0]);
        // February pays January's VAT (14,000).
        $this->assertMoney(14000, $r['cash_flow']['vat_paid'][1]);
        $this->assertMoney(14000, $r['cash_flow']['total_outflow'][1]);
        $this->assertMoney(704000, $r['cash_flow']['ending_cash'][1]);
    }

    public function test_in_advance_collections(): void
    {
        foreach (['quarterly', 'semi_annually', 'annually'] as $term) {
            $si = $this->scn->serviceItem($term);
            $plan = $this->scn->plan(['tax' => 22.5]);
            $this->scn->forecast($plan, $si, $this->flat(75000), 14, 5);
            $this->scn->collectionTerm($plan, $si, $term);
            $this->scn->openingBalance($plan, ['cash' => 20000, 'equity' => 20000]);

            $this->assertCashFlowReconciles($this->scn->results($plan), $term);
        }
    }

    public function test_overdraft_plan_with_interest(): void
    {
        $si = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0, 'oda_rate' => 15, 'oda_limit' => 2000000]);
        $this->scn->forecast($plan, $si, $this->flat(50000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, [
            'cash' => 100000, 'ap' => 600000, 'retained' => -500000,
            'ap_schedule' => $this->scn->sched([0 => 600000]),
        ]);

        $r = $this->scn->results($plan);
        $this->assertCashFlowReconciles($r, 'overdraft');

        // January: the overdraft draw is an INFLOW on the statement, the 600,000 payment an outflow.
        $this->assertMoney(450000, $r['cash_flow']['oda_drawdown'][0]);
        $this->assertMoney(600000, $r['cash_flow']['total_outflow'][0]);
    }

    public function test_min_cash_and_extra_equity(): void
    {
        $equity = array_fill(0, 12, 0);
        $equity[3] = 75000;
        $si = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 10, 'min_cash' => $this->flat(300000), 'extra_equity' => $equity]);
        $this->scn->forecast($plan, $si, $this->flat(20000), 14, 5);
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 150000, 'equity' => 150000]);

        $r = $this->scn->results($plan);
        $this->assertCashFlowReconciles($r, 'min cash + extra equity');
        $this->assertMoney(75000, $r['cash_flow']['extra_injection'][3]);
    }

    public function test_every_opening_balance_flow_at_once(): void
    {
        $s = $this->scn;
        $si = $s->serviceItem();
        $plan = $s->plan(['tax' => 20, 'oda_rate' => 12]);
        $s->forecast($plan, $si, $this->flat(40000), 14, 5);
        $s->collectionTerm($plan, $si, 'cash');
        $s->openingBalance($plan, [
            'cash' => 100000, 'equity' => 325000,
            'ar' => 50000, 'ar_schedule' => $s->sched([1 => 50000]),
            'ap' => 30000, 'ap_schedule' => $s->sched([0 => 30000]),
            'lt_investments' => [['label' => 'Shares', 'amount' => 200000,
                'dividend_schedule' => $s->sched([2 => 5000]), 'settlement_schedule' => $s->sched([5 => 50000])]],
            'rou_assets' => [['label' => 'Office', 'amount' => 120000, 'amortization_schedule' => $s->schedRange(0, 11, 10000)]],
            'lease' => [['label' => 'Office', 'amount' => 120000,
                'rent_schedule' => $s->schedRange(0, 11, 10000), 'interest_schedule' => $s->schedRange(0, 11, 500)]],
            'other_debtors'   => [['name' => 'Advances', 'amount' => 10000, 'settlement_schedule' => $s->sched([2 => 10000])]],
            'other_creditors' => [['name' => 'Accrued', 'amount' => 5000, 'settlement_schedule' => $s->sched([3 => 5000])]],
        ]);

        $this->assertCashFlowReconciles($s->results($plan), 'all opening-balance flows');
    }

    public function test_modified_plan_cash_flow_reconciles(): void
    {
        $si = $this->scn->serviceItem();
        $master = $this->scn->plan(['tax' => 20]);
        $this->scn->forecast($master, $si, $this->flat(100000), 14, 5);
        $this->scn->collectionTerm($master, $si, 'quarterly');
        $this->scn->openingBalance($master, ['cash' => 100000, 'equity' => 100000]);
        foreach ([1, 2, 3] as $m) {
            $this->scn->actual($master, $si, $m, 90000);
        }
        $mod = $this->scn->plan(['tax' => 20, 'parent' => $master->id, 'stage' => 'q1']);
        $this->scn->forecast($mod, $si, $this->flat(100000), 14, 5, null, 'plan_q1_forecasts');
        $this->scn->collectionTerm($mod, $si, 'quarterly');

        $this->assertCashFlowReconciles($this->scn->results($mod), 'modified Q1');
    }
}
