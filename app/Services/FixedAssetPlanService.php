<?php

namespace App\Services;

use Carbon\Carbon;
use App\Models\FinancialAnnualPlan;
use Illuminate\Support\Facades\DB;

/**
 * FixedAssetPlanService
 *
 * Calculates 12-month depreciation, cash payment, and loan schedules
 * for plan_fixed_asset_rows and persists results to plan_fixed_asset_calculations.
 *
 * Called by FixedAssetsController::calculate()
 * Read by Financial Results engine.
 */
class FixedAssetPlanService
{
    // ─────────────────────────────────────────────────────────────────
    //  ENTRY POINT — calculate & persist all rows for a plan + type
    // ─────────────────────────────────────────────────────────────────
    public function calculateAndPersist(FinancialAnnualPlan $plan, string $assetType): array
    {
        // Build the 12 YYYY-MM strings for the plan year
        $studyMonths = $this->buildMonths($plan);

        $rows = DB::table('plan_fixed_asset_rows')
            ->where('plan_id', $plan->id)
            ->where('asset_type', $assetType)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $summary = [
            'total_capex'        => 0,
            'total_depreciation' => 0,
            'rows_calculated'    => 0,
        ];

        foreach ($rows as $row) {
            $calc = $this->calculateRow($row, $studyMonths);
            $this->persistCalc($plan->id, $row->id, $calc, $studyMonths);

            $summary['total_capex']        += $row->total_cost;
            $summary['total_depreciation'] += $calc['annual_dep'];
            $summary['rows_calculated']++;
        }

        return $summary;
    }

