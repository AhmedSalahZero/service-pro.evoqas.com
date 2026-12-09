<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  RatioAnalysisTest
//
//  Financial Results -> Ratio Analysis (Profitability, Liquidity,
//  Activity, Leverage). The numbers are checked by hand-worked
//  examples: every month has revenue 1,000, gross profit 600,
//  EBITDA 400, EBIT 350, net income 300, finance costs 50, and the
//  same balance sheet (cash 500, receivables 300, payables 100,
//  FA loan 200, net fixed assets 1,200, assets 2,000, liabilities
//  800, equity 1,200).
// ══════════════════════════════════════════════════════════════════

use App\Services\FinancialResults\RatioAnalysisBuilder;
use Tests\Zavero\ZaveroTestCase;

class RatioAnalysisTest extends ZaveroTestCase
{
    private function pl(array $o = []): array
    {
        $m = fn ($v) => array_fill(0, 12, (float) $v);
        return array_merge([
            'total_revenue' => $m(1000), 'gross_profit' => $m(600), 'ebitda' => $m(400), 'ebit' => $m(350),
            'net_income' => $m(300), 'total_interest' => $m(50), 'cost_of_service' => $m(400), 'total_opex' => $m(200),
        ], $o);
    }

    private function bs(array $o = []): array
    {
        $months = [];
        for ($i = 0; $i < 12; $i++) {
            $months[] = array_merge([
                'month_index' => $i, 'cash_bank' => 500, 'accounts_receivable' => 300, 'notes_receivable' => 0,
                'other_debtors_total' => 0, 'wht_receivable' => 0, 'net_fixed_assets' => 1200, 'total_assets' => 2000,
                'total_liabilities' => 800, 'total_equity' => 1200, 'accounts_payable' => 100, 'fa_loan_balance' => 200,
                'oda_balance' => 0, 'lease_liability' => 0, 'notes_payable' => 0, 'deferred_revenue' => 0,
                'vat_payable' => 0, 'salary_tax_payable' => 0, 'social_ins_payable' => 0, 'corp_tax_payable' => 0,
                'other_creditors_total' => 0,
            ], $o);
        }
        return $months;
    }

    private function ratios(?array $pl = null, ?array $bs = null): array
    {
        $out = RatioAnalysisBuilder::build($pl ?? $this->pl(), $bs ?? $this->bs());
        $flat = [];
        foreach ($out['groups'] as $g) {
            foreach ($g['ratios'] as $r) {
                $flat[$r['key']] = $r;
            }
        }
        return $flat;
    }

    private function assertRatio(array $r, string $key, float $month, float $year, string $what = ''): void
    {
        $this->assertEqualsWithDelta($month, $r[$key]['monthly'][0], 0.001, "$key (month) $what");
        $this->assertEqualsWithDelta($year,  $r[$key]['annual'],     0.001, "$key (year) $what");
    }

    public function test_four_groups_come_in_the_agreed_order(): void
    {
        $out = RatioAnalysisBuilder::build($this->pl(), $this->bs());

        $this->assertSame(['profitability', 'liquidity', 'activity', 'leverage'], array_column($out['groups'], 'key'));
        $this->assertSame(['Profitability Ratios', 'Liquidity Ratios', 'Activity Ratios', 'Leverage Ratios'], array_column($out['groups'], 'label'));
        foreach ($out['groups'] as $g) {
            foreach ($g['ratios'] as $r) {
                $this->assertCount(12, $r['monthly'], $r['key']);
                $this->assertNotSame('', $r['note'], $r['key'] . ' explains how it is worked out');
            }
        }
    }

    public function test_profitability_ratios(): void
    {
        $r = $this->ratios();

        $this->assertRatio($r, 'gross_margin',     60, 60);
        $this->assertRatio($r, 'ebitda_margin',    40, 40);
        $this->assertRatio($r, 'operating_margin', 35, 35);
        $this->assertRatio($r, 'net_margin',       30, 30);
        $this->assertRatio($r, 'roa', 180, 180, '300 x 12 / 2,000');
        $this->assertRatio($r, 'roe', 300, 300, '300 x 12 / 1,200');
    }

    public function test_liquidity_ratios(): void
    {
        $r = $this->ratios();

        // current assets 800 (cash 500 + receivables 300), current liabilities 100 (payables)
        $this->assertRatio($r, 'current_ratio',   8, 8);
        $this->assertRatio($r, 'quick_ratio',     8, 8);
        $this->assertRatio($r, 'cash_ratio',      5, 5);
        $this->assertRatio($r, 'working_capital', 700, 700);
    }

    public function test_the_quick_ratio_leaves_out_the_wht_receivable_but_the_current_ratio_keeps_it(): void
    {
        $r = $this->ratios(null, $this->bs(['wht_receivable' => 100]));

        $this->assertEqualsWithDelta(9, $r['current_ratio']['annual'], 0.001, '(800 + 100) / 100');
        $this->assertEqualsWithDelta(8, $r['quick_ratio']['annual'],   0.001, '800 / 100');
    }

