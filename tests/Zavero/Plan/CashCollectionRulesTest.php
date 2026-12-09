<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  CashCollectionRulesTest
//
//  Locked rules covered:
//    - Invoice = Revenue + VAT. AR grows by the GROSS invoice.
//    - WHT reduces the CASH received. It is never taken off revenue.
//    - Cash term decides WHEN cash arrives:
//        cash / monthly   -> same month as the invoice
//        quarterly / semi-annually / annually
//                         -> collected IN ADVANCE, in the FIRST month of
//                            each 3 / 6 / 12 month period
//        custom           -> % splits at day offsets (30 days = 1 month)
//    - AR closing = gross invoiced so far - gross cleared so far.
//      Collecting ahead of the invoice makes AR negative, and a negative
//      AR is shown on the Balance Sheet as DEFERRED REVENUE (a liability).
//
//  Note: the engine also contains net30 / net60 / net90 / advance branches,
//  but the database column and the screens only allow the six types above,
//  so those branches cannot be reached from the app today (see report).
//
//  Worked example used throughout:
//    Revenue 100,000  VAT 14%  WHT 5%
//    Gross invoice  = 114,000
//    WHT withheld   =   5,000   (5% of the 100,000 revenue)
//    Cash received  = 109,000
// ══════════════════════════════════════════════════════════════════

use Tests\Zavero\ZaveroTestCase;

