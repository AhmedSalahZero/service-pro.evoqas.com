<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  OpeningBalanceFlowsTest
//
//  The Opening Balance feeds the P&L, Cash Flow and Balance Sheet:
//
//   Fixed assets (existing)  - monthly depreciation -> P&L; net FA falls
//   Receivables (AR)         - settlement schedule -> cash in; AR falls
//   Payables (AP)            - settlement schedule -> cash out; AP falls
//   LT investments           - Dividends/Loss schedule -> P&L "Other Income"
//                              (below EBIT) + cash in; does NOT reduce the
//                              balance.  Settlement schedule -> cash in AND
//                              reduces the balance.
//   ROU assets (IFRS 16)     - amortisation -> P&L (non-cash); asset falls
//   Lease liabilities        - interest -> P&L finance cost, liability up;
//                              rent paid -> cash out, liability down
//   Other debtors/creditors  - settlement schedules -> cash in / out
//
//  Schedules are saved by the screen as {"month":"2026-03","amount":..};
//  the engine also accepts {"month_index":2,"amount":..} - both are tested.
//
//  Every plan below has NO revenue and 0% tax so each flow is isolated.
// ══════════════════════════════════════════════════════════════════

use Tests\Zavero\ZaveroTestCase;

class OpeningBalanceFlowsTest extends ZaveroTestCase
{
    private function run_(array $ob, array $planOptions = []): array
    {
        $plan = $this->scn->plan(array_merge(['tax' => 0], $planOptions));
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

    // ── Fixed assets ─────────────────────────────────────────────────

    public function test_existing_fixed_assets_depreciate_into_the_pl_and_reduce_net_book_value(): void
    {
        // Cost 120,000, accumulated 20,000 -> net 100,000. Depreciation 1,000 a month for 8 more months.
        $r = $this->run_([
            'cash' => 50000, 'equity' => 150000, 'net_fa' => 100000,
            'fixed_assets' => [['name' => 'Servers', 'gross_amount' => 120000, 'accum_dep' => 20000,
                                'monthly_dep_amount' => 1000, 'dep_months_remaining' => 8]],
        ]);

        $dep = [1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 0, 0, 0, 0];
        $this->assertMonths($dep, $r['pl']['depreciation'], 'P&L depreciation');
        $this->assertMoney(8000, $r['pl']['annual']['depreciation']);

        $net = [];
        $running = 100000;
        foreach ($dep as $d) {
            $running -= $d;
            $net[] = $running;
        }
        $this->assertMonths($net, $r['depreciation']['net_fa'], 'net fixed assets');
        $this->assertMoney(120000, $r['depreciation']['ob_gross_fa']);
        $this->assertMoney(20000, $r['depreciation']['ob_accum_dep']);

        // Depreciation is a non-cash cost: cash is unchanged, profit falls by 8,000.
        $this->assertMonths($this->flat(50000), $r['oda']['ending_cash'], 'cash');
        $this->assertMoney(-8000, $r['pl']['annual']['net_income']);
        $this->assertBalanced($r);
    }

    // ── Receivables and payables ─────────────────────────────────────

    public function test_opening_receivables_are_collected_on_schedule(): void
    {
        // Cash 10,000 + AR 50,000 = equity 60,000. Collect 30,000 in Feb, 20,000 in Mar.
        $r = $this->run_([
            'cash' => 10000, 'equity' => 60000,
            'ar' => 50000, 'ar_schedule' => $this->scn->sched([1 => 30000, 2 => 20000]),
        ]);

        $this->assertMonths([10000, 40000, 60000, 60000, 60000, 60000, 60000, 60000, 60000, 60000, 60000, 60000], $r['oda']['ending_cash'], 'cash');
        $ar = array_column($r['balance_sheet']['months'], 'accounts_receivable');
        $this->assertMonths([50000, 20000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $ar, 'AR balance');
        $this->assertBalanced($r);
    }

    public function test_opening_payables_are_paid_on_schedule(): void
    {
        // Cash 100,000 - payables 40,000 = equity 60,000. Pay 25,000 in Jan, 15,000 in Apr.
        $r = $this->run_([
            'cash' => 100000, 'equity' => 60000,
            'ap' => 40000, 'ap_schedule' => $this->scn->sched([0 => 25000, 3 => 15000]),
        ]);

        $this->assertMonths([75000, 75000, 75000, 60000, 60000, 60000, 60000, 60000, 60000, 60000, 60000, 60000], $r['oda']['ending_cash'], 'cash');
        $ap = array_column($r['balance_sheet']['months'], 'accounts_payable');
        $this->assertMonths([15000, 15000, 15000, 0, 0, 0, 0, 0, 0, 0, 0, 0], $ap, 'AP balance');
        $this->assertBalanced($r);
    }

    public function test_the_month_index_schedule_format_gives_the_same_result(): void
    {
        $byDate  = $this->run_(['cash' => 10000, 'equity' => 60000, 'ar' => 50000,
            'ar_schedule' => $this->scn->sched([1 => 30000, 2 => 20000])]);
        $byIndex = $this->run_(['cash' => 10000, 'equity' => 60000, 'ar' => 50000,
            'ar_schedule' => $this->scn->schedByIndex([1 => 30000, 2 => 20000])]);

        $this->assertMonths($byDate['oda']['ending_cash'], $byIndex['oda']['ending_cash'], 'cash');
    }

    public function test_other_debtors_and_creditors_settle_into_cash(): void
    {
        // Assets: cash 20,000 + debtors 10,000. Liabilities: creditors 6,000. Equity 24,000.
        // Debtors paid us 10,000 in Mar; we pay creditors 6,000 in May.
        $r = $this->run_([
            'cash' => 20000, 'equity' => 24000,
            'other_debtors'   => [['name' => 'Staff advances', 'amount' => 10000, 'settlement_schedule' => $this->scn->sched([2 => 10000])]],
            'other_creditors' => [['name' => 'Accrued costs', 'amount' => 6000, 'settlement_schedule' => $this->scn->sched([4 => 6000])]],
        ]);

        $this->assertMonths([20000, 20000, 30000, 30000, 24000, 24000, 24000, 24000, 24000, 24000, 24000, 24000], $r['oda']['ending_cash'], 'cash');
        $this->assertMoney(10000, $r['balance_sheet']['months'][1]['other_debtors_total']);
        $this->assertMoney(0, $r['balance_sheet']['months'][2]['other_debtors_total']);
        $this->assertMoney(6000, $r['balance_sheet']['months'][3]['other_creditors_total']);
        $this->assertMoney(0, $r['balance_sheet']['months'][4]['other_creditors_total']);
        $this->assertBalanced($r);
    }

    // ── LT investments ───────────────────────────────────────────────

    public function test_lt_investment_dividends_are_income_below_ebit_and_do_not_reduce_the_balance(): void
    {
        // Investment 200,000 + cash 50,000 = equity 250,000. Dividend 8,000 in March.
        $r = $this->run_([
            'cash' => 50000, 'equity' => 250000,
            'lt_investments' => [['label' => 'Shares', 'amount' => 200000,
                'dividend_schedule' => $this->scn->sched([2 => 8000])]],
        ]);

        $this->assertMonths([0, 0, 8000, 0, 0, 0, 0, 0, 0, 0, 0, 0], $r['pl']['lt_dividends'], 'dividends');
        $this->assertMoney(0, $r['pl']['annual']['ebit'], 'dividends are BELOW EBIT');
        $this->assertMoney(8000, $r['pl']['annual']['ebt']);
        $this->assertMoney(8000, $r['pl']['annual']['net_income']);

        // Cash comes in; the investment stays at 200,000.
        $this->assertMoney(58000, $r['oda']['ending_cash'][2]);
        $this->assertMonths($this->flat(200000), array_column($r['balance_sheet']['months'], 'lt_investments'), 'investment balance');
        $this->assertBalanced($r);
    }

    public function test_a_negative_dividend_is_a_loss_and_reduces_profit_and_cash(): void
    {
        $r = $this->run_([
            'cash' => 50000, 'equity' => 250000,
            'lt_investments' => [['label' => 'Shares', 'amount' => 200000,
                'dividend_schedule' => $this->scn->sched([4 => -3000])]],
        ]);

        $this->assertMoney(-3000, $r['pl']['annual']['lt_dividends']);
        $this->assertMoney(-3000, $r['pl']['annual']['net_income']);
        $this->assertMoney(47000, $r['oda']['ending_cash'][4]);
        $this->assertBalanced($r);
    }

    public function test_lt_investment_settlement_brings_cash_and_reduces_the_balance(): void
    {
        // Sell 50,000 of the investment in June.
        $r = $this->run_([
            'cash' => 50000, 'equity' => 250000,
            'lt_investments' => [['label' => 'Shares', 'amount' => 200000,
                'settlement_schedule' => $this->scn->sched([5 => 50000])]],
        ]);

        $inv = array_merge(array_fill(0, 5, 200000), array_fill(0, 7, 150000));
        $this->assertMonths($inv, array_column($r['balance_sheet']['months'], 'lt_investments'), 'investment balance');
        $this->assertMoney(50000, $r['oda']['ending_cash'][4]);
        $this->assertMoney(100000, $r['oda']['ending_cash'][5]);
        // A settlement is not income.
        $this->assertMoney(0, $r['pl']['annual']['net_income']);
        $this->assertBalanced($r);
    }

    // ── ROU assets and leases (IFRS 16) ──────────────────────────────

    public function test_rou_amortisation_is_a_noncash_pl_charge_that_reduces_the_asset(): void
    {
        // ROU 120,000 amortised 10,000 a month. Cash 30,000. Lease liability 120,000 untouched here.
        $r = $this->run_([
            'cash' => 30000, 'equity' => 30000,
            'rou_assets' => [['label' => 'Office', 'amount' => 120000,
                'amortization_schedule' => $this->scn->schedRange(0, 11, 10000)]],
            'lease' => [['label' => 'Office', 'amount' => 120000]],
        ]);

        $this->assertMonths($this->flat(10000), $r['pl']['rou_amortization'], 'ROU amortisation');
        $this->assertMoney(120000, $r['pl']['annual']['total_da']);
        $this->assertMoney(-120000, $r['pl']['annual']['net_income']);

        $rou = [];
        for ($m = 1; $m <= 12; $m++) {
            $rou[] = 120000 - 10000 * $m;
        }
        $this->assertMonths($rou, array_column($r['balance_sheet']['months'], 'rou_assets'), 'ROU balance');
        $this->assertMonths($this->flat(30000), $r['oda']['ending_cash'], 'cash is not affected by amortisation');
    }

    public function test_lease_interest_and_rent_move_the_liability_pl_and_cash(): void
    {
        // Lease 120,000. Interest 500 a month (expense, liability up). Rent 10,000 a month (cash out, liability down).
        // Cash 200,000, equity 80,000.
        $r = $this->run_([
            'cash' => 200000, 'equity' => 80000,
            'lease' => [['label' => 'Office', 'amount' => 120000,
                'rent_schedule'     => $this->scn->schedRange(0, 11, 10000),
                'interest_schedule' => $this->scn->schedRange(0, 11, 500)]],
        ]);

        // P&L: interest is a finance cost (below EBIT).
        $this->assertMonths($this->flat(500), $r['pl']['lease_interest'], 'lease interest');
        $this->assertMoney(6000, $r['pl']['annual']['lease_interest']);
        $this->assertMoney(0, $r['pl']['annual']['ebit']);
        $this->assertMoney(-6000, $r['pl']['annual']['net_income']);

        // Cash: only the RENT leaves (10,000 a month); interest is accrued, not paid separately.
        $cash = [];
        for ($m = 1; $m <= 12; $m++) {
            $cash[] = 200000 - 10000 * $m;
        }
        $this->assertMonths($cash, $r['oda']['ending_cash'], 'cash');

        // Liability = opening + cumulative interest - cumulative rent.
        $lease = [];
        for ($m = 1; $m <= 12; $m++) {
            $lease[] = 120000 + 500 * $m - 10000 * $m;
        }
        $this->assertMonths($lease, array_column($r['balance_sheet']['months'], 'lease_liability'), 'lease liability');
        $this->assertBalanced($r);
    }

    // ── Everything together ──────────────────────────────────────────

    public function test_all_opening_balance_flows_together_keep_the_books_balanced(): void
    {
        $s = $this->scn;
        $r = $this->run_([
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

        $this->assertBalanced($r);

        // Cash by hand, January: 100,000 - AP 30,000 - rent 10,000 = 60,000
        $this->assertMoney(60000, $r['oda']['ending_cash'][0]);
        // February: + AR 50,000 - rent 10,000 = 100,000
        $this->assertMoney(100000, $r['oda']['ending_cash'][1]);
        // March: + dividend 5,000 + debtors 10,000 - rent 10,000 = 105,000
        $this->assertMoney(105000, $r['oda']['ending_cash'][2]);
    }
}
