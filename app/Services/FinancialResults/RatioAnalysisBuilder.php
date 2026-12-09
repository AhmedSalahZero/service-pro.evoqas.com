<?php

namespace App\Services\FinancialResults;

/**
 * RatioAnalysisBuilder
 *
 * Turns the P&L and the monthly Balance Sheet of the Financial Results into four groups of ratios:
 *   Profitability · Liquidity · Activity · Leverage
 *
 * Every ratio comes with 12 monthly values and one full-year value (null when it cannot be worked out,
 * for example a ratio divided by zero).
 *
 * Rules (also printed as the "How it is worked out" note of each ratio):
 *   - Monthly profit ratios (ROA, ROE, asset turnover, ...) are annualised: monthly figure x 12.
 *   - Full-year ratios use the year's P&L total and the AVERAGE of the 12 month-end balances,
 *     except the pure balance-sheet ratios (current ratio, debt ratio ...) which use the December position.
 *   - Days ratios use 30 days for a month and 365 for the year.
 *   - Current assets  = cash + receivables + notes receivable + other debtors + WHT receivable.
 *   - Current liabilities = overdraft + payables + notes payable + deferred revenue + VAT, salary tax,
 *     social insurance and corporate tax payable + other creditors.
 *   - Interest-bearing debt = FA loan + overdraft + IFRS 16 lease liability.
 *
 * Units: 'pct' (percentage), 'x' (times), 'days', 'amount' (money).
 */