    public function test_every_current_liability_is_counted(): void
    {
        $r = $this->ratios(null, $this->bs([
            'oda_balance' => 10, 'notes_payable' => 10, 'deferred_revenue' => 10, 'vat_payable' => 10,
            'salary_tax_payable' => 10, 'social_ins_payable' => 10, 'corp_tax_payable' => 10, 'other_creditors_total' => 10,
        ]));

        // 100 payables + 8 x 10 = 180
        $this->assertEqualsWithDelta(800 / 180, $r['current_ratio']['annual'], 0.001);
        $this->assertEqualsWithDelta(620, $r['working_capital']['annual'], 0.001);
    }

    public function test_activity_ratios(): void
    {
        $r = $this->ratios();

        $this->assertEqualsWithDelta(9,     $r['dso']['monthly'][0], 0.001, '300 / 1,000 x 30');
        $this->assertEqualsWithDelta(9.125, $r['dso']['annual'],     0.001, '300 / 12,000 x 365');
        $this->assertEqualsWithDelta(5,     $r['dpo']['monthly'][0], 0.001, '100 / 600 x 30');
        $this->assertEqualsWithDelta(5.0694, $r['dpo']['annual'],    0.001, '100 / 7,200 x 365');
        $this->assertRatio($r, 'asset_turnover',       6, 6);
        $this->assertRatio($r, 'fixed_asset_turnover', 10, 10);
    }

    public function test_leverage_ratios(): void
    {
        $r = $this->ratios();

        $this->assertRatio($r, 'debt_to_equity',    800 / 1200, 800 / 1200);
        $this->assertRatio($r, 'debt_ratio',        40, 40);
        $this->assertRatio($r, 'equity_multiplier', 2000 / 1200, 2000 / 1200);
        $this->assertRatio($r, 'interest_coverage', 7, 7);
        $this->assertRatio($r, 'debt_to_ebitda',    200 / 4800, 200 / 4800, 'FA loan 200 / (400 x 12)');
    }

    public function test_the_overdraft_and_the_lease_liability_count_as_interest_bearing_debt(): void
    {
        $r = $this->ratios(null, $this->bs(['oda_balance' => 100, 'lease_liability' => 300]));

        $this->assertEqualsWithDelta((200 + 100 + 300) / 4800, $r['debt_to_ebitda']['annual'], 0.0001);
    }

    public function test_a_ratio_divided_by_zero_is_blank_not_an_error(): void
    {
        $r = $this->ratios($this->pl(['total_revenue' => array_fill(0, 12, 0.0), 'total_interest' => array_fill(0, 12, 0.0)]),
                           $this->bs(['accounts_payable' => 0]));

        $this->assertNull($r['gross_margin']['monthly'][0]);
        $this->assertNull($r['gross_margin']['annual']);
        $this->assertNull($r['dso']['monthly'][0]);
        $this->assertNull($r['interest_coverage']['monthly'][0]);
        $this->assertNull($r['interest_coverage']['annual']);
        $this->assertNull($r['current_ratio']['annual'], 'no current liabilities');
    }

    public function test_a_loss_gives_negative_profit_ratios(): void
    {
        $r = $this->ratios($this->pl(['net_income' => array_fill(0, 12, -100.0)]));

        $this->assertEqualsWithDelta(-10, $r['net_margin']['annual'], 0.001);
        $this->assertEqualsWithDelta(-60, $r['roa']['annual'], 0.001, '-1,200 / 2,000');
    }

    public function test_a_month_with_no_balance_sheet_row_is_treated_as_zero_not_a_crash(): void
    {
        $bs = $this->bs();
        array_pop($bs);   // December missing

        $out = RatioAnalysisBuilder::build($this->pl(), $bs);

        $this->assertCount(4, $out['groups']);
    }

    public function test_the_financial_results_carry_the_ratios(): void
    {
        $si   = $this->scn->serviceItem('Audit');
        $plan = $this->scn->plan(['tax' => 0]);
        $this->scn->forecast($plan, $si, $this->flat(100000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 100000, 'equity' => 100000]);

        $r = $this->scn->results($plan);

        $this->assertArrayHasKey('ratios', $r);
        $keys = [];
        foreach ($r['ratios']['groups'] as $g) {
            foreach ($g['ratios'] as $x) $keys[] = $x['key'];
        }
        foreach (['gross_margin', 'net_margin', 'roa', 'current_ratio', 'working_capital', 'dso', 'asset_turnover', 'debt_to_equity', 'interest_coverage'] as $k) {
            $this->assertContains($k, $keys);
        }
        // no costs in this plan: gross margin is 100%
        $gm = collect($r['ratios']['groups'][0]['ratios'])->firstWhere('key', 'gross_margin');
        $this->assertEqualsWithDelta(100, $gm['annual'], 0.01);
    }
}
