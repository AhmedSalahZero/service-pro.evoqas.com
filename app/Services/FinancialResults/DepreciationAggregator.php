<?php

namespace App\Services\FinancialResults;

use App\Models\FinancialAnnualPlan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * DepreciationAggregator
 *
 * Reads persisted results from plan_fixed_asset_calculations (written by
 * FixedAssetPlanService when the user clicks Calculate on the Fixed Assets pages).
 *
 * Also reads plan_opening_balances.fixed_assets[] to layer in depreciation
 * on assets that existed BEFORE the plan year started.
 *
 * Output arrays are all indexed 0–11 (January = 0).
 *
 * FIX (10 April 2026):
 *   OB Fixed Assets now use per-asset gross_amount and accum_dep from the
 *   opening balance form. This allows the Balance Sheet to show:
 *     Gross FA  = ob_gross_fa + cumulative new capex
 *     Accum Dep = ob_accum_dep + cumulative plan-year dep (new + OB)
 *     Net FA    = Gross FA − Accum Dep
 *
 *   Previously, ob_net_fa (a single scalar) was treated as "gross FA",
 *   which meant the accumulated depreciation column was wrong and the
 *   OB asset depreciation was not correctly reducing the Net FA shown
 *   on the Balance Sheet month by month.
 *
 *   New outputs added:
 *     ob_gross_fa   — total gross FA from opening balance (sum of gross_amount per asset)
 *     ob_accum_dep  — total accumulated dep at OB date (sum of accum_dep per asset)
 *     ob_dep[0..11] — monthly depreciation from OB assets only (for P&L sub-line)
 *
 * ┌─────────────────────────────────────────────────────────────────┐
 * │  P&L                                                            │
 * │    depreciation[0..11]       — total monthly dep (new + OB)    │
 * │    ob_dep[0..11]             — OB-asset dep only (sub-line)     │
 * │    annual_depreciation       — float                            │
 * │    loan_interest[0..11]      — FA loan interest expense         │
 * │    annual_loan_interest      — float                            │
 * ├─────────────────────────────────────────────────────────────────┤
 * │  Cash Flow / ODA engine                                         │
 * │    capex_payments[0..11]     — equity cash out for new assets   │
 * │    loan_principal[0..11]     — FA loan principal repayments     │
 * ├─────────────────────────────────────────────────────────────────┤
 * │  Balance Sheet                                                  │
 * │    gross_fa[0..11]           — cumulative gross FA per month    │
 * │    accum_dep[0..11]          — cumulative accumulated dep        │
 * │    net_fa[0..11]             — net book value per month         │
 * │    ob_net_fa                 — opening balance net FA (scalar)  │
 * │    ob_gross_fa               — opening balance gross FA         │
 * │    ob_accum_dep              — opening balance accum dep        │
 * ├─────────────────────────────────────────────────────────────────┤
 * │  Totals & meta                                                  │
 * │    total_capex               — sum of all new asset total_cost  │
 * │    asset_rows[]              — per-asset breakdown              │
 * │    has_data                  — bool                             │
 * └─────────────────────────────────────────────────────────────────┘
 */
class DepreciationAggregator
{
    private FinancialAnnualPlan $plan;

    /** YYYY-MM strings for the 12 plan months */
    private array $planMonths;

    public function __construct(FinancialAnnualPlan $plan)
    {
        $this->plan       = $plan;
        $this->planMonths = $this->buildPlanMonths();
    }

