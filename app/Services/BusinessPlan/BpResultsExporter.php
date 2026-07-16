<?php

namespace App\Services\FinancialResults;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

/**
 * FinancialResultsExporter
 *
 * Builds the Excel workbook (Income Statement, Balance Sheet, Cash Flow)
 * and returns the raw XLSX bytes.
 *
 * Row definitions mirror FinancialResults.vue exactly — including all
 * per-stream sub-rows, groupHeaders, OB lines, Sukuk issuance lines,
 * min-cash-policy rows, etc.
 *
 * Usage:
 *   $bytes = FinancialResultsExporter::export($monthly, $studyMonths, $study, $actuals, $expenseLines, $manpowerDeptLines);
 */
class FinancialResultsExporter
{
    // ── Colour palette (ARGB) ─────────────────────────────────────────────────
    private const NAVY    = 'FF0B1120';
    private const PANEL   = 'FF1E293B';
    private const BLUE    = 'FF3B82F6';
    private const CYAN    = 'FF22D3EE';
    private const WHITE   = 'FFFFFFFF';
    private const GRAY    = 'FFE2E8F0';
    private const GREEN   = 'FF22C55E';
    private const RED     = 'FFEF4444';

    // ── Stream labels (same as Vue) ───────────────────────────────────────────
    private const STREAM_LABELS = [
        'leasing'            => 'Leasing',
        'ijara_mortgage'     => 'Ijara Mortgage',
        'direct_factoring'   => 'Direct Factoring',
        'reverse_factoring'  => 'Reverse Factoring',
        'portfolio_mortgage' => 'Portfolio Mortgage',
        'micro_finance'      => 'Microfinance',
        'consumer_finance'   => 'Consumer Finance',
        'sukuk'              => 'Sukuk',
    ];

    // ═════════════════════════════════════════════════════════════════════════
    //  Entry point
    // ═════════════════════════════════════════════════════════════════════════
    public static function export(
        array  $monthly,
        array  $studyMonths,
        object $study,
        array  $actuals           = [],
        array  $expenseLines      = [],
        array  $manpowerDeptLines = []
    ): string {
        $self = new self();

        $streams     = json_decode($study->products ?? '[]', true) ?? [];
        $loanStreams = array_values(array_filter($streams, fn($s) => $s !== 'securitization'));
        $hasSec      = in_array('securitization', $streams);
        $hasMF       = in_array('micro_finance',  $streams);
        $hasSukuk    = in_array('sukuk',           $streams);
        $odaStreams   = array_values(array_filter($loanStreams, fn($s) => in_array($s, ['direct_factoring','micro_finance','consumer_finance'])));

        $spreadsheet = new Spreadsheet();

        // Sheet 1 — Income Statement
        $self->buildIncomeStatementSheet(
            $spreadsheet->getActiveSheet(),
            $monthly, $studyMonths, $study,
            $loanStreams, $hasSec, $hasMF, $hasSukuk, $odaStreams,
            $expenseLines, $manpowerDeptLines
        );
        $spreadsheet->getActiveSheet()->setTitle('Income Statement');

        // Sheet 2 — Balance Sheet
        $bsSheet = $spreadsheet->createSheet();
        $self->buildBalanceSheetSheet(
            $bsSheet, $monthly, $studyMonths, $study,
            $loanStreams, $hasSukuk, $expenseLines
        );
        $bsSheet->setTitle('Balance Sheet');

        // Sheet 3 — Cash Flow
        $cfSheet = $spreadsheet->createSheet();
        $self->buildCashFlowSheet(
            $cfSheet, $monthly, $studyMonths, $study,
            $loanStreams, $hasSec, $hasMF, $hasSukuk, $odaStreams,
            $expenseLines
        );
        $cfSheet->setTitle('Cash Flow');

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        return ob_get_clean();
    }

