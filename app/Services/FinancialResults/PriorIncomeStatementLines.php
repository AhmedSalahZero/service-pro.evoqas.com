<?php

namespace App\Services\FinancialResults;

use Illuminate\Support\Facades\DB;

/**
 * The lines of the "Last 12 Months Income Statement" form, in the order of the plan's P&L:
 * one revenue line per service item of the company, then the cost groups, then the lines below EBITDA.
 *
 * kind: 'revenue' | 'cost' | 'below' (below EBITDA: cost) | 'income' (below EBIT: income)
 */
class PriorIncomeStatementLines
{
    public const COSTS = [
        ['key' => 'cos_manpower',   'label' => 'Cost of Service — Manpower',      'kind' => 'cost'],
        ['key' => 'cos_expenses',   'label' => 'Cost of Service — Expenses',      'kind' => 'cost'],
        ['key' => 'direct_expenses','label' => 'Direct Customer Expenses',        'kind' => 'cost'],
        ['key' => 'sm_manpower',    'label' => 'Sales & Marketing — Manpower',    'kind' => 'cost'],
        ['key' => 'sm_expenses',    'label' => 'Sales & Marketing — Expenses',    'kind' => 'cost'],
        ['key' => 'admin_manpower', 'label' => 'Admin & General — Manpower',      'kind' => 'cost'],
        ['key' => 'admin_expenses', 'label' => 'Admin & General — Expenses',      'kind' => 'cost'],
        ['key' => 'bonus',          'label' => 'Employee Bonus',                  'kind' => 'cost'],
    ];

    public const BELOW = [
        ['key' => 'depreciation',     'label' => 'Depreciation',                       'kind' => 'below'],
        ['key' => 'rou_amortization', 'label' => 'ROU Assets Amortization',            'kind' => 'below'],
        ['key' => 'other_income',     'label' => 'Other Income (Dividends / (Loss))',  'kind' => 'income'],
        ['key' => 'finance_costs',    'label' => 'Finance Costs (Interest)',           'kind' => 'below'],
        ['key' => 'income_tax',       'label' => 'Corporate Income Tax',               'kind' => 'below'],
    ];

    /** All lines for a company: revenue lines come from its service items. */
    public static function forCompany(int $companyId): array
    {
        $lines = [];

        $items = DB::table('service_items as si')
            ->leftJoin('service_categories as sc', 'sc.id', '=', 'si.service_category_id')
            ->where('si.company_id', $companyId)
            ->orderBy('sc.sort_order')->orderBy('si.sort_order')->orderBy('si.id')
            ->get(['si.id', 'si.item_name', 'sc.category_name']);

        foreach ($items as $it) {
            $lines[] = [
                'key'   => 'rev_si_' . $it->id,
                'label' => trim(($it->category_name ? $it->category_name . ' — ' : '') . $it->item_name),
                'kind'  => 'revenue',
                'service_item_id' => (int) $it->id,
            ];
        }
        $lines[] = ['key' => 'rev_other', 'label' => 'Other Revenues (net of their costs)', 'kind' => 'revenue'];

        return array_merge($lines, self::COSTS, self::BELOW);
    }

    /** Keys only. */
    public static function keys(int $companyId): array
    {
        return array_column(self::forCompany($companyId), 'key');
    }
}
