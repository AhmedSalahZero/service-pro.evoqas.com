<?php

namespace App\Services\FinancialResults;

use App\Models\FinancialAnnualPlan;
use Carbon\Carbon;

/**
 * CashFlowBuilder
 *
 * NEW IN THIS VERSION (10 April 2026):
 *
 *  CASH INFLOWS — added:
 *    Dividends from Long-Term Investments  (from OB lt_investments dividend_schedule)
 *    Proceeds from LT Investment Settlement (from OB lt_investments settlement_schedule)
 *
 *  CASH OUTFLOWS — added:
 *    Lease Rent Payments (IFRS 16)  (from OB lease_rent_liabilities rent_schedule)
 *    Note: Lease interest is a P&L charge only — no separate cash line
 *          (it is already included in the net cash via the ODA engine outflow).
 *          The rent payment IS the cash outflow; interest is the accrual split.
 *
 * ┌──────────────────────────────────────────────────────────────────┐
 * │  STRUCTURE                                                        │
 * │                                                                   │
 * │  Beginning Cash & Banks                                           │
 * │                                                                   │
 * │  CASH INFLOWS                                                     │
 * │    Collections from service revenue                               │
 * │    AR Collection from Opening Balance                             │
 * │    Notes Receivable Collection from Opening Balance               │
 * │    Other Debtors Settlement (one row each)                        │
 * │    Other Revenue Cash Collected                                   │
 * │    Dividends from Long-Term Investments          ← NEW            │
 * │    Proceeds from LT Investment Settlement        ← NEW            │
 * │    Loan Withdrawal — Fixed Assets                                 │
 * │    ODA Drawdown                                                   │
 * │    Extra Equity Injection                                         │
 * │  Total Cash Inflows                                               │
 * │                                                                   │
 * │  CASH OUTFLOWS                                                    │
 * │    Net Salary Payment                                             │
 * │    Expense Payments                                               │
 * │    Other Revenue Cost Payments                                    │
 * │    Salary Taxes Payment (N+1)                                     │
 * │    Social Insurance Payment (N+1)                                 │
 * │    VAT Payment                                                    │
 * │    Corporate Taxes Payment                                        │
 * │    Fixed Assets — Full Supplier Payment                           │
 * │    FA Loan Installments                                           │
 * │    FA Loan Interest Payments                                      │
 * │    ODA Settlement Payments                                        │
 * │    ODA Interest Payments                                          │
 * │    AP Payment from Opening Balance                                │
 * │    Notes Payable Payment from Opening Balance                     │
 * │    Lease Rent Payments (IFRS 16)                 ← NEW            │
 * │    Other Creditors Payment (one row each)                         │
 * │    OB Loan Installments                                           │
 * │    Other LT Liabilities Settlement                                │
 * │  Total Cash Outflows                                              │
 * │                                                                   │
 * │  Net Cash Movement                                                │
 * │  Ending Cash & Banks                                              │
 * └──────────────────────────────────────────────────────────────────┘
 */
class CashFlowBuilder
{
    private FinancialAnnualPlan $plan;
    private ?object $ob;

    private array $collectionDetail;
    private array $cashCollected;
    private array $otherRevCash;
    private array $obArCollected;
    private array $odaDrawdown;
    private array $odaSettlement;
    private array $odaInterest;
    private array $extraInjection;
    private array $netSalaryPaid;
    private array $salaryTaxExpense;
    private array $socialInsExpense;
    private array $vatMonthly;
    private array $incomeTax;
    private array $expensesPaymentCash;
    private array $expenseLines;
    private array $faSupplierPayment;
    private array $faLoanDrawn;
    private array $capexPayments;
    private array $loanPrincipal;
    private array $loanInterest;
    private float  $obCash;
    private array $otherRevCostPayment;
    private array $otherRevLines;
    private array $netCashBeforePolicy;
    private array $minCashRequired;
    private array $extraCashInjectionsRequired;
    private array $netCashAfterPolicy;
    private array $cumulativeCash;
    // NEW
    private array $ltInvData;
    private array $leaseData;

