<?php

namespace App\Services\BusinessPlan;

use App\Models\BusinessPlan;
use Carbon\Carbon;

/**
 * BpBalanceSheetBuilder
 *
 * Business Plan version of BalanceSheetBuilder.
 *
 * KEY DIFFERENCES from annual plan:
 *   - 60 months (5 years × 12) — indexed 0..59
 *   - No locked months / actuals blending
 *   - Reads from bp_opening_balances table
 *   - YEAR CHAINING — the most important new concept:
 *       At the end of each year (months 11, 23, 35, 47), the closing
 *       Balance Sheet positions automatically become the opening positions
 *       for the next year. Specifically:
 *         - retained_earnings carries forward (prior year net income moves to retained)
 *         - FA loan balance continues running (no reset)
 *         - ODA balance continues running
 *         - Cumulative WHT receivable, VAT payable, tax positions continue running
 *         - Extra equity injection accumulates across all 60 months
 *       This means no manual "opening balance" input per year — the engine
 *       computes each year's opening from the prior year's closing automatically.
 *
 *   - corporate tax: booked in December of EACH year (month 11, 23, 35, 47, 59)
 *     if that year's EBT > 0. Tax rate read from plan.corporate_tax_rate.
 *     Cash payment: April of following year (month 15, 27, 39, 51 — capped at 59).
 *
 *   - OB-based schedules (NR, NP, AP, Other LT Assets, OB loans, OB Other LT):
 *     month_index in the OB form is 0-based within the 60-month window.
 *     resolveMonthIndex() validates 0..59.
 *
 * Output:
 *   months[]          — 60 monthly BS snapshots (same keys as annual)
 *   opening_balance   — OB summary for display
 *   year_summaries[]  — 5 annual summary rows for easy charting
 */
class BpBalanceSheetBuilder
{
    private const MONTHS     = 60;
    private const YEARS      = 5;

    private BusinessPlan $plan;
    private ?object $ob;
    private array $cashFlow;           // ending_cash[0..59] from ODA engine
    private array $arClosing;          // ar_closing[0..59] from CashCollectionsBuilder
    private array $netFA;              // net_fa[0..59] from BpDepreciationAggregator
    private array $loanPrincipal;      // loan_principal[0..59] — FA loan repayments
    private array $faLoanDrawn;        // fa_loan_drawn[0..59] — new FA loan drawdowns
    private array $netIncome;          // net_income[0..59] from P&L
    private array $odaBalance;         // oda_balance[0..59] from ODA engine
    private array $vatMonthly;         // vat[0..59] — memo, for VAT Payable
    private array $whtDeducted;        // wht_deducted[0..59]
    private array $incomeTax;          // income_tax[0..59] from P&L
    private array $salaryTaxExpense;   // salary_tax_expense[0..59]
    private array $socialInsExpense;   // social_ins_expense[0..59]
    private array $extraEquityInjection; // extra_equity_injection[0..59]
    private array $prepaidLines;
    private array $accrualLines;
    private array $ltInvData;
    private array $rouData;
    private array $leaseData;

    public function __construct(
        BusinessPlan $plan,
        ?object      $ob,
        array        $cashFlow,
        array        $arClosing,
        array        $netFA,
        array        $loanPrincipal,
        array        $netIncome,
        array        $odaBalance,
        array        $vatMonthly           = [],
        array        $whtDeducted          = [],
        array        $incomeTax            = [],
        array        $salaryTaxExpense     = [],
        array        $socialInsExpense     = [],
        array        $extraEquityInjection = [],
        array        $faLoanDrawn          = [],
        array        $prepaidLines         = [],
        array        $accrualLines         = [],
        array        $ltInvData            = [],
        array        $rouData              = [],
        array        $leaseData            = []
    ) {
        $this->plan                 = $plan;
        $this->ob                   = $ob;
        $this->cashFlow             = $cashFlow;
        $this->arClosing            = $arClosing;
        $this->netFA                = $netFA;
        $this->loanPrincipal        = $loanPrincipal;
        $this->faLoanDrawn          = $faLoanDrawn          ?: array_fill(0, self::MONTHS, 0.0);
        $this->netIncome            = $netIncome;
        $this->odaBalance           = $odaBalance;
        $this->vatMonthly           = $vatMonthly           ?: array_fill(0, self::MONTHS, 0.0);
        $this->whtDeducted          = $whtDeducted          ?: array_fill(0, self::MONTHS, 0.0);
        $this->incomeTax            = $incomeTax            ?: array_fill(0, self::MONTHS, 0.0);
        $this->salaryTaxExpense     = $salaryTaxExpense     ?: array_fill(0, self::MONTHS, 0.0);
        $this->socialInsExpense     = $socialInsExpense     ?: array_fill(0, self::MONTHS, 0.0);
        $this->extraEquityInjection = $extraEquityInjection ?: array_fill(0, self::MONTHS, 0.0);
        $this->prepaidLines         = $prepaidLines;
        $this->accrualLines         = $accrualLines;
        $this->ltInvData            = $ltInvData;
        $this->rouData              = $rouData;
        $this->leaseData            = $leaseData;
    }

