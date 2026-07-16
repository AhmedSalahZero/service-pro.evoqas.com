<?php

namespace App\Services\BusinessPlan;

use App\Models\BusinessPlan;
use Illuminate\Support\Facades\DB;

/**
 * BpOtherRevenueAggregator
 *
 * Business Plan version of OtherRevenueAggregator.
 *
 * KEY DIFFERENCES from annual plan:
 *   - 60 months (5 years × 12) — indexed 0..59
 *   - No locked months / actuals blending
 *   - Collection term offsets capped at 59 (not 11)
 *   - Returns year_totals[0..4] for summary display
 *
 * Output: identical keys to annual OtherRevenueAggregator, all arrays [0..59]
 */
class BpOtherRevenueAggregator
{
    private const MONTHS = 60;

    private BusinessPlan $plan;
    private array $serviceItemRevenue; // [service_item_id => monthly[0..59]]

    public function __construct(BusinessPlan $plan, array $serviceItemRevenue = [])
    {
        $this->plan               = $plan;
        $this->serviceItemRevenue = $serviceItemRevenue;
    }

    public function build(): array
    {
        $revenues = DB::table('bp_other_revenues')
            ->where('plan_id', $this->plan->id)
            ->orderBy('sort_order')
            ->get();

        $costs = DB::table('bp_other_revenue_costs')
            ->where('plan_id', $this->plan->id)
            ->get()
            ->groupBy('bp_other_revenue_id');

        // Revenue-side aggregates
        $grossMonthly = array_fill(0, self::MONTHS, 0.0);
        $costsMonthly = array_fill(0, self::MONTHS, 0.0);
        $cashMonthly  = array_fill(0, self::MONTHS, 0.0);
        $lines        = [];

        // Cost-side payment aggregates
        $costPaymentCash  = array_fill(0, self::MONTHS, 0.0);
        $totalCostPrepaid = array_fill(0, self::MONTHS, 0.0);
        $totalCostAccrual = array_fill(0, self::MONTHS, 0.0);
        $costPrepaidLines = [];
        $costAccrualLines = [];

        foreach ($revenues as $rev) {
            $pctValues       = json_decode($rev->pct_values       ?? '[]', true) ?: [];
            $collectionTerms = json_decode($rev->collection_terms ?? '{}', true) ?: [];
            $baseIds         = json_decode($rev->service_item_ids ?? '[]', true) ?: [];

            // Build monthly gross from base service item revenues × pct
            $revMonthly = array_fill(0, self::MONTHS, 0.0);
            for ($m = 0; $m < self::MONTHS; $m++) {
                $pct = (float) ($pctValues[$m] ?? ($pctValues[0] ?? 0));
                foreach ($baseIds as $sid) {
                    $baseRev        = (float) ($this->serviceItemRevenue[$sid][$m] ?? 0);
                    $revMonthly[$m] += round($baseRev * $pct / 100, 2);
                }
            }

            // Build monthly costs + payment timing per cost row
            $revCosts       = array_fill(0, self::MONTHS, 0.0);
            $revCostPayment = array_fill(0, self::MONTHS, 0.0);

            $costRows = $costs[$rev->id] ?? collect();

            foreach ($costRows as $costRow) {
                $costPcts = json_decode($costRow->pct_values ?? '[]', true) ?: [];
                $rowRecog = array_fill(0, self::MONTHS, 0.0);

                for ($m = 0; $m < self::MONTHS; $m++) {
                    $pct          = (float) ($costPcts[$m] ?? ($costPcts[0] ?? 0));
                    $rowRecog[$m] = round($revMonthly[$m] * $pct / 100, 2);
                    $revCosts[$m] += $rowRecog[$m];
                }

                $paymentTerms = json_decode($costRow->payment_terms ?? '{}', true) ?: [];
                $rowPayment   = $this->applyTermExpense($rowRecog, $paymentTerms);

                for ($m = 0; $m < self::MONTHS; $m++) {
                    $revCostPayment[$m] += $rowPayment[$m];
                }

                // Prepaid / Accrual balance per cost row (60-month running balance)
                $prepaidBal = array_fill(0, self::MONTHS, 0.0);
                $accrualBal = array_fill(0, self::MONTHS, 0.0);
                $cumRecog   = 0.0;
                $cumPaid    = 0.0;
                for ($m = 0; $m < self::MONTHS; $m++) {
                    $cumRecog += $rowRecog[$m];
                    $cumPaid  += $rowPayment[$m];
                    $diff      = round($cumPaid - $cumRecog, 2);
                    if ($diff > 0)      $prepaidBal[$m] = $diff;
                    elseif ($diff < 0)  $accrualBal[$m] = abs($diff);
                }

                $label = ($rev->name ?? 'Other Revenue') . ' — ' . ($costRow->name ?? 'Cost');

                if (array_sum($prepaidBal) > 0) {
                    $costPrepaidLines[] = ['label' => $label, 'monthly' => $prepaidBal, 'annual' => end($prepaidBal)];
                    for ($m = 0; $m < self::MONTHS; $m++) $totalCostPrepaid[$m] += $prepaidBal[$m];
                }
                if (array_sum($accrualBal) > 0) {
                    $costAccrualLines[] = ['label' => $label, 'monthly' => $accrualBal, 'annual' => end($accrualBal)];
                    for ($m = 0; $m < self::MONTHS; $m++) $totalCostAccrual[$m] += $accrualBal[$m];
                }
            }

            // Apply collection terms to revenue
            $collected = $this->applyCollectionTerms($revMonthly, $collectionTerms);

            for ($m = 0; $m < self::MONTHS; $m++) {
                $grossMonthly[$m]    += $revMonthly[$m];
                $costsMonthly[$m]    += $revCosts[$m];
                $cashMonthly[$m]     += $collected[$m];
                $costPaymentCash[$m] += $revCostPayment[$m];
            }

            $lines[] = [
                'name'         => $rev->name,
                'monthly'      => $revMonthly,
                'costs'        => $revCosts,
                'cost_payment' => $revCostPayment,
                'collected'    => $collected,
                'annual'       => array_sum($revMonthly),
            ];
        }

        $netMonthly = [];
        for ($m = 0; $m < self::MONTHS; $m++) {
            $netMonthly[$m] = round($grossMonthly[$m] - $costsMonthly[$m], 2);
        }

        // Year totals
        $yearGross = [];
        $yearNet   = [];
        $yearCash  = [];
        for ($y = 0; $y < 5; $y++) {
            $yearGross[$y] = round(array_sum(array_slice($grossMonthly, $y * 12, 12)), 2);
            $yearNet[$y]   = round(array_sum(array_slice($netMonthly,   $y * 12, 12)), 2);
            $yearCash[$y]  = round(array_sum(array_slice($cashMonthly,  $y * 12, 12)), 2);
        }

        return [
            'other_revenue_gross'     => array_map(fn($v) => round($v, 2), $grossMonthly),
            'other_revenue_costs'     => array_map(fn($v) => round($v, 2), $costsMonthly),
            'other_revenue_net'       => $netMonthly,
            'cash_collected'          => array_map(fn($v) => round($v, 2), $cashMonthly),
            'lines'                   => $lines,
            'annual_gross'            => round(array_sum($grossMonthly), 2),
            'annual_net'              => round(array_sum($netMonthly), 2),
            'annual_cash'             => round(array_sum($cashMonthly), 2),
            'year_gross'              => $yearGross,
            'year_net'                => $yearNet,
            'year_cash'               => $yearCash,

            'cost_payment_cash'        => array_map(fn($v) => round($v, 2), $costPaymentCash),
            'cost_prepaid_lines'       => $costPrepaidLines,
            'cost_accrual_lines'       => $costAccrualLines,
            'total_cost_prepaid'       => array_map(fn($v) => round($v, 2), $totalCostPrepaid),
            'total_cost_accrual'       => array_map(fn($v) => round($v, 2), $totalCostAccrual),
            'annual_cost_payment_cash' => round(array_sum($costPaymentCash), 2),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  APPLY PAYMENT TERMS → payment[0..59]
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
                    if ($advAmt > 0)  $payment[max(0, $m - 1)] += $advAmt;
                    if ($balance > 0) $payment[$m]             += $balance;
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

    // ─────────────────────────────────────────────────────────────────
    //  APPLY COLLECTION TERMS → collected[0..59]
    // ─────────────────────────────────────────────────────────────────
    private function applyCollectionTerms(array $monthly, array $terms): array
    {
        $collected   = array_fill(0, self::MONTHS, 0.0);
        $type        = $terms['term_type'] ?? 'cash';
        $customSplit = $terms['custom_split'] ?? $terms['custom_splits'] ?? [];
        $maxM        = self::MONTHS - 1;

        if (in_array($type, ['quarterly', 'semi_annually', 'annually'])) {
            $periodSize = match ($type) {
                'quarterly'     => 3,
                'semi_annually' => 6,
                'annually'      => 12,
            };
            for ($m = 0; $m < self::MONTHS; $m++) {
                if ($monthly[$m] == 0) continue;
                $periodStart = (int) floor($m / $periodSize) * $periodSize;
                $collected[$periodStart] += $monthly[$m];
            }
            return $collected;
        }

        for ($m = 0; $m < self::MONTHS; $m++) {
            $due = $monthly[$m];
            if ($due == 0) continue;

            switch ($type) {
                case 'monthly':
                case 'cash':
                    $collected[$m] += $due;
                    break;
                case 'net30': $collected[min($m + 1, $maxM)] += $due; break;
                case 'net60': $collected[min($m + 2, $maxM)] += $due; break;
                case 'net90': $collected[min($m + 3, $maxM)] += $due; break;
                case 'custom':
                    foreach ($customSplit as $split) {
                        $offset  = (int) round(($split['days'] ?? $split['month_offset'] ?? 0) / 30);
                        $pct     = (float) ($split['pct'] ?? 0);
                        $targetM = min($m + $offset, $maxM);
                        if ($pct > 0) $collected[$targetM] += round($due * $pct / 100, 2);
                    }
                    break;
                default:
                    $collected[$m] += $due;
            }
        }

        return $collected;
    }
}