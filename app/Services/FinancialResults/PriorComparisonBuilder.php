<?php

namespace App\Services\FinancialResults;

use App\Models\PlanPriorIncomeStatement;

/**
 * Last 12 months (typed by the user) versus the plan, line by line.
 *
 * Returns null when the user did not fill the optional "Last 12 Months Income Statement" form.
 * Change = Plan - Last 12 months. Change % = Change / |Last 12 months| x 100, null when last year is zero.
 * Monthly figures are only given when the user typed month by month: plan month N lines up with the same
 * calendar month of last year.
 */
class PriorComparisonBuilder
{
    /** @param array $pl the P&L block of the aggregator result; $revenueTree its revenue_tree (keyed by service item id) */
    public static function build(int $planId, int $companyId, array $pl, array $revenueTree): ?array
    {
        $row = PlanPriorIncomeStatement::where('plan_id', $planId)->first();
        if (! $row) {
            return null;
        }
        return self::compute($row->mode, (array) $row->data, $companyId, $pl, $revenueTree);
    }

    public static function compute(string $mode, array $data, int $companyId, array $pl, array $revenueTree): array
    {
        $monthly = $mode === 'monthly';
        $z12 = array_fill(0, 12, 0.0);

        // prior value of a typed line: 12 numbers (monthly) or [total] (annual)
        $prior = function (string $key) use ($data, $monthly, $z12): array {
            $v = $data[$key] ?? null;
            if ($monthly) {
                return is_array($v) ? array_map('floatval', array_pad(array_slice(array_values($v), 0, 12), 12, 0)) : $z12;
            }
            return [(float) (is_array($v) ? array_sum($v) : ($v ?? 0))];
        };
        $plan12 = fn ($a) => array_map('floatval', array_pad(array_values((array) $a), 12, 0));
        $sumA   = fn (array $a) => round(array_sum($a), 2);

        // each line: key, label, kind, prior array, plan array(12)
        $lines = [];
        foreach (PriorIncomeStatementLines::forCompany($companyId) as $l) {
            $k = $l['key'];
            if ($k === 'rev_other') {
                $p = $plan12($pl['other_rev_net'] ?? []);
            } elseif (str_starts_with($k, 'rev_si_')) {
                $p = $plan12($revenueTree[$l['service_item_id']]['monthly'] ?? []);
            } else {
                $p = $plan12($pl[self::PLAN_KEY[$k] ?? $k] ?? []);
            }
            $lines[$k] = ['key' => $k, 'label' => $l['label'], 'kind' => $l['kind'], 'prior' => $prior($k), 'plan' => $p];
        }

        // subtotals: prior side by the form's formulas, plan side straight from the plan P&L
        $pv = fn (string $k, int $i) => $monthly ? ($lines[$k]['prior'][$i] ?? 0.0) : ($lines[$k]['prior'][0] ?? 0.0);
        $n  = $monthly ? 12 : 1;
        $priorSub = ['total_revenue' => [], 'gross_profit' => [], 'ebitda' => [], 'ebit' => [], 'ebt' => [], 'net_income' => []];
        for ($i = 0; $i < $n; $i++) {
            $rev = 0.0;
            foreach ($lines as $k => $l) {
                if ($l['kind'] === 'revenue') {
                    $rev += $pv($k, $i);
                }
            }
            $gross  = $rev - $pv('cos_manpower', $i) - $pv('cos_expenses', $i) - $pv('direct_expenses', $i);
            $ebitda = $gross - $pv('sm_manpower', $i) - $pv('sm_expenses', $i) - $pv('admin_manpower', $i)
                           - $pv('admin_expenses', $i) - $pv('bonus', $i);
            $ebit   = $ebitda - $pv('depreciation', $i) - $pv('rou_amortization', $i);
            $ebt    = $ebit + $pv('other_income', $i) - $pv('finance_costs', $i);
            $priorSub['total_revenue'][] = $rev;
            $priorSub['gross_profit'][]  = $gross;
            $priorSub['ebitda'][]        = $ebitda;
            $priorSub['ebit'][]          = $ebit;
            $priorSub['ebt'][]           = $ebt;
            $priorSub['net_income'][]    = $ebt - $pv('income_tax', $i);
        }
        $subLabels = [
            'total_revenue' => 'Total Revenue', 'gross_profit' => 'Gross Profit', 'ebitda' => 'EBITDA',
            'ebit' => 'EBIT', 'ebt' => 'Earnings Before Tax (EBT)', 'net_income' => 'Net Income (After Tax)',
        ];
        foreach ($subLabels as $k => $label) {
            $planArr = $plan12($pl[$k] ?? []);
            $lines['_' . $k] = ['key' => $k, 'label' => $label, 'kind' => 'subtotal', 'prior' => $priorSub[$k], 'plan' => $planArr];
        }

        $out = [];
        foreach ($lines as $l) {
            $priorYear = $sumA($l['prior']);
            $planYear  = $sumA($l['plan']);
            $row = [
                'key' => $l['key'], 'label' => $l['label'], 'kind' => $l['kind'],
                'prior' => $priorYear, 'plan' => $planYear,
                'change' => round($planYear - $priorYear, 2),
                'change_pct' => self::pct($planYear - $priorYear, $priorYear),
            ];
            if ($monthly) {
                $row['prior_monthly'] = array_map(fn ($v) => round($v, 2), $l['prior']);
                $row['plan_monthly']  = array_map(fn ($v) => round($v, 2), $l['plan']);
                $row['change_monthly'] = [];
                $row['change_pct_monthly'] = [];
                for ($i = 0; $i < 12; $i++) {
                    $c = $l['plan'][$i] - $l['prior'][$i];
                    $row['change_monthly'][]     = round($c, 2);
                    $row['change_pct_monthly'][] = self::pct($c, $l['prior'][$i]);
                }
            }
            $out[] = $row;
        }

        return ['mode' => $mode, 'rows' => $out];
    }

    /** Aggregator P&L key for a form line key when the names differ. */
    private const PLAN_KEY = [
        'sm_manpower' => 'sales_manpower', 'sm_expenses' => 'sales_expenses', 'direct_expenses' => 'direct_customer',
        'bonus' => 'employee_bonus', 'other_income' => 'lt_dividends', 'finance_costs' => 'total_interest',
    ];

    private static function pct(float $change, float $prior): ?float
    {
        return abs($prior) < 0.005 ? null : round($change / abs($prior) * 100, 1);
    }
}
