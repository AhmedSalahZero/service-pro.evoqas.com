<?php

namespace App\Services\BusinessPlan;

use App\Models\BusinessPlan;
use Illuminate\Support\Facades\DB;

/**
 * BpExpensesAggregator
 *
 * Business Plan version of ExpensesAggregator.
 *
 * KEY DIFFERENCES from annual plan:
 *   - 60 months (5 years × 12) — indexed 0..59
 *   - No locked months / actuals blending
 *   - Reads from bp_expense_results (month_index 1-based: 1..60)
 *   - payment term offsets capped at 59 (not 11)
 *   - Returns year_totals[0..4] for cost center breakdowns
 *
 * Output: identical keys to annual ExpensesAggregator, all arrays [0..59]
 */
class BpExpensesAggregator
{
    private const MONTHS = 60;

    private BusinessPlan $plan;

    public function __construct(BusinessPlan $plan)
    {
        $this->plan = $plan;
    }

    public function build(): array
    {
        // Load persisted monthly results (month_index 1-based: 1 to 60)
        $results = DB::table('bp_expense_results')
            ->where('plan_id', $this->plan->id)
            ->orderBy('month_index')
            ->get()
            ->keyBy('month_index');

        // Load expense category cost_center map
        $catCostCenter = DB::table('expense_categories')
            ->where('company_id', $this->plan->company_id)
            ->pluck('cost_center', 'id')
            ->toArray();

        // Initialize totals by cost center
        $cosExp    = array_fill(0, self::MONTHS, 0.0);
        $salesExp  = array_fill(0, self::MONTHS, 0.0);
        $adminExp  = array_fill(0, self::MONTHS, 0.0);
        $totalOpex = array_fill(0, self::MONTHS, 0.0);

        $cosPayment   = array_fill(0, self::MONTHS, 0.0);
        $salesPayment = array_fill(0, self::MONTHS, 0.0);
        $adminPayment = array_fill(0, self::MONTHS, 0.0);
        $totalPayment = array_fill(0, self::MONTHS, 0.0);

        // Build row monthly map from row_breakdown JSON
        $rowMonthlyMap = [];
        for ($m = 0; $m < self::MONTHS; $m++) {
            $result = $results[$m + 1] ?? null;
            if (!$result) continue;
            $breakdown = json_decode($result->row_breakdown ?? '[]', true) ?: [];
            foreach ($breakdown as $entry) {
                $rowId = $entry['row_id'] ?? null;
                if (!$rowId) continue;
                $rowMonthlyMap[$rowId][$m] = (float) ($entry['amount'] ?? 0);
            }
        }

        // Load row metadata
        $rows = DB::table('bp_expense_rows as r')
            ->leftJoin('expense_categories as c', 'c.id', '=', 'r.expense_category_id')
            ->leftJoin('expense_items as i', 'i.id', '=', 'r.expense_item_id')
            ->where('r.plan_id', $this->plan->id)
            ->select(
                'r.id',
                'r.tab_type',
                'r.expense_category_id',
                'r.row_order',
                'r.payment_policy',
                'c.category_name',
                'c.cost_center',
                'i.item_name'
            )
            ->orderBy('c.cost_center')
            ->orderBy('r.tab_type')
            ->orderBy('r.row_order')
            ->get();

        // Build expense lines + accumulate cost center totals
        $expenseLines = [];

        foreach ($rows as $row) {
            $monthly = [];
            for ($m = 0; $m < self::MONTHS; $m++) {
                $monthly[$m] = round($rowMonthlyMap[$row->id][$m] ?? 0.0, 2);
            }

            $costCenter    = $row->cost_center ?? 'admin_general';
            $label         = $row->item_name ?? $row->category_name ?? 'Expense';
            $annual        = round(array_sum($monthly), 2);
            $paymentPolicy = is_array($row->payment_policy)
                ? $row->payment_policy
                : (json_decode($row->payment_policy ?? '{}', true) ?: []);

            $paymentMonthly = $this->applyTermExpense($monthly, $paymentPolicy);

            for ($m = 0; $m < self::MONTHS; $m++) {
                switch ($costCenter) {
                    case 'cost_of_service':
                        $cosExp[$m]     += $monthly[$m];
                        $cosPayment[$m] += $paymentMonthly[$m];
                        break;
                    case 'sales_marketing':
                        $salesExp[$m]     += $monthly[$m];
                        $salesPayment[$m] += $paymentMonthly[$m];
                        $totalOpex[$m]    += $monthly[$m];
                        break;
                    case 'admin_general':
                    default:
                        $adminExp[$m]     += $monthly[$m];
                        $adminPayment[$m] += $paymentMonthly[$m];
                        $totalOpex[$m]    += $monthly[$m];
                        break;
                }
                $totalPayment[$m] += $paymentMonthly[$m];
            }

            // Prepaid / Accrual balance per expense line (60-month running balance)
            $prepaidBalance = array_fill(0, self::MONTHS, 0.0);
            $accrualBalance = array_fill(0, self::MONTHS, 0.0);
            $cumRecognised  = 0.0;
            $cumPaid        = 0.0;
            for ($m = 0; $m < self::MONTHS; $m++) {
                $cumRecognised += $monthly[$m];
                $cumPaid       += $paymentMonthly[$m];
                $diff           = round($cumPaid - $cumRecognised, 2);
                if ($diff > 0)       $prepaidBalance[$m] = $diff;
                elseif ($diff < 0)   $accrualBalance[$m] = abs($diff);
            }

            $expenseLines[] = [
                'id'              => $row->id,
                'label'           => $label,
                'cost_center'     => $costCenter,
                'tab_type'        => $row->tab_type,
                'monthly'         => $monthly,
                'payment_monthly' => $paymentMonthly,
                'annual'          => $annual,
                'prepaid_balance' => $prepaidBalance,
                'accrual_balance' => $accrualBalance,
            ];
        }

        // Aggregate payment_cash from per-row payment timing
        $paymentCash = array_fill(0, self::MONTHS, 0.0);
        foreach ($expenseLines as $line) {
            for ($m = 0; $m < self::MONTHS; $m++) {
                $paymentCash[$m] += (float) ($line['payment_monthly'][$m] ?? 0);
            }
        }
        $paymentCash = array_map(fn($v) => round($v, 2), $paymentCash);

        // Direct-to-customer expenses (always COS)
        // Note: Business Plan has no customer mode but direct expenses can still exist
        $directExpenses = $this->buildDirectExpenses();

        for ($m = 0; $m < self::MONTHS; $m++) {
            $paymentCash[$m] = round(
                $paymentCash[$m] + (float) ($directExpenses['payment_cash'][$m] ?? 0),
                2
            );
        }

        // Aggregate prepaid and accrual balances
        $totalPrepaid = array_fill(0, self::MONTHS, 0.0);
        $totalAccrual = array_fill(0, self::MONTHS, 0.0);
        $prepaidLines = [];
        $accrualLines = [];

        foreach ($expenseLines as $line) {
            $hasPrepaid = array_sum($line['prepaid_balance']) > 0;
            $hasAccrual = array_sum($line['accrual_balance']) > 0;

            for ($m = 0; $m < self::MONTHS; $m++) {
                $totalPrepaid[$m] += $line['prepaid_balance'][$m];
                $totalAccrual[$m] += $line['accrual_balance'][$m];
            }

            if ($hasPrepaid) {
                $prepaidLines[] = [
                    'label'   => $line['label'],
                    'monthly' => $line['prepaid_balance'],
                    'annual'  => end($line['prepaid_balance']),
                ];
            }
            if ($hasAccrual) {
                $accrualLines[] = [
                    'label'   => $line['label'],
                    'monthly' => $line['accrual_balance'],
                    'annual'  => end($line['accrual_balance']),
                ];
            }
        }

        // Year totals
        $yearCos   = [];
        $yearSales = [];
        $yearAdmin = [];
        for ($y = 0; $y < 5; $y++) {
            $yearCos[$y]   = round(array_sum(array_slice($cosExp,   $y * 12, 12)), 2);
            $yearSales[$y] = round(array_sum(array_slice($salesExp, $y * 12, 12)), 2);
            $yearAdmin[$y] = round(array_sum(array_slice($adminExp, $y * 12, 12)), 2);
        }

        return [
            // Totals by cost center
            'cos_expenses'          => array_map(fn($v) => round($v, 2), $cosExp),
            'sales_expenses'        => array_map(fn($v) => round($v, 2), $salesExp),
            'admin_expenses'        => array_map(fn($v) => round($v, 2), $adminExp),
            'total_opex'            => array_map(fn($v) => round($v, 2), $totalOpex),

            // Cash payment schedules
            'payment_cash'          => array_map(fn($v) => round($v, 2), $paymentCash),
            'cos_payment_cash'      => array_map(fn($v) => round($v, 2), $cosPayment),
            'sales_payment_cash'    => array_map(fn($v) => round($v, 2), $salesPayment),
            'admin_payment_cash'    => array_map(fn($v) => round($v, 2), $adminPayment),

            // Named rows for P&L drill-down
            'expense_lines'         => $expenseLines,

            // Direct-to-customer (COS section)
            'direct_expenses'       => $directExpenses,

            // Balance Sheet prepaid / accrual
            'prepaid_lines'         => $prepaidLines,
            'accrual_lines'         => $accrualLines,
            'total_prepaid'         => array_map(fn($v) => round($v, 2), $totalPrepaid),
            'total_accrual'         => array_map(fn($v) => round($v, 2), $totalAccrual),

            // Annual + year totals
            'annual_cos_expenses'   => round(array_sum($cosExp),   2),
            'annual_sales_expenses' => round(array_sum($salesExp), 2),
            'annual_admin_expenses' => round(array_sum($adminExp), 2),
            'annual_opex'           => round(array_sum($totalOpex), 2),
            'annual_payment_cash'   => round(array_sum($paymentCash), 2),
            'year_cos'              => $yearCos,
            'year_sales'            => $yearSales,
            'year_admin'            => $yearAdmin,

            'has_data'              => $results->isNotEmpty(),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  Direct-to-customer expenses (always Cost of Service)
    // ─────────────────────────────────────────────────────────────────
    private function buildDirectExpenses(): array
    {
        $rows = DB::table('bp_customer_direct_expenses as d')
            ->where('d.plan_id', $this->plan->id)
            ->select('d.*')
            ->get();

        $monthly     = array_fill(0, self::MONTHS, 0.0);
        $paymentCash = array_fill(0, self::MONTHS, 0.0);
        $lines       = [];

        foreach ($rows as $row) {
            $vals       = json_decode($row->monthly_values ?? '[]', true) ?: [];
            $rowMonthly = array_pad(array_values($vals), self::MONTHS, 0.0);

            for ($m = 0; $m < self::MONTHS; $m++) {
                $monthly[$m] += (float) ($rowMonthly[$m] ?? 0);
            }

            $terms      = json_decode($row->payment_terms ?? '{}', true) ?: [];
            $preset     = $terms['preset']    ?? 'cash';
            $advancePct = (float) ($terms['advance_pct'] ?? 0) / 100;
            $tranches   = $terms['tranches']  ?? [];
            $rowPayment = array_fill(0, self::MONTHS, 0.0);

            switch ($preset) {
                case 'cash':
                    for ($m = 0; $m < self::MONTHS; $m++) {
                        $rowPayment[$m] = (float) ($rowMonthly[$m] ?? 0);
                    }
                    break;

                case 'advance':
                    for ($m = 0; $m < self::MONTHS; $m++) {
                        $amt = (float) ($rowMonthly[$m] ?? 0);
                        if ($amt == 0) continue;
                        $advAmt = round($amt * $advancePct, 2);
                        $remAmt = round($amt - $advAmt, 2);
                        $rowPayment[max(0, $m - 1)] += $advAmt;
                        $rowPayment[$m]             += $remAmt;
                    }
                    break;

                case 'custom':
                    for ($m = 0; $m < self::MONTHS; $m++) {
                        $amt = (float) ($rowMonthly[$m] ?? 0);
                        if ($amt == 0) continue;
                        foreach ($tranches as $tranche) {
                            $pct    = (float) ($tranche['pct']  ?? 0) / 100;
                            $days   = (int)   ($tranche['days'] ?? 0);
                            $offset = (int) round($days / 30);
                            $pmIdx  = min($m + $offset, self::MONTHS - 1);
                            $rowPayment[$pmIdx] += round($amt * $pct, 2);
                        }
                    }
                    break;

                default:
                    $offsetMonths = match ($preset) {
                        'net30' => 1, 'net60' => 2, 'net90' => 3, default => 0,
                    };
                    for ($m = 0; $m < self::MONTHS; $m++) {
                        $amt = (float) ($rowMonthly[$m] ?? 0);
                        if ($amt == 0) continue;
                        $pmIdx = min($m + $offsetMonths, self::MONTHS - 1);
                        $rowPayment[$pmIdx] += round($amt, 2);
                    }
                    break;
            }

            for ($m = 0; $m < self::MONTHS; $m++) {
                $paymentCash[$m] += $rowPayment[$m];
            }

            $lines[] = [
                'expense_name'  => $row->expense_name  ?? '—',
                'cost_center'   => 'cost_of_service',
                'monthly'       => array_map(fn($v) => round($v, 2), $rowMonthly),
                'payment_cash'  => array_map(fn($v) => round($v, 2), $rowPayment),
                'annual'        => round(array_sum($rowMonthly), 2),
            ];
        }

        return [
            'monthly'      => array_map(fn($v) => round($v, 2), $monthly),
            'payment_cash' => array_map(fn($v) => round($v, 2), $paymentCash),
            'annual'       => round(array_sum($monthly), 2),
            'lines'        => $lines,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  APPLY PAYMENT TERM TO A MONTHLY EXPENSE ARRAY → payment[0..59]
    //  Offsets capped at MONTHS−1 (not 11) for 5-year window.
    // ─────────────────────────────────────────────────────────────────
    private function applyTermExpense(array $monthly, array $terms): array
    {
        $preset     = $terms['preset']      ?? 'cash';
        $advancePct = (float) ($terms['advance_pct'] ?? 0);
        $tranches   = $terms['tranches']    ?? [];
        $maxM       = self::MONTHS - 1;

        $payment = array_fill(0, self::MONTHS, 0.0);

        if (in_array($preset, ['quarterly', 'semi_annually', 'annually'])) {
            $periodSize = match ($preset) {
                'quarterly'     => 3,
                'semi_annually' => 6,
                'annually'      => 12,
            };
            for ($m = 0; $m < self::MONTHS; $m++) {
                $amt = (float) ($monthly[$m] ?? 0);
                if ($amt == 0) continue;
                $periodStart = (int) floor($m / $periodSize) * $periodSize;
                $payment[$periodStart] += $amt;
            }
            return $payment;
        }

        for ($m = 0; $m < self::MONTHS; $m++) {
            $amt = (float) ($monthly[$m] ?? 0);
            if ($amt == 0) continue;

            switch ($preset) {
                case 'cash':
                case 'monthly':
                    $payment[$m] += $amt;
                    break;

                case 'advance':
                    $advAmt  = ($advancePct > 0) ? round($amt * $advancePct / 100, 2) : 0.0;
                    $balance = round($amt - $advAmt, 4);
                    if ($advAmt > 0) $payment[max(0, $m - 1)] += $advAmt;
                    if ($balance > 0) $payment[$m] += $balance;
                    break;

                case 'net30': $payment[min($m + 1, $maxM)] += $amt; break;
                case 'net60': $payment[min($m + 2, $maxM)] += $amt; break;
                case 'net90': $payment[min($m + 3, $maxM)] += $amt; break;

                case 'custom':
                    foreach ($tranches as $tranche) {
                        $pct    = (float) ($tranche['pct']  ?? 0);
                        $days   = (int) ($tranche['days'] ?? $tranche['month_offset'] ?? 0);
                        $offset = (int) round($days / 30);
                        $target = min($m + $offset, $maxM);
                        if ($pct > 0) $payment[$target] += round($amt * $pct / 100, 2);
                    }
                    break;

                default:
                    $payment[$m] += $amt;
            }
        }

        return $payment;
    }
}