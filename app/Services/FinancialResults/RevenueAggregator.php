<?php

namespace App\Services\FinancialResults;

use App\Models\FinancialAnnualPlan;
use App\Models\PlanActual;
use App\Models\PlanMasterForecast;
use App\Models\PlanQ1Forecast;
use App\Models\PlanQ2Forecast;
use App\Models\PlanQ3Forecast;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * RevenueAggregator
 *
 * Reads the active forecast table for a plan and returns:
 *
 *  by_customer:
 *    revenue_tree[service_item_id] = [
 *      'name'      => 'Financial Consulting',
 *      'monthly'   => [0..11],   ← sum of all customers under this service
 *      'annual'    => float,
 *      'customers' => [
 *         ['id'=>1, 'name'=>'Vodafone',  'monthly'=>[0..11], 'annual'=>float],
 *         ['id'=>0, 'name'=>'New Cust 1','monthly'=>[0..11], 'annual'=>float],
 *      ]
 *    ]
 *
 *  by_service:
 *    revenue_tree[service_item_id] = [
 *      'name'    => 'IT Support',
 *      'monthly' => [0..11],
 *      'annual'  => float,
 *    ]
 *
 *  totals:
 *    gross_revenue[0..11], vat[0..11], wht[0..11], net_revenue[0..11]
 *    annual_gross, annual_vat, annual_wht, annual_net
 */
class RevenueAggregator
{
    private FinancialAnnualPlan $plan;
    private FinancialAnnualPlan $masterPlan; // root master — actuals always stored here
    private string $stage;
    private array $lockedMonths;  // 0-based month indices to read from plan_actuals

    public function __construct(FinancialAnnualPlan $plan, ?FinancialAnnualPlan $masterPlan = null)
    {
        $this->plan        = $plan;
        $this->masterPlan  = $masterPlan ?? $plan; // fallback: same plan (master case)
        $this->stage       = $this->resolveStage();
        $this->lockedMonths = match ($this->stage) {
            'q1'    => range(0, 2),
            'q2'    => range(0, 5),
            'q3'    => range(0, 8),
            default => [],
        };
    }

    // ─────────────────────────────────────────────────────────────────
    //  PUBLIC ENTRY POINT
    // ─────────────────────────────────────────────────────────────────
    public function build(): array
    {
        $model = $this->forecastModel();
        $rows  = $model::where('plan_id', $this->plan->id)->get();

        // For Modified Plans: pre-load actuals for locked months.
        // CRITICAL: actuals are ALWAYS stored against the ROOT MASTER plan ID,
        // never against the modified plan ID. Use $this->masterPlan->id here.
        $actualsMap = [];
        if (!empty($this->lockedMonths)) {
            $actuals = PlanActual::where('plan_id', $this->masterPlan->id)
                ->whereIn('month', array_map(fn($m) => $m + 1, $this->lockedMonths))
                ->where(function ($q) {
                    $q->whereNotNull('customer_id')
                      ->orWhereNotNull('service_item_id');
                })
                ->get();

            foreach ($actuals as $a) {
                if ($a->is_new_customer) {
                    $key = "new_{$a->new_customer_slot}_s_{$a->service_item_id}";
                } elseif ($a->customer_id) {
                    $key = "c_{$a->customer_id}_s_{$a->service_item_id}";
                } else {
                    $key = "si_{$a->service_item_id}";
                }
                $actualsMap[$key][$a->month - 1] = (float) $a->value;
            }
        }

        if ($this->plan->plan_basis === 'by_customer') {
            return $this->buildByCustomer($rows, $actualsMap);
        }

        return $this->buildByService($rows, $actualsMap);
    }