    // ═════════════════════════════════════════════════════════════════════════
    //  INCOME STATEMENT
    // ═════════════════════════════════════════════════════════════════════════
    private function buildIncomeStatementSheet(
        $sheet,
        array  $monthly,
        array  $studyMonths,
        object $study,
        array  $loanStreams,
        bool   $hasSec,
        bool   $hasMF,
        bool   $hasSukuk,
        array  $odaStreams,
        array  $expenseLines,
        array  $manpowerDeptLines
    ): void {
        $this->writeHeader($sheet, 'Income Statement — ' . $study->name, $studyMonths);

        $ccKey = fn(string $cc) => strtolower(preg_replace('/[^a-z0-9]+/', '_', trim($cc)));
        $cosMpLines  = array_filter($manpowerDeptLines, fn($l) => $ccKey($l['cost_center'] ?? '') === 'cost_of_service');
        $opexMpLines = array_filter($manpowerDeptLines, fn($l) => $ccKey($l['cost_center'] ?? '') !== 'cost_of_service');

        $rows = [];

        // ── REVENUE ────────────────────────────────────────────────────────
        $rows[] = ['label' => 'REVENUE', 'type' => 'section'];

        // Interest / Discount Income — group header + per-stream sub-rows
        $rows[] = ['label' => '  Interest / Discount Income', 'key' => 'accrued_revenue', 'type' => 'group'];
        foreach ($loanStreams as $sk) {
            $rows[] = ['label' => '    ↳ ' . (self::STREAM_LABELS[$sk] ?? $sk), 'key' => "{$sk}_accrued_revenue", 'type' => 'sub'];
        }
        $rows[] = ['label' => '  Opening Balance — Portfolio Interest Income',      'key' => 'ob_portfolio_interest_income'];
        $rows[] = ['label' => '  Opening Balance — Corridor Change Gain / (Loss)',  'key' => 'ob_corridor_change_gain_loss'];

        // Admin Fee Income — group header + per-stream sub-rows
        $rows[] = ['label' => '  Administration Fee Income', 'key' => 'admin_fee_income', 'type' => 'group'];
        foreach ($loanStreams as $sk) {
            $rows[] = ['label' => '    ↳ ' . (self::STREAM_LABELS[$sk] ?? $sk), 'key' => "{$sk}_admin_fee_income", 'type' => 'sub'];
        }

        if ($hasMF) {
            $rows[] = ['label' => '  Microfinance Setup Fees', 'key' => 'micro_finance_setup_fee_income'];
        }

        $rows[] = ['label' => '  Collection Revenue',           'key' => 'collection_revenue'];
        if ($hasSec) {
            $rows[] = ['label' => '  Securitization Gain / (Loss)', 'key' => 'securitization_profit_loss'];
        }
        $rows[] = ['label' => 'Total Revenue', 'key' => 'total_revenue', 'type' => 'total'];
        $rows[] = ['spacer' => true];

        // ── COST OF SERVICE ───────────────────────────────────────────────
        $rows[] = ['label' => 'COST OF SERVICE', 'type' => 'section'];

        // Bank MTL Funding Cost — group + per-stream sub-rows
        $rows[] = ['label' => '  Bank MTL Funding Cost', 'key' => 'bank_funding_cost', 'type' => 'group'];
        foreach ($loanStreams as $sk) {
            $rows[] = ['label' => '    ↳ ' . (self::STREAM_LABELS[$sk] ?? $sk), 'key' => "{$sk}_bank_funding_cost", 'type' => 'sub'];
        }
        $rows[] = ['label' => '  Opening Balance — Portfolio Loan Interest', 'key' => 'ob_portfolio_loan_interest'];

        // ODA Funding Cost — group + per-stream sub-rows
        if (count($odaStreams) > 0) {
            $rows[] = ['label' => '  ODA Funding Cost', 'key' => 'oda_funding_cost', 'type' => 'group'];
            foreach ($odaStreams as $sk) {
                $rows[] = ['label' => '    ↳ ' . (self::STREAM_LABELS[$sk] ?? $sk), 'key' => "{$sk}_oda_funding_cost", 'type' => 'sub'];
            }
        }

        if ($hasSec) {
            $rows[] = ['label' => '  Securitization Expense',    'key' => 'securitization_expense'];
            $rows[] = ['label' => '  MTL Early Settlement Exp.', 'key' => 'settlement_expense'];
        }

        // ECL Provision — group + per-stream sub-rows
        $rows[] = ['label' => '  ECL Provision', 'key' => 'ecl_provision', 'type' => 'group'];
        foreach ($loanStreams as $sk) {
            $rows[] = ['label' => '    ↳ ' . (self::STREAM_LABELS[$sk] ?? $sk), 'key' => "{$sk}_ecl_provision", 'type' => 'sub'];
        }

        foreach ($cosMpLines as $ml) {
            $rows[] = ['label' => '  Salaries — ' . ($ml['dept_name'] ?? ''), 'key' => $ml['key']];
        }

        $rows[] = ['label' => 'Gross Profit', 'key' => 'gross_profit', 'type' => 'total'];
        $rows[] = ['spacer' => true];

        // ── OPERATING EXPENSES ────────────────────────────────────────────
        $rows[] = ['label' => 'OPERATING EXPENSES', 'type' => 'section'];
        foreach ($opexMpLines as $ml) {
            $rows[] = ['label' => '  Salaries — ' . ($ml['dept_name'] ?? ''), 'key' => $ml['key']];
        }
        foreach ($expenseLines as $el) {
            $rows[] = ['label' => '  ' . ($el['label'] ?? ''), 'key' => $el['key']];
        }
        $rows[] = ['label' => 'EBITDA', 'key' => 'ebitda', 'type' => 'total'];
        $rows[] = ['spacer' => true];

        // ── DEPRECIATION ──────────────────────────────────────────────────
        $rows[] = ['label' => 'DEPRECIATION', 'type' => 'section'];
        $rows[] = ['label' => '  Opening Balance FA Dep.', 'key' => 'dep_existing_fa'];
        $rows[] = ['label' => '  New Assets Dep.',         'key' => 'dep_new_fa'];
        $rows[] = ['label' => '  Total Depreciation',      'key' => 'total_depreciation'];
        $rows[] = ['label' => 'EBIT',                      'key' => 'ebit', 'type' => 'total'];
        $rows[] = ['spacer' => true];

        // ── OTHER ITEMS ───────────────────────────────────────────────────
        $rows[] = ['label' => 'OTHER ITEMS', 'type' => 'section'];
        $rows[] = ['label' => '  Surplus Cash Interest Income',               'key' => 'surplus_cash_interest_income'];
        $rows[] = ['label' => '  Opening Balance — Dividend from Investment', 'key' => 'ob_lt_invest_dividends'];
        $rows[] = ['label' => '  FA Bank Loan Interest',                      'key' => 'fa_loan_interest_expense'];
        $rows[] = ['label' => '  Opening Balance — Lease / ROU Interest',     'key' => 'ob_lease_rent_interest'];
        if ($hasSukuk) {
            $rows[] = ['label' => '  Sukuk Issuance Financing Cost', 'key' => 'sukuk_issuance_net_financing_cost'];
        }
        $rows[] = ['label' => 'EBT (Pre-Tax Profit)', 'key' => 'ebt', 'type' => 'total'];
        $rows[] = ['spacer' => true];
        $rows[] = ['label' => '  Income Tax',  'key' => 'income_tax'];
        $rows[] = ['label' => 'NET PROFIT',    'key' => 'net_profit', 'type' => 'total'];

        $this->writeRows($sheet, $rows, $monthly, $studyMonths);
    }

