<?php

namespace App\Services\Pricing;

use InvalidArgumentException;

/**
 * PricingEngine - the price maths of the Price Calculator.
 *
 * The browser never decides a price. It sends the cost lines and the targets;
 * this class works out the price. VAT is never part of the profit maths: it is
 * added on top of the price afterwards (same rule as the rest of ZAVERO).
 *
 *   fixed costs          = sum of (quantity x unit cost) of every line
 *   % of price costs     = sum of every line's "% of price"
 *   profit before tax %  = net profit % / (1 - corporate tax %)
 *   price (no VAT)       = fixed costs / (1 - %costs - profit before tax %)
 *   price (with VAT)     = price x (1 + VAT %)
 *   net profit           = price x net profit %
 *
 * "Price sensitivity" asks: what if I charge +x% (or -x%) of the recommended
 * price? Its profit is worked out again from the new price.
 */
class PricingEngine
{
    public const GROUPS = [
        'manpower'        => 'Direct Manpower',
        'freelancer'      => 'Freelancers',
        'other_variable'  => 'Other Variable Manpower Costs',
        'other_direct'    => 'Other Direct Operating Costs',
        'sales_marketing' => 'Sales & Marketing',
        'general'         => 'General & Administrative',
    ];

    /** Groups whose cost is days x cost per day and which never carry a % of price. */
    private const NO_PERCENT_GROUPS = ['manpower'];

    /**
     * @param array<int,array{line_group:string,quantity?:mixed,unit_cost?:mixed,pct_of_price?:mixed}> $lines
     * @param array{delivery_days:mixed,corporate_tax_pct?:mixed,net_profit_pct?:mixed,vat_pct?:mixed,price_sensitivity_pct?:mixed} $in
     * @return array{lines:array,results:array}
     *
     * @throws InvalidArgumentException with a plain-language reason
     */
    public static function calculate(array $lines, array $in): array
    {
        $days  = (float) ($in['delivery_days'] ?? 0);
        $tax   = (float) ($in['corporate_tax_pct'] ?? 0) / 100;
        $net   = (float) ($in['net_profit_pct'] ?? 0) / 100;
        $vat   = (float) ($in['vat_pct'] ?? 0) / 100;
        $sens  = (float) ($in['price_sensitivity_pct'] ?? 0) / 100;

        if ($days <= 0) {
            throw new InvalidArgumentException('Delivery days must be more than zero.');
        }
        if ($tax < 0 || $tax >= 1) {
            throw new InvalidArgumentException('Corporate tax must be at least 0% and less than 100%.');
        }
        if ($net < 0) {
            throw new InvalidArgumentException('Net profit % cannot be negative.');
        }
        if ($vat < 0) {
            throw new InvalidArgumentException('VAT % cannot be negative.');
        }
        if ($sens <= -1) {
            throw new InvalidArgumentException('Price sensitivity cannot be -100% or lower.');
        }

        $fixedTotal = 0.0;
        $pctTotal   = 0.0;   // as a fraction (0.10 = 10%)
        $out        = [];

        foreach ($lines as $line) {
            $group = (string) ($line['line_group'] ?? '');
            if (! array_key_exists($group, self::GROUPS)) {
                throw new InvalidArgumentException("Unknown cost group '{$group}'.");
            }

            $qty  = max(0.0, (float) ($line['quantity'] ?? 0));
            $unit = max(0.0, (float) ($line['unit_cost'] ?? 0));
            $pct  = in_array($group, self::NO_PERCENT_GROUPS, true)
                ? 0.0
                : max(0.0, (float) ($line['pct_of_price'] ?? 0));

            $fixed = $qty * $unit;
            $fixedTotal += $fixed;
            $pctTotal   += $pct / 100;

            $out[] = array_merge($line, [
                'quantity'     => round($qty, 2),
                'unit_cost'    => round($unit, 2),
                'pct_of_price' => round($pct, 4),
                'fixed_cost'   => round($fixed, 2),
            ]);
        }

        $profitBeforeTax = $net / (1 - $tax);
        $room            = 1 - $pctTotal - $profitBeforeTax;

        if ($room <= 0) {
            throw new InvalidArgumentException(
                'The "% of price" costs plus the profit target use up 100% or more of the price, '
                .'so no price can be worked out. Lower a percentage.'
            );
        }

        $price       = $fixedTotal / $room;
        $priceIncVat = $price * (1 + $vat);
        $perDay      = $price / $days;
        $perDayInc   = $perDay * (1 + $vat);
        $netProfit   = $price * $net;

        $sensPrice    = $price * (1 + $sens);
        $sensInc      = $priceIncVat * (1 + $sens);
        $sensPerDay   = $perDay * (1 + $sens);
        $sensPerDayIn = $perDayInc * (1 + $sens);
        $sensNet      = ($sensPrice - ($sensPrice * $pctTotal) - $fixedTotal) * (1 - $tax);
        $sensNetPct   = $sensPrice != 0.0 ? $sensNet / $sensPrice * 100 : 0.0;

        return [
            'lines'   => $out,
            'results' => [
                'total_fixed_cost'           => round($fixedTotal, 2),
                'total_pct_of_price'         => round($pctTotal * 100, 4),
                'price_ex_vat'               => round($price, 2),
                'price_inc_vat'              => round($priceIncVat, 2),
                'price_per_day_ex_vat'       => round($perDay, 2),
                'price_per_day_inc_vat'      => round($perDayInc, 2),
                'net_profit'                 => round($netProfit, 2),
                'net_profit_per_day'         => round($netProfit / $days, 2),
                'sens_price_ex_vat'          => round($sensPrice, 2),
                'sens_price_inc_vat'         => round($sensInc, 2),
                'sens_price_per_day_ex_vat'  => round($sensPerDay, 2),
                'sens_price_per_day_inc_vat' => round($sensPerDayIn, 2),
                'sens_net_profit'            => round($sensNet, 2),
                'sens_net_profit_per_day'    => round($sensNet / $days, 2),
                'sens_net_profit_pct'        => round($sensNetPct, 4),
            ],
        ];
    }

    /**
     * Show a main-currency amount in another currency.
     * $rate = how many units of the MAIN currency one unit of the foreign currency is worth.
     */
    public static function convert(float $amountInMain, float $rate): float
    {
        if ($rate <= 0) {
            throw new InvalidArgumentException('The exchange rate must be more than zero.');
        }
        return round($amountInMain / $rate, 2);
    }
}