    // ─────────────────────────────────────────────────────────────────
    //  BY CUSTOMER  —  Service Item (father) → Customers (sons)
    // ─────────────────────────────────────────────────────────────────
    private function buildByCustomer($rows, array $actualsMap = []): array
    {
        // Pre-load names
        $serviceItemIds = $rows->pluck('service_item_id')->filter()->unique()->values();
        $customerIds    = $rows->pluck('customer_id')->filter()->unique()->values();

        $serviceNames = DB::table('service_items')
            ->whereIn('id', $serviceItemIds)
            ->pluck('item_name', 'id');

        $customerNames = DB::table('customers')
            ->whereIn('id', $customerIds)
            ->pluck('customer_name', 'id');

        $tree         = [];
        $grossRevenue = array_fill(0, 12, 0.0);
        $vatTotal     = array_fill(0, 12, 0.0);
        $whtTotal     = array_fill(0, 12, 0.0);

        foreach ($rows as $row) {
            $sid     = $row->service_item_id;
            $monthly = $this->extractMonthly($row);
            $vatPct  = (float) ($row->vat_pct ?? 0);
            $whtPct  = (float) ($row->withholding_pct ?? 0);

            // Customer label
            if ($row->is_new_customer) {
                $custLabel = 'New Customer ' . ($row->new_customer_slot ?: '?');
                $custKey   = 'new_' . ($row->new_customer_slot ?: 0);
            } else {
                $custLabel = $customerNames[$row->customer_id] ?? 'Customer #' . $row->customer_id;
                $custKey   = 'c_' . $row->customer_id;
            }

            // Initialise service item bucket
            if (!isset($tree[$sid])) {
                $tree[$sid] = [
                    'id'        => $sid,
                    'name'      => $serviceNames[$sid] ?? 'Service #' . $sid,
                    'monthly'   => array_fill(0, 12, 0.0),
                    'annual'    => 0.0,
                    'customers' => [],
                ];
            }

            // Initialise customer bucket under this service
            if (!isset($tree[$sid]['customers'][$custKey])) {
                $tree[$sid]['customers'][$custKey] = [
                    'id'      => $row->is_new_customer ? null : $row->customer_id,
                    'name'    => $custLabel,
                    'monthly' => array_fill(0, 12, 0.0),
                    'annual'  => 0.0,
                    'vat_pct' => $vatPct,
                    'wht_pct' => $whtPct,
                ];
            }

            // Accumulate monthly values — use actuals for locked months
            for ($m = 0; $m < 12; $m++) {
                if (in_array($m, $this->lockedMonths)) {
                    // Determine the actuals key for this row
                    if ($row->is_new_customer) {
                        $aKey = "new_{$row->new_customer_slot}_s_{$sid}";
                    } elseif ($row->customer_id) {
                        $aKey = "c_{$row->customer_id}_s_{$sid}";
                    } else {
                        $aKey = "si_{$sid}";
                    }
                    $rev = (float) ($actualsMap[$aKey][$m] ?? 0.0);
                } else {
                    $rev = $monthly[$m];
                }

                $tree[$sid]['monthly'][$m]                        += $rev;
                $tree[$sid]['customers'][$custKey]['monthly'][$m] += $rev;

                $grossRevenue[$m] += $rev;
                $vatTotal[$m]     += round($rev * $vatPct / 100, 4);
                $whtTotal[$m]     += round($rev * $whtPct / 100, 4);
            }
        }

        // Compute annual totals
        foreach ($tree as $sid => $svc) {
            $tree[$sid]['annual'] = array_sum($svc['monthly']);
            foreach ($tree[$sid]['customers'] as $ck => $cust) {
                $tree[$sid]['customers'][$ck]['annual'] = array_sum($cust['monthly']);
            }
            // Re-index customers to sequential array for Vue
            $tree[$sid]['customers'] = array_values($tree[$sid]['customers']);
        }

        // Re-index tree to sequential array
        $tree = array_values($tree);

        return $this->wrapOutput($tree, $grossRevenue, $vatTotal, $whtTotal);
    }

