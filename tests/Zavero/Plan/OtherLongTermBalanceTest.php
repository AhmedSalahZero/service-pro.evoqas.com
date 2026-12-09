<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  OtherLongTermBalanceTest
//
//  Bug fixed 8 Dec 2026: the Balance Sheet went out of balance by 40,000
//  from September because the settlement of the opening "Other long-term
//  assets" (cash IN) and "Other long-term liabilities" (cash OUT) never
//  reached the cash engine, while the Balance Sheet balances already moved.
//
//  Each test settles 40,000 in September (month index 8) and proves
//  cash, the balance and the identity Assets = Liabilities + Equity.
// ══════════════════════════════════════════════════════════════════

use Tests\Zavero\ZaveroTestCase;

class OtherLongTermBalanceTest extends ZaveroTestCase
{
    private function run_(array $ob): array
    {
        $plan = $this->scn->plan(['tax' => 0]);
        $this->scn->openingBalance($plan, $ob);

        return $this->scn->results($plan);
    }

    private function assertBalanced(array $r): void
    {
        foreach ($r['balance_sheet']['months'] as $i => $m) {
            $this->assertEqualsWithDelta(
                0.0, $m['total_assets'] - $m['total_liabilities'] - $m['total_equity'], 0.005,
                'balance sheet out of balance in month '.($i + 1)
            );
        }
    }

    public function test_settling_other_lt_assets_brings_cash_in_and_keeps_the_books_balanced(): void
    {
        // Cash 60,000 + other LT assets 40,000 = equity 100,000. Collected 40,000 in September.
        $r = $this->run_([
            'cash' => 60000, 'equity' => 100000,
            'other_lt_assets' => [['name' => 'Deposit', 'amount' => 40000,
                'settlement_schedule' => $this->scn->sched([8 => 40000])]],
        ]);

        $cash = array_merge(array_fill(0, 8, 60000), array_fill(0, 4, 100000));
        $this->assertMonths($cash, $r['oda']['ending_cash'], 'cash');
        $bal = array_merge(array_fill(0, 8, 40000), array_fill(0, 4, 0));
        $this->assertMonths($bal, array_column($r['balance_sheet']['months'], 'other_lt_assets'), 'other LT assets balance');
        $this->assertBalanced($r);
    }

    public function test_paying_other_lt_liabilities_takes_cash_out_and_keeps_the_books_balanced(): void
    {
        // Cash 100,000 - other LT liabilities 40,000 = equity 60,000. Paid 40,000 in September.
        $r = $this->run_([
            'cash' => 100000, 'equity' => 60000,
            'other_lt_liabilities' => [['name' => 'Long-term payable', 'amount' => 40000,
                'settlement_schedule' => $this->scn->sched([8 => 40000])]],
        ]);

        $cash = array_merge(array_fill(0, 8, 100000), array_fill(0, 4, 60000));
        $this->assertMonths($cash, $r['oda']['ending_cash'], 'cash');
        $bal = array_merge(array_fill(0, 8, 40000), array_fill(0, 4, 0));
        $this->assertMonths($bal, array_column($r['balance_sheet']['months'], 'other_lt_liabilities'), 'other LT liabilities balance');
        $this->assertBalanced($r);
    }

    public function test_the_cash_flow_statement_shows_the_other_lt_asset_collection(): void
    {
        $r = $this->run_([
            'cash' => 60000, 'equity' => 100000,
            'other_lt_assets' => [['name' => 'Deposit', 'amount' => 40000,
                'settlement_schedule' => $this->scn->sched([8 => 40000])]],
        ]);

        $this->assertMoney(40000, $r['cash_flow']['ob_other_lt_assets_collected'][8]);
        $this->assertMoney(0, $r['cash_flow']['ob_other_lt_assets_collected'][7]);
    }

    public function test_both_together_stay_balanced_with_revenue_and_tax(): void
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 20]);
        $this->scn->forecast($plan, $si, $this->flat(50000), 14, 5);
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, [
            'cash' => 100000, 'equity' => 100000,
            'other_lt_assets' => [['name' => 'Deposit', 'amount' => 40000,
                'settlement_schedule' => $this->scn->sched([8 => 40000])]],
            'other_lt_liabilities' => [['name' => 'Payable', 'amount' => 40000,
                'settlement_schedule' => $this->scn->sched([8 => 40000])]],
        ]);

        $this->assertBalanced($this->scn->results($plan));
    }
}
