<?php

namespace App\Services\FinancialResults;

use App\Models\FinancialAnnualPlan;
use Carbon\Carbon;

/**
 * BalanceSheetBuilder
 *
 * NEW IN THIS VERSION (10 April 2026):
 *
 *  1. LT Investments Balance Sheet position:
 *       BS balance[m] = opening amount − cumulative settlement proceeds[0..m]
 *       Dividends do NOT reduce the balance (they are income, not return of capital).
 *
 *  2. ROU Assets Balance Sheet position (IFRS 16):
 *       BS balance[m] = opening amount − cumulative amortization[0..m]
 *       Non-cash. No cash movement.
 *
 *  3. Lease Rent Liabilities Balance Sheet position (IFRS 16):
 *       BS balance[m] = opening amount + cumulative interest[0..m] − cumulative rent paid[0..m]
 *       Interest increases the liability; rent payments reduce it.
 *
 *  4. FA Balance Sheet position fixed:
 *       gross_fa[m]  = ob_gross_fa + cumulative new capex
 *       accum_dep[m] = ob_accum_dep + cumulative plan-year dep
 *       net_fa[m]    = gross_fa − accum_dep
 *       Previously ob_net_fa was treated as gross_fa, making accum_dep wrong.
 *       Now uses ob_gross_fa and ob_accum_dep from DepreciationAggregator.
 */
class BalanceSheetBuilder
{
    private FinancialAnnualPlan $plan;
    private ?object $ob;
    private array $cashFlow;
    private array $arClosing;
    private array $netFA;
    private array $loanPrincipal;
    private array $faLoanDrawn;
    private array $netIncome;
    private array $odaBalance;
    private array $vatMonthly;
    private array $whtDeducted;
    private array $incomeTax;
    private array $salaryTaxExpense;
    private array $socialInsExpense;
    private array $extraEquityInjection;
    private array $prepaidLines;
    private array $accrualLines;
    // NEW
    private array $ltInvData;
    private array $rouData;
    private array $leaseData;
    // ZSP-017 / ZSP-020
    private array $faPayable;          // unpaid new-asset instalments (liability)
    private array $otherRevReceivable; // other revenue billed, not yet collected (asset / deferred)
    private array $faInterestPayable;  // asset-loan interest expensed but not yet paid (quarterly / semi-annual loans)

