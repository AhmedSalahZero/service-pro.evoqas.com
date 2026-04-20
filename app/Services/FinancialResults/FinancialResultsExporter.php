<?php

namespace App\Services\FinancialResults;

use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FinancialResultsExporter
 *
 * Generates a multi-sheet Excel workbook for the Financial Results page.
 *
 * Sheets produced (in order):
 *   1. P&L          — Income Statement (monthly + annual)
 *   2. Cash Flow     — Full cash flow with ODA & policy
 *   3. Balance Sheet — Monthly snapshots
 *   4. ODA           — ODA ledger
 *
 * Usage (in FinancialResultsController):
 *
 *   $results  = (new FinancialResultsAggregator($plan))->build();
 *   $exporter = new FinancialResultsExporter($company, $plan, $results);
 *   return $exporter->download();
 *
 * Design rules:
 *   Navy  #0C447C — sheet header bands, section headers
 *   Teal  #1490A8 — column header row background
 *   Gold  #BA7517 — total / subtotal rows
 *   Cyan  #48C4D8 — number cells (no fill, just font)
 *   White #FFFFFF — label cells
 *   All numbers formatted as #,##0.00 with no trailing sign gymnastics.
 *   Negative numbers display natively (Excel default negative formatting).
 */
class FinancialResultsExporter
{
    // ── Brand palette (ARGB — Alpha + RGB) ───────────────────────────
    private const NAVY        = 'FF0C447C';
    private const TEAL        = 'FF1490A8';
    private const GOLD        = 'FFBA7517';
    private const GOLD_DIM    = 'FFFEF3C7'; // light gold tint for total rows
    private const CYAN        = 'FF48C4D8';
    private const WHITE       = 'FFFFFFFF';
    private const LIGHT_BG    = 'FFF1F5F9'; // very light slate — alternating body rows
    private const BODY_BG     = 'FFFFFFFF';
    private const SECTION_BG  = 'FFE0F2FE'; // light blue tint for section label rows
    private const TEXT_DARK   = 'FF1E293B';
    private const TEXT_MUTED  = 'FF475569';
    private const NUM_FMT     = '#,##0.00';
    private const NUM_FMT_0   = '#,##0';

    private Company            $company;
    private FinancialAnnualPlan $plan;
    private array              $results;
    private array              $months;   // ['Jan', 'Feb', ...]

    public function __construct(Company $company, FinancialAnnualPlan $plan, array $results)
    {
        $this->company = $company;
        $this->plan    = $plan;
        $this->results = $results;
        $this->months  = $results['month_labels'] ?? $this->defaultMonthLabels();
    }

    // ─────────────────────────────────────────────────────────────────
    //  PUBLIC — stream the workbook as a download response
    // ─────────────────────────────────────────────────────────────────
    public function download(): StreamedResponse
    {
        $spreadsheet = $this->build();
        $filename    = $this->filename();

        $response = new StreamedResponse(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        });

        $response->headers->set('Content-Type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition',
            "attachment; filename=\"{$filename}\"");
        $response->headers->set('Cache-Control', 'max-age=0');