    // ─────────────────────────────────────────────────────────────────
    //  CALCULATE ONE ROW — returns arrays indexed 0-11
    // ─────────────────────────────────────────────────────────────────
    public function calculateRow(object $row, array $studyMonths): array
    {
        $cost          = (float) $row->total_cost;
        $depYears      = (int)   $row->depreciation_years;
        $usefulLifeMos = $depYears * 12;
        $startYm       = $row->start_date; // YYYY-MM
        $equityPct     = (float) $row->equity_pct / 100;
        $debtPct       = (float) $row->debt_pct   / 100;
        $interestPct   = (float) $row->interest_pct;
        $tenorMos      = (int)   $row->tenor_months;
        $graceMos      = (int)   $row->grace_months;
        $debtAmount    = $cost * $debtPct;

        $dep           = array_fill(0, 12, 0.0);
        $pay           = array_fill(0, 12, 0.0);   // equity cash payment
        $loanPrincipal = array_fill(0, 12, 0.0);
        $loanInterest  = array_fill(0, 12, 0.0);   // interest PAID in cash
        $loanAccrued   = array_fill(0, 12, 0.0);   // interest EXPENSE (P&L) - differs from cash for quarterly / semi-annual
        $interval      = in_array($row->installment_interval ?? 'monthly', ['monthly', 'quarterly', 'semi_annual'], true)
            ? ($row->installment_interval ?? 'monthly') : 'monthly';

        if ($cost <= 0) {
            return $this->emptyResult();
        }

        // ── Depreciation ──────────────────────────────────────────────
        if ($usefulLifeMos > 0) {
            $monthlyDep = $cost / $usefulLifeMos;
            $depStart   = Carbon::parse($startYm . '-01')->startOfMonth();

            foreach ($studyMonths as $mi => $ym) {
                $ymDate           = Carbon::parse($ym . '-01')->startOfMonth();
                if ($ymDate < $depStart) continue;
                $elapsed = $depStart->diffInMonths($ymDate) + 1;
                if ($elapsed > $usefulLifeMos) continue;
                $dep[$mi] = round($monthlyDep, 4);
            }
        }

        // ── Payment Schedule → equity cash outflow ─────────────────
        $paySchedule = $this->buildPaymentSchedule($cost, $row, $studyMonths);
        foreach ($paySchedule as $mi => $amount) {
            $pay[$mi] = round($amount * $equityPct, 4);
        }

        // ── Loan / Debt Schedule ───────────────────────────────────
        // Uses the SAME engine as the Loan Calculator, fixed to:
        //   schedule type  = grace_no_cap (interest paid, principal deferred during grace)
        //   payment timing = end of period; installments monthly / quarterly / semi-annual (per asset)
        // Quarterly and semi-annual loans accrue interest every month (P&L) and pay it with the installment (cash).
        // Interest = actual days / 360 on the real balance; the loan is drawn on the 1st of the start month.
        // Tenor = months of repayment AFTER the grace months, so engine term = tenor + grace.
        if ($debtAmount > 0 && $tenorMos > 0) {
            $drawYm = in_array($startYm, $studyMonths, true) ? $startYm : $studyMonths[0];

            $loan = LoanEngine::generate([
                'principal'            => $debtAmount,
                'annual_rate'          => $interestPct / 100,
                'term_months'          => min(360, $tenorMos + max(0, $graceMos)),
                'disbursement_date'    => $drawYm . '-01',
                'payment_timing'       => 'end',
                'installment_interval' => $interval,
                'schedule_type'        => 'grace_no_cap',
                'grace_months'         => max(0, $graceMos),
            ]);

            foreach ($loan['schedule'] as $lr) {
                if (! in_array($lr['row_type'] ?? '', ['payment', 'accrual'], true)) {
                    continue;
                }
                $mi = array_search(substr((string) $lr['date'], 0, 7), $studyMonths, true);
                if ($mi === false) {
                    continue; // outside the plan year
                }
                $paid = (float) $lr['interest_payment'] > 0 ? (float) $lr['interest_payment'] : (float) $lr['interest'];
                $loanPrincipal[$mi] += round((float) $lr['principal'], 4);
                $loanInterest[$mi]  += round($paid, 4);
                $loanAccrued[$mi]   += round((float) $lr['monthly_interest'], 4);
            }
        }

        return [
            'dep'            => $dep,
            'pay'            => $pay,
            'loan_principal' => $loanPrincipal,
            'loan_interest'  => $loanInterest,
            'loan_interest_accrued' => $loanAccrued,
            'annual_dep'     => array_sum($dep),
            'annual_pay'     => array_sum($pay),
            'annual_lp'      => array_sum($loanPrincipal),
            'annual_li'      => array_sum($loanInterest),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  PERSIST CALC ROW  (upsert on asset_row_id)
    // ─────────────────────────────────────────────────────────────────
    private function persistCalc(int $planId, int $rowId, array $calc, array $studyMonths): void
    {
        $data = ['plan_id' => $planId, 'asset_row_id' => $rowId];

        for ($i = 1; $i <= 12; $i++) {
            $mi = $i - 1;
            $data["dep_m{$i}"]            = $calc['dep'][$mi]            ?? 0;
            $data["pay_m{$i}"]            = $calc['pay'][$mi]            ?? 0;
            $data["loan_principal_m{$i}"] = $calc['loan_principal'][$mi] ?? 0;
            $data["loan_interest_m{$i}"]  = $calc['loan_interest'][$mi]  ?? 0;
        }

        $data['total_capex']          = 0; // set on row level
        $data['total_depreciation']   = $calc['annual_dep'];
        $data['total_equity_payment'] = $calc['annual_pay'];
        $data['total_loan_principal'] = $calc['annual_lp'];
        $data['total_loan_interest']  = $calc['annual_li'];
        $data['loan_interest_accrued'] = json_encode(array_map(fn ($v) => round($v, 4), $calc['loan_interest_accrued'] ?? array_fill(0, 12, 0)));
        $data['updated_at']           = now();

        $existing = DB::table('plan_fixed_asset_calculations')->where('asset_row_id', $rowId)->first();

        if ($existing) {
            DB::table('plan_fixed_asset_calculations')
                ->where('asset_row_id', $rowId)
                ->update($data);
        } else {
            $data['created_at'] = now();
            DB::table('plan_fixed_asset_calculations')->insert($data);
        }
    }

    // ─────────────────────────────────────────────────────────────────
    //  PAYMENT SCHEDULE — returns array[month_index => amount]
    // ─────────────────────────────────────────────────────────────────
    private function buildPaymentSchedule(float $cost, object $row, array $studyMonths): array
    {
        $startYm     = $row->start_date;
        $paymentTerm = $row->payment_term ?? 'cash';
        $schedule    = array_fill(0, 12, 0.0);
        $startIdx    = array_search($startYm, $studyMonths);
        if ($startIdx === false) $startIdx = 0;

        if ($paymentTerm === 'cash') {
            $schedule[$startIdx] = $cost;
            return $schedule;
        }

        if ($paymentTerm === 'installment') {
            $cfg        = is_string($row->installment_config)
                ? json_decode($row->installment_config, true) ?? []
                : (array) ($row->installment_config ?? []);
            $resvPct    = (float) ($cfg['reservation_pct'] ?? 0) / 100;
            $contrPct   = (float) ($cfg['contractual_pct'] ?? 0) / 100;
            $afterMos   = (int)   ($cfg['after_months']    ?? 0);
            $gracePd    = (int)   ($cfg['grace_period']    ?? 0);
            $count      = max(1,  (int) ($cfg['count']     ?? 1));
            $interval   = $cfg['interval'] ?? 'monthly';
            $remainPct  = max(0.0, 1.0 - $resvPct - $contrPct);

            $intervalMos = match ($interval) {
                'quarterly'   => 3,
                'semi-annual' => 6,
                'annual'      => 12,
                default       => 1,
            };

            if ($resvPct > 0) {
                $idx = $startIdx;
                if ($idx <= 11) {
                    $schedule[$idx] += $cost * $resvPct;
                }
            }
            if ($contrPct > 0) {
                $idx = $startIdx + $afterMos;
                if ($idx <= 11) {
                    $schedule[$idx] += $cost * $contrPct;
                }
            }
            if ($remainPct > 0 && $count > 0) {
                $instalment   = ($cost * $remainPct) / $count;
                $firstInstIdx = $startIdx + $afterMos + $gracePd + $intervalMos;
                for ($i = 0; $i < $count; $i++) {
                    // ZSP-013: parts that fall after December are not paid in this plan year
                    // (they stay as a supplier liability on the balance sheet).
                    $idx = $firstInstIdx + $i * $intervalMos;
                    if ($idx > 11) {
                        break;
                    }
                    $schedule[$idx] += $instalment;
                }
            }
            return $schedule;
        }

        if ($paymentTerm === 'customize') {
            $customPayment = is_string($row->custom_payment)
                ? json_decode($row->custom_payment, true) ?? []
                : (array) ($row->custom_payment ?? []);
            $tranches = $customPayment['tranches'] ?? [];

            foreach ($tranches as $t) {
                $pct  = (float) ($t['rate'] ?? 0) / 100;
                $days = (int)   ($t['days'] ?? 0);
                if ($pct <= 0) continue;
                $offsetMos = (int) floor($days / 30);
                $idx       = $startIdx + $offsetMos;
                if ($idx > 11) {
                    continue; // ZSP-013: due after December - not paid in this plan year
                }
                $schedule[$idx] += $cost * $pct;
            }
            return $schedule;
        }

        return $schedule;
    }

    // ─────────────────────────────────────────────────────────────────
    //  BUILD 12 YYYY-MM STRINGS from plan's plan_year + start_month
    // ─────────────────────────────────────────────────────────────────
    private function buildMonths(FinancialAnnualPlan $plan): array
    {
        // plan_year = the calendar year the plan covers
        // For now ZAVERO plans are Jan-Dec (fiscal_year_start = 01)
        $year   = (int) $plan->plan_year;
        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[] = sprintf('%04d-%02d', $year, $m);
        }
        return $months;
    }

    // ─────────────────────────────────────────────────────────────────
    private function emptyResult(): array
    {
        $z = array_fill(0, 12, 0.0);
        return ['dep' => $z, 'pay' => $z, 'loan_principal' => $z, 'loan_interest' => $z, 'loan_interest_accrued' => $z,
                'annual_dep' => 0, 'annual_pay' => 0, 'annual_lp' => 0, 'annual_li' => 0];
    }
}