    public function __construct(
        FinancialAnnualPlan $plan,
        ?object             $ob,
        array $collectionDetail,
        array $cashCollected,
        array $otherRevCash,
        array $obArCollected,
        array $odaDrawdown,
        array $odaSettlement,
        array $odaInterest,
        array $extraInjection,
        array $netSalaryPaid,
        array $salaryTaxExpense,
        array $socialInsExpense,
        array $vatMonthly,
        array $incomeTax,
        array $expensesPaymentCash,
        array $expenseLines,
        array $faSupplierPayment,
        array $faLoanDrawn,
        array $capexPayments,
        array $loanPrincipal,
        array $loanInterest,
        float $obCash,
        array $otherRevCostPayment         = [],
        array $otherRevLines               = [],
        array $netCashBeforePolicy         = [],
        array $minCashRequired             = [],
        array $extraCashInjectionsRequired = [],
        array $netCashAfterPolicy          = [],
        array $cumulativeCash              = [],
        // NEW
        array $ltInvData                   = [],
        array $leaseData                   = []
    ) {
        $this->plan                        = $plan;
        $this->ob                          = $ob;
        $this->collectionDetail            = $collectionDetail;
        $this->cashCollected               = $cashCollected;
        $this->otherRevCash                = $otherRevCash;
        $this->obArCollected               = $obArCollected;
        $this->odaDrawdown                 = $odaDrawdown;
        $this->odaSettlement               = $odaSettlement;
        $this->odaInterest                 = $odaInterest;
        $this->extraInjection              = $extraInjection;
        $this->netSalaryPaid               = $netSalaryPaid;
        $this->salaryTaxExpense            = $salaryTaxExpense;
        $this->socialInsExpense            = $socialInsExpense;
        $this->vatMonthly                  = $vatMonthly;
        $this->incomeTax                   = $incomeTax;
        $this->expensesPaymentCash         = $expensesPaymentCash;
        $this->expenseLines                = $expenseLines;
        $this->faSupplierPayment           = $faSupplierPayment;
        $this->faLoanDrawn                 = $faLoanDrawn;
        $this->capexPayments               = $capexPayments;
        $this->loanPrincipal               = $loanPrincipal;
        $this->loanInterest                = $loanInterest;
        $this->obCash                      = $obCash;
        $this->otherRevCostPayment         = $otherRevCostPayment         ?: array_fill(0, 12, 0.0);
        $this->otherRevLines               = $otherRevLines;
        $this->netCashBeforePolicy         = $netCashBeforePolicy         ?: array_fill(0, 12, 0.0);
        $this->minCashRequired             = $minCashRequired             ?: array_fill(0, 12, 0.0);
        $this->extraCashInjectionsRequired = $extraCashInjectionsRequired ?: array_fill(0, 12, 0.0);
        $this->netCashAfterPolicy          = $netCashAfterPolicy          ?: array_fill(0, 12, 0.0);
        $this->cumulativeCash              = $cumulativeCash              ?: array_fill(0, 12, 0.0);
        $this->ltInvData                   = $ltInvData;
        $this->leaseData                   = $leaseData;
    }