    // ─────────────────────────────────────────────────────────────────
    //  ENTRY POINT
    // ─────────────────────────────────────────────────────────────────
    public function build(): array
    {
        // ── 1. New assets (calculated & persisted by FixedAssetPlanService) ──
        [$newAssets, $assetRows] = $this->readNewAssets();

        // ── 2. Opening Balance existing FA ───────────────────────────
        [$obDep, $obGrossFA, $obAccumDep] = $this->readOpeningBalanceFA();
        $obNetFA = $obGrossFA - $obAccumDep;

        // ── 3. Merge depreciation arrays ─────────────────────────────
        //   Total dep = new-asset dep + OB-asset dep
        $depreciation = array_map(
            fn($a, $b) => round($a + $b, 2),
            $newAssets['depreciation'],
            $obDep
        );

        // ── 4. Build monthly Balance Sheet FA position ────────────────
        //
        //   gross_fa[m]  = ob_gross_fa + cumulative new asset cost up to m
        //
        //   accum_dep[m] = ob_accum_dep + cumulative total dep (new + OB) up to m
        //
        //   net_fa[m]    = gross_fa[m] − accum_dep[m]
        //                = ob_net_fa + cumNewCapex[m] − cumDep[m]
        //
        [$grossFA, $accumDep, $netFA] = $this->buildFABalanceSheet(
            $newAssets['capex_additions'],
            $depreciation,
            $obGrossFA,
            $obAccumDep
        );

        return [
            // P&L
            'depreciation'        => array_map(fn($v) => round($v, 2), $depreciation),
            'ob_dep'              => array_map(fn($v) => round($v, 2), $obDep),
            'annual_depreciation' => round(array_sum($depreciation), 2),
            'loan_interest'       => $newAssets['loan_interest'],
            'loan_interest_paid'  => $newAssets['loan_interest_paid'],     // cash
            'fa_interest_payable' => $newAssets['fa_interest_payable'],    // accrued, not yet paid (balance sheet)
            'annual_loan_interest'=> round(array_sum($newAssets['loan_interest']), 2),

            // Cash Flow
            'capex_payments'      => $newAssets['capex_payments'],
            'fa_supplier_payment' => $newAssets['fa_supplier_payment'],
            'fa_loan_drawn'       => $newAssets['fa_loan_drawn'],
            'loan_principal'      => $newAssets['loan_principal'],

            // Balance Sheet
            'fa_payable'          => $newAssets['fa_payable'],   // unpaid asset instalments owed to suppliers
            'gross_fa'            => array_map(fn($v) => round($v, 2), $grossFA),
            'accum_dep'           => array_map(fn($v) => round($v, 2), $accumDep),
            'net_fa'              => array_map(fn($v) => round($v, 2), $netFA),
            'ob_net_fa'           => round($obNetFA, 2),
            'ob_gross_fa'         => round($obGrossFA, 2),
            'ob_accum_dep'        => round($obAccumDep, 2),

            // Totals & meta
            'total_capex'         => $newAssets['total_capex'],
            'asset_rows'          => $assetRows,
            'has_data'            => $newAssets['has_data'] || $obNetFA > 0,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  SOURCE 1 — New assets from plan_fixed_asset_calculations
    // ─────────────────────────────────────────────────────────────────
    private function readNewAssets(): array
    {
        $calcs = DB::table('plan_fixed_asset_calculations as c')
            ->join('plan_fixed_asset_rows as r', 'r.id', '=', 'c.asset_row_id')
            ->where('c.plan_id', $this->plan->id)
            ->select(
                'c.*',
                'r.asset_name',
                'r.total_cost',
                'r.asset_type',
                'r.depreciation_years',
                'r.start_date',
                'r.debt_pct',
                'r.equity_pct'
            )
            ->get();

        $depreciation      = array_fill(0, 12, 0.0);
        $capexPayments     = array_fill(0, 12, 0.0);
        $faSupplierPayment = array_fill(0, 12, 0.0);
        $faLoanDrawn       = array_fill(0, 12, 0.0);
        $capexAdditions    = array_fill(0, 12, 0.0);
        $loanPrincipal     = array_fill(0, 12, 0.0);
        $loanInterest      = array_fill(0, 12, 0.0);   // interest EXPENSE (P&L)
        $loanInterestPaid  = array_fill(0, 12, 0.0);   // interest PAID (cash)
        $faPayable         = array_fill(0, 12, 0.0);   // owed to the supplier (ZSP-017)
        $totalCapex        = 0.0;
        $assetRows         = [];

        foreach ($calcs as $row) {
            $totalCost  = (float) $row->total_cost;
            $debtPct    = (float) ($row->debt_pct ?? 0);
            $totalCapex += $totalCost;
            $assetDep   = array_fill(0, 12, 0.0);
            // Interest expense per month; older rows (no accrual stored) expensed what they paid.
            $accrued = is_string($row->loan_interest_accrued ?? null) ? json_decode($row->loan_interest_accrued, true) : null;

            $loanDrawAmount = round($totalCost * $debtPct / 100, 4);
            $startIdx = array_search($row->start_date, $this->planMonths);

            if ($startIdx !== false && $loanDrawAmount > 0) {
                $faLoanDrawn[$startIdx] += $loanDrawAmount;
            }

            for ($m = 1; $m <= 12; $m++) {
                $mi   = $m - 1;
                $dep  = (float) ($row->{"dep_m{$m}"}            ?? 0);
                $pay  = (float) ($row->{"pay_m{$m}"}            ?? 0);
                $prin = (float) ($row->{"loan_principal_m{$m}"} ?? 0);
                $int  = (float) ($row->{"loan_interest_m{$m}"}  ?? 0);

                $depreciation[$mi]  += $dep;
                $capexPayments[$mi] += $pay;
                $loanPrincipal[$mi] += $prin;
                $loanInterestPaid[$mi] += $int;
                $loanInterest[$mi]     += is_array($accrued) ? (float) ($accrued[$mi] ?? 0) : $int;
                $assetDep[$mi]       = $dep;

                $loanDrawThisMonth = ($mi === $startIdx) ? $loanDrawAmount : 0.0;
                $faSupplierPayment[$mi] += $pay + $loanDrawThisMonth;
            }

            if ($startIdx !== false) {
                $capexAdditions[$startIdx] += $totalCost;

                // ── Unpaid part owed to the supplier (ZSP-017) ────────
                // The asset is booked at full cost in its start month. The bank pays
                // its share through the loan; the company pays its equity share
                // according to the payment term (instalments, tranches...).
                // What has not been paid yet is a liability, so the balance sheet
                // still balances while instalments are running.
                $equityDue = $totalCost * (float) ($row->equity_pct ?? 0) / 100;
                $cumPaid   = 0.0;
                for ($mi = 0; $mi < 12; $mi++) {
                    $cumPaid += (float) ($row->{'pay_m' . ($mi + 1)} ?? 0);
                    if ($mi < $startIdx) continue;
                    $owed = round($equityDue - $cumPaid, 2);
                    if ($owed > 0.005) {
                        $faPayable[$mi] += $owed;
                    }
                }
            }

            $assetRows[] = [
                'name'               => $row->asset_name,
                'asset_type'         => $row->asset_type,
                'total_cost'         => $totalCost,
                'depreciation_years' => (int)   $row->depreciation_years,
                'monthly_dep'        => array_map(fn($v) => round($v, 2), $assetDep),
                'annual_dep'         => (float) ($row->total_depreciation ?? array_sum($assetDep)),
            ];
        }

        return [
            [
                'depreciation'        => $depreciation,
                'capex_payments'      => array_map(fn($v) => round($v, 2), $capexPayments),
                'fa_supplier_payment' => array_map(fn($v) => round($v, 2), $faSupplierPayment),
                'fa_loan_drawn'       => array_map(fn($v) => round($v, 2), $faLoanDrawn),
                'capex_additions'     => $capexAdditions,
                'fa_payable'          => array_map(fn($v) => round($v, 2), $faPayable),
                'loan_principal'      => array_map(fn($v) => round($v, 2), $loanPrincipal),
                'loan_interest'       => array_map(fn($v) => round($v, 2), $loanInterest),
                'loan_interest_paid'  => array_map(fn($v) => round($v, 2), $loanInterestPaid),
                'fa_interest_payable' => (function () use ($loanInterest, $loanInterestPaid) {
                    $cum = 0.0; $out = [];
                    for ($i = 0; $i < 12; $i++) { $cum += $loanInterest[$i] - $loanInterestPaid[$i]; $out[$i] = round($cum, 2); }
                    return $out;
                })(),
                'total_capex'         => round($totalCapex, 2),
                'has_data'            => $calcs->isNotEmpty(),
            ],
            $assetRows,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  SOURCE 2 — Opening Balance existing FA
    //
    //  Reads plan_opening_balances.fixed_assets JSON.
    //  Each asset entry has:
    //    - gross_amount         float  — original cost
    //    - accum_dep            float  — accumulated dep at OB date
    //    - monthly_dep_amount   float  — monthly charge going forward
    //    - dep_months_remaining int    — remaining useful life in months
    //
    //  Returns:
    //    [0] dep[0..11]   — monthly dep charges from OB assets this plan year
    //    [1] obGrossFA    — total gross FA from OB (sum of gross_amount)
    //    [2] obAccumDep   — total accum dep at OB date (sum of accum_dep)
    // ─────────────────────────────────────────────────────────────────
    private function readOpeningBalanceFA(): array
    {
        $dep       = array_fill(0, 12, 0.0);
        $obGrossFA = 0.0;
        $obAccumDep = 0.0;

        // F17: read the MASTER plan's opening balance. A Modified plan has none
        // of its own, so existing fixed assets lost their depreciation there.
        $ob = DB::table('plan_opening_balances')
            ->where('plan_id', $this->masterPlanId())
            ->first();

        if (! $ob) return [$dep, 0.0, 0.0];

        $fixedAssets = $this->decodeJson($ob->fixed_assets, []);

        foreach ($fixedAssets as $fa) {
            $grossAmount  = (float) ($fa['gross_amount']         ?? $fa['net_book_value'] ?? 0);
            $accumDep     = (float) ($fa['accum_dep']            ?? 0);
            $monthlyDep   = (float) ($fa['monthly_dep_amount']   ?? $fa['monthly_dep'] ?? 0);
            $remainingMos = (int)   ($fa['dep_months_remaining'] ?? 0);

            // Accumulate OB totals for Balance Sheet starting position
            $obGrossFA  += $grossAmount;
            $obAccumDep += $accumDep;

            // Apply monthly dep for up to remainingMos months starting month 0
            if ($monthlyDep > 0 && $remainingMos > 0) {
                $limit = min($remainingMos, 12);
                for ($mi = 0; $mi < $limit; $mi++) {
                    $dep[$mi] += $monthlyDep;
                }
            }
        }

        return [$dep, $obGrossFA, $obAccumDep];
    }

    // ─────────────────────────────────────────────────────────────────
    //  Build monthly Balance Sheet FA position
    //
    //  gross_fa[m]  = ob_gross_fa + cumulative new capex up to m
    //  accum_dep[m] = ob_accum_dep + cumulative total dep (new + OB) up to m
    //  net_fa[m]    = gross_fa[m] − accum_dep[m]
    // ─────────────────────────────────────────────────────────────────
    private function buildFABalanceSheet(
        array $capexAdditions,
        array $depreciation,
        float $obGrossFA,
        float $obAccumDep
    ): array {
        $grossFA  = array_fill(0, 12, 0.0);
        $accumDep = array_fill(0, 12, 0.0);
        $netFA    = array_fill(0, 12, 0.0);

        $cumCapex = 0.0;
        $cumDep   = 0.0;

        for ($mi = 0; $mi < 12; $mi++) {
            $cumCapex += $capexAdditions[$mi];
            $cumDep   += $depreciation[$mi];

            $grossFA[$mi]  = $obGrossFA + $cumCapex;
            $accumDep[$mi] = $obAccumDep + $cumDep;
            $netFA[$mi]    = $grossFA[$mi] - $accumDep[$mi];
        }

        return [$grossFA, $accumDep, $netFA];
    }

    // ─────────────────────────────────────────────────────────────────
    //  Build 12 YYYY-MM strings for the plan year
    // ─────────────────────────────────────────────────────────────────
    private function buildPlanMonths(): array
    {
        $start  = $this->plan->start_date
            ? Carbon::parse($this->plan->start_date)->startOfMonth()
            : Carbon::create((int) $this->plan->plan_year, 1, 1)->startOfMonth();

        $months = [];
        for ($m = 0; $m < 12; $m++) {
            $months[] = $start->copy()->addMonths($m)->format('Y-m');
        }
        return $months;
    }

    private function decodeJson($value, $default = []): array
    {
        if (is_array($value)) return $value;
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : $default;
        }
        return $default;
    }

    /**
     * The Opening Balance is saved on the MASTER plan only. A Modified plan
     * must read the master's, so walk up parent_plan_id to the root.
     */
    private function masterPlanId(): int
    {
        $current = $this->plan;
        while ($current->parent_plan_id !== null) {
            $parent = \App\Models\FinancialAnnualPlan::find($current->parent_plan_id);
            if (! $parent) {
                break;
            }
            $current = $parent;
        }
        return (int) $current->id;
    }
}
