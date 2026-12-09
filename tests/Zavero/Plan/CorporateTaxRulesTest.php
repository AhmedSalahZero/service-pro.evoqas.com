<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  CorporateTaxRulesTest
//
//  Locked rules covered:
//    - The tax rate is ALWAYS read from plan.corporate_tax_rate.
//    - Tax is charged only when annual EBT is positive.
//    - Tax is a cash payment in APRIL OF THE FOLLOWING YEAR, so it never
//      reduces cash inside the plan year; it sits on the Balance Sheet as
//      Corporate Tax Payable (net of WHT already withheld by customers).
//    - Tax is booked in DECEMBER ONLY.  <-- see ZSP-001 below
//
//  ZSP-001 (FIXED): the engine currently spreads the tax
//  across the months (rate x each month's EBT) instead of booking it all in
//  December. The ANNUAL figure is right; the monthly pattern is not what the
//  locked rule says. One test below pins what the app does today, and one
//  test states the rule and is marked "incomplete" until the app is fixed.
//
//  A loss is created without expenses by using a non-cash ROU amortisation
//  from the opening balance (a real, supported expense line).
// ══════════════════════════════════════════════════════════════════

use Tests\Zavero\ZaveroTestCase;

class CorporateTaxRulesTest extends ZaveroTestCase
{
    /** Revenue by month (1..12 => amount) with an optional 10,000/month ROU amortisation. */
    private function build(array $revenue, float $taxRate, bool $withAmortisation = false): array
    {
        $monthly = array_fill(0, 12, 0);
        foreach ($revenue as $month => $amount) {
            $monthly[$month - 1] = $amount;
        }

        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => $taxRate]);
        $this->scn->forecast($plan, $si, $monthly);
        $this->scn->collectionTerm($plan, $si, 'cash');

        $ob = ['cash' => 100000, 'equity' => 100000];
        if ($withAmortisation) {
            // ROU asset 120,000 amortised 10,000 a month; it is an asset and
            // a lease liability of the same size keeps the opening balanced.
            $ob['rou_assets'] = [[
                'label' => 'Office lease', 'amount' => 120000,
                'amortization_schedule' => $this->scn->schedRange(0, 11, 10000),
            ]];
            $ob['lease'] = [['label' => 'Office lease', 'amount' => 120000]];
        }
        $this->scn->openingBalance($plan, $ob);

        return $this->scn->results($plan);
    }

    public static function rates(): array
    {
        return [
            'zero rate'     => [0],
            'ten percent'   => [10],
            'default 22.5'  => [22.5],
            'thirty percent'=> [30],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rates')]
    public function test_annual_tax_is_the_plan_rate_times_annual_profit(float $rate): void
    {
        // Revenue 100,000 x 12 = 1,200,000 and nothing else, so EBT = 1,200,000.
        $r = $this->build(array_fill_keys(range(1, 12), 100000), $rate);

        $expectedTax = round(1200000 * $rate / 100, 2);
        $this->assertMoney($expectedTax, $r['pl']['annual']['income_tax'], "tax at {$rate}%");
        $this->assertMoney(1200000 - $expectedTax, $r['pl']['annual']['net_income'], 'net income after tax');
    }

    public function test_a_loss_year_pays_no_tax(): void
    {
        // Revenue 5,000 a month (60,000) against amortisation of 120,000.
        // EBT = 60,000 - 120,000 = -60,000  -> no tax at all.
        $r = $this->build(array_fill_keys(range(1, 12), 5000), 22.5, true);

        $this->assertMoney(-60000, $r['pl']['annual']['ebt']);
        $this->assertMoney(0, $r['pl']['annual']['income_tax']);
        $this->assertMonths($this->flat(0), $r['pl']['income_tax'], 'monthly tax');
        $this->assertMoney(-60000, $r['pl']['annual']['net_income'], 'loss is not reduced by any tax credit');
    }

    public function test_a_year_with_early_losses_and_a_later_profit_is_taxed_on_the_annual_total(): void
    {
        // Jan-Jun: revenue 0, amortisation 10,000  -> EBT -10,000 a month = -60,000
        // Jul-Dec: revenue 30,000, amortisation 10,000 -> EBT +20,000 a month = +120,000
        // Annual EBT = +60,000, so tax = 20% x 60,000 = 12,000.
        $revenue = array_fill_keys(range(7, 12), 30000);
        $r = $this->build($revenue, 20, true);

        $this->assertMoney(60000, $r['pl']['annual']['ebt']);
        $this->assertMoney(12000, $r['pl']['annual']['income_tax']);
        $this->assertMoney(48000, $r['pl']['annual']['net_income']);
    }

    public function test_tax_does_not_reduce_cash_inside_the_plan_year(): void
    {
        // Same plan at 0% tax and 30% tax must end the year with the same cash:
        // the tax is paid in April of next year.
        $noTax   = $this->build(array_fill_keys(range(1, 12), 100000), 0);
        $highTax = $this->build(array_fill_keys(range(1, 12), 100000), 30);

        $this->assertMonths($noTax['oda']['ending_cash'], $highTax['oda']['ending_cash'], 'ending cash');
        $this->assertMonths($this->flat(0), $highTax['cash_flow']['corporate_tax_paid'], 'corporate tax paid in cash');
    }

    public function test_unpaid_tax_builds_up_as_corporate_tax_payable_and_balances(): void
    {
        // 30% tax on 1,200,000 = 360,000, no WHT, so payable grows to 360,000.
        $r = $this->build(array_fill_keys(range(1, 12), 100000), 30);

        $dec = $r['balance_sheet']['months'][11];
        $this->assertMoney(360000, $dec['corp_tax_payable']);
        $this->assertTrue($dec['is_balanced']);
    }

    // ── ZSP-001 (fixed) ───────────────────────────────────────────────

    public function test_tax_is_booked_in_december_only(): void
    {
        // 20% on 100,000 profit a month: annual EBT 1,200,000 -> 240,000 tax, all in December.
        $r = $this->build(array_fill_keys(range(1, 12), 100000), 20);

        $expected = array_merge(array_fill(0, 11, 0), [240000]);
        $this->assertMonths($expected, $r['pl']['income_tax'], 'tax per month');
    }

    public function test_loss_months_inside_a_profitable_year_show_no_tax_credit(): void
    {
        // Jan-Jun lose 10,000 a month, Jul-Dec earn 20,000 a month: annual EBT +60,000, tax 12,000 in December.
        $r = $this->build(array_fill_keys(range(7, 12), 30000), 20, true);

        $this->assertMonths(array_merge(array_fill(0, 11, 0), [12000]), $r['pl']['income_tax'], 'tax per month');
        $this->assertMoney(12000, $r['pl']['annual']['income_tax'], 'annual tax');
    }
}
