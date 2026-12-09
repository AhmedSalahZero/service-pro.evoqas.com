<?php

namespace Tests\Zavero\Phase6;

// ══════════════════════════════════════════════════════════════════
//  PricingEngineTest  (Price Calculator - the price maths)
//
//  The known example used throughout (worked out by hand):
//     fixed costs   : manpower 10 days x 1,000 = 10,000
//                     other direct cost 1 x 2,000 =  2,000      -> 12,000
//     % of price    : sales & marketing 10%
//     corporate tax : 20%      net profit target : 20%    VAT : 14%
//     delivery days : 10
//
//     profit before tax = 20% / (1 - 20%)            = 25%
//     price (no VAT)    = 12,000 / (1 - 10% - 25%)   = 18,461.54
//     price (with VAT)  = 18,461.54 x 1.14           = 21,046.15
//     net profit        = 18,461.54 x 20%            =  3,692.31
//
//  Checked: the price, VAT on top, per day, profit, the +/- sensitivity,
//  lines that carry a % of price, "no price possible" cases, bad inputs,
//  and the currency conversion.
// ══════════════════════════════════════════════════════════════════

use App\Services\Pricing\PricingEngine;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PricingEngineTest extends TestCase
{
    private function lines(): array
    {
        return [
            ['line_group' => 'manpower',        'label' => 'Senior', 'quantity' => 10, 'unit_cost' => 1000],
            ['line_group' => 'other_direct',    'label' => 'Travel', 'quantity' => 1,  'unit_cost' => 2000],
            ['line_group' => 'sales_marketing', 'label' => 'Commission', 'pct_of_price' => 10],
        ];
    }

    private function inputs(array $o = []): array
    {
        return array_merge([
            'delivery_days' => 10, 'corporate_tax_pct' => 20, 'net_profit_pct' => 20,
            'vat_pct' => 14, 'price_sensitivity_pct' => 0,
        ], $o);
    }

    private function calc(?array $lines = null, array $in = []): array
    {
        return PricingEngine::calculate($lines ?? $this->lines(), $this->inputs($in))['results'];
    }

    public function test_the_known_example_gives_the_hand_worked_price(): void
    {
        $r = $this->calc();

        $this->assertEqualsWithDelta(12000.00, $r['total_fixed_cost'], 0.005);
        $this->assertEqualsWithDelta(10.0, $r['total_pct_of_price'], 0.00005);
        $this->assertEqualsWithDelta(18461.54, $r['price_ex_vat'], 0.005);
        $this->assertEqualsWithDelta(21046.15, $r['price_inc_vat'], 0.005);
        $this->assertEqualsWithDelta(1846.15, $r['price_per_day_ex_vat'], 0.005);
        $this->assertEqualsWithDelta(2104.62, $r['price_per_day_inc_vat'], 0.005);
        $this->assertEqualsWithDelta(3692.31, $r['net_profit'], 0.005);
        $this->assertEqualsWithDelta(369.23, $r['net_profit_per_day'], 0.005);
    }

    public function test_the_price_really_leaves_the_target_profit_after_tax(): void
    {
        // Rebuild the income statement from the price and see the target comes out.
        $r = $this->calc();
        $price = $r['price_ex_vat'];

        $ebt = $price - ($price * 0.10) - 12000;
        $afterTax = $ebt * (1 - 0.20);

        $this->assertEqualsWithDelta($price * 0.20, $afterTax, 0.02, 'Profit after tax must be 20% of the price.');
    }

    public function test_vat_is_added_on_top_and_never_changes_the_profit(): void
    {
        $noVat = $this->calc(null, ['vat_pct' => 0]);
        $vat   = $this->calc(null, ['vat_pct' => 14]);

        $this->assertEqualsWithDelta($noVat['price_ex_vat'], $vat['price_ex_vat'], 0.005);
        $this->assertEqualsWithDelta($noVat['net_profit'], $vat['net_profit'], 0.005);
        $this->assertEqualsWithDelta($noVat['price_ex_vat'], $noVat['price_inc_vat'], 0.005);
        $this->assertEqualsWithDelta($vat['price_ex_vat'] * 1.14, $vat['price_inc_vat'], 0.01);
    }

    public function test_without_percentage_costs_it_is_cost_divided_by_what_is_left_after_profit(): void
    {
        // 12,000 fixed, no % costs, no tax, 25% profit -> 12,000 / 0.75 = 16,000
        $r = $this->calc([
            ['line_group' => 'manpower', 'quantity' => 10, 'unit_cost' => 1000],
            ['line_group' => 'other_direct', 'quantity' => 1, 'unit_cost' => 2000],
        ], ['corporate_tax_pct' => 0, 'net_profit_pct' => 25]);

        $this->assertEqualsWithDelta(16000.00, $r['price_ex_vat'], 0.005);
        $this->assertEqualsWithDelta(4000.00, $r['net_profit'], 0.005);
    }

    public function test_a_plus_ten_percent_sensitivity_reprices_and_recomputes_the_profit(): void
    {
        $r = $this->calc(null, ['price_sensitivity_pct' => 10]);

        $this->assertEqualsWithDelta(20307.69, $r['sens_price_ex_vat'], 0.005);
        $this->assertEqualsWithDelta(23150.77, $r['sens_price_inc_vat'], 0.005);
        $this->assertEqualsWithDelta(2030.77, $r['sens_price_per_day_ex_vat'], 0.005);
        $this->assertEqualsWithDelta(2315.08, $r['sens_price_per_day_inc_vat'], 0.005);
        // (20,307.69 - 10% of it - 12,000) x (1 - 20%)
        $this->assertEqualsWithDelta(5021.54, $r['sens_net_profit'], 0.005);
        $this->assertEqualsWithDelta(502.15, $r['sens_net_profit_per_day'], 0.005);
        $this->assertEqualsWithDelta(24.7273, $r['sens_net_profit_pct'], 0.0001);
    }

    public function test_a_minus_ten_percent_sensitivity_lowers_the_profit_margin(): void
    {
        $r = $this->calc(null, ['price_sensitivity_pct' => -10]);

        $this->assertEqualsWithDelta(16615.38, $r['sens_price_ex_vat'], 0.005);
        $this->assertEqualsWithDelta(2363.08, $r['sens_net_profit'], 0.005);
        $this->assertEqualsWithDelta(14.2222, $r['sens_net_profit_pct'], 0.0001);
    }

    public function test_no_sensitivity_gives_the_same_price_and_profit(): void
    {
        $r = $this->calc();

        $this->assertEqualsWithDelta($r['price_ex_vat'], $r['sens_price_ex_vat'], 0.005);
        $this->assertEqualsWithDelta($r['net_profit'], $r['sens_net_profit'], 0.01);
        $this->assertEqualsWithDelta(20.0, $r['sens_net_profit_pct'], 0.001);
    }

    public function test_each_line_returns_its_own_fixed_cost(): void
    {
        $out = PricingEngine::calculate($this->lines(), $this->inputs())['lines'];

        $this->assertEqualsWithDelta(10000.00, $out[0]['fixed_cost'], 0.005);
        $this->assertEqualsWithDelta(2000.00, $out[1]['fixed_cost'], 0.005);
        $this->assertEqualsWithDelta(0.00, $out[2]['fixed_cost'], 0.005);
        $this->assertEqualsWithDelta(10.0, $out[2]['pct_of_price'], 0.00005);
    }

    public function test_manpower_lines_never_carry_a_percentage_of_price(): void
    {
        $with = $this->calc([
            ['line_group' => 'manpower', 'quantity' => 10, 'unit_cost' => 1000, 'pct_of_price' => 50],
        ]);
        $without = $this->calc([
            ['line_group' => 'manpower', 'quantity' => 10, 'unit_cost' => 1000],
        ]);

        $this->assertEqualsWithDelta($without['price_ex_vat'], $with['price_ex_vat'], 0.005);
        $this->assertEqualsWithDelta(0.0, $with['total_pct_of_price'], 0.00005);
    }

    public function test_freelancer_and_expense_lines_can_carry_a_percentage_and_a_fixed_part(): void
    {
        // freelancer 2 days x 1,500 = 3,000 fixed + 5% of price
        // general 4% of price. tax 0, profit 10% -> room = 1 - 0.09 - 0.10 = 0.81
        $r = $this->calc([
            ['line_group' => 'freelancer', 'quantity' => 2, 'unit_cost' => 1500, 'pct_of_price' => 5],
            ['line_group' => 'general',    'pct_of_price' => 4],
        ], ['corporate_tax_pct' => 0, 'net_profit_pct' => 10]);

        $this->assertEqualsWithDelta(3000.00, $r['total_fixed_cost'], 0.005);
        $this->assertEqualsWithDelta(9.0, $r['total_pct_of_price'], 0.00005);
        $this->assertEqualsWithDelta(3000 / 0.81, $r['price_ex_vat'], 0.005);
    }

    public function test_negative_amounts_are_treated_as_zero(): void
    {
        $r = $this->calc([
            ['line_group' => 'manpower', 'quantity' => -5, 'unit_cost' => 1000],
            ['line_group' => 'other_direct', 'quantity' => 1, 'unit_cost' => 2000, 'pct_of_price' => -10],
        ]);

        $this->assertEqualsWithDelta(2000.00, $r['total_fixed_cost'], 0.005);
        $this->assertEqualsWithDelta(0.0, $r['total_pct_of_price'], 0.00005);
    }

    public function test_no_lines_gives_a_zero_price(): void
    {
        $r = $this->calc([]);

        $this->assertSame(0.0, $r['price_ex_vat']);
        $this->assertSame(0.0, $r['net_profit']);
    }

    public function test_percentages_that_use_up_the_whole_price_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('100% or more');

        // 80% of price costs + 25% profit before tax = 105%
        $this->calc([['line_group' => 'general', 'quantity' => 1, 'unit_cost' => 100, 'pct_of_price' => 80]]);
    }

    public function test_exactly_one_hundred_percent_is_refused_too(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->calc([['line_group' => 'general', 'quantity' => 1, 'unit_cost' => 100, 'pct_of_price' => 75]]);
    }

    public function test_bad_inputs_are_refused_with_a_plain_message(): void
    {
        $bad = [
            'delivery days of zero'     => [['delivery_days' => 0], 'Delivery days'],
            'negative delivery days'    => [['delivery_days' => -3], 'Delivery days'],
            'tax of 100'                => [['corporate_tax_pct' => 100], 'Corporate tax'],
            'negative tax'              => [['corporate_tax_pct' => -1], 'Corporate tax'],
            'negative profit'           => [['net_profit_pct' => -5], 'Net profit'],
            'negative VAT'              => [['vat_pct' => -1], 'VAT'],
            'sensitivity of minus 100'  => [['price_sensitivity_pct' => -100], 'sensitivity'],
        ];

        foreach ($bad as $label => [$override, $word]) {
            try {
                $this->calc(null, $override);
                $this->fail("'$label' should have been refused.");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString($word, $e->getMessage(), $label);
            }
        }
    }

    public function test_an_unknown_cost_group_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown cost group');

        $this->calc([['line_group' => 'hotel_rooms', 'quantity' => 1, 'unit_cost' => 10]]);
    }

    public function test_the_price_per_day_follows_the_delivery_days(): void
    {
        $r5  = $this->calc(null, ['delivery_days' => 5]);
        $r20 = $this->calc(null, ['delivery_days' => 20]);

        $this->assertEqualsWithDelta($r5['price_ex_vat'], $r20['price_ex_vat'], 0.005, 'Days do not change the total price.');
        $this->assertEqualsWithDelta($r5['price_ex_vat'] / 5, $r5['price_per_day_ex_vat'], 0.005);
        $this->assertEqualsWithDelta($r20['price_ex_vat'] / 20, $r20['price_per_day_ex_vat'], 0.005);
    }

    // ── Currency conversion ───────────────────────────────────────────

    public function test_converting_divides_by_the_rate(): void
    {
        // 1 USD = 50 EGP  ->  18,461.54 EGP = 369.23 USD
        $this->assertEqualsWithDelta(369.23, PricingEngine::convert(18461.54, 50), 0.005);
        // 1 EGP = 1 EGP is a no-op
        $this->assertEqualsWithDelta(1000.00, PricingEngine::convert(1000, 1), 0.005);
    }

    public function test_a_rate_of_zero_or_less_is_refused(): void
    {
        foreach ([0, -5] as $rate) {
            try {
                PricingEngine::convert(1000, $rate);
                $this->fail("Rate $rate should have been refused.");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('exchange rate', $e->getMessage());
            }
        }
    }
}