    public function __construct(
        FinancialAnnualPlan $plan,
        ?object             $ob,
        array               $cashFlow,
        array               $arClosing,
        array               $netFA,
        array               $loanPrincipal,
        array               $netIncome,
        array               $odaBalance,
        array               $vatMonthly           = [],
        array               $whtDeducted          = [],
        array               $incomeTax            = [],
        array               $salaryTaxExpense     = [],
        array               $socialInsExpense     = [],
        array               $extraEquityInjection = [],
        array               $faLoanDrawn          = [],
        array               $prepaidLines         = [],
        array               $accrualLines         = [],
        array               $ltInvData            = [],   // NEW
        array               $rouData              = [],   // NEW
        array               $leaseData            = [],   // NEW
        array               $faPayable            = [],   // ZSP-017
        array               $otherRevReceivable   = [],   // ZSP-020
        array               $faInterestPayable    = []    // asset loans paid quarterly / semi-annually
    ) {
        $this->plan                 = $plan;
        $this->ob                   = $ob;
        $this->cashFlow             = $cashFlow;
        $this->arClosing            = $arClosing;
        $this->netFA                = $netFA;
        $this->loanPrincipal        = $loanPrincipal;
        $this->faLoanDrawn          = $faLoanDrawn          ?: array_fill(0, 12, 0.0);
        $this->netIncome            = $netIncome;
        $this->odaBalance           = $odaBalance;
        $this->vatMonthly           = $vatMonthly           ?: array_fill(0, 12, 0.0);
        $this->whtDeducted          = $whtDeducted          ?: array_fill(0, 12, 0.0);
        $this->incomeTax            = $incomeTax            ?: array_fill(0, 12, 0.0);
        $this->salaryTaxExpense     = $salaryTaxExpense     ?: array_fill(0, 12, 0.0);
        $this->socialInsExpense     = $socialInsExpense     ?: array_fill(0, 12, 0.0);
        $this->extraEquityInjection = $extraEquityInjection ?: array_fill(0, 12, 0.0);
        $this->prepaidLines         = $prepaidLines;
        $this->accrualLines         = $accrualLines;
        $this->ltInvData            = $ltInvData;
        $this->rouData              = $rouData;
        $this->leaseData            = $leaseData;
        $this->faPayable            = $faPayable          ?: array_fill(0, 12, 0.0);
        $this->otherRevReceivable   = $otherRevReceivable ?: array_fill(0, 12, 0.0);
        $this->faInterestPayable    = $faInterestPayable  ?: array_fill(0, 12, 0.0);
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

        // ── Notes Receivable: opening amount − cumulative collected ───
        $obNRData     = json_decode($ob->notes_receivable ?? '{}', true);
        $obNR         = (float) ($obNRData['amount'] ?? 0);
        $obNRSchedule = $obNRData['settlement_schedule'] ?? [];
        $obNRMonthly  = array_fill(0, 12, 0.0);
        foreach ($obNRSchedule as $entry) {
            $mi = $this->resolveMonthIndex($entry);
            if ($mi >= 0 && $mi < 12) $obNRMonthly[$mi] += (float) ($entry['amount'] ?? 0);
        }
        $obNRCumCollected = array_fill(0, 12, 0.0);
        $cumNR = 0.0;
        for ($i = 0; $i < 12; $i++) { $cumNR += $obNRMonthly[$i]; $obNRCumCollected[$i] = $cumNR; }

        // ── Notes Payable: opening amount − cumulative paid ───────────
        $obNPData     = json_decode($ob->notes_payable ?? '{}', true);
        $obNP         = (float) ($obNPData['amount'] ?? 0);
        $obNPSchedule = $obNPData['settlement_schedule'] ?? [];
        $obNPMonthly  = array_fill(0, 12, 0.0);
        foreach ($obNPSchedule as $entry) {
            $mi = $this->resolveMonthIndex($entry);
            if ($mi >= 0 && $mi < 12) $obNPMonthly[$mi] += (float) ($entry['amount'] ?? 0);
        }
        $obNPCumPaid = array_fill(0, 12, 0.0);
        $cumNP = 0.0;
        for ($i = 0; $i < 12; $i++) { $cumNP += $obNPMonthly[$i]; $obNPCumPaid[$i] = $cumNP; }

        // ── Other LT Assets: opening total − cumulative settled ───────
        $obOtherLtAssets      = $this->decodeJson($ob->other_lt_assets ?? null, []);
        $obOtherLtAssetTotal  = 0.0;
        $obOtherLtAssetSettled = array_fill(0, 12, 0.0);
        foreach ($obOtherLtAssets as $item) {
            $obOtherLtAssetTotal += (float) ($item['amount'] ?? 0);
            foreach ($item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) $obOtherLtAssetSettled[$mi] += (float) ($entry['amount'] ?? 0);
            }
        }
        // OB Other LT Liabilities: balance falls as each settlement is paid
        $obOtherLtLiabPaid = array_fill(0, 12, 0.0);
        foreach ($this->decodeJson($ob->other_lt_liabilities ?? null, []) as $item) {
            foreach (($item['settlement_schedule'] ?? []) as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) $obOtherLtLiabPaid[$mi] += (float) ($entry['amount'] ?? 0);
            }
        }
        $obOtherLtLiabCum = array_fill(0, 12, 0.0);
        $cumOtherLtLiab = 0.0;
        for ($i = 0; $i < 12; $i++) { $cumOtherLtLiab += $obOtherLtLiabPaid[$i]; $obOtherLtLiabCum[$i] = $cumOtherLtLiab; }
        $obOtherLtAssetCum = array_fill(0, 12, 0.0);
        $cumOtherLt = 0.0;
        for ($i = 0; $i < 12; $i++) { $cumOtherLt += $obOtherLtAssetSettled[$i]; $obOtherLtAssetCum[$i] = $cumOtherLt; }

        // ── AP schedule ───────────────────────────────────────────────
        $obAPData     = json_decode($ob->accounts_payable ?? '{}', true);
        $obAP         = (float) ($obAPData['amount'] ?? 0);
        $obAPSchedule = $obAPData['settlement_schedule'] ?? [];
        $obAPMonthly  = array_fill(0, 12, 0.0);
        foreach ($obAPSchedule as $entry) {
            $mi = $this->resolveMonthIndex($entry);
            if ($mi >= 0 && $mi < 12) $obAPMonthly[$mi] += (float) ($entry['amount'] ?? 0);
        }
        $obAPCumulativePaid = array_fill(0, 12, 0.0);
        $cumPaid = 0.0;
        for ($i = 0; $i < 12; $i++) {
            $cumPaid += $obAPMonthly[$i];
            $obAPCumulativePaid[$i] = $cumPaid;
        }

        // ── OB Other Debtors / Creditors ──────────────────────────────
        $obOtherDebtorItems   = $this->decodeJson($ob->other_debtors  ?? null, []);
        $obOtherCreditorItems = $this->decodeJson($ob->other_creditors ?? null, []);

        $obDebtorSettled   = [];
        $obCreditorSettled = [];

        foreach ($obOtherDebtorItems as $idx => $item) {
            $settled = array_fill(0, 12, 0.0);
            foreach ($item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) $settled[$mi] += (float) ($entry['amount'] ?? 0);
            }
            $obDebtorSettled[$idx] = $settled;
        }
        foreach ($obOtherCreditorItems as $idx => $item) {
            $settled = array_fill(0, 12, 0.0);
            foreach ($item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) $settled[$mi] += (float) ($entry['amount'] ?? 0);
            }
            $obCreditorSettled[$idx] = $settled;
        }

        // ── LT Investments: opening total + cumulative settlement ─────
        $ltInvItems      = $this->ltInvData['items'] ?? [];
        $ltSettlement    = $this->ltInvData['settlement_monthly'] ?? array_fill(0, 12, 0.0);
        $obLtInvTotal    = 0.0;
        foreach ($ltInvItems as $item) {
            $obLtInvTotal += (float) ($item['amount'] ?? 0);
        }

        // ── ROU Assets: opening total + monthly amortization ─────────
        $rouItems         = $this->rouData['items'] ?? [];
        $rouAmortMonthly  = $this->rouData['amortization_monthly'] ?? array_fill(0, 12, 0.0);
        $obRouTotal       = 0.0;
        foreach ($rouItems as $item) {
            $obRouTotal += (float) ($item['amount'] ?? 0);
        }

        // ── Lease Liabilities: opening + interest − rent ──────────────
        $leaseItems       = $this->leaseData['items'] ?? [];
        $leaseRentMonthly = $this->leaseData['rent_monthly']     ?? array_fill(0, 12, 0.0);
        $leaseIntMonthly  = $this->leaseData['interest_monthly'] ?? array_fill(0, 12, 0.0);
        $obLeaseTotal     = 0.0;
        foreach ($leaseItems as $item) {
            $obLeaseTotal += (float) ($item['amount'] ?? 0);
        }

        // ── Running balances ──────────────────────────────────────────
        $months                = [];
        $runningFALoan         = $obFALoan;
        $runningRetained       = $obRetainedEarnings;
        $cumulativeTaxBooked   = 0.0;
        $cumulativeWHTCredit   = 0.0;
        $runningVATPayable     = 0.0;
        $cumulativeExtraEquity = 0.0;
        $cumulativeLtSettled   = 0.0;
        $cumulativeRouAmort    = 0.0;
        $runningLeaseLiability = $obLeaseTotal;

        $runningOBDebtorBal   = [];
        $runningOBCreditorBal = [];
        foreach ($obOtherDebtorItems   as $idx => $item) $runningOBDebtorBal[$idx]   = (float) ($item['amount'] ?? 0);
        foreach ($obOtherCreditorItems as $idx => $item) $runningOBCreditorBal[$idx] = (float) ($item['amount'] ?? 0);

        for ($m = 0; $m < 12; $m++) {

            // ── Fixed Assets ──────────────────────────────────────────
            $netFixedAssets = $this->netFA[$m] ?? 0.0;

            // ── FA Loan ───────────────────────────────────────────────
            $runningFALoan += (float) ($this->faLoanDrawn[$m]   ?? 0);
            $runningFALoan -= (float) ($this->loanPrincipal[$m] ?? 0);
            $runningFALoan  = max(0.0, round($runningFALoan, 2));

            // ── LT Investments ────────────────────────────────────────
            // Balance = opening − cumulative settlement (dividends don't reduce it)
            $cumulativeLtSettled += (float) ($ltSettlement[$m] ?? 0);
            $ltInvBalance         = max(0.0, round($obLtInvTotal - $cumulativeLtSettled, 2));

            // ── ROU Assets ────────────────────────────────────────────
            // Balance = opening − cumulative amortization
            $cumulativeRouAmort += (float) ($rouAmortMonthly[$m] ?? 0);
            $rouBalance          = max(0.0, round($obRouTotal - $cumulativeRouAmort, 2));

            // ── Corporate Tax + WHT ───────────────────────────────────
            $cumulativeTaxBooked += ($this->incomeTax[$m] ?? 0);
            $cumulativeWHTCredit += ($this->whtDeducted[$m] ?? 0);
            $netTaxPosition       = $cumulativeTaxBooked - $cumulativeWHTCredit;
            $corpTaxLiability     = max(0.0, $netTaxPosition);
            $corpTaxAsset         = $netTaxPosition < 0 ? abs($netTaxPosition) : 0.0;
            $whtReceivable        = $corpTaxAsset;

            // ── VAT Payable ───────────────────────────────────────────
            if ($m > 0) $runningVATPayable = 0.0;
            $runningVATPayable += ($this->vatMonthly[$m] ?? 0);
            $runningVATPayable  = max(0, $runningVATPayable);

            // ── Salary & Social Payable ───────────────────────────────
            $salaryTaxPayable = abs((float) ($this->salaryTaxExpense[$m] ?? 0));
            $socialInsPayable = abs((float) ($this->socialInsExpense[$m] ?? 0));

            // ── Extra Equity ──────────────────────────────────────────
            $cumulativeExtraEquity += (float) ($this->extraEquityInjection[$m] ?? 0);

            // ── Cash / ODA / AR ───────────────────────────────────────
            $cashBalance = $this->cashFlow[$m]   ?? 0;
            $odaBalance  = $this->odaBalance[$m] ?? 0;
            $arRaw       = $this->arClosing[$m]  ?? 0;
            $apBalance   = max(0.0, round($obAP - $obAPCumulativePaid[$m], 2));

            $arBalance       = $arRaw >= 0 ? $arRaw  : 0.0;
            $deferredRevenue = $arRaw  < 0 ? abs($arRaw) : 0.0;

            // Other revenue billed but not yet collected is a receivable; collected
            // before it is earned is deferred revenue (ZSP-020).
            $orRaw = (float) ($this->otherRevReceivable[$m] ?? 0);
            if ($orRaw >= 0) {
                $arBalance += $orRaw;
            } else {
                $deferredRevenue += abs($orRaw);
            }

            // ── Notes Receivable balance ──────────────────────────────
            $nrBalance = max(0.0, round($obNR - $obNRCumCollected[$m], 2));

            // ── Notes Payable balance ─────────────────────────────────
            $npBalance = max(0.0, round($obNP - $obNPCumPaid[$m], 2));

            // ── Other LT Assets balance ───────────────────────────────
            $otherLtAssetBalance = max(0.0, round($obOtherLtAssetTotal - $obOtherLtAssetCum[$m], 2));

            // ── Lease Rent Liabilities (IFRS 16) ─────────────────────
            // Balance = prior balance + interest accrued − rent paid
            $runningLeaseLiability += (float) ($leaseIntMonthly[$m]  ?? 0);
            $runningLeaseLiability -= (float) ($leaseRentMonthly[$m] ?? 0);
            $runningLeaseLiability  = max(0.0, round($runningLeaseLiability, 2));

            // ── OTHER DEBTORS (Asset) ─────────────────────────────────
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

            // ── OTHER CREDITORS (Liability) ───────────────────────────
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
            // New assets bought on instalments: the part not yet paid is owed to the supplier (ZSP-017)
            $faOwed = (float) ($this->faPayable[$m] ?? 0);
            if ($faOwed > 0) {
                $otherCreditorRows[] = [
                    'label'   => 'Fixed Asset Suppliers (unpaid instalments)',
                    'balance' => round($faOwed, 2),
                    'source'  => 'fa_supplier',
                ];
            }
            // Interest on asset loans that is expensed every month but paid quarterly / semi-annually
            $faIntOwed = (float) ($this->faInterestPayable[$m] ?? 0);
            if ($faIntOwed > 0.005) {
                $otherCreditorRows[] = [
                    'label'   => 'Accrued Interest on Asset Loans',
                    'balance' => round($faIntOwed, 2),
                    'source'  => 'fa_loan_interest',
                ];
            }
            $otherCreditorsTotal = round(array_sum(array_column($otherCreditorRows, 'balance')), 2);

            // ── Totals ────────────────────────────────────────────────
            $totalAssets = round(
                $netFixedAssets
                + $ltInvBalance           // LT Investments
                + $rouBalance             // ROU Assets
                + $otherLtAssetBalance    // Other LT Assets
                + $arBalance
                + $nrBalance              // Notes Receivable
                + $cashBalance
                + $whtReceivable
                + $otherDebtorsTotal,
                2
            );

            $totalLiabilities = round(
                $runningFALoan
                + $odaBalance
                + $apBalance
                + $npBalance              // Notes Payable
                + max(0.0, round($obOtherLT - $obOtherLtLiabCum[$m], 2))
                + $runningLeaseLiability  // Lease Liability IFRS 16
                + $runningVATPayable
                + $corpTaxLiability
                + $salaryTaxPayable
                + $socialInsPayable
                + $deferredRevenue
                + $otherCreditorsTotal,
                2
            );

            $profitOfPeriod = ($this->netIncome[$m] ?? 0);

            $totalEquity = round(
                $obEquity
                + round($cumulativeExtraEquity, 2)
                + $runningRetained
                + $profitOfPeriod,
                2
            );

            $totalLE = round($totalLiabilities + $totalEquity, 2);

            $months[] = [
                'month_index'              => $m,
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
                'other_lt_liabilities'     => max(0.0, round($obOtherLT - $obOtherLtLiabCum[$m], 2)),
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
                'profit_of_period'         => round($profitOfPeriod, 2),
                'total_equity'             => $totalEquity,
                // Total
                'total_liabilities_equity' => $totalLE,
                'is_balanced'              => abs($totalAssets - $totalLE) < 1.0,
            ];

            $runningRetained += $profitOfPeriod;
        }

        return [
            'months'          => $months,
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
                'other_lt_assets'     => $obOtherLtAssetTotal,
                'lease_liability'     => $obLeaseTotal,
                'equity'              => $obEquity,
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────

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

    private function resolveMonthIndex(array $entry): int
    {
        if (isset($entry['month_index'])) {
            return (int) $entry['month_index'];
        }
        if (isset($entry['month']) && is_string($entry['month'])) {
            try {
                $planStart = $this->plan->start_date
                    ? Carbon::parse($this->plan->start_date)->startOfMonth()
                    : Carbon::create($this->plan->plan_year, 1, 1)->startOfMonth();
                $mi = (int) $planStart->diffInMonths(Carbon::parse($entry['month'])->startOfMonth());
                return ($mi >= 0 && $mi < 12) ? $mi : -1;
            } catch (\Exception $e) {
                return -1;
            }
        }
        return -1;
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