    // ─────────────────────────────────────────────────────────────────
    //  BY SERVICE  —  flat service item list
    // ─────────────────────────────────────────────────────────────────
    private function buildByService($rows, array $actualsMap = []): array
    {
        $serviceItemIds = $rows->pluck('service_item_id')->filter()->unique()->values();
        $serviceNames   = DB::table('service_items')
            ->whereIn('id', $serviceItemIds)
            ->pluck('item_name', 'id');

        $tree         = [];
        $grossRevenue = array_fill(0, 12, 0.0);
        $vatTotal     = array_fill(0, 12, 0.0);
        $whtTotal     = array_fill(0, 12, 0.0);

        foreach ($rows as $row) {
            $sid     = $row->service_item_id;
            $monthly = $this->extractMonthly($row);
            $vatPct  = (float) ($row->vat_pct ?? 0);
            $whtPct  = (float) ($row->withholding_pct ?? 0);

            if (!isset($tree[$sid])) {
                $tree[$sid] = [
                    'id'      => $sid,
                    'name'    => $serviceNames[$sid] ?? 'Service #' . $sid,
                    'monthly' => array_fill(0, 12, 0.0),
                    'annual'  => 0.0,
                    'vat_pct' => $vatPct,
                    'wht_pct' => $whtPct,
                ];
            }

            for ($m = 0; $m < 12; $m++) {
                if (in_array($m, $this->lockedMonths)) {
                    $aKey = "si_{$sid}";
                    $rev  = (float) ($actualsMap[$aKey][$m] ?? 0.0);
                } else {
                    $rev = $monthly[$m];
                }
                $tree[$sid]['monthly'][$m] += $rev;
                $grossRevenue[$m]          += $rev;
                $vatTotal[$m]              += round($rev * $vatPct / 100, 4);
                $whtTotal[$m]              += round($rev * $whtPct / 100, 4);
            }
        }

        foreach ($tree as $sid => $svc) {
            $tree[$sid]['annual'] = array_sum($svc['monthly']);
        }

        $tree = array_values($tree);

        return $this->wrapOutput($tree, $grossRevenue, $vatTotal, $whtTotal);
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────
    private function wrapOutput(array $tree, array $gross, array $vat, array $wht): array
    {
        // Net Revenue = Gross Revenue — full stop.
        //
        // VAT  → collected on behalf of the tax authority. Memo line only.
        //         Balance Sheet: VAT Payable liability.
        //
        // WHT  → client withholds and remits to tax authority on your behalf.
        //         This is a tax PRE-PAYMENT, not a revenue deduction.
        //         It reduces CASH RECEIVED (handled in CashCollectionsBuilder)
        //         and sits on the Balance Sheet as a Deferred Tax Asset.
        //         It has NO place on the Income Statement.
        //
        // Neither VAT nor WHT adjusts the revenue figure on the P&L.
        $net = $gross; // Net Revenue = Gross Revenue

        return [
            'revenue_tree'  => $tree,
            'gross_revenue' => $gross,
            'vat'           => $vat,   // memo — shown on P&L for info only
            'wht'           => $wht,   // memo — shown on P&L for info only
            'net_revenue'   => $net,
            'annual_gross'  => array_sum($gross),
            'annual_vat'    => array_sum($vat),
            'annual_wht'    => array_sum($wht),
            'annual_net'    => array_sum($net),
        ];
    }

    private function extractMonthly(object $row): array
    {
        $vals = [];
        for ($m = 1; $m <= 12; $m++) {
            $vals[] = (float) ($row->{"month{$m}"} ?? 0);
        }
        return $vals;
    }

    private function resolveStage(): string
    {
        if (PlanQ3Forecast::where('plan_id', $this->plan->id)->exists()) return 'q3';
        if (PlanQ2Forecast::where('plan_id', $this->plan->id)->exists()) return 'q2';
        if (PlanQ1Forecast::where('plan_id', $this->plan->id)->exists()) return 'q1';
        return 'master';
    }

    private function forecastModel(): string
    {
        return match ($this->stage) {
            'q1'    => PlanQ1Forecast::class,
            'q2'    => PlanQ2Forecast::class,
            'q3'    => PlanQ3Forecast::class,
            default => PlanMasterForecast::class,
        };
    }

    public function getStage(): string
    {
        return $this->stage;
    }
}