        return $response;
    }

    // ─────────────────────────────────────────────────────────────────
    //  BUILD WORKBOOK
    // ─────────────────────────────────────────────────────────────────
    private function build(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('ZAVERO Service Pro')
            ->setTitle("Financial Results — {$this->plan->name}")
            ->setCompany($this->company->name);

        // Remove default sheet, then add ours
        $spreadsheet->removeSheetByIndex(0);

        $this->buildPLSheet($spreadsheet);
        $this->buildCashFlowSheet($spreadsheet);
        $this->buildBalanceSheetSheet($spreadsheet);
        $this->buildODASheet($spreadsheet);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    // ═════════════════════════════════════════════════════════════════
    //  SHEET 1 — P&L
    // ═════════════════════════════════════════════════════════════════
    private function buildPLSheet(Spreadsheet $spreadsheet): void
    {
        $ws = $spreadsheet->createSheet();
        $ws->setTitle('P&L');

        $pl      = $this->results['pl']      ?? [];
        $annual  = $pl['annual']             ?? [];
        $months  = $this->months;

        // ── Cover header ──────────────────────────────────────────────
        $lastCol = $this->colLetter(count($months) + 2); // A=label, B..M=months, N=annual
        $this->writeWorkbookHeader($ws, 'Income Statement (P&L)', $lastCol);

        // ── Column header row ─────────────────────────────────────────
        $headerRow = 4;
        $this->writeColumnHeaders($ws, $headerRow, $months);

        // ── Body rows ─────────────────────────────────────────────────
        $r = $headerRow + 1;

        // Revenue section
        $r = $this->writeSectionHeader($ws, $r, '📥 REVENUE');
        $r = $this->writeRow($ws, $r, 'Gross Service Revenue',      $pl['gross_revenue']  ?? [], $annual['gross_revenue']  ?? 0, false, 1);
        $r = $this->writeRow($ws, $r, 'Other Revenue (Gross)',       $pl['other_rev_gross']?? [], $annual['other_rev_gross']?? 0, false, 1);
        $r = $this->writeRow($ws, $r, 'Other Revenue Costs',         $pl['other_rev_costs']?? [], $annual['other_rev_costs']?? 0, false, 1, true);
        $r = $this->writeTotalRow($ws, $r, 'Total Revenue',           $pl['total_revenue']  ?? [], $annual['total_revenue']  ?? 0);
        $r++;

        // Cost of Service
        $r = $this->writeSectionHeader($ws, $r, '🏗 COST OF SERVICE');
        $r = $this->writeRow($ws, $r, 'COS Manpower',                $pl['cos_manpower']   ?? [], $pl['annual']['cost_of_service'] ?? 0, false, 1, true, false); // individual
        $r = $this->writeRow($ws, $r, 'COS Manpower',                $pl['cos_manpower']   ?? [], null, false, 1, true, true);
        // Re-do correctly:
        $r--;
        // Remove the duplicate — write cleanly:
        $cosManpower  = $pl['cos_manpower']   ?? array_fill(0, 12, 0);
        $cosExpenses  = $pl['cos_expenses']   ?? array_fill(0, 12, 0);
        $directCust   = $pl['direct_customer']?? array_fill(0, 12, 0);
        $cosTotal     = $pl['cost_of_service']?? array_fill(0, 12, 0);

        $r = $this->writeRow($ws, $r, 'COS Manpower',          $cosManpower,                     array_sum($cosManpower),  false, 1, true);
        $r = $this->writeRow($ws, $r, 'COS Expenses',           $cosExpenses,                     array_sum($cosExpenses),  false, 1, true);
        $r = $this->writeRow($ws, $r, 'Direct Customer Expenses',$directCust,                     array_sum($directCust),   false, 1, true);
        $r = $this->writeTotalRow($ws, $r, 'Total Cost of Service', $cosTotal, $annual['cost_of_service'] ?? 0, true);
        $r++;

        // Gross Profit
        $r = $this->writeTotalRow($ws, $r, '✦ GROSS PROFIT',    $pl['gross_profit'] ?? [], $annual['gross_profit'] ?? 0, false, true);
        $r++;

        // OPEX
        $r = $this->writeSectionHeader($ws, $r, '📊 OPERATING EXPENSES (OPEX)');

        $salesManpower = $pl['sales_manpower'] ?? array_fill(0, 12, 0);
        $salesExpenses = $pl['sales_expenses'] ?? array_fill(0, 12, 0);
        $adminManpower = $pl['admin_manpower'] ?? array_fill(0, 12, 0);
        $adminExpenses = $pl['admin_expenses'] ?? array_fill(0, 12, 0);
        $totalSales    = $pl['total_sales']    ?? array_fill(0, 12, 0);
        $totalAdmin    = $pl['total_admin']    ?? array_fill(0, 12, 0);
        $bonusMonthly  = $pl['employee_bonus'] ?? array_fill(0, 12, 0);

        $r = $this->writeRow($ws, $r, 'Sales & Marketing Manpower', $salesManpower, array_sum($salesManpower), false, 1, true);
        $r = $this->writeRow($ws, $r, 'Sales & Marketing Expenses',  $salesExpenses, array_sum($salesExpenses), false, 1, true);
        $r = $this->writeSubtotalRow($ws, $r, 'Total Sales & Marketing', $totalSales, $annual['sales_expenses'] ?? 0, true);

        $r = $this->writeRow($ws, $r, 'Admin & G&A Manpower',        $adminManpower, array_sum($adminManpower), false, 1, true);
        $r = $this->writeRow($ws, $r, 'Admin & G&A Expenses',         $adminExpenses, array_sum($adminExpenses), false, 1, true);
        $r = $this->writeSubtotalRow($ws, $r, 'Total Admin & G&A',   $totalAdmin, $annual['admin_expenses'] ?? 0, true);

        if (array_sum(array_map('abs', $bonusMonthly)) > 0) {
            $r = $this->writeRow($ws, $r, 'Employee Bonus',            $bonusMonthly, $annual['employee_bonus'] ?? 0, false, 1, true);
        }

        $r = $this->writeTotalRow($ws, $r, 'Total OPEX',              $pl['total_opex'] ?? [], $annual['total_admin_opex'] ?? 0, true);
        $r++;

        // EBITDA
        $r = $this->writeTotalRow($ws, $r, '✦ EBITDA',                 $pl['ebitda'] ?? [], $annual['ebitda'] ?? 0, false, true);
        $r++;

        // D&A
        $r = $this->writeSectionHeader($ws, $r, '📉 DEPRECIATION & AMORTIZATION');
        $depreciation = $pl['depreciation']     ?? array_fill(0, 12, 0);
        $rouAmort     = $pl['rou_amortization'] ?? array_fill(0, 12, 0);
        $totalDA      = $pl['total_da']         ?? array_fill(0, 12, 0);

        $r = $this->writeRow($ws, $r, 'Depreciation (FA)',            $depreciation, $annual['depreciation']    ?? 0, false, 1, true);
        if (array_sum(array_map('abs', $rouAmort)) > 0) {
            $r = $this->writeRow($ws, $r, 'ROU Asset Amortization',   $rouAmort, $annual['rou_amortization'] ?? 0, false, 1, true);
        }
        $r = $this->writeTotalRow($ws, $r, 'Total D&A',               $totalDA, $annual['total_da'] ?? 0, true);
        $r++;

        // EBIT
        $r = $this->writeTotalRow($ws, $r, '✦ EBIT',                   $pl['ebit'] ?? [], $annual['ebit'] ?? 0, false, true);
        $r++;

        // Other Income
        $ltDividends = $pl['lt_dividends'] ?? array_fill(0, 12, 0);
        if (array_sum(array_map('abs', $ltDividends)) > 0) {
            $r = $this->writeSectionHeader($ws, $r, '💰 OTHER INCOME');
            $r = $this->writeRow($ws, $r, 'Dividends / (Loss) from LT Investments', $ltDividends, $annual['lt_dividends'] ?? 0, false, 1);
            $r++;
        }

        // Finance Costs
        $r = $this->writeSectionHeader($ws, $r, '🏦 FINANCE COSTS');
        $faLoanInterest = $pl['fa_loan_interest'] ?? array_fill(0, 12, 0);
        $odaInterest    = $pl['oda_interest']     ?? array_fill(0, 12, 0);
        $leaseInterest  = $pl['lease_interest']   ?? array_fill(0, 12, 0);
        $totalInterest  = $pl['total_interest']   ?? array_fill(0, 12, 0);

        $r = $this->writeRow($ws, $r, 'FA Loan Interest',             $faLoanInterest, $annual['fa_loan_interest'] ?? 0, false, 1, true);
        $r = $this->writeRow($ws, $r, 'ODA Interest',                  $odaInterest,    $annual['oda_interest']     ?? 0, false, 1, true);
        if (array_sum(array_map('abs', $leaseInterest)) > 0) {
            $r = $this->writeRow($ws, $r, 'Lease Interest (IFRS 16)', $leaseInterest,  $annual['lease_interest']  ?? 0, false, 1, true);
        }
        $r = $this->writeTotalRow($ws, $r, 'Total Finance Costs',     $totalInterest, $annual['total_interest'] ?? 0, true);
        $r++;

        // EBT
        $r = $this->writeTotalRow($ws, $r, '✦ EBT (Earnings Before Tax)', $pl['ebt'] ?? [], $annual['ebt'] ?? 0, false, true);
        $r = $this->writeRow($ws, $r, 'Income Tax',                    $pl['income_tax'] ?? [], $annual['income_tax'] ?? 0, false, 1, true);
        $r++;

        // Net Income
        $r = $this->writeTotalRow($ws, $r, '✦ NET INCOME',             $pl['net_income'] ?? [], $annual['net_income'] ?? 0, false, true, true);

        // ── Column widths ─────────────────────────────────────────────
        $this->setColumnWidths($ws, count($months));
        $this->freezePanes($ws, $headerRow);
    }

    // ═════════════════════════════════════════════════════════════════
    //  SHEET 2 — CASH FLOW
    // ═════════════════════════════════════════════════════════════════
    private function buildCashFlowSheet(Spreadsheet $spreadsheet): void
    {
        $ws = $spreadsheet->createSheet();
        $ws->setTitle('Cash Flow');

        $cf     = $this->results['cash_flow']      ?? [];
        $oda    = $this->results['oda']             ?? [];
        $months = $this->months;
        $lastCol = $this->colLetter(count($months) + 2);

        $this->writeWorkbookHeader($ws, 'Cash Flow Statement', $lastCol);
        $headerRow = 4;
        $this->writeColumnHeaders($ws, $headerRow, $months);

        $r = $headerRow + 1;

        // Beginning cash
        $beginCash = $cf['beginning_cash'] ?? array_fill(0, 12, 0);
        $r = $this->writeTotalRow($ws, $r, 'Beginning Cash & Banks', $beginCash, array_sum($beginCash));
        $r++;

        // ── INFLOWS ───────────────────────────────────────────────────
        $r = $this->writeSectionHeader($ws, $r, '📥 CASH INFLOWS');

        $r = $this->writeRow($ws, $r, 'Collections from Service Revenue',     $cf['cash_collected']       ?? [], array_sum($cf['cash_collected']       ?? []), false, 1);
        $r = $this->writeRow($ws, $r, 'AR Collection (Opening Balance)',       $cf['ob_ar_collected']      ?? [], array_sum($cf['ob_ar_collected']      ?? []), false, 1);
        $r = $this->writeRow($ws, $r, 'Notes Receivable Collection (OB)',      $cf['nr_collected']         ?? [], array_sum($cf['nr_collected']         ?? []), false, 1);

        // Other Debtor detail rows
        foreach ($cf['other_debtor_rows'] ?? [] as $row) {
            $r = $this->writeRow($ws, $r, '  ' . ($row['label'] ?? 'Other Debtor'), $row['monthly'] ?? [], $row['annual'] ?? 0, false, 2);
        }

        $r = $this->writeRow($ws, $r, 'Other Revenue Cash Collected',          $cf['other_rev_cash']       ?? [], array_sum($cf['other_rev_cash']       ?? []), false, 1);

        // LT Investment inflows
        foreach ($cf['lt_dividend_rows'] ?? [] as $row) {
            $r = $this->writeRow($ws, $r, '  Dividends — ' . ($row['label'] ?? ''), $row['monthly'] ?? [], $row['annual'] ?? 0, false, 2);
        }
        foreach ($cf['lt_settlement_rows'] ?? [] as $row) {
            $r = $this->writeRow($ws, $r, '  Settlement — ' . ($row['label'] ?? ''), $row['monthly'] ?? [], $row['annual'] ?? 0, false, 2);
        }

        $r = $this->writeRow($ws, $r, 'FA Loan Withdrawal',                    $cf['fa_loan_drawn']        ?? [], array_sum($cf['fa_loan_drawn']        ?? []), false, 1);
        $r = $this->writeRow($ws, $r, 'ODA Drawdown',                          $oda['oda_drawdown']        ?? [], array_sum($oda['oda_drawdown']        ?? []), false, 1);
        $r = $this->writeRow($ws, $r, 'Extra Equity Injection',                 $oda['extra_equity_injection'] ?? [], array_sum($oda['extra_equity_injection'] ?? []), false, 1);

        $r = $this->writeTotalRow($ws, $r, 'Total Cash Inflows',               $cf['total_inflows']        ?? [], array_sum($cf['total_inflows']        ?? []));
        $r++;

        // ── OUTFLOWS ──────────────────────────────────────────────────
        $r = $this->writeSectionHeader($ws, $r, '📤 CASH OUTFLOWS');

        $r = $this->writeRow($ws, $r, 'Net Salary Payments',                   $cf['net_salary_paid']       ?? [], array_sum($cf['net_salary_paid']       ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'Employee Bonus Payments',               $cf['bonus_payment_cash']    ?? [], array_sum($cf['bonus_payment_cash']    ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'Operating Expense Payments',            $cf['expense_payments']      ?? [], array_sum($cf['expense_payments']      ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'Other Revenue Cost Payments',           $cf['other_rev_cost_payments']?? [], array_sum($cf['other_rev_cost_payments']?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'Salary Taxes Payment',                  $cf['salary_tax_paid']       ?? [], array_sum($cf['salary_tax_paid']       ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'Social Insurance Payment',              $cf['social_ins_paid']       ?? [], array_sum($cf['social_ins_paid']       ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'VAT Payment',                           $cf['vat_paid']              ?? [], array_sum($cf['vat_paid']              ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'Corporate Taxes Payment',               $cf['tax_paid']              ?? [], array_sum($cf['tax_paid']              ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'Fixed Assets — Supplier Payment',       $cf['fa_supplier_payment']   ?? [], array_sum($cf['fa_supplier_payment']   ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'FA Loan Installments',                  $cf['loan_principal']        ?? [], array_sum($cf['loan_principal']        ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'FA Loan Interest Payments',             $cf['loan_interest']         ?? [], array_sum($cf['loan_interest']         ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'ODA Settlement',                        $oda['oda_settlement']       ?? [], array_sum($oda['oda_settlement']       ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'ODA Interest Payments',                 $oda['oda_interest']         ?? [], array_sum($oda['oda_interest']         ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'AP Payment (Opening Balance)',           $cf['ob_ap_paid']            ?? [], array_sum($cf['ob_ap_paid']            ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'Notes Payable Payment (Opening Balance)',$cf['ob_np_paid']            ?? [], array_sum($cf['ob_np_paid']            ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'Lease Rent Payments (IFRS 16)',         $cf['lease_rent_paid']       ?? [], array_sum($cf['lease_rent_paid']       ?? []), false, 1, true);

        foreach ($cf['other_creditor_rows'] ?? [] as $row) {
            $r = $this->writeRow($ws, $r, '  ' . ($row['label'] ?? 'Other Creditor'), $row['monthly'] ?? [], $row['annual'] ?? 0, false, 2, true);
        }

        $r = $this->writeRow($ws, $r, 'OB Loan Installments',                  $cf['ob_loan_installments']  ?? [], array_sum($cf['ob_loan_installments']  ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'Other LT Liabilities Settlement',        $cf['other_lt_liabilities']  ?? [], array_sum($cf['other_lt_liabilities']  ?? []), false, 1, true);

        $r = $this->writeTotalRow($ws, $r, 'Total Cash Outflows',              $cf['total_outflows']        ?? [], array_sum($cf['total_outflows']        ?? []), true);
        $r++;

        // ── CASH POLICY ───────────────────────────────────────────────
        $r = $this->writeSectionHeader($ws, $r, '🛡 MINIMUM CASH BALANCE POLICY');
        $r = $this->writeRow($ws, $r, 'Net Cash Before Policy',                $oda['net_cash_before_policy']         ?? [], array_sum($oda['net_cash_before_policy'] ?? []));
        $r = $this->writeRow($ws, $r, 'Minimum Cash Balance Required',         $oda['min_cash_required']              ?? [], array_sum($oda['min_cash_required']       ?? []));
        $r = $this->writeRow($ws, $r, 'Extra Cash Injections Required',        $oda['extra_cash_injections_required'] ?? [], array_sum($oda['extra_cash_injections_required'] ?? []));
        $r = $this->writeRow($ws, $r, 'Extra Equity Injection (Manual)',        $oda['extra_equity_injection']         ?? [], array_sum($oda['extra_equity_injection']  ?? []));
        $r = $this->writeTotalRow($ws, $r, 'Net Cash After Policy',            $oda['net_cash_after_policy']          ?? [], array_sum($oda['net_cash_after_policy']   ?? []));
        $r++;

        // ── ENDING ────────────────────────────────────────────────────
        $endingCash = $cf['ending_cash'] ?? $oda['cumulative_cash'] ?? array_fill(0, 12, 0);
        $r = $this->writeTotalRow($ws, $r, '✦ Ending Cash & Banks (Cumulative)', $endingCash, array_sum($endingCash), false, true, true);

        $this->setColumnWidths($ws, count($months));
        $this->freezePanes($ws, $headerRow);
    }

    // ═════════════════════════════════════════════════════════════════
    //  SHEET 3 — BALANCE SHEET
    // ═════════════════════════════════════════════════════════════════
    private function buildBalanceSheetSheet(Spreadsheet $spreadsheet): void
    {
        $ws = $spreadsheet->createSheet();
        $ws->setTitle('Balance Sheet');

        $bs     = $this->results['balance_sheet'] ?? [];
        $months = $this->months;
        $lastCol = $this->colLetter(count($months) + 2);

        // Flatten monthly snapshots into named arrays
        $snap = $this->flattenBalanceSheet($bs);

        $this->writeWorkbookHeader($ws, 'Balance Sheet — Monthly Snapshots', $lastCol);
        $headerRow = 4;
        $this->writeColumnHeaders($ws, $headerRow, $months, false); // no "Annual" on BS

        $r = $headerRow + 1;

        // ── NON-CURRENT ASSETS ────────────────────────────────────────
        $r = $this->writeSectionHeader($ws, $r, '🏗 NON-CURRENT ASSETS');
        $r = $this->writeRow($ws, $r, 'Fixed Assets — Gross',         $snap['gross_fa']        ?? [], null, false, 1);
        $r = $this->writeRow($ws, $r, 'Accumulated Depreciation',      $snap['accum_dep']       ?? [], null, false, 1, true);
        $r = $this->writeRow($ws, $r, 'Fixed Assets — Net',            $snap['net_fa']          ?? [], null, false, 1);
        if ($this->hasValues($snap['lt_investments'] ?? [])) {
            $r = $this->writeRow($ws, $r, 'Long-Term Investments',     $snap['lt_investments']  ?? [], null, false, 1);
        }
        if ($this->hasValues($snap['rou_assets'] ?? [])) {
            $r = $this->writeRow($ws, $r, 'ROU Assets (IFRS 16)',      $snap['rou_assets']      ?? [], null, false, 1);
        }
        if ($this->hasValues($snap['other_lt_assets'] ?? [])) {
            $r = $this->writeRow($ws, $r, 'Other Long-Term Assets',    $snap['other_lt_assets'] ?? [], null, false, 1);
        }
        $r = $this->writeTotalRow($ws, $r, 'Total Non-Current Assets', $snap['total_nca']       ?? [], null);
        $r++;

        // ── CURRENT ASSETS ────────────────────────────────────────────
        $r = $this->writeSectionHeader($ws, $r, '💧 CURRENT ASSETS');
        $r = $this->writeRow($ws, $r, 'Cash & Banks',                  $snap['cash']            ?? [], null, false, 1);
        $r = $this->writeRow($ws, $r, 'Accounts Receivable',           $snap['ar_closing']      ?? [], null, false, 1);
        if ($this->hasValues($snap['notes_receivable'] ?? [])) {
            $r = $this->writeRow($ws, $r, 'Notes Receivable',          $snap['notes_receivable']?? [], null, false, 1);
        }
        $r = $this->writeRow($ws, $r, 'WHT Receivable',                $snap['wht_receivable']  ?? [], null, false, 1);
        $r = $this->writeRow($ws, $r, 'Deferred Tax Asset (WHT)',      $snap['deferred_tax']    ?? [], null, false, 1);
        $r = $this->writeTotalRow($ws, $r, 'Total Current Assets',     $snap['total_ca']        ?? [], null);
        $r++;

        // ── TOTAL ASSETS ──────────────────────────────────────────────
        $r = $this->writeTotalRow($ws, $r, '✦ TOTAL ASSETS',           $snap['total_assets']    ?? [], null, false, true, true);
        $r++;

        // ── NON-CURRENT LIABILITIES ───────────────────────────────────
        $r = $this->writeSectionHeader($ws, $r, '🏦 NON-CURRENT LIABILITIES');
        $r = $this->writeRow($ws, $r, 'ODA Facility',                  $snap['oda_balance']     ?? [], null, false, 1, true);
        $r = $this->writeRow($ws, $r, 'FA Loan Balance',               $snap['loan_balance']    ?? [], null, false, 1, true);
        if ($this->hasValues($snap['lease_liability'] ?? [])) {
            $r = $this->writeRow($ws, $r, 'Lease Rent Liability (IFRS 16)', $snap['lease_liability'] ?? [], null, false, 1, true);
        }
        if ($this->hasValues($snap['notes_payable'] ?? [])) {
            $r = $this->writeRow($ws, $r, 'Notes Payable',             $snap['notes_payable']   ?? [], null, false, 1, true);
        }
        $r = $this->writeTotalRow($ws, $r, 'Total Non-Current Liabilities', $snap['total_ncl'] ?? [], null, true);
        $r++;

        // ── CURRENT LIABILITIES ───────────────────────────────────────
        $r = $this->writeSectionHeader($ws, $r, '📋 CURRENT LIABILITIES');
        $r = $this->writeRow($ws, $r, 'VAT Payable',                   $snap['vat_payable']     ?? [], null, false, 1, true);
        $r = $this->writeRow($ws, $r, 'Corporate Tax Payable',         $snap['tax_payable']     ?? [], null, false, 1, true);
        $r = $this->writeRow($ws, $r, 'Salary Tax Payable',            $snap['salary_tax']      ?? [], null, false, 1, true);
        $r = $this->writeRow($ws, $r, 'Social Insurance Payable',      $snap['social_ins']      ?? [], null, false, 1, true);
        $r = $this->writeTotalRow($ws, $r, 'Total Current Liabilities',$snap['total_cl']        ?? [], null, true);
        $r++;

        // ── TOTAL LIABILITIES ─────────────────────────────────────────
        $r = $this->writeTotalRow($ws, $r, '✦ TOTAL LIABILITIES',      $snap['total_liabilities']?? [], null, true, true);
        $r++;

        // ── EQUITY ───────────────────────────────────────────────────
        $r = $this->writeSectionHeader($ws, $r, '💼 EQUITY');
        $r = $this->writeRow($ws, $r, 'Opening Equity',                $snap['opening_equity']  ?? [], null, false, 1);
        $r = $this->writeRow($ws, $r, 'Extra Equity Injection (Cumul.)',$snap['extra_equity']   ?? [], null, false, 1);
        $r = $this->writeRow($ws, $r, 'Retained Earnings (Cumul.)',    $snap['retained_earnings']?? [], null, false, 1);
        $r = $this->writeTotalRow($ws, $r, 'Total Equity',             $snap['total_equity']    ?? [], null);
        $r++;

        // ── TOTAL L+E ─────────────────────────────────────────────────
        $this->writeTotalRow($ws, $r, '✦ TOTAL LIABILITIES + EQUITY',  $snap['total_liab_equity'] ?? [], null, false, true, true);

        $this->setColumnWidths($ws, count($months), false); // no Annual column on BS
        $this->freezePanes($ws, $headerRow);
    }

    // ═════════════════════════════════════════════════════════════════
    //  SHEET 4 — ODA
    // ═════════════════════════════════════════════════════════════════
    private function buildODASheet(Spreadsheet $spreadsheet): void
    {
        $ws = $spreadsheet->createSheet();
        $ws->setTitle('ODA Ledger');

        $oda    = $this->results['oda'] ?? [];
        $months = $this->months;
        $lastCol = $this->colLetter(count($months) + 2);

        $this->writeWorkbookHeader($ws, 'ODA (Overdraft Facility) Ledger', $lastCol);
        $headerRow = 4;
        $this->writeColumnHeaders($ws, $headerRow, $months);

        $r = $headerRow + 1;
        $r = $this->writeRow($ws, $r, 'ODA Opening Balance',      $oda['oda_opening']    ?? [], array_sum($oda['oda_opening']    ?? []));
        $r = $this->writeRow($ws, $r, 'ODA Drawdown',              $oda['oda_drawdown']   ?? [], array_sum($oda['oda_drawdown']   ?? []));
        $r = $this->writeRow($ws, $r, 'ODA Settlement',            $oda['oda_settlement'] ?? [], array_sum($oda['oda_settlement'] ?? []), false, 1, true);
        $r = $this->writeRow($ws, $r, 'ODA Interest',              $oda['oda_interest']   ?? [], array_sum($oda['oda_interest']   ?? []), false, 1, true);
        $r = $this->writeTotalRow($ws, $r, 'ODA Ending Balance',   $oda['oda_balance']    ?? [], array_sum($oda['oda_balance']    ?? []));

        $this->setColumnWidths($ws, count($months));
        $this->freezePanes($ws, $headerRow);
    }

    // ═════════════════════════════════════════════════════════════════
    //  ROW WRITERS
    // ═════════════════════════════════════════════════════════════════

    /**
     * Write a standard body row.
     *
     * @param  Worksheet  $ws
     * @param  int        $row
     * @param  string     $label
     * @param  array      $monthly      12 values (0-indexed)
     * @param  float|null $annual       null = omit annual column (for BS)
     * @param  bool       $bold
     * @param  int        $indent       0=none, 1=standard, 2=deep
     * @param  bool       $isExpense    shade negatives in expense tint
     * @param  bool       $skipRow      internal: skip this row (for dedup guard)
     * @return int new row index
     */
    private function writeRow(
        Worksheet $ws,
        int       $row,
        string    $label,
        array     $monthly,
        float|null $annual  = null,
        bool      $bold     = false,
        int       $indent   = 0,
        bool      $isExpense = false,
        bool      $skipRow  = false
    ): int {
        if ($skipRow) return $row;

        $col = 1; // A = 1 in PhpSpreadsheet
        $bgColor = ($row % 2 === 0) ? self::LIGHT_BG : self::BODY_BG;

        // Label cell
        $labelCell = $ws->getCellByColumnAndRow($col, $row);
        $prefix    = $indent === 2 ? '        ' : ($indent === 1 ? '    ' : '');
        $labelCell->setValue($prefix . $label);
        $this->applyLabelStyle($ws, $col, $row, $bold, $bgColor);
        $col++;

        // Monthly values
        foreach (array_slice($monthly, 0, 12) as $val) {
            $cell = $ws->getCellByColumnAndRow($col, $row);
            $cell->setValue(round((float) $val, 2));
            $this->applyNumberStyle($ws, $col, $row, $bold, $bgColor, $isExpense);
            $col++;
        }

        // Annual
        if ($annual !== null) {
            $cell = $ws->getCellByColumnAndRow($col, $row);
            $cell->setValue(round($annual, 2));
            $this->applyNumberStyle($ws, $col, $row, $bold, $bgColor, $isExpense, true);
        }

        return $row + 1;
    }

    /** Write a section header row (Navy band, white text) */
    private function writeSectionHeader(Worksheet $ws, int $row, string $label): int
    {
        $totalCols = count($this->months) + 2; // label + 12 + annual
        $ws->mergeCells("A{$row}:" . $this->colLetter($totalCols) . $row);
        $cell = $ws->getCell("A{$row}");
        $cell->setValue($label);

        $ws->getStyle("A{$row}:" . $this->colLetter($totalCols) . $row)->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['argb' => self::WHITE], 'size' => 10],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT,
                            'vertical'   => Alignment::VERTICAL_CENTER,
                            'indent'     => 1],
        ]);
        $ws->getRowDimension($row)->setRowHeight(20);

        return $row + 1;
    }

    /** Write a gold total row */
    private function writeTotalRow(
        Worksheet  $ws,
        int        $row,
        string     $label,
        array      $monthly,
        float|null $annual    = null,
        bool       $isExpense = false,
        bool       $bigTotal  = false,
        bool       $doubleUnderline = false
    ): int {
        $col = 1;

        // Label
        $labelCell = $ws->getCellByColumnAndRow($col, $row);
        $labelCell->setValue($label);
        $this->applyTotalLabelStyle($ws, $col, $row, $bigTotal);
        $col++;

        foreach (array_slice($monthly, 0, 12) as $val) {
            $ws->getCellByColumnAndRow($col, $row)->setValue(round((float) $val, 2));
            $this->applyTotalNumberStyle($ws, $col, $row, $isExpense, $bigTotal, $doubleUnderline);
            $col++;
        }

        if ($annual !== null) {
            $ws->getCellByColumnAndRow($col, $row)->setValue(round($annual, 2));
            $this->applyTotalNumberStyle($ws, $col, $row, $isExpense, $bigTotal, $doubleUnderline, true);
        }

        $ws->getRowDimension($row)->setRowHeight(18);

        return $row + 1;
    }

    /** Write a subtotal row (teal tint, bold but not full gold) */
    private function writeSubtotalRow(
        Worksheet  $ws,
        int        $row,
        string     $label,
        array      $monthly,
        float|null $annual    = null,
        bool       $isExpense = false
    ): int {
        $col = 1;

        $ws->getCellByColumnAndRow($col, $row)->setValue('  ' . $label);
        $ws->getStyleByColumnAndRow($col, $row)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => self::TEXT_DARK]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE0F2FE']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1],
        ]);
        $col++;

        foreach (array_slice($monthly, 0, 12) as $val) {
            $ws->getCellByColumnAndRow($col, $row)->setValue(round((float) $val, 2));
            $ws->getStyleByColumnAndRow($col, $row)->applyFromArray([
                'font'         => ['bold' => true, 'color' => ['argb' => self::TEXT_DARK]],
                'fill'         => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE0F2FE']],
                'alignment'    => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                'numberFormat' => ['formatCode' => self::NUM_FMT],
            ]);
            $col++;
        }

        if ($annual !== null) {
            $ws->getCellByColumnAndRow($col, $row)->setValue(round($annual, 2));
            $ws->getStyleByColumnAndRow($col, $row)->applyFromArray([
                'font'         => ['bold' => true, 'color' => ['argb' => self::GOLD]],
                'fill'         => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE0F2FE']],
                'alignment'    => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                'numberFormat' => ['formatCode' => self::NUM_FMT],
            ]);
        }

        return $row + 1;
    }

    // ═════════════════════════════════════════════════════════════════
    //  HEADER WRITERS
    // ═════════════════════════════════════════════════════════════════

    private function writeWorkbookHeader(Worksheet $ws, string $title, string $lastCol): void
    {
        // Row 1 — Company + Plan name (Navy banner)
        $ws->mergeCells("A1:{$lastCol}1");
        $ws->getCell('A1')->setValue("{$this->company->name}  ·  {$this->plan->name}  ·  {$this->plan->plan_year}  ·  {$this->plan->study_currency}");
        $ws->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 13, 'color' => ['argb' => self::WHITE]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1,
                            'vertical'   => Alignment::VERTICAL_CENTER],
        ]);
        $ws->getRowDimension(1)->setRowHeight(28);

        // Row 2 — Sheet title (Teal)
        $ws->mergeCells("A2:{$lastCol}2");
        $ws->getCell('A2')->setValue($title);
        $ws->getStyle("A2:{$lastCol}2")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 11, 'color' => ['argb' => self::WHITE]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::TEAL]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1,
                            'vertical'   => Alignment::VERTICAL_CENTER],
        ]);
        $ws->getRowDimension(2)->setRowHeight(22);

        // Row 3 — Meta info
        $ws->mergeCells("A3:{$lastCol}3");
        $stage = $this->results['plan']['stage_label'] ?? 'Master Plan';
        $ws->getCell('A3')->setValue("Stage: {$stage}  ·  Generated: " . now()->format('d M Y H:i'));
        $ws->getStyle("A3:{$lastCol}3")->applyFromArray([
            'font'      => ['italic' => true, 'size' => 9, 'color' => ['argb' => self::TEXT_MUTED]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1],
        ]);
        $ws->getRowDimension(3)->setRowHeight(16);
    }

    private function writeColumnHeaders(Worksheet $ws, int $row, array $months, bool $includeAnnual = true): void
    {
        $col = 1;

        $ws->getCellByColumnAndRow($col, $row)->setValue('');
        $ws->getStyleByColumnAndRow($col, $row)->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['argb' => self::WHITE]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::TEAL]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
        ]);
        $col++;

        foreach ($months as $label) {
            $ws->getCellByColumnAndRow($col, $row)->setValue($label);
            $ws->getStyleByColumnAndRow($col, $row)->applyFromArray([
                'font'      => ['bold' => true, 'color' => ['argb' => self::WHITE]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::TEAL]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'borders'   => ['left' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF1E3A5F']]],
            ]);
            $col++;
        }

        if ($includeAnnual) {
            $ws->getCellByColumnAndRow($col, $row)->setValue('Annual');
            $ws->getStyleByColumnAndRow($col, $row)->applyFromArray([
                'font'      => ['bold' => true, 'color' => ['argb' => self::WHITE]],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::GOLD]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'borders'   => ['left' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['argb' => 'FF7C4F10']]],
            ]);
        }

        $ws->getRowDimension($row)->setRowHeight(18);
    }

    // ═════════════════════════════════════════════════════════════════
    //  STYLE HELPERS
    // ═════════════════════════════════════════════════════════════════

    private function applyLabelStyle(Worksheet $ws, int $col, int $row, bool $bold, string $bg): void
    {
        $ws->getStyleByColumnAndRow($col, $row)->applyFromArray([
            'font'      => ['bold' => $bold, 'color' => ['argb' => self::TEXT_DARK], 'size' => 9],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $bg]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    private function applyNumberStyle(
        Worksheet $ws,
        int  $col,
        int  $row,
        bool $bold,
        string $bg,
        bool $isExpense = false,
        bool $isAnnual  = false
    ): void {
        $ws->getStyleByColumnAndRow($col, $row)->applyFromArray([
            'font'         => [
                'bold'  => $bold || $isAnnual,
                'color' => ['argb' => $isAnnual ? self::GOLD : self::TEXT_DARK],
                'size'  => 9,
            ],
            'fill'         => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $isAnnual ? self::GOLD_DIM : $bg]],
            'alignment'    => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
            'numberFormat' => ['formatCode' => self::NUM_FMT],
        ]);
    }

    private function applyTotalLabelStyle(Worksheet $ws, int $col, int $row, bool $big): void
    {
        $ws->getStyleByColumnAndRow($col, $row)->applyFromArray([
            'font'      => ['bold' => true, 'size' => $big ? 10 : 9, 'color' => ['argb' => $big ? self::NAVY : self::TEXT_DARK]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::GOLD_DIM]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1,
                            'vertical'   => Alignment::VERTICAL_CENTER],
            'borders'   => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => self::GOLD]]],
        ]);
    }

    private function applyTotalNumberStyle(
        Worksheet $ws,
        int  $col,
        int  $row,
        bool $isExpense,
        bool $big,
        bool $doubleUnderline,
        bool $isAnnual = false
    ): void {
        $border = $doubleUnderline
            ? ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['argb' => self::GOLD]]
            : ['borderStyle' => Border::BORDER_THIN,   'color' => ['argb' => self::GOLD]];

        $ws->getStyleByColumnAndRow($col, $row)->applyFromArray([
            'font'         => [
                'bold'  => true,
                'size'  => $big ? 10 : 9,
                'color' => ['argb' => $isAnnual ? self::GOLD : ($big ? self::NAVY : self::TEXT_DARK)],
            ],
            'fill'         => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::GOLD_DIM]],
            'alignment'    => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
            'numberFormat' => ['formatCode' => self::NUM_FMT],
            'borders'      => ['top' => $border],
        ]);
    }

    // ═════════════════════════════════════════════════════════════════
    //  BALANCE SHEET FLATTEN HELPER
    //  Converts the monthly-snapshot array from BalanceSheetBuilder
    //  into named 12-element arrays (index 0..11).
    // ═════════════════════════════════════════════════════════════════
    private function flattenBalanceSheet(array $bs): array
    {
        $keys = [
            'gross_fa', 'accum_dep', 'net_fa',
            'lt_investments', 'rou_assets', 'other_lt_assets',
            'total_nca',
            'cash', 'ar_closing', 'notes_receivable',
            'wht_receivable', 'deferred_tax',
            'total_ca',
            'total_assets',
            'oda_balance', 'loan_balance', 'lease_liability', 'notes_payable',
            'total_ncl',
            'vat_payable', 'tax_payable', 'salary_tax', 'social_ins',
            'total_cl',
            'total_liabilities',
            'opening_equity', 'extra_equity', 'retained_earnings', 'total_equity',
            'total_liab_equity',
        ];

        $snap = [];
        foreach ($keys as $key) {
            $snap[$key] = array_fill(0, 12, 0.0);
        }

        // BalanceSheetBuilder returns an array of 12 monthly snapshot arrays.
        // Each snapshot is an associative array. We transpose into column vectors.
        $monthly = $bs['monthly'] ?? $bs;
        if (is_array($monthly)) {
            foreach ($monthly as $m => $snapshot) {
                if (! is_array($snapshot) || $m >= 12) continue;
                foreach ($keys as $key) {
                    if (isset($snapshot[$key])) {
                        $snap[$key][$m] = (float) $snapshot[$key];
                    }
                }
            }
        }

        return $snap;
    }

    // ═════════════════════════════════════════════════════════════════
    //  LAYOUT HELPERS
    // ═════════════════════════════════════════════════════════════════

    private function setColumnWidths(Worksheet $ws, int $numMonths, bool $hasAnnual = true): void
    {
        // Column A — label column
        $ws->getColumnDimensionByColumn(1)->setWidth(38);

        // Month columns B..M
        for ($c = 2; $c <= $numMonths + 1; $c++) {
            $ws->getColumnDimensionByColumn($c)->setWidth(12);
        }

        // Annual column
        if ($hasAnnual) {
            $ws->getColumnDimensionByColumn($numMonths + 2)->setWidth(14);
        }
    }

    private function freezePanes(Worksheet $ws, int $headerRow): void
    {
        // Freeze first column and header rows
        $ws->freezePane('B' . ($headerRow + 1));
    }

    // ═════════════════════════════════════════════════════════════════
    //  UTILITY
    // ═════════════════════════════════════════════════════════════════

    /** Convert 1-based column index to Excel letter (A, B, … Z, AA …) */
    private function colLetter(int $col): string
    {
        return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
    }

    private function hasValues(array $arr): bool
    {
        return array_sum(array_map('abs', $arr)) > 0;
    }

    private function filename(): string
    {
        $company = preg_replace('/[^A-Za-z0-9_\-]/', '_', $this->company->name);
        $plan    = preg_replace('/[^A-Za-z0-9_\-]/', '_', $this->plan->name);

        return "Financial_Results_{$company}_{$plan}_" . date('Ymd') . '.xlsx';
    }

    private function defaultMonthLabels(): array
    {
        $start = Carbon::parse($this->plan->start_date ?? now()->startOfYear());
        $labels = [];
        for ($i = 0; $i < 12; $i++) {
            $labels[] = $start->copy()->addMonths($i)->format('M');
        }
        return $labels;
    }
}