    public function build(): array
    {
        $ob = $this->ob;

        // ── Opening balance scalars ───────────────────────────────────
        $obNetFA            = (float) ($ob->total_net_fa ?? 0);
        $obCash             = (float) ($ob->cash_bank    ?? 0);
        $obAR               = (float) (json_decode($ob->accounts_receivable ?? '{}', true)['amount'] ?? 0);
        $obFALoan           = $this->sumJsonItems($ob->lt_bank_loans        ?? '[]', 'amount');
        $obODA              = (float) ($ob->oda_amount   ?? 0);
        $obOtherLT          = $this->sumJsonItems($ob->other_lt_liabilities ?? '[]', 'amount');
        $obEquity           = $this->extractEquity($ob);
        $obRetainedEarnings = (float) (json_decode($ob->equity_data ?? '{}', true)['retained_earnings'] ?? 0);

        // ── Notes Receivable ─────────────────────────────────────────
        $obNRData      = json_decode($ob->notes_receivable ?? '{}', true);
        $obNR          = (float) ($obNRData['amount'] ?? 0);
        $obNRMonthly   = $this->resolveScheduleMonthly($obNRData['settlement_schedule'] ?? []);
        $obNRCumColl   = $this->cumulative($obNRMonthly);

        // ── Notes Payable ────────────────────────────────────────────
        $obNPData      = json_decode($ob->notes_payable ?? '{}', true);
        $obNP          = (float) ($obNPData['amount'] ?? 0);
        $obNPMonthly   = $this->resolveScheduleMonthly($obNPData['settlement_schedule'] ?? []);
        $obNPCumPaid   = $this->cumulative($obNPMonthly);

        // ── AP ───────────────────────────────────────────────────────
        $obAPData      = json_decode($ob->accounts_payable ?? '{}', true);
        $obAP          = (float) ($obAPData['amount'] ?? 0);
        $obAPMonthly   = $this->resolveScheduleMonthly($obAPData['settlement_schedule'] ?? []);
        $obAPCumPaid   = $this->cumulative($obAPMonthly);

        // ── Other LT Assets ──────────────────────────────────────────
        $obOtherLtAssets = $this->decodeJson($ob->other_lt_assets ?? null, []);
        $obOtherLtTotal  = 0.0;
        $obOtherLtMly    = array_fill(0, self::MONTHS, 0.0);
        foreach ($obOtherLtAssets as $item) {
            $obOtherLtTotal += (float) ($item['amount'] ?? 0);
            foreach ($item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0) $obOtherLtMly[$mi] += (float) ($entry['amount'] ?? 0);
            }
        }
        $obOtherLtCum = $this->cumulative($obOtherLtMly);

        // ── Other Debtors / Creditors ─────────────────────────────────
        $obOtherDebtorItems   = $this->decodeJson($ob->other_debtors  ?? null, []);
        $obOtherCreditorItems = $this->decodeJson($ob->other_creditors ?? null, []);