    // ═════════════════════════════════════════════════════════════════════════
    //  BALANCE SHEET
    // ═════════════════════════════════════════════════════════════════════════
    private function buildBalanceSheetSheet(
        $sheet,
        array  $monthly,
        array  $studyMonths,
        object $study,
        array  $loanStreams,
        bool   $hasSukuk,
        array  $expenseLines
    ): void {
        $this->writeHeader($sheet, 'Balance Sheet — ' . $study->name, $studyMonths);

        // Per-stream portfolio sub-rows
        $streamPortfolioRows = [];
        foreach ($loanStreams as $sk) {
            if (!isset(self::STREAM_LABELS[$sk])) continue;
            $streamPortfolioRows[] = [
                'label' => '    ↳ ' . self::STREAM_LABELS[$sk],
                'key'   => "bs_portfolio_{$sk}",
                'type'  => 'sub',
            ];
        }

        // Other Debtors sub-rows (prepaid expenses)
        $debtorSubRows   = [];
        $debtorSubRows[] = ['label' => '    ↳ Opening Balance Other Debtors', 'key' => 'bs_ob_other_debtors', 'type' => 'sub'];
        foreach ($expenseLines as $el) {
            if (!empty($el['bs_deb_key'])) {
                $debtorSubRows[] = ['label' => '    ↳ ' . ($el['label'] ?? ''), 'key' => $el['bs_deb_key'], 'type' => 'sub'];
            }
        }

        // Other Creditors sub-rows (accrued expenses)
        $creditorSubRows   = [];
        $creditorSubRows[] = ['label' => '    ↳ Opening Balance Other Creditors', 'key' => 'bs_ob_other_creditors', 'type' => 'sub'];
        foreach ($expenseLines as $el) {
            if (!empty($el['bs_cred_key'])) {
                $creditorSubRows[] = ['label' => '    ↳ ' . ($el['label'] ?? ''), 'key' => $el['bs_cred_key'], 'type' => 'sub'];
            }
        }

        $rows = [];

        // ── NON-CURRENT ASSETS ────────────────────────────────────────────
        $rows[] = ['label' => 'NON-CURRENT ASSETS',         'type' => 'section'];
        $rows[] = ['label' => '  Gross Fixed Assets',        'key'  => 'bs_gross_fa'];
        $rows[] = ['label' => '  Accumulated Depreciation',  'key'  => 'bs_accum_dep'];
        $rows[] = ['label' => '  Net Fixed Assets',          'key'  => 'bs_net_fa'];
        $rows[] = ['label' => '  Long-Term Investments',     'key'  => 'bs_lt_investments'];
        $rows[] = ['label' => '  Other Long-Term Assets',    'key'  => 'bs_other_lt_assets'];
        $rows[] = ['label' => '  Right-of-Use Assets',       'key'  => 'bs_rou_assets'];
        $rows[] = ['spacer' => true];

        // ── LOAN PORTFOLIO ────────────────────────────────────────────────
        $rows[] = ['label' => 'LOAN PORTFOLIO',              'type' => 'section'];
        $rows[] = ['label' => '  Outstanding Portfolio',     'key'  => 'bs_portfolio', 'type' => 'group'];
        $rows[] = ['label' => '    ↳ Opening Balance — Portfolio Outstanding', 'key' => 'bs_ob_portfolio', 'type' => 'sub'];
        foreach ($streamPortfolioRows as $r) {
            $rows[] = $r;
        }
        $rows[] = ['label' => '  (ECL Reserve)',                                 'key' => 'bs_ecl_reserve'];
        $rows[] = ['label' => '  Accrued Revenue (Non-Monthly Streams)',         'key' => 'bs_accrued_revenue'];
        $rows[] = ['spacer' => true];

        // ── CURRENT ASSETS ────────────────────────────────────────────────
        $rows[] = ['label' => 'CURRENT ASSETS',              'type' => 'section'];
        $rows[] = ['label' => '  Cash & Banks',              'key'  => 'bs_cash'];
        $rows[] = ['label' => '  Other Debtors (Prepaid Expenses)', 'key' => 'bs_other_debtors', 'type' => 'group'];
        foreach ($debtorSubRows as $r) {
            $rows[] = $r;
        }
        $rows[] = ['spacer' => true];
        $rows[] = ['label' => 'TOTAL ASSETS',                'key'  => 'bs_total_assets', 'type' => 'total'];
        $rows[] = ['spacer' => true];

        // ── LIABILITIES ───────────────────────────────────────────────────
        $rows[] = ['label' => 'LIABILITIES',                              'type' => 'section'];
        $rows[] = ['label' => '  Portfolio Funding Loans',                'key'  => 'bs_portfolio_loans'];
        $rows[] = ['label' => '  ODA Facilities',                         'key'  => 'bs_oda'];
        $rows[] = ['label' => '  Deferred Revenue (DF+PM)',               'key'  => 'bs_deferred_revenue'];
        if ($hasSukuk) {
            $rows[] = ['label' => '  Sukuk Issuance Liability',           'key'  => 'bs_sukuk_liability'];
            $rows[] = ['label' => '  Accrued Sukuk Distribution',         'key'  => 'bs_accrued_sukuk_dist'];
        }
        $rows[] = ['label' => '  FA Bank Loan',                           'key'  => 'bs_fa_bank_loan'];
        $rows[] = ['label' => '  FA Supplier Payable',                    'key'  => 'bs_fa_supplier_payable'];
        $rows[] = ['label' => '  LT Bank Loans (Opening)',                'key'  => 'bs_lt_bank_loans'];
        $rows[] = ['label' => '  Lease Rent Liabilities',                 'key'  => 'bs_lease_rent_liabilities'];
        $rows[] = ['label' => '  Other LT Liabilities',                   'key'  => 'bs_other_lt_liabilities'];
        $rows[] = ['label' => '  Corporate Tax Payable',                  'key'  => 'bs_tax_payable'];
        $rows[] = ['label' => '  Salary Tax Payable',                     'key'  => 'bs_salary_tax_payable'];
        $rows[] = ['label' => '  Social Ins. Payable',                    'key'  => 'bs_social_ins_payable'];
        $rows[] = ['label' => '  Accrued Bank Interest Payable',          'key'  => 'bs_accrued_expense'];
        $rows[] = ['label' => '  Other Creditors (Accrued Expenses)',     'key'  => 'bs_other_creditors', 'type' => 'group'];
        foreach ($creditorSubRows as $r) {
            $rows[] = $r;
        }
        $rows[] = ['label' => 'Total Liabilities',                        'key'  => 'bs_total_liabilities', 'type' => 'subtotal'];
        $rows[] = ['spacer' => true];

        // ── EQUITY ────────────────────────────────────────────────────────
        $rows[] = ['label' => 'SHAREHOLDERS EQUITY',                      'type' => 'section'];
        $rows[] = ['label' => '  Paid-up Capital',                        'key'  => 'bs_paid_up_capital'];
        $rows[] = ['label' => '  Extra Equity Injections',                'key'  => 'bs_extra_equity_injections'];
        $rows[] = ['label' => '  Legal Reserve',                          'key'  => 'bs_legal_reserve'];
        $rows[] = ['label' => '  FRA Reserve',                            'key'  => 'bs_fra_reserve'];
        $rows[] = ['label' => '  General Reserve',                        'key'  => 'bs_general_reserve'];
        $rows[] = ['label' => '  Retained Earnings (B/F)',                'key'  => 'bs_retained_earnings'];
        $rows[] = ['label' => '  Net Profit (Period)',                    'key'  => 'bs_net_profit_period'];
        $rows[] = ['label' => 'Total Equity',                             'key'  => 'bs_total_equity',     'type' => 'subtotal'];
        $rows[] = ['spacer' => true];
        $rows[] = ['label' => 'TOTAL LIABILITIES & EQUITY',               'key'  => 'bs_total_liab_equity', 'type' => 'total'];
        $rows[] = ['spacer' => true];
        $rows[] = ['label' => '✓ Balance Check (should = 0)',              'key'  => 'bs_check'];

        $this->writeRows($sheet, $rows, $monthly, $studyMonths);
    }

