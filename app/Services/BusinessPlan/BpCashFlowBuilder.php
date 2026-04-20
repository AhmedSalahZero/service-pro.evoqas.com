<?php

namespace App\Services\BusinessPlan;

use App\Models\BusinessPlan;
use Carbon\Carbon;

/**
 * BpCashFlowBuilder
 *
 * Business Plan version of CashFlowBuilder.
 *
 * KEY DIFFERENCES from annual plan:
 *   - 60 months (5 years × 12) — indexed 0..59
 *   - month_index in OB schedules validated 0..59
 *   - VAT / salary tax / social ins paid with N+1 month lag (wraps within 60)
 *   - Corporate tax cash payment: April of following year
 *     Year 1 Dec tax → month 15 | Year 2 Dec tax → month 27 | etc.
 *     (capped at month 59 if beyond study window)
 *   - Returns year_summaries[0..4] with beginning/ending cash per year
 *   - annual[] keys reflect 5-year totals (not single-year)
 */
class BpCashFlowBuilder
{
    private const MONTHS = 60;
    private const YEARS  = 5;

    private BusinessPlan $plan;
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
    private array $ltInvData;
    private array $leaseData;

    public function __construct(
        BusinessPlan $plan,
        ?object      $ob,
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
        $this->otherRevCostPayment         = $otherRevCostPayment         ?: array_fill(0, self::MONTHS, 0.0);
        $this->otherRevLines               = $otherRevLines;
        $this->netCashBeforePolicy         = $netCashBeforePolicy         ?: array_fill(0, self::MONTHS, 0.0);
        $this->minCashRequired             = $minCashRequired             ?: array_fill(0, self::MONTHS, 0.0);
        $this->extraCashInjectionsRequired = $extraCashInjectionsRequired ?: array_fill(0, self::MONTHS, 0.0);
        $this->netCashAfterPolicy          = $netCashAfterPolicy          ?: array_fill(0, self::MONTHS, 0.0);
        $this->cumulativeCash              = $cumulativeCash              ?: array_fill(0, self::MONTHS, 0.0);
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

        // Resolve OB settlement schedules (all 0..59)
        $nrCollected   = $this->resolveSchedule($obNR['settlement_schedule'] ?? $obNR);
        $apPaid        = $this->resolveSchedule($obAP['settlement_schedule'] ?? $obAP);
        $npPaid        = $this->resolveSchedule($obNP['settlement_schedule'] ?? $obNP);
        $obLoansPaid   = $this->resolveMultiSchedule($obLoans);
        $obOtherLTPaid = $this->resolveMultiSchedule($obOtherLT);

        $otherDebtorRows   = $this->resolveNamedRows($obOtherD, 'name');
        $otherCreditorRows = $this->resolveNamedRows($obOtherC, 'name');

        // LT Investments inflow arrays
        $ltDividendMonthly   = $this->ltInvData['dividend_monthly']   ?? array_fill(0, self::MONTHS, 0.0);
        $ltSettlementMonthly = $this->ltInvData['settlement_monthly'] ?? array_fill(0, self::MONTHS, 0.0);
        $ltDividendRows      = $this->ltInvData['dividend_rows']      ?? [];
        $ltSettlementRows    = $this->ltInvData['settlement_rows']    ?? [];

        // Lease Rent outflow
        $leaseRentMonthly = $this->leaseData['rent_monthly'] ?? array_fill(0, self::MONTHS, 0.0);

        // ── VAT / Salary Tax / Social Ins — N+1 month lag ────────────
        // Tax is paid the month after it is incurred.
        // Within a 60-month window, offset is simply m+1 (capped at 59).
        $vatPaid       = array_fill(0, self::MONTHS, 0.0);
        $salaryTaxPaid = array_fill(0, self::MONTHS, 0.0);
        $socialInsPaid = array_fill(0, self::MONTHS, 0.0);
        for ($m = 1; $m < self::MONTHS; $m++) {
            $vatPaid[$m]       = round(abs($this->vatMonthly[$m - 1]       ?? 0), 2);
            $salaryTaxPaid[$m] = round(abs((float) ($this->salaryTaxExpense[$m - 1] ?? 0)), 2);
            $socialInsPaid[$m] = round(abs((float) ($this->socialInsExpense[$m - 1]  ?? 0)), 2);
        }

        // ── Corporate Tax Cash Payment ────────────────────────────────
        // Booked in December of each year (months 11,23,35,47,59).
        // Cash paid in April of the following year.
        // April of Year N+1 = December of Year N + 4 months.
        // Year 1 Dec = m11 → April Y2 = m15
        // Year 2 Dec = m23 → April Y3 = m27
        // Year 3 Dec = m35 → April Y4 = m39
        // Year 4 Dec = m47 → April Y5 = m51
        // Year 5 Dec = m59 → April Y6 = m63 → beyond window, not paid within study
        $corpTaxPaid = array_fill(0, self::MONTHS, 0.0);
        $decMonths   = [11, 23, 35, 47, 59];
        foreach ($decMonths as $decM) {
            $taxAmount = (float) ($this->incomeTax[$decM] ?? 0);
            if ($taxAmount <= 0) continue;
            $payMonth = $decM + 4; // April of following year
            if ($payMonth < self::MONTHS) {
                $corpTaxPaid[$payMonth] += $taxAmount;
            }
            // If $payMonth >= 60, tax payment falls outside the 5-year window — not included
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
            $costPayment = $line['cost_payment'] ?? array_fill(0, self::MONTHS, 0.0);
            if (array_sum($costPayment) == 0) continue;
            $otherRevCostDetailRows[] = [
                'label'   => ($line['name'] ?? 'Other Revenue') . ' — Costs',
                'monthly' => array_map(fn($v) => round($v, 2), $costPayment),
                'annual'  => round(array_sum($costPayment), 2),
            ];
        }

        // Sum named OB rows
        $otherDebtorTotal   = array_fill(0, self::MONTHS, 0.0);
        $otherCreditorTotal = array_fill(0, self::MONTHS, 0.0);
        foreach ($otherDebtorRows  as $row) for ($m = 0; $m < self::MONTHS; $m++) $otherDebtorTotal[$m]   += ($row['monthly'][$m] ?? 0);
        foreach ($otherCreditorRows as $row) for ($m = 0; $m < self::MONTHS; $m++) $otherCreditorTotal[$m] += ($row['monthly'][$m] ?? 0);

        // ── Monthly totals ────────────────────────────────────────────
        $totalInflow  = array_fill(0, self::MONTHS, 0.0);
        $totalOutflow = array_fill(0, self::MONTHS, 0.0);

        for ($m = 0; $m < self::MONTHS; $m++) {
            $totalInflow[$m] = round(
                ($this->cashCollected[$m]         ?? 0)
                + ($this->obArCollected[$m]        ?? 0)
                + ($nrCollected[$m]                ?? 0)
                + $otherDebtorTotal[$m]
                + ($this->otherRevCash[$m]         ?? 0)
                + ($ltDividendMonthly[$m]          ?? 0)
                + ($ltSettlementMonthly[$m]        ?? 0)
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
                + $corpTaxPaid[$m]
                + ($this->faSupplierPayment[$m]           ?? 0)
                + ($this->loanPrincipal[$m]               ?? 0)
                + ($this->loanInterest[$m]                ?? 0)
                + ($this->odaSettlement[$m]               ?? 0)
                + ($this->odaInterest[$m]                 ?? 0)
                + ($apPaid[$m]                            ?? 0)
                + ($npPaid[$m]                            ?? 0)
                + ($leaseRentMonthly[$m]                  ?? 0)
                + $otherCreditorTotal[$m]
                + ($obLoansPaid[$m]                       ?? 0)
                + ($obOtherLTPaid[$m]                     ?? 0),
                2
            );
        }

        // ── Beginning / Ending cash ───────────────────────────────────
        $beginningCash = array_fill(0, self::MONTHS, 0.0);
        $endingCash    = array_fill(0, self::MONTHS, 0.0);
        $netMovement   = array_fill(0, self::MONTHS, 0.0);

        for ($m = 0; $m < self::MONTHS; $m++) {
            $beginningCash[$m] = round($m === 0 ? $this->obCash : ($this->cumulativeCash[$m - 1] ?? 0), 2);
            $netMovement[$m]   = round($totalInflow[$m] - $totalOutflow[$m], 2);
            $endingCash[$m]    = round($this->cumulativeCash[$m] ?? ($beginningCash[$m] + $netMovement[$m]), 2);
        }

        // ── Per-entity collection rows ────────────────────────────────
        $collectionRows = array_map(fn($d) => [
            'label'   => $d['label'],
            'monthly' => array_map(fn($v) => round($v, 2), $d['collected']),
            'annual'  => round(array_sum($d['collected']), 2),
        ], $this->collectionDetail);

        // ── Year summaries ────────────────────────────────────────────
        $yearSummaries = [];
        for ($y = 0; $y < self::YEARS; $y++) {
            $start = $y * 12;
            $end   = $start + 11;
            $yearSummaries[] = [
                'year'           => $y + 1,
                'beginning_cash' => $beginningCash[$start],
                'ending_cash'    => $endingCash[$end],
                'total_inflow'   => round(array_sum(array_slice($totalInflow,  $start, 12)), 2),
                'total_outflow'  => round(array_sum(array_slice($totalOutflow, $start, 12)), 2),
                'net_movement'   => round(array_sum(array_slice($netMovement,  $start, 12)), 2),
            ];
        }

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
            'lt_dividends_received'         => array_map(fn($v) => round($v, 2), $ltDividendMonthly),
            'lt_dividends_rows'             => $ltDividendRows,
            'lt_settlement_received'        => array_map(fn($v) => round($v, 2), $ltSettlementMonthly),
            'lt_settlement_rows'            => $ltSettlementRows,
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
            'corporate_tax_paid'            => $corpTaxPaid,
            'fa_supplier_payment'           => array_map(fn($v) => round($v, 2), $this->faSupplierPayment),
            'fa_loan_principal'             => array_map(fn($v) => round($v, 2), $this->loanPrincipal),
            'fa_loan_interest'              => array_map(fn($v) => round($v, 2), $this->loanInterest),
            'oda_settlement'                => $this->odaSettlement,
            'oda_interest'                  => $this->odaInterest,
            'ap_paid'                       => $apPaid,
            'np_paid'                       => $npPaid,
            'lease_rent_paid'               => array_map(fn($v) => round($v, 2), $leaseRentMonthly),
            'other_creditor_rows'           => $otherCreditorRows,
            'ob_loans_paid'                 => $obLoansPaid,
            'ob_other_lt_paid'              => $obOtherLTPaid,
            'total_outflow'                 => $totalOutflow,

            // Year summaries
            'year_summaries'                => $yearSummaries,

            // 5-year totals
            'annual' => [
                'beginning_cash'                 => $beginningCash[0],
                'ending_cash'                    => $endingCash[self::MONTHS - 1],
                'net_movement'                   => round(array_sum($netMovement), 2),
                'total_inflow'                   => round(array_sum($totalInflow), 2),
                'total_outflow'                  => round(array_sum($totalOutflow), 2),
                'ob_ar_collected'                => round(array_sum($this->obArCollected), 2),
                'nr_collected'                   => round(array_sum($nrCollected), 2),
                'other_rev_cash'                 => round(array_sum($this->otherRevCash), 2),
                'lt_dividends_received'          => round(array_sum($ltDividendMonthly), 2),
                'lt_settlement_received'         => round(array_sum($ltSettlementMonthly), 2),
                'fa_loan_drawn'                  => round(array_sum($this->faLoanDrawn), 2),
                'oda_drawdown'                   => round(array_sum($this->odaDrawdown), 2),
                'extra_injection'                => round(array_sum($this->extraInjection), 2),
                'net_salary_paid'                => round(array_sum(array_map('abs', $this->netSalaryPaid)), 2),
                'expenses_total_paid'            => round(array_sum($this->expensesPaymentCash), 2),
                'other_rev_cost_paid'            => round(array_sum($this->otherRevCostPayment), 2),
                'salary_tax_paid'                => round(array_sum($salaryTaxPaid), 2),
                'social_ins_paid'                => round(array_sum($socialInsPaid), 2),
                'vat_paid'                       => round(array_sum($vatPaid), 2),
                'corporate_tax_paid'             => round(array_sum($corpTaxPaid), 2),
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
                'net_cash_before_policy'         => $this->netCashBeforePolicy[self::MONTHS - 1] ?? 0,
                'min_cash_required'              => round(array_sum($this->minCashRequired), 2),
                'extra_cash_injections_required' => round(array_sum($this->extraCashInjectionsRequired), 2),
                'extra_equity_injection'         => round(array_sum($this->extraInjection), 2),
                'net_cash_after_policy'          => $this->netCashAfterPolicy[self::MONTHS - 1]   ?? 0,
                'cumulative_cash'                => $this->cumulativeCash[self::MONTHS - 1]        ?? 0,
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────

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
            } catch (\Exception $e) { return -1; }
        }
        return -1;
    }

    private function resolveSchedule(array $schedule): array
    {
        $monthly = array_fill(0, self::MONTHS, 0.0);
        foreach ($schedule as $entry) {
            $mi = $this->resolveMonthIndex($entry);
            if ($mi >= 0) $monthly[$mi] += (float) ($entry['amount'] ?? 0);
        }
        return array_map(fn($v) => round($v, 2), $monthly);
    }

    private function resolveMultiSchedule(array $items): array
    {
        $monthly = array_fill(0, self::MONTHS, 0.0);
        foreach ($items as $item) {
            foreach (($item['settlement_schedule'] ?? $item['installment_schedule'] ?? []) as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0) $monthly[$mi] += (float) ($entry['amount'] ?? 0);
            }
        }
        return array_map(fn($v) => round($v, 2), $monthly);
    }

    private function resolveNamedRows(array $items, string $nameKey = 'name'): array
    {
        $rows = [];
        foreach ($items as $item) {
            $monthly = array_fill(0, self::MONTHS, 0.0);
            foreach (($item['settlement_schedule'] ?? []) as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0) $monthly[$mi] += (float) ($entry['amount'] ?? 0);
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