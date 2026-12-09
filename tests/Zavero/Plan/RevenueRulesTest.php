<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  RevenueRulesTest
//
//  Locked rules covered:
//    - Net Revenue = Gross Revenue (no deductions above Gross Profit)
//    - VAT is a MEMO only - never revenue, never a P&L deduction
//    - WHT is a MEMO only - never deducted from revenue
//    - By Service: Total -> Service Item
//    - By Customer: Total -> Customer -> Service Item
//
//  Expected figures are worked out by hand in each test.
// ══════════════════════════════════════════════════════════════════

use Tests\Zavero\ZaveroTestCase;

class RevenueRulesTest extends ZaveroTestCase
{
    public function test_gross_revenue_is_the_sum_of_the_monthly_forecast(): void
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan();
        // Jan..Dec: 10,000 then +1,000 each month  => 10k..21k, total 186,000
        $monthly = array_map(fn ($i) => 10000 + $i * 1000, range(0, 11));
        $this->scn->forecast($plan, $si, $monthly);
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan);

        $r = $this->scn->results($plan);

        $this->assertMonths($monthly, $r['revenue']['gross_revenue'], 'gross revenue');
        $this->assertMoney(186000, $r['revenue']['annual_gross']);
        $this->assertMoney(186000, $r['pl']['annual']['gross_revenue']);
    }

    public function test_vat_and_wht_never_change_net_revenue_or_the_pl(): void
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0]);
        $this->scn->forecast($plan, $si, $this->flat(100000), 14, 5);
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan);

        $r = $this->scn->results($plan);

        // Net revenue is exactly gross revenue.
        $this->assertMonths($this->flat(100000), $r['revenue']['net_revenue'], 'net revenue');
        $this->assertMonths($this->flat(100000), $r['pl']['net_revenue'], 'P&L net revenue');

        // VAT 14% and WHT 5% of 100,000 are memo figures only.
        $this->assertMonths($this->flat(14000), $r['revenue']['vat'], 'VAT memo');
        $this->assertMonths($this->flat(5000), $r['revenue']['wht'], 'WHT memo');
        $this->assertMoney(168000, $r['revenue']['annual_vat']);
        $this->assertMoney(60000, $r['revenue']['annual_wht']);

        // The same plan with NO VAT and NO WHT gives the identical P&L.
        $si2   = $this->scn->serviceItem('Other');
        $plan2 = $this->scn->plan(['tax' => 0]);
        $this->scn->forecast($plan2, $si2, $this->flat(100000), 0, 0);
        $this->scn->collectionTerm($plan2, $si2, 'cash');
        $this->scn->openingBalance($plan2);
        $r2 = $this->scn->results($plan2);

        foreach (['gross_revenue', 'total_revenue', 'gross_profit', 'ebitda', 'ebit', 'ebt', 'net_income'] as $line) {
            $this->assertMoney($r2['pl']['annual'][$line], $r['pl']['annual'][$line], "P&L line '$line' must ignore VAT/WHT");
        }
        $this->assertMoney(1200000, $r['pl']['annual']['net_income']);
    }

    public function test_two_service_items_add_up_by_service(): void
    {
        $a = $this->scn->serviceItem('Audit');
        $b = $this->scn->serviceItem('Tax Advisory');
        $plan = $this->scn->plan();
        $this->scn->forecast($plan, $a, $this->flat(30000));
        $this->scn->forecast($plan, $b, $this->flat(20000));
        $this->scn->collectionTerm($plan, $a, 'cash');
        $this->scn->collectionTerm($plan, $b, 'cash');
        $this->scn->openingBalance($plan);

        $r = $this->scn->results($plan);

        $this->assertMonths($this->flat(50000), $r['revenue']['gross_revenue'], 'total');
        $this->assertCount(2, $r['revenue']['revenue_tree']);

        $byId = collect($r['revenue']['revenue_tree'])->keyBy('id');
        $this->assertMoney(360000, $byId[$a]['annual']);
        $this->assertMoney(240000, $byId[$b]['annual']);
    }

    public function test_by_customer_tree_is_service_then_customers_and_adds_up(): void
    {
        $svc = $this->scn->serviceItem('Audit');
        $c1  = $this->scn->customer('Alpha');
        $c2  = $this->scn->customer('Beta');
        $plan = $this->scn->plan(['basis' => 'by_customer']);
        $this->scn->forecast($plan, $svc, $this->flat(40000), 14, 0, $c1);
        $this->scn->forecast($plan, $svc, $this->flat(10000), 14, 0, $c2);
        $this->scn->collectionTerm($plan, $svc, 'cash', $c1);
        $this->scn->collectionTerm($plan, $svc, 'cash', $c2);
        $this->scn->openingBalance($plan);

        $r = $this->scn->results($plan);

        $this->assertMonths($this->flat(50000), $r['revenue']['gross_revenue'], 'total');
        $this->assertMonths($this->flat(7000), $r['revenue']['vat'], 'VAT = 14% of 50,000');

        $this->assertCount(1, $r['revenue']['revenue_tree'], 'one service item');
        $service = $r['revenue']['revenue_tree'][0];
        $this->assertMoney(600000, $service['annual']);
        $this->assertCount(2, $service['customers']);

        $customers = collect($service['customers'])->keyBy('name');
        $this->assertMoney(480000, $customers['Alpha']['annual']);
        $this->assertMoney(120000, $customers['Beta']['annual']);
        // Customers add up to the service item.
        $this->assertMoney($service['annual'], $customers->sum('annual'));
    }

    public function test_months_with_no_revenue_show_zero_not_missing(): void
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan();
        $monthly = [0, 0, 50000, 0, 0, 0, 0, 0, 0, 0, 0, 25000];
        $this->scn->forecast($plan, $si, $monthly);
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan);

        $r = $this->scn->results($plan);

        $this->assertMonths($monthly, $r['revenue']['gross_revenue'], 'gross revenue');
        $this->assertMoney(75000, $r['pl']['annual']['gross_revenue']);
    }
}