    // ═════════════════════════════════════════════════════════════════════════
    //  CASH FLOW
    // ═════════════════════════════════════════════════════════════════════════
    private function buildCashFlowSheet(
        $sheet,
        array  $monthly,
        array  $studyMonths,
        object $study,
        array  $loanStreams,
        bool   $hasSec,
        bool   $hasMF,
        bool   $hasSukuk,
        array  $odaStreams,
        array  $expenseLines
    ): void {
        $this->writeHeader($sheet, 'Cash Flow — ' . $study->name, $studyMonths);

        $rows = [];

        // Opening balance
        $rows[] = ['label' => 'Cash & Bank — Beginning Balance', 'key' => 'cf_cash_beginning_balance'];
        $rows[] = ['spacer' => true];

        // ── OPERATING ACTIVITIES ──────────────────────────────────────────
        $rows[] = ['label' => 'OPERATING ACTIVITIES', 'type' => 'section'];
        $rows[] = ['label' => '  Surplus Cash Interest Income', 'key' => 'cf_surplus_cash_interest'];
        $rows[] = ['spacer' => true];

        // Per-stream collections
        foreach ($loanStreams as $sk) {
            $label = $sk === 'direct_factoring'
                ? '  Direct Factoring Face Value Collected'
                : '  ' . (self::STREAM_LABELS[$sk] ?? $sk) . ' Collection';
            $rows[] = ['label' => $label, 'key' => "cf_collection_{$sk}"];
        }
        if ($hasSec) {
            $rows[] = ['label' => '  Securitization Collections', 'key' => 'collection_revenue'];
        }
        $rows[] = ['label' => '  ↳ Admin Fee Collections (All Products)', 'key' => 'cf_admin_fee_collection', 'type' => 'sub'];
        $rows[] = ['spacer' => true];

        // Per-stream disbursements
        foreach ($loanStreams as $sk) {
            $label = $sk === 'direct_factoring'
                ? '  Direct Factoring Face Value Disbursed'
                : '  ' . (self::STREAM_LABELS[$sk] ?? $sk) . ' Disbursements';
            $rows[] = ['label' => $label, 'key' => "cf_disbursement_{$sk}"];
        }
        $rows[] = ['spacer' => true];

        // Per-stream bank loans received
        foreach ($loanStreams as $sk) {
            $rows[] = ['label' => '  ' . (self::STREAM_LABELS[$sk] ?? $sk) . ' Bank Loan Received', 'key' => "cf_bank_received_{$sk}"];
        }
        // Per-stream ODA received
        foreach ($odaStreams as $sk) {
            $rows[] = ['label' => '  ' . (self::STREAM_LABELS[$sk] ?? $sk) . ' ODA Received', 'key' => "cf_oda_received_{$sk}"];
        }
        $rows[] = ['spacer' => true];

        // Securitization lines
        if ($hasSec) {
            $rows[] = ['label' => '  Securitization NPV Proceeds',          'key' => 'cf_securitization_npv'];
            $rows[] = ['label' => '  MTL Early Settlement Payment',         'key' => 'cf_securitization_mtl_principal'];
            $rows[] = ['label' => '  MTL Early Settlement Expense Payment', 'key' => 'cf_securitization_settlement'];
            $rows[] = ['label' => '  Securitization Expense Paid',          'key' => 'cf_securitization_expense'];
        }

        $rows[] = ['label' => '  Bank Funding Payment (Principal + Interest)',              'key' => 'cf_bank_funding_payment'];
        $rows[] = ['label' => '  ODA Withdrawal',                                           'key' => 'cf_extra_oda_withdrawal'];
        $rows[] = ['label' => '  ODA Settlements',                                          'key' => 'cf_oda_settlements'];
        $rows[] = ['label' => '  Manpower — Net Salary Paid',                               'key' => 'cf_manpower_paid'];
        $rows[] = ['label' => '  Salary Tax Paid (Prior Month)',                             'key' => 'cf_salary_tax_paid'];
        $rows[] = ['label' => '  Social Insurance Paid (Prior Month)',                       'key' => 'cf_social_ins_paid'];

        foreach ($expenseLines as $el) {
            if (!empty($el['cf_key'])) {
                $rows[] = ['label' => '  ' . ($el['label'] ?? '') . ' (paid)', 'key' => $el['cf_key']];
            }
        }

        $rows[] = ['label' => '  Tax Paid',                                                  'key' => 'cf_tax_paid'];
        $rows[] = ['label' => '  OB Other Debtors Collected',                                'key' => 'cf_ob_other_deb_settled'];
        $rows[] = ['label' => '  OB Other Creditors Paid',                                   'key' => 'cf_ob_other_cred_paid'];
        $rows[] = ['label' => '  Opening Balance — Portfolio Principal Collected',            'key' => 'cf_ob_portfolio_principal_collected'];
        $rows[] = ['label' => '  Opening Balance — Portfolio Interest Collected',             'key' => 'cf_ob_portfolio_interest_collected'];
        $rows[] = ['label' => '  Opening Balance — Corridor Change Gain / (Loss)',            'key' => 'cf_ob_corridor_change'];
        if ($hasMF) {
            $rows[] = ['label' => '  Microfinance Setup Fees Collected', 'key' => 'cf_micro_finance_setup_fee'];
        }
        $rows[] = ['label' => 'Net Operating Cash Flow', 'key' => 'cf_net_operating', 'type' => 'total'];
        $rows[] = ['spacer' => true];

        // ── INVESTING ACTIVITIES ──────────────────────────────────────────
        $rows[] = ['label' => 'INVESTING ACTIVITIES',                             'type' => 'section'];
        $rows[] = ['label' => '  CAPEX — FA Supplier Pmts',                       'key'  => 'cf_capex'];
        $rows[] = ['label' => '  OB LT Investments Settled',                      'key'  => 'cf_ob_lt_invest_settled'];
        $rows[] = ['label' => '  Opening Balance — LT Investment Dividends',      'key'  => 'cf_ob_lt_invest_dividends'];
        $rows[] = ['label' => '  OB Other LT Assets Settled',                     'key'  => 'cf_ob_other_lt_settled'];
        $rows[] = ['label' => '  OB ROU Assets Settled',                          'key'  => 'cf_ob_rou_settled'];
        $rows[] = ['label' => 'Net Investing Cash Flow',                           'key'  => 'cf_net_investing', 'type' => 'total'];
        $rows[] = ['spacer' => true];

        // ── FINANCING ACTIVITIES ──────────────────────────────────────────
        $rows[] = ['label' => 'FINANCING ACTIVITIES',                             'type' => 'section'];
        $rows[] = ['label' => '  FA Bank Loan Drawdown',                           'key'  => 'cf_fa_loan_drawdown'];
        $rows[] = ['label' => '  FA Bank Loan Repayment',                          'key'  => 'cf_fa_loan_repayment'];
        $rows[] = ['label' => '  FA Bank Loan Interest Paid',                      'key'  => 'cf_fa_loan_interest'];
        $rows[] = ['label' => '  Equity Injection (FA)',                            'key'  => 'cf_fa_equity_injection'];

        // Per-stream equity injections
        foreach ($loanStreams as $sk) {
            $rows[] = ['label' => '  ' . (self::STREAM_LABELS[$sk] ?? $sk) . ' Equity Injection', 'key' => "cf_equity_injection_{$sk}"];
        }
        $rows[] = ['label' => '  Total Portfolio Equity Injection',               'key'  => 'cf_total_portfolio_equity_injection'];
        $rows[] = ['label' => '  OB LT Bank Loan Principal Repaid',               'key'  => 'cf_ob_lt_bank_loan_paid'];
        $rows[] = ['label' => '  OB LT Bank Loan Interest Paid',                  'key'  => 'cf_ob_lt_bank_interest_paid'];
        $rows[] = ['label' => '  OB Lease Rent Paid',                            'key'  => 'cf_ob_lease_rent_paid'];
        $rows[] = ['label' => '  OB Other LT Liabilities Paid',                   'key'  => 'cf_ob_other_lt_liab_paid'];
        $rows[] = ['label' => '  OB Dividends Paid',                              'key'  => 'cf_ob_dividends_paid'];
        if ($hasSukuk) {
            $rows[] = ['label' => '  Sukuk Issuance — Proceeds Received',         'key'  => 'cf_sukuk_proceeds_received'];
            $rows[] = ['label' => '  Sukuk Issuance — Distribution Paid',         'key'  => 'cf_sukuk_distribution_paid'];
            $rows[] = ['label' => '  Sukuk Issuance — Principal Repaid',          'key'  => 'cf_sukuk_principal_repaid'];
            $rows[] = ['label' => '  Sukuk Issuance — Issuance Cost (Cash)',      'key'  => 'cf_sukuk_issuance_cost_cash'];
        }
        $rows[] = ['label' => 'Net Financing Cash Flow',                          'key'  => 'cf_net_financing', 'type' => 'total'];
        $rows[] = ['spacer' => true];

        // ── NET + POLICY ──────────────────────────────────────────────────
        $rows[] = ['label' => 'Net Cash Before Minimum Cash Balance Policy',      'key'  => 'cf_net_change',      'type' => 'total'];
        $rows[] = ['spacer' => true];
        $rows[] = ['label' => 'MINIMUM CASH BALANCE POLICY',                      'type' => 'section'];
        $rows[] = ['label' => '  Minimum Cash Balance Required',                  'key'  => 'cf_min_cash_balance'];
        $rows[] = ['label' => '    ↳ Fixed Component',                            'key'  => 'cf_min_cash_fixed',                'type' => 'sub'];
        $rows[] = ['label' => '    ↳ From Disbursements Component',               'key'  => 'cf_min_cash_from_disbursements',   'type' => 'sub'];
        $rows[] = ['label' => '    ↳ From Costs Component',                       'key'  => 'cf_min_cash_from_costs',           'type' => 'sub'];
        $rows[] = ['spacer' => true];
        $rows[] = ['label' => 'Net Cash After Minimum Cash Balance Policy',       'key'  => 'cf_net_after_policy', 'type' => 'total'];
        $rows[] = ['spacer' => true];
        $rows[] = ['label' => 'Cumulative Cash Balance (Ending)',                 'key'  => 'cf_cumulative_cash',  'type' => 'total'];

        $this->writeRows($sheet, $rows, $monthly, $studyMonths);
    }

