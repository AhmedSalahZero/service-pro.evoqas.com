<?php

namespace App\Services\BusinessPlan;

use App\Models\BusinessPlan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * BusinessPlanAggregator
 *
 * Master coordinator for the Business Plan Financial Results.
 * Called by BusinessPlanResultsController.
 *
 * KEY DIFFERENCES from FinancialResultsAggregator (annual plan):
 *   - Uses BusinessPlan model (not FinancialAnnualPlan)
 *   - 60 months (5 years × 12) throughout
 *   - No modified plan stages (no Q1/Q2/Q3)
 *   - No locked months / actuals blending
 *   - Always by_service mode
 *   - P&L income tax booked per-year in December (months 11,23,35,47,59)
 *   - ODA engine runs across all 60 months (no 12-month reset)
 *   - OB schedules validated 0..59
 *   - Returns year_summaries[0..4] for each section for easy charting
 *   - All sub-aggregators are in App\Services\BusinessPlan namespace
 *
 * Output keys: same structure as annual FinancialResultsAggregator
 * so the Vue can reuse the same display patterns with minor adaptation.
 */
class BusinessPlanAggregator
{
    private const MONTHS = 60;
    private const YEARS  = 5;

    private BusinessPlan $plan;
    private array $monthLabels;

    public function __construct(BusinessPlan $plan)
    {
        $this->plan        = $plan;
        $this->monthLabels = $this->buildMonthLabels();
    }

