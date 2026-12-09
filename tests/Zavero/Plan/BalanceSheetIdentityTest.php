<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  BalanceSheetIdentityTest
//
//  The most important check in any financial model:
//        Total Assets  =  Total Liabilities + Total Equity
//  in EVERY one of the 12 months.
//
//  The app's own "is_balanced" flag allows a difference of up to 1.00.
//  These tests are STRICTER: they allow half a cent. They recompute the
//  difference themselves from the reported lines.
//
//  Each scenario exercises a different part of the engine.
// ══════════════════════════════════════════════════════════════════

use Tests\Zavero\ZaveroTestCase;

class BalanceSheetIdentityTest extends ZaveroTestCase
{
    private function assertBalancedEveryMonth(array $results, string $scenario): void
    {
        foreach ($results['balance_sheet']['months'] as $i => $m) {
            $diff = round($m['total_assets'] - ($m['total_liabilities'] + $m['total_equity']), 2);
            $this->assertEqualsWithDelta(
                0.0, $diff, 0.005,
                "$scenario: month ".($i + 1)." is out of balance by $diff "
                ."(assets {$m['total_assets']} vs liabilities {$m['total_liabilities']} + equity {$m['total_equity']})"
            );
        }
    }

    public function test_simple_cash_business_balances_all_year(): void
    {
        $si = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 20]);
        $this->scn->forecast($plan, $si, $this->flat(100000), 14, 5);
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 500000, 'equity' => 500000]);

        $r = $this->scn->results($plan);
        $this->assertBalancedEveryMonth($r, 'simple cash business');

        // Hand-worked December: cash 1,654,000 = assets.
        //   liabilities = VAT 14,000 + tax payable (240,000 - 60,000 WHT) 180,000 = 194,000
        //   equity      = 500,000 capital + 960,000 profit = 1,460,000
        $dec = $r['balance_sheet']['months'][11];
        $this->assertMoney(1654000, $dec['total_assets']);
        $this->assertMoney(194000, $dec['total_liabilities']);
        $this->assertMoney(1460000, $dec['total_equity']);
    }

    public function test_vat_payable_is_last_months_vat_and_paid_the_month_after(): void
    {
        $si = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0]);
        $this->scn->forecast($plan, $si, $this->flat(100000), 14, 0);
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 100000, 'equity' => 100000]);

        $r = $this->scn->results($plan);

        // VAT collected in a month is owed at that month-end and paid in the next.
        foreach ($r['balance_sheet']['months'] as $i => $m) {
            $this->assertMoney(14000, $m['vat_payable'], 'VAT payable, month '.($i + 1));
        }
        // Cash: Jan 100,000 + 114,000 = 214,000; every later month +114,000 - 14,000 (last month's VAT).
        $this->assertMoney(214000, $r['oda']['ending_cash'][0]);
        $this->assertMoney(314000, $r['oda']['ending_cash'][1]);
        $this->assertBalancedEveryMonth($r, 'VAT');
    }

    public function test_in_advance_collections_with_deferred_revenue_balance(): void
    {
        $si = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 25]);
        $this->scn->forecast($plan, $si, $this->flat(80000), 14, 5);
        $this->scn->collectionTerm($plan, $si, 'quarterly');
        $this->scn->openingBalance($plan, ['cash' => 200000, 'equity' => 200000]);

        $this->assertBalancedEveryMonth($this->scn->results($plan), 'quarterly in advance');
    }

    public function test_semi_annual_and_annual_terms_balance(): void
    {
        foreach (['semi_annually', 'annually'] as $term) {
            $si = $this->scn->serviceItem($term);
            $plan = $this->scn->plan(['tax' => 22.5]);
            $this->scn->forecast($plan, $si, $this->flat(60000), 14, 5);
            $this->scn->collectionTerm($plan, $si, $term);
            $this->scn->openingBalance($plan, ['cash' => 50000, 'equity' => 50000]);

            $this->assertBalancedEveryMonth($this->scn->results($plan), $term);
        }
    }

    public function test_by_customer_plan_with_mixed_terms_balances(): void
    {
        $svc = $this->scn->serviceItem();
        $c1 = $this->scn->customer('A');
        $c2 = $this->scn->customer('B');
        $plan = $this->scn->plan(['basis' => 'by_customer', 'tax' => 20]);
        $this->scn->forecast($plan, $svc, $this->flat(70000), 14, 5, $c1);
        $this->scn->forecast($plan, $svc, $this->flat(30000), 14, 0, $c2);
        $this->scn->collectionTerm($plan, $svc, 'cash', $c1);
        $this->scn->collectionTerm($plan, $svc, 'semi_annually', $c2);
        $this->scn->openingBalance($plan, ['cash' => 100000, 'equity' => 100000]);

        $this->assertBalancedEveryMonth($this->scn->results($plan), 'by customer mixed terms');
    }

    public function test_overdraft_funded_plan_balances(): void
    {
        // Opening: cash 100,000 and a supplier balance of 600,000 paid in January.
        // Opening equity = 100,000 - 600,000 = -500,000 (shown as retained loss).
        $si = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0, 'oda_rate' => 12, 'oda_limit' => 1000000]);
        $this->scn->forecast($plan, $si, $this->flat(50000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, [
            'cash' => 100000, 'ap' => 600000, 'retained' => -500000,
            'ap_schedule' => $this->scn->sched([0 => 600000]),
        ]);

        $r = $this->scn->results($plan);
        $this->assertGreaterThan(0, $r['oda']['annual_drawdown'], 'the overdraft must be used in this scenario');
        $this->assertBalancedEveryMonth($r, 'overdraft funded');
    }

    public function test_opening_balance_items_balance_all_year(): void
    {
        // Opening position (everything below sums to a balanced balance sheet):
        //   Assets : cash 100,000 + LT investment 200,000 + ROU 120,000 + receivable 50,000
        //            + other debtors 10,000                                  = 480,000
        //   Liabil.: lease 120,000 + payables 30,000 + other creditors 5,000 = 155,000
        //   Equity : 325,000
        $si = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 20]);
        $this->scn->forecast($plan, $si, $this->flat(40000), 14, 5);
        $this->scn->collectionTerm($plan, $si, 'cash');
        $s = $this->scn;
        $s->openingBalance($plan, [
            'cash' => 100000, 'equity' => 325000,
            'ar' => 50000,  'ar_schedule' => $s->sched([1 => 50000]),
            'ap' => 30000,  'ap_schedule' => $s->sched([0 => 30000]),
            'lt_investments' => [[
                'label' => 'Shares', 'amount' => 200000,
                'dividend_schedule'   => $s->sched([2 => 5000]),
                'settlement_schedule' => $s->sched([5 => 50000]),
            ]],
            'rou_assets' => [[
                'label' => 'Office', 'amount' => 120000,
                'amortization_schedule' => $s->schedRange(0, 11, 10000),
            ]],
            'lease' => [[
                'label' => 'Office', 'amount' => 120000,
                'rent_schedule'     => $s->schedRange(0, 11, 10000),
                'interest_schedule' => $s->schedRange(0, 11, 500),
            ]],
            'other_debtors'   => [['name' => 'Staff advances', 'amount' => 10000, 'settlement_schedule' => $s->sched([2 => 10000])]],
            'other_creditors' => [['name' => 'Accrued', 'amount' => 5000, 'settlement_schedule' => $s->sched([3 => 5000])]],
        ]);

        $this->assertBalancedEveryMonth($this->scn->results($plan), 'opening balance items');
    }
}