class CashCollectionRulesTest extends ZaveroTestCase
{
    /** Revenue in the given months only (1..12 => amount). */
    private function scenarioRun(string $term, array $revenueByMonth, float $vat = 14, float $wht = 5, float $advancePct = 0, float $tax = 0): array
    {
        $monthly = array_fill(0, 12, 0);
        foreach ($revenueByMonth as $month => $amount) {
            $monthly[$month - 1] = $amount;
        }

        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => $tax]);
        $this->scn->forecast($plan, $si, $monthly, $vat, $wht);
        $this->scn->collectionTerm($plan, $si, $term, null, $advancePct);
        $this->scn->openingBalance($plan);

        return $this->scn->results($plan);
    }

    public function test_cash_term_collects_in_the_same_month_net_of_wht(): void
    {
        $cc = $this->scenarioRun('cash', [1 => 100000])['cash_collections'];

        $this->assertMonths([109000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $cc['cash_collected'], 'cash received');
        $this->assertMonths([5000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $cc['wht_deducted'], 'WHT withheld');
        $this->assertMonths($this->flat(0), $cc['ar_closing'], 'AR closing');
    }

    public function test_monthly_term_behaves_like_cash(): void
    {
        $cc = $this->scenarioRun('monthly', [1 => 100000])['cash_collections'];

        $this->assertMonths([109000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $cc['cash_collected'], 'cash received');
    }

    public function test_quarterly_is_collected_in_advance_at_the_start_of_each_quarter(): void
    {
        // 100,000 every month. Each quarter is collected in its first month:
        //   gross  = 3 x 114,000 = 342,000
        //   WHT    = 5% x 300,000 revenue = 15,000
        //   cash   = 327,000
        $r  = $this->scenarioRun('quarterly', array_fill_keys(range(1, 12), 100000));
        $cc = $r['cash_collections'];

        $cash = [327000, 0, 0, 327000, 0, 0, 327000, 0, 0, 327000, 0, 0];
        $this->assertMonths($cash, $cc['cash_collected'], 'cash received');

        // AR = invoiced to date - collected to date. Negative = collected ahead.
        $ar = [-228000, -114000, 0, -228000, -114000, 0, -228000, -114000, 0, -228000, -114000, 0];
        $this->assertMonths($ar, $cc['ar_closing'], 'AR closing');

        // The negative AR shows as Deferred Revenue (liability), AR itself is 0.
        $bs = $r['balance_sheet']['months'];
        $this->assertMoney(228000, $bs[0]['deferred_revenue'], 'Jan deferred revenue');
        $this->assertMoney(114000, $bs[1]['deferred_revenue'], 'Feb deferred revenue');
        $this->assertMoney(0, $bs[2]['deferred_revenue'], 'Mar deferred revenue');
        foreach ($bs as $i => $month) {
            $this->assertMoney(0, $month['accounts_receivable'], "AR is never negative on the balance sheet (month ".($i + 1).")");
            $this->assertTrue($month['is_balanced'], 'balance sheet balanced in month '.($i + 1));
        }
    }

    public function test_semi_annual_is_collected_in_advance_at_the_start_of_each_half(): void
    {
        // Per half-year: gross 6 x 114,000 = 684,000; WHT 5% x 600,000 = 30,000; cash 654,000
        $r  = $this->scenarioRun('semi_annually', array_fill_keys(range(1, 12), 100000));
        $cc = $r['cash_collections'];

        $this->assertMonths([654000, 0, 0, 0, 0, 0, 654000, 0, 0, 0, 0, 0], $cc['cash_collected'], 'cash received');
        $this->assertMonths(
            [-570000, -456000, -342000, -228000, -114000, 0, -570000, -456000, -342000, -228000, -114000, 0],
            $cc['ar_closing'],
            'AR closing'
        );
    }

    public function test_annual_is_collected_in_advance_in_january(): void
    {
        // Gross 12 x 114,000 = 1,368,000; WHT 5% x 1,200,000 = 60,000; cash 1,308,000
        $r  = $this->scenarioRun('annually', array_fill_keys(range(1, 12), 100000));
        $cc = $r['cash_collections'];

        $this->assertMonths(array_merge([1308000], array_fill(0, 11, 0)), $cc['cash_collected'], 'cash received');

        $ar = [];
        for ($m = 1; $m <= 12; $m++) {
            $ar[] = 114000 * $m - 1368000; // invoiced to date - collected
        }
        $this->assertMonths($ar, $cc['ar_closing'], 'AR closing');
        $this->assertMoney(0, $cc['ar_closing'][11], 'everything is earned by December');
    }

    public function test_custom_splits_follow_the_percentages_and_day_offsets(): void
    {
        // 50% at invoice, 50% 60 days (= 2 months) later. January revenue 100,000.
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0]);
        $this->scn->forecast($plan, $si, [100000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], 0, 0);
        \DB::table('plan_collection_terms')->insert([
            'plan_id' => $plan->id, 'service_item_id' => $si, 'customer_id' => null,
            'is_new_customer' => 0, 'term_type' => 'custom', 'advance_pct' => 0,
            'custom_splits' => json_encode([['pct' => 50, 'days' => 0], ['pct' => 50, 'days' => 60]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->scn->openingBalance($plan);

        $cc = $this->scn->results($plan)['cash_collections'];

        $this->assertMonths([50000, 0, 50000, 0, 0, 0, 0, 0, 0, 0, 0, 0], $cc['cash_collected'], 'cash received');
        $this->assertMonths([50000, 50000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $cc['ar_closing'], 'AR closing');
    }

    public function test_wht_is_a_balance_sheet_credit_not_a_revenue_deduction(): void
    {
        // Full year 100,000 a month, tax 20%, WHT 5% -> WHT withheld in the
        // year = 60,000. Corporate tax = 20% x 1,200,000 = 240,000.
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 20]);
        $this->scn->forecast($plan, $si, $this->flat(100000), 14, 5);
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 500000, 'equity' => 500000]);

        $r = $this->scn->results($plan);

        $this->assertMoney(1200000, $r['pl']['annual']['gross_revenue'], 'revenue untouched by WHT');
        $this->assertMoney(60000, $r['cash_collections']['annual_wht_deducted']);

        // December balance sheet: tax payable is tax booked minus WHT credit.
        $dec = $r['balance_sheet']['months'][11];
        $this->assertMoney(180000, $dec['corp_tax_payable'], 'tax 240,000 less WHT credit 60,000');
        $this->assertMoney(0, $dec['wht_receivable'], 'WHT credit is fully used against the tax');
    }

    public function test_wht_larger_than_tax_becomes_a_receivable_asset(): void
    {
        // Tax is only 1% of profit, WHT is 5% of revenue -> WHT exceeds tax.
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 1]);
        $this->scn->forecast($plan, $si, $this->flat(100000), 0, 5);
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 100000, 'equity' => 100000]);

        $r = $this->scn->results($plan);
        $dec = $r['balance_sheet']['months'][11];

        // Tax 1% x 1,200,000 = 12,000. WHT credit = 60,000. Asset = 48,000.
        $this->assertMoney(48000, $dec['wht_receivable']);
        $this->assertMoney(0, $dec['corp_tax_payable']);
        $this->assertTrue($dec['is_balanced']);
    }

    public function test_by_customer_wht_also_reduces_cash_and_not_revenue(): void
    {
        // Two customers, revenue 100,000 each in January, VAT 14%, WHT 5%, paid cash.
        //   Gross invoice 114,000 each; WHT 5,000 each; cash 109,000 each.
        $svc = $this->scn->serviceItem();
        $c1  = $this->scn->customer('Alpha');
        $c2  = $this->scn->customer('Beta');
        $plan = $this->scn->plan(['basis' => 'by_customer', 'tax' => 0]);
        $jan = [100000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
        $this->scn->forecast($plan, $svc, $jan, 14, 5, $c1);
        $this->scn->forecast($plan, $svc, $jan, 14, 5, $c2);
        $this->scn->collectionTerm($plan, $svc, 'cash', $c1);
        $this->scn->collectionTerm($plan, $svc, 'cash', $c2);
        $this->scn->openingBalance($plan);

        $r = $this->scn->results($plan);

        $this->assertMoney(200000, $r['pl']['annual']['gross_revenue'], 'revenue is not reduced by WHT');
        $this->assertMoney(218000, $r['cash_collections']['cash_collected'][0], 'cash = 2 x 109,000');
        $this->assertMoney(10000, $r['cash_collections']['wht_deducted'][0], 'WHT = 2 x 5,000');
        $this->assertMoney(0, $r['cash_collections']['ar_closing'][0]);
    }

    public function test_by_customer_each_customer_follows_its_own_term(): void
    {
        // February revenue 100,000 for each customer, no VAT / WHT.
        //   Customer 1 pays cash          -> collected in February
        //   Customer 2 pays quarterly     -> collected in advance, in January
        $svc = $this->scn->serviceItem();
        $c1  = $this->scn->customer('Pays Cash');
        $c2  = $this->scn->customer('Pays Quarterly');
        $plan = $this->scn->plan(['basis' => 'by_customer', 'tax' => 0]);
        $feb = [0, 100000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
        $this->scn->forecast($plan, $svc, $feb, 0, 0, $c1);
        $this->scn->forecast($plan, $svc, $feb, 0, 0, $c2);
        $this->scn->collectionTerm($plan, $svc, 'cash', $c1);
        $this->scn->collectionTerm($plan, $svc, 'quarterly', $c2);
        $this->scn->openingBalance($plan);

        $r = $this->scn->results($plan);

        $this->assertMonths([100000, 100000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $r['cash_collections']['cash_collected'], 'cash received');
        // January: customer 2 paid 100,000 before being invoiced -> -100,000.
        $this->assertMonths([-100000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $r['cash_collections']['ar_closing'], 'AR closing');
    }
}