    // ─────────────────────────────────────────────────────────────────
    //  PUBLIC ENTRY POINT
    // ─────────────────────────────────────────────────────────────────
    public function build(): array
    {
        // ── Load Opening Balance ONCE ─────────────────────────────────
        $ob = DB::table('bp_opening_balances')
                 ->where('plan_id', $this->plan->id)
                 ->first();

        // ── AR / NR / AP / NP schedules ───────────────────────────────
        $obARData     = json_decode($ob->accounts_receivable ?? '{}', true);
        $obAR         = (float) ($obARData['amount'] ?? 0);
        $obARSchedule = $this->normalizeSchedule($obARData['settlement_schedule'] ?? []);

        $obNRData     = json_decode($ob->notes_receivable ?? '{}', true);
        $obNRSchedule = $this->normalizeSchedule($obNRData['settlement_schedule'] ?? []);

        $obAPData     = json_decode($ob->accounts_payable ?? '{}', true);
        $obAP         = (float) ($obAPData['amount'] ?? 0);
        $obAPSchedule = $this->normalizeSchedule($obAPData['settlement_schedule'] ?? []);

        $obNPData     = json_decode($ob->notes_payable ?? '{}', true);
        $obNPSchedule = $this->normalizeSchedule($obNPData['settlement_schedule'] ?? []);

        $obCash = (float) ($ob->cash_bank  ?? 0);
        $obODA  = (float) ($ob->oda_amount ?? 0);

        // ── Cash-policy inputs (60 monthly values) ────────────────────
        $minCashRequired  = $this->decode60Array($this->plan->min_cash_balance);
        $extraEquityInput = $this->decode60Array($this->plan->extra_equity_injection);

        // ── LT Investments ────────────────────────────────────────────
        $ltInvData = $this->extractLtInvestments($ob);

        // ── ROU Assets ───────────────────────────────────────────────
        $rouData = $this->extractRouAssets($ob);

        // ── Lease Rent Liabilities ────────────────────────────────────
        $leaseData = $this->extractLeaseRentLiabilities($ob);

        // ── 1. Revenue ────────────────────────────────────────────────
        $revAgg = new BpRevenueAggregator($this->plan);
        $rev    = $revAgg->build();

        $serviceItemRevenue = [];
        foreach ($rev['revenue_tree'] as $svc) {
            $serviceItemRevenue[$svc['id']] = $svc['monthly'];
        }

        // ── 2. Other Revenues ─────────────────────────────────────────
        $otherRevAgg = new BpOtherRevenueAggregator($this->plan, $serviceItemRevenue);
        $otherRev    = $otherRevAgg->build();

        // ── 3. Cash Collections ───────────────────────────────────────
        $cashColAgg = new BpCashCollectionsBuilder(
            $this->plan,
            $rev['net_revenue'],
            $rev['revenue_tree'],
            $rev['vat'],
            $rev['wht'],
            $obAR,
            $obARSchedule,
            $obNRSchedule
        );
        $cashCol = $cashColAgg->build();

        // ── 4. Manpower ───────────────────────────────────────────────
        $manpowerAgg = new BpManpowerAggregator($this->plan);
        $manpower    = $manpowerAgg->build();

        // ── 5. Expenses ───────────────────────────────────────────────
        $expAgg   = new BpExpensesAggregator($this->plan);
        $expenses = $expAgg->build();

        // ── 6. Depreciation + Fixed Assets ───────────────────────────
        $depAgg = new BpDepreciationAggregator($this->plan);
        $dep    = $depAgg->build();

        // ── 7. Cash-Policy + ODA Engine ───────────────────────────────
        $otherRevCostPayment = $otherRev['cost_payment_cash'] ?? array_fill(0, self::MONTHS, 0.0);

        $oda = $this->buildCashPolicyAndODA(
            $cashCol['cash_collected'],
            $cashCol['ob_ar_collected'],
            $cashCol['nr_collected'],
            $otherRev['cash_collected'],
            $otherRevCostPayment,
            $expenses['payment_cash'],
            $manpower['net_salary'],
            $manpower['salary_tax_expense'],
            $manpower['social_ins_expense'],
            $dep['fa_supplier_payment'],
            $dep['fa_loan_drawn'],
            $dep['loan_principal'],
            $dep['loan_interest'],
            $rev['vat'],
            $obCash,
            $obODA,
            $obAP,
            $obAPSchedule,
            $obNPSchedule,
            $minCashRequired,
            $extraEquityInput,
            $ltInvData['dividend_monthly'],
            $ltInvData['settlement_monthly'],
            $leaseData['rent_monthly'],
            $leaseData['interest_monthly']
        );

        // ── 8. P&L ───────────────────────────────────────────────────
        $pl = $this->buildPL(
            $rev, $otherRev, $expenses, $manpower, $dep,
            $oda['oda_interest'],
            $ltInvData['dividend_monthly'],
            $rouData['amortization_monthly'],
            $leaseData['interest_monthly']
        );

        // ── 9. Balance Sheet ─────────────────────────────────────────
        $allPrepaidLines = array_merge(
            $expenses['prepaid_lines']      ?? [],
            $otherRev['cost_prepaid_lines'] ?? []
        );
        $allAccrualLines = array_merge(
            $expenses['accrual_lines']      ?? [],
            $otherRev['cost_accrual_lines'] ?? []
        );

        $bsBuilder = new BpBalanceSheetBuilder(
            $this->plan,
            $ob,
            $oda['ending_cash'],
            $cashCol['ar_closing'],
            $dep['net_fa'],
            $dep['loan_principal'],
            $pl['net_income'],
            $oda['oda_balance'],
            $rev['vat'],
            $cashCol['wht_deducted'],
            $pl['income_tax'],
            $manpower['salary_tax_expense'],
            $manpower['social_ins_expense'],
            $oda['extra_equity_injection'],
            $dep['fa_loan_drawn'],
            $allPrepaidLines,
            $allAccrualLines,
            $ltInvData,
            $rouData,
            $leaseData
        );
        $bs = $bsBuilder->build();

        // ── 10. Cash Flow Statement ───────────────────────────────────
        $cashFlowBuilder = new BpCashFlowBuilder(
            $this->plan,
            $ob,
            $cashCol['collection_detail'],
            $cashCol['cash_collected'],
            $otherRev['cash_collected'],
            $cashCol['ob_ar_collected'],
            $oda['oda_drawdown'],
            $oda['oda_settlement'],
            $oda['oda_interest'],
            $oda['extra_equity_injection'],
            $manpower['net_salary'],
            $manpower['salary_tax_expense'],
            $manpower['social_ins_expense'],
            $rev['vat'],
            $pl['income_tax'],
            $expenses['payment_cash'],
            $expenses['expense_lines'],
            $dep['fa_supplier_payment'],
            $dep['fa_loan_drawn'],
            $dep['capex_payments'],
            $dep['loan_principal'],
            $dep['loan_interest'],
            $obCash,
            $otherRevCostPayment,
            $otherRev['lines'],
            $oda['net_cash_before_policy'],
            $minCashRequired,
            $oda['extra_cash_injections_required'],
            $oda['net_cash_after_policy'],
            $oda['cumulative_cash'],
            $ltInvData,
            $leaseData
        );
        $cashFlow = $cashFlowBuilder->build();

        // ── 11. Assemble output ───────────────────────────────────────
        $kpis = $this->buildKPIs($rev, $pl, $cashFlow);

        return [
            'month_labels'     => $this->monthLabels,
            'year_labels'      => $this->buildYearLabels(),
            'plan'             => $this->planMeta(),
            'kpis'             => $kpis,
            'revenue'          => $rev,
            'other_rev'        => $otherRev,
            'cash_collections' => $cashCol,
            'manpower'         => $manpower,
            'expenses'         => $expenses,
            'depreciation'     => $dep,
            'pl'               => $pl,
            'oda'              => $oda,
            'balance_sheet'    => $bs,
            'cash_flow'        => $cashFlow,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  EXTRACT LT INVESTMENTS — 60-month schedules
    // ─────────────────────────────────────────────────────────────────
    private function extractLtInvestments(?object $ob): array
    {
        $empty = [
            'dividend_monthly'   => array_fill(0, self::MONTHS, 0.0),
            'settlement_monthly' => array_fill(0, self::MONTHS, 0.0),
            'dividend_rows'      => [],
            'settlement_rows'    => [],
            'items'              => [],
        ];

        if (!$ob) return $empty;

        $items     = $this->decodeJson($ob->lt_investments ?? null, []);
        $divTotal  = array_fill(0, self::MONTHS, 0.0);
        $settTotal = array_fill(0, self::MONTHS, 0.0);
        $divRows   = [];
        $settRows  = [];

        foreach ($items as $item) {
            $divMonthly = array_fill(0, self::MONTHS, 0.0);
            foreach ($item['dividend_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0) { $divMonthly[$mi] += (float) ($entry['amount'] ?? 0); $divTotal[$mi] += (float) ($entry['amount'] ?? 0); }
            }
            if (array_sum(array_map('abs', $divMonthly)) > 0) {
                $divRows[] = ['label' => $item['label'] ?? 'LT Investment', 'monthly' => array_map(fn($v) => round($v, 2), $divMonthly), 'annual' => round(array_sum($divMonthly), 2)];
            }

            $settMonthly = array_fill(0, self::MONTHS, 0.0);
            foreach ($item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0) { $settMonthly[$mi] += (float) ($entry['amount'] ?? 0); $settTotal[$mi] += (float) ($entry['amount'] ?? 0); }
            }
            if (array_sum($settMonthly) > 0) {
                $settRows[] = ['label' => $item['label'] ?? 'LT Investment', 'monthly' => array_map(fn($v) => round($v, 2), $settMonthly), 'annual' => round(array_sum($settMonthly), 2)];
            }
        }

        return [
            'dividend_monthly'   => array_map(fn($v) => round($v, 2), $divTotal),
            'settlement_monthly' => array_map(fn($v) => round($v, 2), $settTotal),
            'dividend_rows'      => $divRows,
            'settlement_rows'    => $settRows,
            'items'              => $items,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  EXTRACT ROU ASSETS — 60-month amortization schedules
    // ─────────────────────────────────────────────────────────────────
    private function extractRouAssets(?object $ob): array
    {
        $empty = ['amortization_monthly' => array_fill(0, self::MONTHS, 0.0), 'items' => []];
        if (!$ob) return $empty;

        $items = $this->decodeJson($ob->rou_assets ?? null, []);
        $total = array_fill(0, self::MONTHS, 0.0);

        foreach ($items as $item) {
            foreach ($item['amortization_schedule'] ?? $item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0) $total[$mi] += (float) ($entry['amount'] ?? 0);
            }
        }

        return ['amortization_monthly' => array_map(fn($v) => round($v, 2), $total), 'items' => $items];
    }

    // ─────────────────────────────────────────────────────────────────
    //  EXTRACT LEASE RENT LIABILITIES — 60-month schedules
    // ─────────────────────────────────────────────────────────────────
    private function extractLeaseRentLiabilities(?object $ob): array
    {
        $empty = ['rent_monthly' => array_fill(0, self::MONTHS, 0.0), 'interest_monthly' => array_fill(0, self::MONTHS, 0.0), 'items' => []];
        if (!$ob) return $empty;

        $items        = $this->decodeJson($ob->lease_rent_liabilities ?? null, []);
        $rentTotal    = array_fill(0, self::MONTHS, 0.0);
        $interestTotal = array_fill(0, self::MONTHS, 0.0);

        foreach ($items as $item) {
            foreach ($item['rent_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0) $rentTotal[$mi] += (float) ($entry['amount'] ?? 0);
            }
            foreach ($item['interest_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0) $interestTotal[$mi] += (float) ($entry['amount'] ?? 0);
            }
        }

        return ['rent_monthly' => array_map(fn($v) => round($v, 2), $rentTotal), 'interest_monthly' => array_map(fn($v) => round($v, 2), $interestTotal), 'items' => $items];
    }

    // ─────────────────────────────────────────────────────────────────
    //  CASH POLICY + ODA ENGINE — 60 months
    //
    //  Identical logic to annual plan but runs across 60 months.
    //  ODA balance never resets between years — it carries forward.
    // ─────────────────────────────────────────────────────────────────
    private function buildCashPolicyAndODA(
        array $cashCollected, array $obArCollected, array $nrCollected,
        array $otherRevCash,  array $otherRevCostPayment, array $expensesPaid,
        array $netSalaryPaid, array $salaryTaxExpense,    array $socialInsExpense,
        array $faSupplierPayment, array $faLoanDrawn,     array $loanPrincipal,
        array $loanInterest,  array $vatMonthly,
        float $obCash,        float $obODA,
        float $obAP,          array $obAPSchedule,        array $obNPSchedule,
        array $minCashRequired, array $extraEquityInput,
        array $ltDividendMonthly, array $ltSettlementMonthly,
        array $leaseRentMonthly,  array $leaseInterestMonthly
    ): array {
        $odaRate = (float) ($this->plan->oda_interest_rate ?? 0) / 100 / 12;

        $netCashBeforePolicy         = array_fill(0, self::MONTHS, 0.0);
        $extraCashInjectionsRequired = array_fill(0, self::MONTHS, 0.0);
        $extraEquityInjection        = array_fill(0, self::MONTHS, 0.0);
        $netCashAfterPolicy          = array_fill(0, self::MONTHS, 0.0);
        $cumulativeCash              = array_fill(0, self::MONTHS, 0.0);

        $odaOpening    = array_fill(0, self::MONTHS, 0.0);
        $odaDrawdown   = array_fill(0, self::MONTHS, 0.0);
        $odaSettlement = array_fill(0, self::MONTHS, 0.0);
        $odaInterest   = array_fill(0, self::MONTHS, 0.0);
        $odaEnding     = array_fill(0, self::MONTHS, 0.0);
        $endingCash    = array_fill(0, self::MONTHS, 0.0);

        // Resolve AP / NP schedules (0..59)
        $obAPMonthly = array_fill(0, self::MONTHS, 0.0);
        foreach ($obAPSchedule as $entry) {
            $mi = (int) ($entry['month_index'] ?? -1);
            if ($mi >= 0 && $mi < self::MONTHS) $obAPMonthly[$mi] += (float) ($entry['amount'] ?? 0);
        }

        $obNPMonthly = array_fill(0, self::MONTHS, 0.0);
        foreach ($obNPSchedule as $entry) {
            $mi = (int) ($entry['month_index'] ?? -1);
            if ($mi >= 0 && $mi < self::MONTHS) $obNPMonthly[$mi] += (float) ($entry['amount'] ?? 0);
        }

        $runningCash = $obCash;
        $runningODA  = $obODA;

        for ($m = 0; $m < self::MONTHS; $m++) {
            $odaOpening[$m]  = round($runningODA, 2);
            $interest        = round($runningODA * $odaRate, 2);
            $odaInterest[$m] = $interest;

            // N+1 lag for taxes and VAT
            $salaryTaxPaid = $m > 0 ? abs((float) ($salaryTaxExpense[$m - 1] ?? 0)) : 0.0;
            $socialInsPaid = $m > 0 ? abs((float) ($socialInsExpense[$m - 1]  ?? 0)) : 0.0;
            $vatPaid       = $m > 0 ? abs((float) ($vatMonthly[$m - 1]        ?? 0)) : 0.0;

            $inflow = ($cashCollected[$m]       ?? 0)
                    + ($obArCollected[$m]        ?? 0)
                    + ($nrCollected[$m]          ?? 0)
                    + ($otherRevCash[$m]         ?? 0)
                    + ($faLoanDrawn[$m]          ?? 0)
                    + ($ltDividendMonthly[$m]    ?? 0)
                    + ($ltSettlementMonthly[$m]  ?? 0);

            $outflow = ($expensesPaid[$m]        ?? 0)
                     + ($otherRevCostPayment[$m] ?? 0)
                     + ($netSalaryPaid[$m]        ?? 0)
                     + $salaryTaxPaid
                     + $socialInsPaid
                     + $vatPaid
                     + ($faSupplierPayment[$m]   ?? 0)
                     + ($loanPrincipal[$m]        ?? 0)
                     + ($loanInterest[$m]         ?? 0)
                     + ($obAPMonthly[$m]          ?? 0)
                     + ($obNPMonthly[$m]          ?? 0)
                     + ($leaseRentMonthly[$m]     ?? 0)
                     + $interest;

            $netBefore               = round($runningCash + $inflow - $outflow, 2);
            $netCashBeforePolicy[$m] = $netBefore;

            $minReq                             = (float) ($minCashRequired[$m] ?? 0);
            $extraNeeded                        = max(0.0, $minReq - $netBefore);
            $extraCashInjectionsRequired[$m]    = round($extraNeeded, 2);

            $equityIn                    = (float) ($extraEquityInput[$m] ?? 0);
            $extraEquityInjection[$m]    = round($equityIn, 2);

            $netAfter = round($netBefore + $equityIn, 2);

            if ($netAfter < 0) {
                $draw            = abs($netAfter);
                $odaDrawdown[$m] = round($draw, 2);
                $runningODA     += $draw;
                $netAfter        = 0.0;
            } elseif ($netAfter > 0 && $runningODA > 0) {
                $settle              = min($netAfter, $runningODA);
                $odaSettlement[$m]   = round($settle, 2);
                $runningODA         -= $settle;
                $netAfter           -= $settle;
            }

            $netCashAfterPolicy[$m] = round($netAfter, 2);
            $runningCash            = round(max($netAfter, 0), 2);
            $runningODA             = round(max($runningODA, 0), 2);
            $endingCash[$m]         = $runningCash;
            $odaEnding[$m]          = $runningODA;
            $cumulativeCash[$m]     = $runningCash;
        }

        return [
            'net_cash_before_policy'         => $netCashBeforePolicy,
            'min_cash_required'              => $minCashRequired,
            'extra_cash_injections_required' => $extraCashInjectionsRequired,
            'extra_equity_injection'         => $extraEquityInjection,
            'net_cash_after_policy'          => $netCashAfterPolicy,
            'cumulative_cash'                => $cumulativeCash,
            'oda_opening'                    => $odaOpening,
            'oda_drawdown'                   => $odaDrawdown,
            'oda_settlement'                 => $odaSettlement,
            'oda_interest'                   => $odaInterest,
            'oda_balance'                    => $odaEnding,
            'ending_cash'                    => $endingCash,
            'annual_interest'                => round(array_sum($odaInterest), 2),
            'annual_drawdown'                => round(array_sum($odaDrawdown), 2),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  P&L BUILDER — 60 months
    //
    //  Corporate tax: booked in December of EACH year (months 11,23,35,47,59)
    //  only if that year's cumulative EBT > 0. Rate from plan.corporate_tax_rate.
    // ─────────────────────────────────────────────────────────────────
    private function buildPL(
        array $rev, array $otherRev, array $expenses, array $manpower, array $dep,
        array $odaInterest, array $ltDividendMonthly, array $rouAmortization, array $leaseInterest
    ): array {
        $corpTaxRate = (float) ($this->plan->corporate_tax_rate ?? 0) / 100;

        $grossRevenue  = $rev['gross_revenue'];
        $otherRevGross = $otherRev['other_revenue_gross'] ?? array_fill(0, self::MONTHS, 0.0);
        $otherRevCosts = $otherRev['other_revenue_costs'] ?? array_fill(0, self::MONTHS, 0.0);
        $otherRevNet   = $otherRev['other_revenue_net']   ?? array_fill(0, self::MONTHS, 0.0);

        $totalRevenue = array_map(fn($g, $o) => round($g + $o, 2), $grossRevenue, $otherRevGross);

        $cosManpower   = $manpower['cos_gross']                  ?? array_fill(0, self::MONTHS, 0.0);
        $cosExpenses   = $expenses['cos_expenses']               ?? array_fill(0, self::MONTHS, 0.0);
        $directCust    = $expenses['direct_expenses']['monthly'] ?? array_fill(0, self::MONTHS, 0.0);
        $costOfService = array_map(fn($m, $e, $d, $oc) => round($m + $e + $d + $oc, 2), $cosManpower, $cosExpenses, $directCust, $otherRevCosts);

        $grossProfit = array_map(fn($r, $c) => round($r - $c, 2), $totalRevenue, $costOfService);

        $salesManpower = $manpower['sales_gross']    ?? array_fill(0, self::MONTHS, 0.0);
        $salesExpenses = $expenses['sales_expenses'] ?? array_fill(0, self::MONTHS, 0.0);
        $totalSales    = array_map(fn($m, $e) => round($m + $e, 2), $salesManpower, $salesExpenses);

        $adminManpower = $manpower['admin_gross']    ?? array_fill(0, self::MONTHS, 0.0);
        $adminExpenses = $expenses['admin_expenses'] ?? array_fill(0, self::MONTHS, 0.0);
        $totalAdmin    = array_map(fn($m, $e) => round($m + $e, 2), $adminManpower, $adminExpenses);

        $totalOpex = array_map(fn($s, $a) => round($s + $a, 2), $totalSales, $totalAdmin);
        $ebitda    = array_map(fn($g, $o) => round($g - $o, 2), $grossProfit, $totalOpex);

        $depreciation = $dep['depreciation'];
        $rouAmort     = $rouAmortization;
        $totalDA      = array_map(fn($d, $r) => round($d + $r, 2), $depreciation, $rouAmort);
        $ebit         = array_map(fn($e, $da) => round($e - $da, 2), $ebitda, $totalDA);

        $ltDividends         = $ltDividendMonthly;
        $ebitPlusOtherIncome = array_map(fn($e, $d) => round($e + $d, 2), $ebit, $ltDividends);

        $faLoanInterest    = $dep['loan_interest'];
        $totalFinanceCosts = array_map(fn($f, $o, $l) => round($f + $o + $l, 2), $faLoanInterest, $odaInterest, $leaseInterest);

        $ebt = array_map(fn($e, $fc) => round($e - $fc, 2), $ebitPlusOtherIncome, $totalFinanceCosts);

        // ── Corporate Tax — per year, December only ───────────────────
        // For each year, sum EBT for months 0-11, 12-23, etc.
        // If annual EBT > 0, book tax in December of that year.
        $incomeTax = array_fill(0, self::MONTHS, 0.0);
        for ($y = 0; $y < self::YEARS; $y++) {
            $start    = $y * 12;
            $decMonth = $start + 11;
            $yearEBT  = array_sum(array_slice($ebt, $start, 12));
            if ($yearEBT > 0) {
                $incomeTax[$decMonth] = round($yearEBT * $corpTaxRate, 2);
            }
        }

        $netIncome = array_map(fn($e, $t) => round($e - $t, 2), $ebt, $incomeTax);

        // ── Year totals ───────────────────────────────────────────────
        $yearTotals = [];
        for ($y = 0; $y < self::YEARS; $y++) {
            $s = $y * 12;
            $yearTotals[$y] = [
                'gross_revenue'  => round(array_sum(array_slice($grossRevenue,  $s, 12)), 2),
                'gross_profit'   => round(array_sum(array_slice($grossProfit,   $s, 12)), 2),
                'ebitda'         => round(array_sum(array_slice($ebitda,        $s, 12)), 2),
                'ebit'           => round(array_sum(array_slice($ebit,          $s, 12)), 2),
                'ebt'            => round(array_sum(array_slice($ebt,           $s, 12)), 2),
                'income_tax'     => round(array_sum(array_slice($incomeTax,     $s, 12)), 2),
                'net_income'     => round(array_sum(array_slice($netIncome,      $s, 12)), 2),
                'depreciation'   => round(array_sum(array_slice($depreciation,  $s, 12)), 2),
                'total_revenue'  => round(array_sum(array_slice($totalRevenue,  $s, 12)), 2),
                'cost_of_service'=> round(array_sum(array_slice($costOfService, $s, 12)), 2),
                'total_opex'     => round(array_sum(array_slice($totalOpex,     $s, 12)), 2),
            ];
        }

        $expenseLines = $expenses['expense_lines'] ?? [];

        return [
            'gross_revenue'       => $grossRevenue,
            'other_rev_gross'     => $otherRevGross,
            'other_rev_costs'     => $otherRevCosts,
            'other_rev_net'       => $otherRevNet,
            'total_revenue'       => $totalRevenue,
            'net_revenue'         => $rev['net_revenue'],
            'cost_of_service'     => $costOfService,
            'cos_manpower'        => $cosManpower,
            'cos_expenses'        => $cosExpenses,
            'direct_customer'     => $directCust,
            'other_rev_costs_cos' => $otherRevCosts,
            'gross_profit'        => $grossProfit,
            'sales_manpower'      => $salesManpower,
            'sales_expenses'      => $salesExpenses,
            'total_sales'         => $totalSales,
            'admin_manpower'      => $adminManpower,
            'admin_expenses'      => $adminExpenses,
            'total_admin'         => $totalAdmin,
            'total_opex'          => $totalOpex,
            'ebitda'              => $ebitda,
            'depreciation'        => $depreciation,
            'rou_amortization'    => $rouAmort,
            'total_da'            => $totalDA,
            'ebit'                => $ebit,
            'lt_dividends'        => $ltDividends,
            'fa_loan_interest'    => $faLoanInterest,
            'oda_interest'        => $odaInterest,
            'lease_interest'      => $leaseInterest,
            'total_interest'      => $totalFinanceCosts,
            'ebt'                 => $ebt,
            'income_tax'          => $incomeTax,
            'net_income'          => $netIncome,
            'expense_lines'       => $expenseLines,
            'year_totals'         => $yearTotals,
            'annual'              => [
                'gross_revenue'   => round(array_sum($grossRevenue),  2),
                'other_rev_gross' => round(array_sum($otherRevGross), 2),
                'other_rev_costs' => round(array_sum($otherRevCosts), 2),
                'other_rev_net'   => round(array_sum($otherRevNet),   2),
                'total_revenue'   => round(array_sum($totalRevenue),  2),
                'net_revenue'     => round(array_sum($rev['net_revenue']), 2),
                'cost_of_service' => round(array_sum($costOfService), 2),
                'gross_profit'    => round(array_sum($grossProfit),   2),
                'sales_expenses'  => round(array_sum($totalSales),    2),
                'admin_expenses'  => round(array_sum($totalAdmin),    2),
                'total_opex'      => round(array_sum($totalOpex),     2),
                'ebitda'          => round(array_sum($ebitda),        2),
                'depreciation'    => round(array_sum($depreciation),  2),
                'rou_amortization'=> round(array_sum($rouAmort),      2),
                'total_da'        => round(array_sum($totalDA),       2),
                'ebit'            => round(array_sum($ebit),          2),
                'lt_dividends'    => round(array_sum($ltDividends),   2),
                'fa_loan_interest'=> round(array_sum($faLoanInterest),2),
                'oda_interest'    => round(array_sum($odaInterest),   2),
                'lease_interest'  => round(array_sum($leaseInterest), 2),
                'total_interest'  => round(array_sum($totalFinanceCosts), 2),
                'ebt'             => round(array_sum($ebt),           2),
                'income_tax'      => round(array_sum($incomeTax),     2),
                'net_income'      => round(array_sum($netIncome),     2),
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  EXECUTIVE KPI CARDS — 5-year totals
    // ─────────────────────────────────────────────────────────────────
    private function buildKPIs(array $rev, array $pl, array $cashFlow): array
    {
        return [
            ['key' => 'gross_revenue', 'label' => 'Total Revenue (5Y)',    'value' => $rev['annual_gross'],                   'format' => 'currency', 'color' => 'teal'],
            ['key' => 'gross_profit',  'label' => 'Gross Profit (5Y)',      'value' => $pl['annual']['gross_profit'],          'format' => 'currency', 'color' => $pl['annual']['gross_profit']  >= 0 ? 'teal' : 'red'],
            ['key' => 'ebitda',        'label' => 'EBITDA (5Y)',            'value' => $pl['annual']['ebitda'],                'format' => 'currency', 'color' => $pl['annual']['ebitda']        >= 0 ? 'teal' : 'red'],
            ['key' => 'net_income',    'label' => 'Net Income (5Y)',        'value' => $pl['annual']['net_income'],            'format' => 'currency', 'color' => $pl['annual']['net_income']    >= 0 ? 'teal' : 'red'],
            ['key' => 'ending_cash',   'label' => 'Ending Cash (Year 5)',   'value' => $cashFlow['cumulative_cash'][59] ?? 0,  'format' => 'currency', 'color' => ($cashFlow['cumulative_cash'][59] ?? 0) >= 0 ? 'gold' : 'red'],
            ['key' => 'total_inflow',  'label' => 'Total Cash Inflow (5Y)', 'value' => $cashFlow['annual']['total_inflow'],    'format' => 'currency', 'color' => 'gold'],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  PLAN META
    // ─────────────────────────────────────────────────────────────────
    private function planMeta(): array
    {
        return [
            'id'                 => $this->plan->id,
            'name'               => $this->plan->name,
            'plan_year'          => $this->plan->plan_year,
            'study_years'        => 5,
            'currency'           => $this->plan->study_currency ?? 'EGP',
            'corporate_tax_rate' => $this->plan->corporate_tax_rate,
            'oda_interest_rate'  => $this->plan->oda_interest_rate,
            'min_cash_balance'   => $this->decode60Array($this->plan->min_cash_balance),
            'extra_equity'       => $this->decode60Array($this->plan->extra_equity_injection),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────

    private function normalizeSchedule(array $schedule): array
    {
        if (empty($schedule)) return [];
        $planStart  = Carbon::parse($this->plan->start_date ?? ($this->plan->plan_year . '-01-01'))->startOfMonth();
        $normalized = [];
        foreach ($schedule as $entry) {
            if (isset($entry['month_index'])) {
                $mi = (int) $entry['month_index'];
                if ($mi >= 0 && $mi < self::MONTHS) {
                    $normalized[] = ['month_index' => $mi, 'amount' => (float) ($entry['amount'] ?? 0)];
                }
                continue;
            }
            if (isset($entry['month']) && is_string($entry['month'])) {
                try {
                    $mi = (int) $planStart->diffInMonths(Carbon::parse($entry['month'])->startOfMonth());
                    if ($mi >= 0 && $mi < self::MONTHS) {
                        $normalized[] = ['month_index' => $mi, 'amount' => (float) ($entry['amount'] ?? 0)];
                    }
                } catch (\Exception $e) {}
            }
        }
        return $normalized;
    }

    private function resolveMonthIndex(array $entry): int
    {
        if (isset($entry['month_index'])) {
            $mi = (int) $entry['month_index'];
            return ($mi >= 0 && $mi < self::MONTHS) ? $mi : -1;
        }
        if (isset($entry['month']) && is_string($entry['month'])) {
            try {
                $planStart = Carbon::parse($this->plan->start_date ?? ($this->plan->plan_year . '-01-01'))->startOfMonth();
                $mi = (int) $planStart->diffInMonths(Carbon::parse($entry['month'])->startOfMonth());
                return ($mi >= 0 && $mi < self::MONTHS) ? $mi : -1;
            } catch (\Exception $e) { return -1; }
        }
        return -1;
    }

    private function decode60Array(mixed $value): array
    {
        if (is_null($value)) return array_fill(0, self::MONTHS, 0.0);
        $arr = is_array($value) ? $value : json_decode($value, true);
        if (!is_array($arr)) return array_fill(0, self::MONTHS, 0.0);
        $result = array_fill(0, self::MONTHS, 0.0);
        for ($i = 0; $i < self::MONTHS; $i++) {
            $result[$i] = (float) ($arr[$i] ?? 0);
        }
        return $result;
    }

    private function buildMonthLabels(): array
    {
        $labels = [];
        $start  = Carbon::parse($this->plan->start_date ?? ($this->plan->plan_year . '-01-01'))->startOfMonth();
        for ($i = 0; $i < self::MONTHS; $i++) {
            $labels[] = $start->copy()->addMonths($i)->format('M y');
        }
        return $labels;
    }

    private function buildYearLabels(): array
    {
        $labels = [];
        $start  = Carbon::parse($this->plan->start_date ?? ($this->plan->plan_year . '-01-01'))->startOfMonth();
        for ($y = 0; $y < self::YEARS; $y++) {
            $labels[] = 'Year ' . ($y + 1) . ' (' . $start->copy()->addYears($y)->year . ')';
        }
        return $labels;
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