        $obDebtorSettled   = [];
        $obCreditorSettled = [];
        foreach ($obOtherDebtorItems as $idx => $item) {
            $settled = array_fill(0, self::MONTHS, 0.0);
            foreach ($item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0) $settled[$mi] += (float) ($entry['amount'] ?? 0);
            }
            $obDebtorSettled[$idx] = $settled;
        }
        foreach ($obOtherCreditorItems as $idx => $item) {
            $settled = array_fill(0, self::MONTHS, 0.0);
            foreach ($item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0) $settled[$mi] += (float) ($entry['amount'] ?? 0);
            }
            $obCreditorSettled[$idx] = $settled;
        }

        // ── LT Investments ────────────────────────────────────────────
        $ltInvItems   = $this->ltInvData['items'] ?? [];
        $ltSettlement = $this->ltInvData['settlement_monthly'] ?? array_fill(0, self::MONTHS, 0.0);
        $obLtInvTotal = 0.0;
        foreach ($ltInvItems as $item) $obLtInvTotal += (float) ($item['amount'] ?? 0);

        // ── ROU Assets ───────────────────────────────────────────────
        $rouItems        = $this->rouData['items'] ?? [];
        $rouAmortMonthly = $this->rouData['amortization_monthly'] ?? array_fill(0, self::MONTHS, 0.0);
        $obRouTotal      = 0.0;
        foreach ($rouItems as $item) $obRouTotal += (float) ($item['amount'] ?? 0);

        // ── Lease Liabilities ─────────────────────────────────────────
        $leaseItems       = $this->leaseData['items'] ?? [];
        $leaseRentMonthly = $this->leaseData['rent_monthly']     ?? array_fill(0, self::MONTHS, 0.0);
        $leaseIntMonthly  = $this->leaseData['interest_monthly'] ?? array_fill(0, self::MONTHS, 0.0);
        $obLeaseTotal     = 0.0;
        foreach ($leaseItems as $item) $obLeaseTotal += (float) ($item['amount'] ?? 0);

        // ─────────────────────────────────────────────────────────────
        //  RUNNING STATE — persists across all 60 months
        //  Year-chaining: at month-end of Dec (m=11,23,35,47):
        //    - net income of the year becomes retained earnings
        //    - retained earnings carries into next year
        //    All other running balances continue naturally.
        // ─────────────────────────────────────────────────────────────
        $runningFALoan         = $obFALoan;
        $runningRetained       = $obRetainedEarnings;
        $cumulativeTaxBooked   = 0.0;
        $cumulativeWHTCredit   = 0.0;
        $runningVATPayable     = 0.0;
        $cumulativeExtraEquity = 0.0;
        $cumulativeLtSettled   = 0.0;
        $cumulativeRouAmort    = 0.0;
        $runningLeaseLiability = $obLeaseTotal;

        // Year-level income trackers (for per-year tax and retained)
        // Each year we sum net income months 0-11, 12-23, etc.
        $yearNetIncome = array_fill(0, self::YEARS, 0.0);
        for ($m = 0; $m < self::MONTHS; $m++) {
            $yearNetIncome[(int) floor($m / 12)] += (float) ($this->netIncome[$m] ?? 0);
        }

        $runningOBDebtorBal   = [];
        $runningOBCreditorBal = [];
        foreach ($obOtherDebtorItems   as $idx => $item) $runningOBDebtorBal[$idx]   = (float) ($item['amount'] ?? 0);
        foreach ($obOtherCreditorItems as $idx => $item) $runningOBCreditorBal[$idx] = (float) ($item['amount'] ?? 0);

        $months = [];

        for ($m = 0; $m < self::MONTHS; $m++) {

            $yearIdx    = (int) floor($m / 12);
            $monthInYr  = $m % 12;
            $isYearEnd  = ($monthInYr === 11);

            // ── Fixed Assets ──────────────────────────────────────────
            $netFixedAssets = $this->netFA[$m] ?? 0.0;

            // ── FA Loan ───────────────────────────────────────────────
            $runningFALoan += (float) ($this->faLoanDrawn[$m]   ?? 0);
            $runningFALoan -= (float) ($this->loanPrincipal[$m] ?? 0);
            $runningFALoan  = max(0.0, round($runningFALoan, 2));

            // ── LT Investments ────────────────────────────────────────
            $cumulativeLtSettled += (float) ($ltSettlement[$m] ?? 0);
            $ltInvBalance         = max(0.0, round($obLtInvTotal - $cumulativeLtSettled, 2));

            // ── ROU Assets ────────────────────────────────────────────
            $cumulativeRouAmort += (float) ($rouAmortMonthly[$m] ?? 0);
            $rouBalance          = max(0.0, round($obRouTotal - $cumulativeRouAmort, 2));

            // ── Corporate Tax + WHT ───────────────────────────────────
            $cumulativeTaxBooked += ($this->incomeTax[$m] ?? 0);
            $cumulativeWHTCredit += ($this->whtDeducted[$m] ?? 0);
            $netTaxPosition       = $cumulativeTaxBooked - $cumulativeWHTCredit;
            $corpTaxLiability     = max(0.0, $netTaxPosition);
            $corpTaxAsset         = $netTaxPosition < 0 ? abs($netTaxPosition) : 0.0;
            $whtReceivable        = $corpTaxAsset;

            // ── VAT Payable — current month only ─────────────────────
            if ($monthInYr > 0) $runningVATPayable = 0.0; // reset on non-Jan months
            $runningVATPayable += ($this->vatMonthly[$m] ?? 0);
            $runningVATPayable  = max(0, $runningVATPayable);

            // ── Salary & Social Payable ───────────────────────────────
            $salaryTaxPayable = abs((float) ($this->salaryTaxExpense[$m] ?? 0));
            $socialInsPayable = abs((float) ($this->socialInsExpense[$m]  ?? 0));

            // ── Extra Equity — cumulative across all 60 months ────────
            $cumulativeExtraEquity += (float) ($this->extraEquityInjection[$m] ?? 0);

            // ── Cash / ODA / AR ───────────────────────────────────────
            $cashBalance = $this->cashFlow[$m]   ?? 0;
            $odaBalance  = $this->odaBalance[$m] ?? 0;
            $arRaw       = $this->arClosing[$m]  ?? 0;
            $apBalance   = max(0.0, round($obAP - $obAPCumPaid[$m], 2));

            $arBalance       = $arRaw >= 0 ? $arRaw  : 0.0;
            $deferredRevenue = $arRaw  < 0 ? abs($arRaw) : 0.0;

            // ── Notes Receivable ──────────────────────────────────────
            $nrBalance = max(0.0, round($obNR - $obNRCumColl[$m], 2));

            // ── Notes Payable ─────────────────────────────────────────
            $npBalance = max(0.0, round($obNP - $obNPCumPaid[$m], 2));

            // ── Other LT Assets ───────────────────────────────────────
            $otherLtAssetBalance = max(0.0, round($obOtherLtTotal - $obOtherLtCum[$m], 2));

            // ── Lease Rent Liabilities (IFRS 16) ─────────────────────
            $runningLeaseLiability += (float) ($leaseIntMonthly[$m]  ?? 0);
            $runningLeaseLiability -= (float) ($leaseRentMonthly[$m] ?? 0);
            $runningLeaseLiability  = max(0.0, round($runningLeaseLiability, 2));

            // ── OTHER DEBTORS ─────────────────────────────────────────
            $otherDebtorRows = [];
            foreach ($obOtherDebtorItems as $idx => $item) {
                $runningOBDebtorBal[$idx] -= (float) ($obDebtorSettled[$idx][$m] ?? 0);
                $runningOBDebtorBal[$idx]  = max(0.0, round($runningOBDebtorBal[$idx], 2));
                if ($runningOBDebtorBal[$idx] > 0 || $m === 0) {
                    $otherDebtorRows[] = [
                        'label'   => $item['name'] ?? 'Debtor',
                        'balance' => $runningOBDebtorBal[$idx],
                        'source'  => 'ob',
                    ];
                }
            }
            foreach ($this->prepaidLines as $line) {
                $bal = (float) ($line['monthly'][$m] ?? 0);
                if ($bal > 0) {
                    $otherDebtorRows[] = [
                        'label'   => $line['label'],
                        'balance' => round($bal, 2),
                        'source'  => 'prepaid',
                    ];
                }
            }
            $otherDebtorsTotal = round(array_sum(array_column($otherDebtorRows, 'balance')), 2);

            // ── OTHER CREDITORS ───────────────────────────────────────
            $otherCreditorRows = [];
            foreach ($obOtherCreditorItems as $idx => $item) {
                $runningOBCreditorBal[$idx] -= (float) ($obCreditorSettled[$idx][$m] ?? 0);
                $runningOBCreditorBal[$idx]  = max(0.0, round($runningOBCreditorBal[$idx], 2));
                if ($runningOBCreditorBal[$idx] > 0 || $m === 0) {
                    $otherCreditorRows[] = [
                        'label'   => $item['name'] ?? 'Creditor',
                        'balance' => $runningOBCreditorBal[$idx],
                        'source'  => 'ob',
                    ];
                }
            }
            foreach ($this->accrualLines as $line) {
                $bal = (float) ($line['monthly'][$m] ?? 0);
                if ($bal > 0) {
                    $otherCreditorRows[] = [
                        'label'   => $line['label'],
                        'balance' => round($bal, 2),
                        'source'  => 'accrual',
                    ];
                }
            }
            $otherCreditorsTotal = round(array_sum(array_column($otherCreditorRows, 'balance')), 2);

            // ── Totals ────────────────────────────────────────────────
            $totalAssets = round(
                $netFixedAssets
                + $ltInvBalance
                + $rouBalance
                + $otherLtAssetBalance
                + $arBalance
                + $nrBalance
                + $cashBalance
                + $whtReceivable
                + $otherDebtorsTotal,
                2
            );

            $totalLiabilities = round(
                $runningFALoan
                + $odaBalance
                + $apBalance
                + $npBalance
                + $obOtherLT
                + $runningLeaseLiability
                + $runningVATPayable
                + $corpTaxLiability
                + $salaryTaxPayable
                + $socialInsPayable
                + $deferredRevenue
                + $otherCreditorsTotal,
                2
            );

            // ── EQUITY — Year-chaining logic ──────────────────────────
            // profit_of_period = cumulative net income within the current year
            // (not just the single month — matches how annual plan shows the YTD figure)
            $ytdNetIncome = 0.0;
            for ($i = $yearIdx * 12; $i <= $m; $i++) {
                $ytdNetIncome += (float) ($this->netIncome[$i] ?? 0);
            }

            $totalEquity = round(
                $obEquity
                + $cumulativeExtraEquity
                + $runningRetained   // accumulated retained from prior years
                + $ytdNetIncome,     // current year YTD profit (not yet in retained)
                2
            );

            $totalLE = round($totalLiabilities + $totalEquity, 2);

            $months[] = [
                'month_index'              => $m,
                'year_index'               => $yearIdx,
                'month_in_year'            => $monthInYr,
                'is_year_end'              => $isYearEnd,
                // Assets — Non-Current
                'net_fixed_assets'         => round($netFixedAssets, 2),
                'lt_investments'           => round($ltInvBalance, 2),
                'rou_assets'               => round($rouBalance, 2),
                'other_lt_assets'          => round($otherLtAssetBalance, 2),
                // Assets — Current
                'accounts_receivable'      => round($arBalance, 2),
                'notes_receivable'         => round($nrBalance, 2),
                'wht_receivable'           => round($whtReceivable, 2),
                'corp_tax_asset'           => round($corpTaxAsset, 2),
                'other_debtors_total'      => $otherDebtorsTotal,
                'other_debtors_rows'       => $otherDebtorRows,
                'cash_bank'                => round($cashBalance, 2),
                'total_assets'             => $totalAssets,
                // Liabilities — Non-Current
                'fa_loan_balance'          => round($runningFALoan, 2),
                'lease_liability'          => round($runningLeaseLiability, 2),
                'other_lt_liabilities'     => round($obOtherLT, 2),
                // Liabilities — Current
                'oda_balance'              => round($odaBalance, 2),
                'deferred_revenue'         => round($deferredRevenue, 2),
                'accounts_payable'         => round($apBalance, 2),
                'notes_payable'            => round($npBalance, 2),
                'vat_payable'              => round($runningVATPayable, 2),
                'salary_tax_payable'       => round($salaryTaxPayable, 2),
                'social_ins_payable'       => round($socialInsPayable, 2),
                'corp_tax_payable'         => round($corpTaxLiability, 2),
                'other_creditors_total'    => $otherCreditorsTotal,
                'other_creditors_rows'     => $otherCreditorRows,
                'total_liabilities'        => $totalLiabilities,
                // Equity
                'opening_equity'           => round($obEquity, 2),
                'extra_equity_injection'   => round($cumulativeExtraEquity, 2),
                'retained_earnings'        => round($runningRetained, 2),
                'profit_of_period'         => round($ytdNetIncome, 2),
                'total_equity'             => $totalEquity,
                // Total
                'total_liabilities_equity' => $totalLE,
                'is_balanced'              => abs($totalAssets - $totalLE) < 1.0,
            ];

            // ── YEAR-END CHAIN ────────────────────────────────────────
            // After December of each year, move net income into retained earnings.
            // This is the year-chaining moment — next year starts with a clean
            // profit_of_period = 0, and retained_earnings includes this year.
            if ($isYearEnd) {
                $runningRetained += $ytdNetIncome;
                $runningRetained  = round($runningRetained, 2);
                // All other running balances (FA loan, ODA, WHT, lease)
                // continue naturally — no reset needed.
            }
        }

        // ── Year summaries (Dec snapshot of each year) ────────────────
        $yearSummaries = [];
        foreach ([11, 23, 35, 47, 59] as $yi => $decIdx) {
            $dec = $months[$decIdx] ?? null;
            if (!$dec) continue;
            $yearSummaries[] = [
                'year'             => $yi + 1,
                'total_assets'     => $dec['total_assets'],
                'total_liabilities'=> $dec['total_liabilities'],
                'total_equity'     => $dec['total_equity'],
                'net_fa'           => $dec['net_fixed_assets'],
                'cash_bank'        => $dec['cash_bank'],
                'ar'               => $dec['accounts_receivable'],
                'fa_loan'          => $dec['fa_loan_balance'],
                'oda'              => $dec['oda_balance'],
                'is_balanced'      => $dec['is_balanced'],
            ];
        }

        return [
            'months'          => $months,
            'year_summaries'  => $yearSummaries,
            'opening_balance' => [
                'net_fixed_assets'    => $obNetFA,
                'cash_bank'           => $obCash,
                'accounts_receivable' => $obAR,
                'notes_receivable'    => $obNR,
                'accounts_payable'    => $obAP,
                'notes_payable'       => $obNP,
                'fa_loan_balance'     => $obFALoan,
                'oda_balance'         => $obODA,
                'lt_investments'      => $obLtInvTotal,
                'rou_assets'          => $obRouTotal,
                'other_lt_assets'     => $obOtherLtTotal,
                'lease_liability'     => $obLeaseTotal,
                'equity'              => $obEquity,
                'retained_earnings'   => $obRetainedEarnings,
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────

    /** Build a 60-element monthly array from a settlement_schedule */
    private function resolveScheduleMonthly(array $schedule): array
    {
        $monthly = array_fill(0, self::MONTHS, 0.0);
        foreach ($schedule as $entry) {
            $mi = $this->resolveMonthIndex($entry);
            if ($mi >= 0) $monthly[$mi] += (float) ($entry['amount'] ?? 0);
        }
        return $monthly;
    }

    /** Cumulative running total array from a monthly array */
    private function cumulative(array $monthly): array
    {
        $cum = array_fill(0, self::MONTHS, 0.0);
        $run = 0.0;
        for ($i = 0; $i < self::MONTHS; $i++) {
            $run    += $monthly[$i];
            $cum[$i] = $run;
        }
        return $cum;
    }

    /** Resolve month_index from entry, validating 0..59 */
    private function resolveMonthIndex(array $entry): int
    {
        if (isset($entry['month_index'])) {
            $mi = (int) $entry['month_index'];
            return ($mi >= 0 && $mi < self::MONTHS) ? $mi : -1;
        }
        if (isset($entry['month']) && is_string($entry['month'])) {
            try {
                $planStart = $this->plan->start_date
                    ? Carbon::parse($this->plan->start_date)->startOfMonth()
                    : Carbon::create($this->plan->plan_year, 1, 1)->startOfMonth();
                $mi = (int) $planStart->diffInMonths(Carbon::parse($entry['month'])->startOfMonth());
                return ($mi >= 0 && $mi < self::MONTHS) ? $mi : -1;
            } catch (\Exception $e) {
                return -1;
            }
        }
        return -1;
    }

    private function sumJsonItems(?string $json, string $key): float
    {
        $items = json_decode($json ?? '[]', true) ?: [];
        return array_sum(array_column($items, $key));
    }

    private function extractEquity(?object $ob): float
    {
        if (!$ob) return 0.0;
        $equity = json_decode($ob->equity_data ?? '{}', true) ?: [];
        return (float) ($equity['paid_up_capital'] ?? 0)
             + (float) ($equity['legal_reserve']   ?? 0)
             + (float) ($equity['general_reserve'] ?? 0);
    }

    private function decodeJson(mixed $value, mixed $default): mixed
    {
        if (is_array($value)) return $value;
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            return (json_last_error() === JSON_ERROR_NONE) ? $decoded : $default;
        }
        return $default;
    }
}