    public function build(): array
    {
        $ob = $this->ob;

        if ($ob === null) {
            $obNR = $obAP = $obNP = $obLoans = $obOtherD = $obOtherC = $obOtherLT = [];
        } else {
            $obNR      = $this->decodeJson($ob->notes_receivable       ?? null, []);
            $obAP      = $this->decodeJson($ob->accounts_payable       ?? null, []);
            $obNP      = $this->decodeJson($ob->notes_payable          ?? null, []);
            $obLoans   = $this->decodeJson($ob->lt_bank_loans          ?? null, []);
            $obOtherD  = $this->decodeJson($ob->other_debtors          ?? null, []);
            $obOtherC  = $this->decodeJson($ob->other_creditors        ?? null, []);
            $obOtherLT = $this->decodeJson($ob->other_lt_liabilities   ?? null, []);
        }

        // ── Resolve OB settlement schedules ──────────────────────────
        $nrCollected   = $this->resolveSchedule($obNR['settlement_schedule'] ?? $obNR);
        $apPaid        = $this->resolveSchedule($obAP['settlement_schedule'] ?? $obAP);
        $npPaid        = $this->resolveSchedule($obNP['settlement_schedule'] ?? $obNP);
        $obLoansPaid   = $this->resolveMultiSchedule($obLoans);
        $obOtherLTPaid = $this->resolveMultiSchedule($obOtherLT);
        // OB Other LT Assets settlements are cash coming IN (the asset is converted to cash)
        $obOtherLtAssets    = $ob === null ? [] : $this->decodeJson($ob->other_lt_assets ?? null, []);
        $obOtherLtAssetsIn  = $this->resolveMultiSchedule($obOtherLtAssets);

        $otherDebtorRows   = $this->resolveNamedRows($obOtherD, 'name');
        $otherCreditorRows = $this->resolveNamedRows($obOtherC, 'name');

        // ── LT Investments — inflow arrays ───────────────────────────
        $ltDividendMonthly   = $this->ltInvData['dividend_monthly']   ?? array_fill(0, 12, 0.0);
        $ltSettlementMonthly = $this->ltInvData['settlement_monthly'] ?? array_fill(0, 12, 0.0);
        $ltDividendRows      = $this->ltInvData['dividend_rows']      ?? [];
        $ltSettlementRows    = $this->ltInvData['settlement_rows']    ?? [];

        // ── Lease Rent — outflow array ────────────────────────────────
        $leaseRentMonthly = $this->leaseData['rent_monthly'] ?? array_fill(0, 12, 0.0);

        // ── VAT / Salary tax / Social ins lags ───────────────────────
        $vatPaid       = array_fill(0, 12, 0.0);
        $salaryTaxPaid = array_fill(0, 12, 0.0);
        $socialInsPaid = array_fill(0, 12, 0.0);
        for ($m = 1; $m < 12; $m++) {
            $vatPaid[$m]       = round(abs($this->vatMonthly[$m - 1]       ?? 0), 2);
            $salaryTaxPaid[$m] = round(abs((float) ($this->salaryTaxExpense[$m - 1] ?? 0)), 2);
            $socialInsPaid[$m] = round(abs((float) ($this->socialInsExpense[$m - 1]  ?? 0)), 2);
        }

        // ── Named expense rows ────────────────────────────────────────
        $expenseDetailRows = array_map(function ($line) {
            $paymentMonthly = $line['payment_monthly'] ?? $line['monthly'];
            return [
                'label'   => $line['label'],
                'tab'     => $line['tab_type'] ?? 'opex',
                'monthly' => $paymentMonthly,
                'annual'  => round(array_sum($paymentMonthly), 2),
            ];
        }, $this->expenseLines);

        // ── Named other revenue cost rows ─────────────────────────────
        $otherRevCostDetailRows = [];
        foreach ($this->otherRevLines as $line) {
            $costPayment = $line['cost_payment'] ?? array_fill(0, 12, 0.0);
            if (array_sum($costPayment) == 0) continue;
            $otherRevCostDetailRows[] = [
                'label'   => ($line['name'] ?? 'Other Revenue') . ' — Costs',
                'monthly' => array_map(fn($v) => round($v, 2), $costPayment),
                'annual'  => round(array_sum($costPayment), 2),
            ];
        }

        // ── Sum named rows ────────────────────────────────────────────
        $otherDebtorTotal   = array_fill(0, 12, 0.0);
        $otherCreditorTotal = array_fill(0, 12, 0.0);
        foreach ($otherDebtorRows  as $row) for ($m = 0; $m < 12; $m++) $otherDebtorTotal[$m]   += ($row['monthly'][$m] ?? 0);
        foreach ($otherCreditorRows as $row) for ($m = 0; $m < 12; $m++) $otherCreditorTotal[$m] += ($row['monthly'][$m] ?? 0);

        // ── Compute monthly totals ────────────────────────────────────
        $totalInflow  = array_fill(0, 12, 0.0);
        $totalOutflow = array_fill(0, 12, 0.0);

        for ($m = 0; $m < 12; $m++) {
            $totalInflow[$m] = round(
                ($this->cashCollected[$m]         ?? 0)
                + ($this->obArCollected[$m]        ?? 0)
                + ($nrCollected[$m]                ?? 0)
                + $otherDebtorTotal[$m]
                + ($this->otherRevCash[$m]         ?? 0)
                + ($ltDividendMonthly[$m]          ?? 0)   // NEW — dividends received
                + ($ltSettlementMonthly[$m]        ?? 0)   // NEW — settlement proceeds
                + ($obOtherLtAssetsIn[$m]          ?? 0)   // OB Other LT Assets settled
                + ($this->faLoanDrawn[$m]          ?? 0)
                + ($this->odaDrawdown[$m]          ?? 0)
                + ($this->extraInjection[$m]       ?? 0),
                2
            );

            $totalOutflow[$m] = round(
                abs($this->netSalaryPaid[$m]              ?? 0)
                + ($this->expensesPaymentCash[$m]         ?? 0)
                + ($this->otherRevCostPayment[$m]         ?? 0)
                + $salaryTaxPaid[$m]
                + $socialInsPaid[$m]
                + $vatPaid[$m]
                + 0                                            // corp tax — April next year
                + ($this->faSupplierPayment[$m]            ?? 0)
                + ($this->loanPrincipal[$m]                ?? 0)
                + ($this->loanInterest[$m]                 ?? 0)
                + ($this->odaSettlement[$m]                ?? 0)
                + ($this->odaInterest[$m]                  ?? 0)
                + ($apPaid[$m]                             ?? 0)
                + ($npPaid[$m]                             ?? 0)
                + ($leaseRentMonthly[$m]                   ?? 0)  // NEW — IFRS 16 rent
                + $otherCreditorTotal[$m]
                + ($obLoansPaid[$m]                        ?? 0)
                + ($obOtherLTPaid[$m]                      ?? 0),
                2
            );
        }

        // ── Beginning / Ending cash ───────────────────────────────────
        $beginningCash = array_fill(0, 12, 0.0);
        $endingCash    = array_fill(0, 12, 0.0);
        $netMovement   = array_fill(0, 12, 0.0);

        for ($m = 0; $m < 12; $m++) {
            $beginningCash[$m] = round($m === 0 ? $this->obCash : ($this->cumulativeCash[$m - 1] ?? 0), 2);
            $netMovement[$m]   = round($totalInflow[$m] - $totalOutflow[$m], 2);
            $endingCash[$m]    = round($this->cumulativeCash[$m] ?? ($beginningCash[$m] + $netMovement[$m]), 2);
        }

        // ── Per-entity service collection rows ───────────────────────
        $collectionRows = array_map(fn($d) => [
            'label'   => $d['label'],
            'monthly' => array_map(fn($v) => round($v, 2), $d['collected']),
            'annual'  => round(array_sum($d['collected']), 2),
        ], $this->collectionDetail);

        return [
            // Beginning / Ending
            'beginning_cash'    => $beginningCash,
            'ending_cash'       => $endingCash,
            'net_movement'      => $netMovement,

            // Cash Policy
            'net_cash_before_policy'           => $this->netCashBeforePolicy,
            'min_cash_required'                => $this->minCashRequired,
            'extra_cash_injections_required'   => $this->extraCashInjectionsRequired,
            'extra_equity_injection'           => $this->extraInjection,
            'net_cash_after_policy'            => $this->netCashAfterPolicy,
            'cumulative_cash'                  => $this->cumulativeCash,

            // Inflow detail
            'collection_rows'               => $collectionRows,
            'ob_ar_collected'               => $this->obArCollected,
            'nr_collected'                  => $nrCollected,
            'other_debtor_rows'             => $otherDebtorRows,
            'other_rev_cash'                => $this->otherRevCash,
            'lt_dividends_received'         => array_map(fn($v) => round($v, 2), $ltDividendMonthly), // NEW
            'lt_dividends_rows'             => $ltDividendRows,                                        // NEW
            'lt_settlement_received'        => array_map(fn($v) => round($v, 2), $ltSettlementMonthly), // NEW
            'lt_settlement_rows'            => $ltSettlementRows,                                        // NEW
            'fa_loan_drawn'                 => array_map(fn($v) => round($v, 2), $this->faLoanDrawn),
            'equity_fa_injection'           => array_map(fn($v) => round($v, 2), $this->capexPayments),
            'oda_drawdown'                  => $this->odaDrawdown,
            'extra_injection'               => $this->extraInjection,
            'total_inflow'                  => $totalInflow,

            // Outflow detail
            'net_salary_paid'               => array_map(fn($v) => round(abs($v), 2), $this->netSalaryPaid),
            'expense_detail_rows'           => $expenseDetailRows,
            'expenses_total_paid'           => array_map(fn($v) => round($v, 2), $this->expensesPaymentCash),
            'other_rev_cost_paid'           => array_map(fn($v) => round($v, 2), $this->otherRevCostPayment),
            'other_rev_cost_detail_rows'    => $otherRevCostDetailRows,
            'salary_tax_paid'               => $salaryTaxPaid,
            'social_ins_paid'               => $socialInsPaid,
            'vat_paid'                      => $vatPaid,
            'corporate_tax_paid'            => array_fill(0, 12, 0.0),
            'fa_supplier_payment'           => array_map(fn($v) => round($v, 2), $this->faSupplierPayment),
            'fa_loan_principal'             => array_map(fn($v) => round($v, 2), $this->loanPrincipal),
            'fa_loan_interest'              => array_map(fn($v) => round($v, 2), $this->loanInterest),
            'oda_settlement'                => $this->odaSettlement,
            'oda_interest'                  => $this->odaInterest,
            'ap_paid'                       => $apPaid,
            'np_paid'                       => $npPaid,
            'lease_rent_paid'               => array_map(fn($v) => round($v, 2), $leaseRentMonthly), // NEW
            'other_creditor_rows'           => $otherCreditorRows,
            'ob_loans_paid'                 => $obLoansPaid,
            'ob_other_lt_paid'              => $obOtherLTPaid,
            'ob_other_lt_assets_collected'  => $obOtherLtAssetsIn,
            'total_outflow'                 => $totalOutflow,

            // Annual totals
            'annual' => [
                'beginning_cash'                 => $beginningCash[0],
                'ending_cash'                    => $endingCash[11],
                'net_movement'                   => round(array_sum($netMovement), 2),
                'total_inflow'                   => round(array_sum($totalInflow), 2),
                'total_outflow'                  => round(array_sum($totalOutflow), 2),
                'ob_ar_collected'                => round(array_sum($this->obArCollected), 2),
                'nr_collected'                   => round(array_sum($nrCollected), 2),
                'other_rev_cash'                 => round(array_sum($this->otherRevCash), 2),
                'lt_dividends_received'          => round(array_sum($ltDividendMonthly), 2),
                'lt_settlement_received'         => round(array_sum($ltSettlementMonthly), 2),
                'fa_loan_drawn'                  => round(array_sum($this->faLoanDrawn), 2),
                'equity_fa_injection'            => round(array_sum($this->capexPayments), 2),
                'oda_drawdown'                   => round(array_sum($this->odaDrawdown), 2),
                'extra_injection'                => round(array_sum($this->extraInjection), 2),
                'net_salary_paid'                => round(array_sum(array_map('abs', $this->netSalaryPaid)), 2),
                'expenses_total_paid'            => round(array_sum($this->expensesPaymentCash), 2),
                'other_rev_cost_paid'            => round(array_sum($this->otherRevCostPayment), 2),
                'salary_tax_paid'                => round(array_sum($salaryTaxPaid), 2),
                'social_ins_paid'                => round(array_sum($socialInsPaid), 2),
                'vat_paid'                       => round(array_sum($vatPaid), 2),
                'corporate_tax_paid'             => 0.0,
                'fa_supplier_payment'            => round(array_sum($this->faSupplierPayment), 2),
                'fa_loan_principal'              => round(array_sum($this->loanPrincipal), 2),
                'fa_loan_interest'               => round(array_sum($this->loanInterest), 2),
                'oda_settlement'                 => round(array_sum($this->odaSettlement), 2),
                'oda_interest'                   => round(array_sum($this->odaInterest), 2),
                'ap_paid'                        => round(array_sum($apPaid), 2),
                'np_paid'                        => round(array_sum($npPaid), 2),
                'lease_rent_paid'                => round(array_sum($leaseRentMonthly), 2),
                'ob_loans_paid'                  => round(array_sum($obLoansPaid), 2),
                'ob_other_lt_paid'               => round(array_sum($obOtherLTPaid), 2),
                'ob_other_lt_assets_collected'   => round(array_sum($obOtherLtAssetsIn), 2),
                // Cash Policy annuals
                'net_cash_before_policy'         => $this->netCashBeforePolicy[11]  ?? 0,
                'min_cash_required'              => round(array_sum($this->minCashRequired), 2),
                'extra_cash_injections_required' => round(array_sum($this->extraCashInjectionsRequired), 2),
                'extra_equity_injection'         => round(array_sum($this->extraInjection), 2),
                'net_cash_after_policy'          => $this->netCashAfterPolicy[11]   ?? 0,
                'cumulative_cash'                => $this->cumulativeCash[11]       ?? 0,
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────

    private function resolveMonthIndex(array $entry): int
    {
        if (isset($entry['month_index'])) return (int) $entry['month_index'];
        if (isset($entry['month']) && is_string($entry['month'])) {
            try {
                $planStart = $this->plan->start_date
                    ? Carbon::parse($this->plan->start_date)->startOfMonth()
                    : Carbon::create($this->plan->plan_year, 1, 1)->startOfMonth();
                $mi = (int) $planStart->diffInMonths(Carbon::parse($entry['month'])->startOfMonth());
                return ($mi >= 0 && $mi < 12) ? $mi : -1;
            } catch (\Exception $e) { return -1; }
        }
        return -1;
    }

    private function resolveSchedule(array $schedule): array
    {
        $monthly = array_fill(0, 12, 0.0);
        foreach ($schedule as $entry) {
            $mi = $this->resolveMonthIndex($entry);
            if ($mi >= 0 && $mi < 12) $monthly[$mi] += (float) ($entry['amount'] ?? 0);
        }
        return array_map(fn($v) => round($v, 2), $monthly);
    }

    private function resolveMultiSchedule(array $items): array
    {
        $monthly = array_fill(0, 12, 0.0);
        foreach ($items as $item) {
            foreach (($item['settlement_schedule'] ?? $item['installment_schedule'] ?? []) as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) $monthly[$mi] += (float) ($entry['amount'] ?? 0);
            }
        }
        return array_map(fn($v) => round($v, 2), $monthly);
    }

    private function resolveNamedRows(array $items, string $nameKey = 'name'): array
    {
        $rows = [];
        foreach ($items as $item) {
            $monthly = array_fill(0, 12, 0.0);
            foreach (($item['settlement_schedule'] ?? []) as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) $monthly[$mi] += (float) ($entry['amount'] ?? 0);
            }
            $monthly = array_map(fn($v) => round($v, 2), $monthly);
            if (array_sum($monthly) == 0) continue;
            $rows[] = [
                'label'   => $item[$nameKey] ?? 'Item',
                'monthly' => $monthly,
                'annual'  => round(array_sum($monthly), 2),
            ];
        }
        return $rows;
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