class RatioAnalysisBuilder
{
    public static function build(array $pl, array $bsMonths): array
    {
        $z = array_fill(0, 12, 0.0);

        // ── P&L, month by month ──────────────────────────────────────
        $p = fn (string $key) => array_map('floatval', array_values(array_replace($z, $pl[$key] ?? [])));
        $revenue   = $p('total_revenue');
        $gross     = $p('gross_profit');
        $ebitda    = $p('ebitda');
        $ebit      = $p('ebit');
        $net       = $p('net_income');
        $interest  = $p('total_interest');
        $costs     = array_map(fn ($c, $o) => $c + $o, $p('cost_of_service'), $p('total_opex'));

        // ── Balance sheet, month-end ─────────────────────────────────
        $b = function (string $key) use ($bsMonths, $z): array {
            $out = $z;
            foreach ($bsMonths as $i => $m) {
                $mi = (int) ($m['month_index'] ?? $i);
                if ($mi >= 0 && $mi < 12) {
                    $out[$mi] = (float) ($m[$key] ?? 0);
                }
            }
            return $out;
        };

        $cash     = $b('cash_bank');
        $ar       = $b('accounts_receivable');
        $nr       = $b('notes_receivable');
        $debtors  = $b('other_debtors_total');
        $wht      = $b('wht_receivable');
        $netFA    = $b('net_fixed_assets');
        $assets   = $b('total_assets');
        $liab     = $b('total_liabilities');
        $equity   = $b('total_equity');
        $ap       = $b('accounts_payable');
        $faLoan   = $b('fa_loan_balance');
        $oda      = $b('oda_balance');
        $lease    = $b('lease_liability');

        $np       = $b('notes_payable');
        $deferred = $b('deferred_revenue');
        $vat      = $b('vat_payable');
        $salTax   = $b('salary_tax_payable');
        $socIns   = $b('social_ins_payable');
        $corpTax  = $b('corp_tax_payable');
        $otherCr  = $b('other_creditors_total');

        $currentAssets = $currentLiab = $quickAssets = $debt = [];
        for ($m = 0; $m < 12; $m++) {
            $currentAssets[$m] = $cash[$m] + $ar[$m] + $nr[$m] + $debtors[$m] + $wht[$m];
            $quickAssets[$m]   = $cash[$m] + $ar[$m] + $nr[$m] + $debtors[$m];
            $currentLiab[$m]   = $oda[$m] + $ap[$m] + $np[$m] + $deferred[$m] + $vat[$m]
                               + $salTax[$m] + $socIns[$m] + $corpTax[$m] + $otherCr[$m];
            $debt[$m]          = $faLoan[$m] + $oda[$m] + $lease[$m];
        }

        $avg = fn (array $a) => array_sum($a) / 12;
        $sum = fn (array $a) => array_sum($a);
        $dec = fn (array $a) => $a[11];

        // safe division
        $div = fn ($a, $b) => (abs($b) < 0.005) ? null : $a / $b;
        $monthly = function (callable $f) {
            $out = [];
            for ($m = 0; $m < 12; $m++) {
                $v = $f($m);
                $out[] = $v === null ? null : round($v, 4);
            }
            return $out;
        };
        $r = fn ($v) => $v === null ? null : round($v, 4);

        $ratio = fn (string $key, string $label, string $unit, array $monthlyValues, $annual, string $note) => [
            'key'     => $key,
            'label'   => $label,
            'unit'    => $unit,
            'monthly' => $monthlyValues,
            'annual'  => $r($annual),
            'note'    => $note,
        ];

        // ── 1. PROFITABILITY ─────────────────────────────────────────
        $profitability = [
            $ratio('gross_margin', 'Gross Profit Margin', 'pct',
                $monthly(fn ($m) => ($d = $div($gross[$m], $revenue[$m])) === null ? null : $d * 100),
                ($d = $div($sum($gross), $sum($revenue))) === null ? null : $d * 100,
                'Gross profit ÷ total revenue'),
            $ratio('ebitda_margin', 'EBITDA Margin', 'pct',
                $monthly(fn ($m) => ($d = $div($ebitda[$m], $revenue[$m])) === null ? null : $d * 100),
                ($d = $div($sum($ebitda), $sum($revenue))) === null ? null : $d * 100,
                'EBITDA ÷ total revenue'),
            $ratio('operating_margin', 'Operating (EBIT) Margin', 'pct',
                $monthly(fn ($m) => ($d = $div($ebit[$m], $revenue[$m])) === null ? null : $d * 100),
                ($d = $div($sum($ebit), $sum($revenue))) === null ? null : $d * 100,
                'EBIT ÷ total revenue'),
            $ratio('net_margin', 'Net Profit Margin', 'pct',
                $monthly(fn ($m) => ($d = $div($net[$m], $revenue[$m])) === null ? null : $d * 100),
                ($d = $div($sum($net), $sum($revenue))) === null ? null : $d * 100,
                'Net income ÷ total revenue'),
            $ratio('roa', 'Return on Assets (ROA)', 'pct',
                $monthly(fn ($m) => ($d = $div($net[$m] * 12, $assets[$m])) === null ? null : $d * 100),
                ($d = $div($sum($net), $avg($assets))) === null ? null : $d * 100,
                'Net income ÷ total assets (monthly: annualised ×12, year: average assets)'),
            $ratio('roe', 'Return on Equity (ROE)', 'pct',
                $monthly(fn ($m) => ($d = $div($net[$m] * 12, $equity[$m])) === null ? null : $d * 100),
                ($d = $div($sum($net), $avg($equity))) === null ? null : $d * 100,
                'Net income ÷ total equity (monthly: annualised ×12, year: average equity)'),
        ];

        // ── 2. LIQUIDITY ─────────────────────────────────────────────
        $liquidity = [
            $ratio('current_ratio', 'Current Ratio', 'x',
                $monthly(fn ($m) => $div($currentAssets[$m], $currentLiab[$m])),
                $div($dec($currentAssets), $dec($currentLiab)),
                'Current assets ÷ current liabilities (year: December)'),
            $ratio('quick_ratio', 'Quick Ratio', 'x',
                $monthly(fn ($m) => $div($quickAssets[$m], $currentLiab[$m])),
                $div($dec($quickAssets), $dec($currentLiab)),
                '(Cash + receivables + notes receivable + other debtors) ÷ current liabilities (year: December)'),
            $ratio('cash_ratio', 'Cash Ratio', 'x',
                $monthly(fn ($m) => $div($cash[$m], $currentLiab[$m])),
                $div($dec($cash), $dec($currentLiab)),
                'Cash and bank ÷ current liabilities (year: December)'),
            $ratio('working_capital', 'Working Capital', 'amount',
                $monthly(fn ($m) => $currentAssets[$m] - $currentLiab[$m]),
                $dec($currentAssets) - $dec($currentLiab),
                'Current assets − current liabilities (year: December)'),
        ];

        // ── 3. ACTIVITY ──────────────────────────────────────────────
        $activity = [
            $ratio('dso', 'Receivable Days (DSO)', 'days',
                $monthly(fn ($m) => ($d = $div($ar[$m], $revenue[$m])) === null ? null : $d * 30),
                ($d = $div($avg($ar), $sum($revenue))) === null ? null : $d * 365,
                'Accounts receivable ÷ revenue × days (month: 30, year: 365 with average receivables)'),
            $ratio('dpo', 'Payable Days (DPO)', 'days',
                $monthly(fn ($m) => ($d = $div($ap[$m], $costs[$m])) === null ? null : $d * 30),
                ($d = $div($avg($ap), $sum($costs))) === null ? null : $d * 365,
                'Accounts payable ÷ (cost of service + operating expenses) × days'),
            $ratio('asset_turnover', 'Total Asset Turnover', 'x',
                $monthly(fn ($m) => $div($revenue[$m] * 12, $assets[$m])),
                $div($sum($revenue), $avg($assets)),
                'Revenue ÷ total assets (monthly: annualised ×12, year: average assets)'),
            $ratio('fixed_asset_turnover', 'Fixed Asset Turnover', 'x',
                $monthly(fn ($m) => $div($revenue[$m] * 12, $netFA[$m])),
                $div($sum($revenue), $avg($netFA)),
                'Revenue ÷ net fixed assets (monthly: annualised ×12, year: average net fixed assets)'),
        ];

        // ── 4. LEVERAGE ──────────────────────────────────────────────
        $leverage = [
            $ratio('debt_to_equity', 'Debt to Equity', 'x',
                $monthly(fn ($m) => $div($liab[$m], $equity[$m])),
                $div($dec($liab), $dec($equity)),
                'Total liabilities ÷ total equity (year: December)'),
            $ratio('debt_ratio', 'Debt Ratio', 'pct',
                $monthly(fn ($m) => ($d = $div($liab[$m], $assets[$m])) === null ? null : $d * 100),
                ($d = $div($dec($liab), $dec($assets))) === null ? null : $d * 100,
                'Total liabilities ÷ total assets (year: December)'),
            $ratio('equity_multiplier', 'Equity Multiplier', 'x',
                $monthly(fn ($m) => $div($assets[$m], $equity[$m])),
                $div($dec($assets), $dec($equity)),
                'Total assets ÷ total equity (year: December)'),
            $ratio('interest_coverage', 'Interest Coverage', 'x',
                $monthly(fn ($m) => $div($ebit[$m], $interest[$m])),
                $div($sum($ebit), $sum($interest)),
                'EBIT ÷ finance costs (blank when there are no finance costs)'),
            $ratio('debt_to_ebitda', 'Interest-Bearing Debt to EBITDA', 'x',
                $monthly(fn ($m) => $div($debt[$m], $ebitda[$m] * 12)),
                $div($dec($debt), $sum($ebitda)),
                '(FA loan + overdraft + lease liability) ÷ EBITDA (monthly: annualised ×12, year: December debt)'),
        ];

        return [
            'groups' => [
                ['key' => 'profitability', 'label' => 'Profitability Ratios', 'ratios' => $profitability],
                ['key' => 'liquidity',     'label' => 'Liquidity Ratios',     'ratios' => $liquidity],
                ['key' => 'activity',      'label' => 'Activity Ratios',      'ratios' => $activity],
                ['key' => 'leverage',      'label' => 'Leverage Ratios',      'ratios' => $leverage],
            ],
        ];
    }
}