    // ═════════════════════════════════════════════════════════════════════════
    //  SHARED HELPERS
    // ═════════════════════════════════════════════════════════════════════════

    /**
     * Write title row (row 1) + month header columns.
     */
    private function writeHeader($sheet, string $title, array $studyMonths): void
    {
        $sheet->getColumnDimension('A')->setWidth(48);
        for ($c = 1; $c <= count($studyMonths); $c++) {
            $sheet->getColumnDimensionByColumn($c + 1)->setWidth(14);
        }

        $sheet->setCellValue('A1', $title);
        $ts = $sheet->getStyle('A1');
        $ts->getFont()->setBold(true)->setSize(12)->getColor()->setARGB(self::WHITE);
        $ts->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::NAVY);

        foreach ($studyMonths as $i => $ym) {
            $col = $i + 2;
            $sheet->setCellValueByColumnAndRow($col, 1, $ym);
            $s = $sheet->getStyleByColumnAndRow($col, 1);
            $s->getFont()->setBold(true)->getColor()->setARGB(self::BLUE);
            $s->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::NAVY);
            $s->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }
    }

    /**
     * Write a normalised row array to the sheet starting at row 2.
     *
     * Row 'type' values:
     *   'section'  → cyan bold header band
     *   'total'    → navy bg, green/red value
     *   'subtotal' → slightly lighter navy, green/red value
     *   'group'    → bold expandable group header (dark blue tint)
     *   'sub'      → italic muted indent — the ↳ detail rows
     *   (none)     → regular detail row
     */
    private function writeRows($sheet, array $rows, array $monthly, array $studyMonths): void
    {
        $rowNum = 2;

        foreach ($rows as $def) {
            // ── Spacer blank row ─────────────────────────────────────────
            if (!empty($def['spacer'])) {
                $rowNum++;
                continue;
            }

            $type  = $def['type']  ?? '';
            $label = $def['label'] ?? '';
            $key   = $def['key']   ?? '';

            // ── Column A styling ─────────────────────────────────────────
            $sheet->setCellValue("A{$rowNum}", $label);
            $labelStyle = $sheet->getStyle("A{$rowNum}");

            switch ($type) {
                case 'section':
                    $labelStyle->getFont()->setBold(true)->setSize(10)->getColor()->setARGB(self::CYAN);
                    $labelStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::PANEL);
                    break;

                case 'total':
                    $labelStyle->getFont()->setBold(true)->getColor()->setARGB(self::WHITE);
                    $labelStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::NAVY);
                    break;

                case 'subtotal':
                    $labelStyle->getFont()->setBold(true)->getColor()->setARGB(self::WHITE);
                    $labelStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0F2944');
                    break;

                case 'group':
                    $labelStyle->getFont()->setBold(true)->getColor()->setARGB(self::WHITE);
                    $labelStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF1A2F4A');
                    break;

                case 'sub':
                    $labelStyle->getFont()->setItalic(true)->getColor()->setARGB('FF64748B');
                    $labelStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0C1828');
                    break;

                default:
                    $labelStyle->getFont()->getColor()->setARGB(self::GRAY);
                    break;
            }

            // ── Data columns ─────────────────────────────────────────────
            if ($key !== '') {
                foreach ($studyMonths as $i => $ym) {
                    $col = $i + 2;
                    $val = round($monthly[$ym][$key] ?? 0);
                    $sheet->setCellValueByColumnAndRow($col, $rowNum, $val);

                    $cs = $sheet->getStyleByColumnAndRow($col, $rowNum);
                    $cs->getNumberFormat()->setFormatCode('#,##0');
                    $cs->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                    switch ($type) {
                        case 'total':
                            $cs->getFont()->setBold(true)->getColor()->setARGB($val >= 0 ? self::GREEN : self::RED);
                            $cs->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::NAVY);
                            break;

                        case 'subtotal':
                            $cs->getFont()->setBold(true)->getColor()->setARGB($val >= 0 ? self::GREEN : self::RED);
                            $cs->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0F2944');
                            break;

                        case 'group':
                            $cs->getFont()->setBold(true)->getColor()->setARGB(self::WHITE);
                            $cs->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF1A2F4A');
                            break;

                        case 'sub':
                            $cs->getFont()->setItalic(true)->getColor()->setARGB('FF64748B');
                            $cs->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0C1828');
                            break;

                        default:
                            $cs->getFont()->getColor()->setARGB(self::GRAY);
                            break;
                    }
                }
            }

            $rowNum++;
        }
    }
}