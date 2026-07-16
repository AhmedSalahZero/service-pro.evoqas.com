<?php

namespace App\Services\BusinessPlan;

use App\Models\BusinessPlan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * BpRevenueAggregator
 *
 * Business Plan version of RevenueAggregator.
 *
 * KEY DIFFERENCES from annual plan:
 *   - Always by_service mode (no by_customer)
 *   - 60 months (5 years × 12) — indexed 0..59
 *   - No stage / locked months / actuals blending
 *   - Reads from bp_service_forecasts table (one row per service item)
 *   - Returns year_totals[0..4] for each service item for easy display
 *
 * Output:
 *   revenue_tree[]          — per service item with monthly[0..59] + year_totals[0..4]
 *   gross_revenue[0..59]    — total gross revenue per month
 *   vat[0..59]              — memo only — never on P&L
 *   wht[0..59]              — memo only — never on P&L
 *   net_revenue[0..59]      — = gross_revenue (net = gross, no deductions above GP line)
 *   annual_gross            — 5-year total
 *   annual_vat / annual_wht / annual_net
 *   year_gross[0..4]        — gross revenue per year (year 0 = year 1, etc.)
 */
class BpRevenueAggregator
{
    private const MONTHS = 60;

    private BusinessPlan $plan;

    public function __construct(BusinessPlan $plan)
    {
        $this->plan = $plan;
    }

    // ─────────────────────────────────────────────────────────────────
    //  PUBLIC ENTRY POINT
    // ─────────────────────────────────────────────────────────────────
    public function build(): array
    {
        $rows = DB::table('bp_service_forecasts')
            ->where('plan_id', $this->plan->id)
            ->get();

        $serviceItemIds = $rows->pluck('service_item_id')->filter()->unique()->values();
        $serviceNames   = DB::table('service_items')
            ->whereIn('id', $serviceItemIds)
            ->pluck('item_name', 'id');

        $tree         = [];
        $grossRevenue = array_fill(0, self::MONTHS, 0.0);
        $vatTotal     = array_fill(0, self::MONTHS, 0.0);
        $whtTotal     = array_fill(0, self::MONTHS, 0.0);

        foreach ($rows as $row) {
            $sid    = $row->service_item_id;
            $vatPct = (float) ($row->vat_pct        ?? 0);
            $whtPct = (float) ($row->withholding_pct ?? 0);

            if (!isset($tree[$sid])) {
                $tree[$sid] = [
                    'id'          => $sid,
                    'name'        => $serviceNames[$sid] ?? 'Service #' . $sid,
                    'monthly'     => array_fill(0, self::MONTHS, 0.0),
                    'year_totals' => array_fill(0, 5, 0.0),
                    'annual'      => 0.0,
                    'vat_pct'     => $vatPct,
                    'wht_pct'     => $whtPct,
                ];
            }

            $monthly = $this->extractMonthly($row);

            for ($m = 0; $m < self::MONTHS; $m++) {
                $rev = $monthly[$m];

                $tree[$sid]['monthly'][$m] += $rev;
                $grossRevenue[$m]          += $rev;
                $vatTotal[$m]              += round($rev * $vatPct / 100, 4);
                $whtTotal[$m]              += round($rev * $whtPct / 100, 4);
            }
        }

        // Compute annual totals and year breakdowns
        foreach ($tree as $sid => $svc) {
            $tree[$sid]['annual'] = array_sum($svc['monthly']);
            for ($y = 0; $y < 5; $y++) {
                $tree[$sid]['year_totals'][$y] = array_sum(
                    array_slice($tree[$sid]['monthly'], $y * 12, 12)
                );
            }
        }

        $tree = array_values($tree);

        // Year totals for gross revenue
        $yearGross = [];
        for ($y = 0; $y < 5; $y++) {
            $yearGross[$y] = round(array_sum(array_slice($grossRevenue, $y * 12, 12)), 2);
        }

        // Net Revenue = Gross Revenue (no P&L deductions for VAT or WHT)
        $net = $grossRevenue;

        return [
            'revenue_tree'  => $tree,
            'gross_revenue' => $grossRevenue,
            'vat'           => $vatTotal,
            'wht'           => $whtTotal,
            'net_revenue'   => $net,
            'annual_gross'  => round(array_sum($grossRevenue), 2),
            'annual_vat'    => round(array_sum($vatTotal), 2),
            'annual_wht'    => round(array_sum($whtTotal), 2),
            'annual_net'    => round(array_sum($net), 2),
            'year_gross'    => $yearGross,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────

    /**
     * Extract 60 monthly revenue values from the forecast row.
     * Columns: month1 … month60
     */
    private function extractMonthly(object $row): array
    {
        $vals = [];
        for ($m = 1; $m <= self::MONTHS; $m++) {
            $vals[] = (float) ($row->{"month{$m}"} ?? 0);
        }
        return $vals;
    }
}