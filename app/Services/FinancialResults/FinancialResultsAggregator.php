<?php

namespace App\Services\FinancialResults;

use App\Models\FinancialAnnualPlan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * FinancialResultsAggregator
 *
 * Master coordinator — called by FinancialResultsController.
 *
 * NEW IN THIS VERSION (10 April 2026) — Opening Balance financial flows:
 *
 *  1. OB Fixed Assets depreciation now correctly flows to P&L.
 *     DepreciationAggregator now returns ob_gross_fa + ob_accum_dep so the
 *     Balance Sheet FA position is correct from day one.
 *
 *  2. LT Investments — two schedule types per investment:
 *       dividend_schedule  → P&L Other Income (below EBIT) + Cash Flow inflow
 *       settlement_schedule → Cash Flow inflow + BS balance reduction
 *     Dividends do NOT reduce the BS investment balance.
 *     Settlement DOES reduce it.
 *
 *  3. ROU Assets (IFRS 16) — amortization schedule:
 *       amortization_schedule → P&L amortization line (non-cash, below depreciation)
 *                             → BS ROU asset balance reduced month by month
 *
 *  4. Lease Rent Liabilities (IFRS 16):
 *       interest_schedule  → P&L Finance Costs
 *       rent_schedule      → Cash Flow outflow
 *       BS balance         = opening + cumulative interest − cumulative rent paid
 */
class FinancialResultsAggregator
{
    private FinancialAnnualPlan $plan;
    private FinancialAnnualPlan $masterPlan; // root master — always used for OB + actuals
    private array $monthLabels;

    public function __construct(FinancialAnnualPlan $plan)
    {
        $this->plan        = $plan;
        $this->masterPlan  = $this->resolveMasterPlan($plan);
        $this->monthLabels = $this->buildMonthLabels();
    }

    /**
     * Walk up parent_plan_id chain to find the root master plan.
     * Opening Balance and plan_actuals are always stored against the master plan ID.
     * For a master plan itself, returns the same plan.
     */
    private function resolveMasterPlan(FinancialAnnualPlan $plan): FinancialAnnualPlan
    {
        $current = $plan;
        while ($current->parent_plan_id !== null) {
            $parent = FinancialAnnualPlan::find($current->parent_plan_id);
            if (!$parent) break;
            $current = $parent;
        }
        return $current;
    }

    // ─────────────────────────────────────────────────────────────────
    //  PUBLIC ENTRY POINT
    // ─────────────────────────────────────────────────────────────────
    public function build(): array
    {
        // ── Load Opening Balance ONCE — always from the root MASTER plan ──
        // Opening Balance is saved against the master plan. Modified plans
        // inherit the same OB — they never have their own OB record.
        $ob = DB::table('plan_opening_balances')
                 ->where('plan_id', $this->masterPlan->id)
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

        // ── Cash-policy inputs ────────────────────────────────────────
        $minCashRequired  = $this->decodeMonthlyArray($this->plan->min_cash_balance);
        $extraEquityInput = $this->decodeMonthlyArray($this->plan->extra_equity_injection);

        // ── OB Other Debtors — monthly collections (cash inflow) ─────
        $obOtherDebtorItems = $this->decodeJson($ob->other_debtors ?? null, []);
        $obOtherDebtorMonthly = array_fill(0, 12, 0.0);
        foreach ($obOtherDebtorItems as $item) {
            foreach ($item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) {
                    $obOtherDebtorMonthly[$mi] += (float) ($entry['amount'] ?? 0);
                }
            }
        }

        // ── OB Other Creditors — monthly payments (cash outflow) ──────
        $obOtherCreditorItems = $this->decodeJson($ob->other_creditors ?? null, []);
        $obOtherCreditorMonthly = array_fill(0, 12, 0.0);
        foreach ($obOtherCreditorItems as $item) {
            foreach ($item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) {
                    $obOtherCreditorMonthly[$mi] += (float) ($entry['amount'] ?? 0);
                }
            }
        }

        // ── OB Other LT Assets — monthly settlements (cash inflow) ────
        $obOtherLtAssetMonthly = array_fill(0, 12, 0.0);
        foreach ($this->decodeJson($ob->other_lt_assets ?? null, []) as $item) {
            foreach ($item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) {
                    $obOtherLtAssetMonthly[$mi] += (float) ($entry['amount'] ?? 0);
                }
            }
        }

        // ── OB Other LT Liabilities — monthly settlements (cash outflow) ─
        $obOtherLtLiabMonthly = array_fill(0, 12, 0.0);
        foreach ($this->decodeJson($ob->other_lt_liabilities ?? null, []) as $item) {
            foreach ($item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) {
                    $obOtherLtLiabMonthly[$mi] += (float) ($entry['amount'] ?? 0);
                }
            }
        }

        // ── LT Investments — extract dividend + settlement schedules ──
        $ltInvData = $this->extractLtInvestments($ob);

        // ── ROU Assets — extract amortization schedules ───────────────
        $rouData = $this->extractRouAssets($ob);

        // ── Lease Rent Liabilities — extract rent + interest schedules ─
        $leaseData = $this->extractLeaseRentLiabilities($ob);

        // ── 1. Revenue ────────────────────────────────────────────────
        $revAgg = new RevenueAggregator($this->plan, $this->masterPlan);
        $rev    = $revAgg->build();
        $stage  = $revAgg->getStage();
        $locked = $this->lockedMonths($stage);

        // ROU amortization and lease interest: for the months already closed (Modified plans)
        // the numbers typed in Enter Actuals replace the Opening Balance schedule.
        if (! empty($locked)) {
            $rouData['amortization_monthly'] = $this->blendLockedActuals($rouData['amortization_monthly'], $locked, 20, 'exp_rou_amortization');
            $leaseData['interest_monthly']   = $this->blendLockedActuals($leaseData['interest_monthly'],   $locked, 30, 'cash_lease_interest');
        }

        $serviceItemRevenue = [];
        foreach ($rev['revenue_tree'] as $svc) {
            $serviceItemRevenue[$svc['id']] = $svc['monthly'];
        }

        // ── 2. Other Revenues ─────────────────────────────────────────
        $otherRevAgg = new OtherRevenueAggregator($this->plan, $serviceItemRevenue, $locked, $this->masterPlan);
        $otherRev    = $otherRevAgg->build();

        // ── 3. Cash Collections ───────────────────────────────────────
        $cashColAgg = new CashCollectionsBuilder(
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
        $manpowerAgg = new ManpowerAggregator($this->plan, $locked, $this->masterPlan);
        $manpower    = $manpowerAgg->build();

        // ── 5a. Preliminary expense pass (without bonus) ──────────────
        // We need GP / EBITDA / Net Profit BEFORE bonus to compute variable
        // bonus amounts. Run ExpensesAggregator once without bonus injection
        // to get expense totals, then compute BU P&L and inject back.
        $expAggPrelim   = new ExpensesAggregator($this->plan, $locked, $this->masterPlan);
        $expensesPrelim = $expAggPrelim->build();

        // ── 5b. Build preliminary P&L annual totals for bonus computation ──
        $prelimPL = $this->buildPreliminaryPL($rev, $manpower, $expensesPrelim);

        // ── 5c. Full expenses pass WITH bonus computation ─────────────
        $expAgg = new ExpensesAggregator($this->plan, $locked, $this->masterPlan);
        $expAgg->setPreliminaryPL($prelimPL);
        $expenses = $expAgg->build();

        // ── 6. Depreciation + Fixed Assets ───────────────────────────
        $depAgg = new DepreciationAggregator($this->plan);
        $dep    = $depAgg->build();

        // ── 7. Cash-Policy + ODA Engine ───────────────────────────────
        $otherRevCostPayment = $otherRev['cost_payment_cash'] ?? array_fill(0, 12, 0.0);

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
            $dep['loan_interest_paid'] ?? $dep['loan_interest'],
            $rev['vat'],
            $obCash,
            $obODA,
            $obAP,
            $obAPSchedule,
            $obNPSchedule,
            $minCashRequired,
            $extraEquityInput,
            // NEW — OB flows
            $ltInvData['dividend_monthly'],
            $ltInvData['settlement_monthly'],
            $leaseData['rent_monthly'],
            $leaseData['interest_monthly'],
            // OB Other Debtors / Creditors
            $obOtherDebtorMonthly,
            $obOtherCreditorMonthly,
            $obOtherLtAssetMonthly,
            $obOtherLtLiabMonthly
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

        // ZSP-020: other revenue billed but not yet collected (running total billed - running total collected)
        $otherRevReceivable = [];
        $cumBilled = 0.0;
        $cumCollected = 0.0;
        for ($m = 0; $m < 12; $m++) {
            $cumBilled    += (float) ($otherRev['other_revenue_gross'][$m] ?? 0);
            $cumCollected += (float) ($otherRev['cash_collected'][$m] ?? 0);
            $otherRevReceivable[$m] = round($cumBilled - $cumCollected, 2);
        }

        $bsBuilder = new BalanceSheetBuilder(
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
            // NEW — OB non-current asset/liability flows
            $ltInvData,
            $rouData,
            $leaseData,
            // ZSP-017 / ZSP-020
            $dep['fa_payable'] ?? [],
            $otherRevReceivable,
            $dep['fa_interest_payable'] ?? []
        );
        $bs = $bsBuilder->build();

        // ── 10. Cash Flow Statement ───────────────────────────────────
        $cashFlowBuilder = new CashFlowBuilder(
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
            $expenses['payment_cash'],  // already includes bonus payment cash
            $expenses['expense_lines'],
            $dep['fa_supplier_payment'],
            $dep['fa_loan_drawn'],
            $dep['capex_payments'],
            $dep['loan_principal'],
            $dep['loan_interest_paid'] ?? $dep['loan_interest'],
            $obCash,
            $otherRevCostPayment,
            $otherRev['lines'],
            // Cash Policy
            $oda['net_cash_before_policy'],
            $minCashRequired,
            $oda['extra_cash_injections_required'],
            $oda['net_cash_after_policy'],
            $oda['cumulative_cash'],
            // NEW — OB flows
            $ltInvData,
            $leaseData
        );
        $cashFlow = $cashFlowBuilder->build();

        // ── 11. Assemble output ───────────────────────────────────────
        $kpis = $this->buildKPIs($rev, $pl, $cashCol, $cashFlow);

        // Inject bonus payment cash into cash_flow for the Vue named line
        $cashFlow['bonus_payment_cash'] = $expenses['bonus_payment_cash'] ?? array_fill(0, 12, 0.0);

        return [
            'month_labels'    => $this->monthLabels,
            'plan'            => $this->planMeta($stage),
            'kpis'            => $kpis,
            'revenue'         => $rev,
            'other_rev'       => $otherRev,
            'cash_collections'=> $cashCol,
            'manpower'        => $manpower,
            'expenses'        => $expenses,
            'depreciation'    => $dep,
            'pl'              => $pl,
            'oda'             => $oda,
            'balance_sheet'   => $bs,
            'cash_flow'       => $cashFlow,
            'ratios'          => RatioAnalysisBuilder::build($pl, $bs['months'] ?? []),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  EXTRACT LT INVESTMENTS from opening balance
    //
    //  Each lt_investment row has:
    //    label              string
    //    amount             float  — opening book value
    //    dividend_schedule  [{month, amount}]  — income/loss (signed)
    //    settlement_schedule[{month, amount}]  — proceeds reducing BS balance
    //
    //  Returns:
    //    dividend_monthly[0..11]   — monthly dividend income (positive = income)
    //    settlement_monthly[0..11] — monthly settlement proceeds
    //    dividend_rows[]           — named rows for CF detail
    //    settlement_rows[]         — named rows for CF detail
    //    items[]                   — full item array for BS running balance
    // ─────────────────────────────────────────────────────────────────
    private function extractLtInvestments(?object $ob): array
    {
        $empty = [
            'dividend_monthly'   => array_fill(0, 12, 0.0),
            'settlement_monthly' => array_fill(0, 12, 0.0),
            'dividend_rows'      => [],
            'settlement_rows'    => [],
            'items'              => [],
        ];

        if (! $ob) return $empty;

        $items      = $this->decodeJson($ob->lt_investments ?? null, []);
        $divTotal   = array_fill(0, 12, 0.0);
        $settTotal  = array_fill(0, 12, 0.0);
        $divRows    = [];
        $settRows   = [];

        foreach ($items as $item) {
            // Dividend schedule
            $divMonthly = array_fill(0, 12, 0.0);
            foreach ($item['dividend_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) {
                    $amt = (float) ($entry['amount'] ?? 0);
                    $divMonthly[$mi] += $amt;
                    $divTotal[$mi]   += $amt;
                }
            }
            if (array_sum(array_map('abs', $divMonthly)) > 0) {
                $divRows[] = [
                    'label'   => $item['label'] ?? 'LT Investment',
                    'monthly' => array_map(fn($v) => round($v, 2), $divMonthly),
                    'annual'  => round(array_sum($divMonthly), 2),
                ];
            }

            // Settlement schedule
            $settMonthly = array_fill(0, 12, 0.0);
            foreach ($item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) {
                    $amt = (float) ($entry['amount'] ?? 0);
                    $settMonthly[$mi] += $amt;
                    $settTotal[$mi]   += $amt;
                }
            }
            if (array_sum($settMonthly) > 0) {
                $settRows[] = [
                    'label'   => $item['label'] ?? 'LT Investment',
                    'monthly' => array_map(fn($v) => round($v, 2), $settMonthly),
                    'annual'  => round(array_sum($settMonthly), 2),
                ];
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
    //  EXTRACT ROU ASSETS from opening balance
    //
    //  Each rou_asset row has:
    //    label                  string
    //    amount                 float  — opening balance
    //    amortization_schedule  [{month, amount}]
    //
    //  Returns:
    //    amortization_monthly[0..11]
    //    items[]   — full item array for BS running balance
    // ─────────────────────────────────────────────────────────────────
    private function extractRouAssets(?object $ob): array
    {
        $empty = [
            'amortization_monthly' => array_fill(0, 12, 0.0),
            'items'                => [],
        ];

        if (! $ob) return $empty;

        $items = $this->decodeJson($ob->rou_assets ?? null, []);
        $total = array_fill(0, 12, 0.0);

        foreach ($items as $item) {
            foreach ($item['amortization_schedule'] ?? $item['settlement_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) {
                    $total[$mi] += (float) ($entry['amount'] ?? 0);
                }
            }
        }

        return [
            'amortization_monthly' => array_map(fn($v) => round($v, 2), $total),
            'items'                => $items,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  EXTRACT LEASE RENT LIABILITIES from opening balance
    //
    //  Each lease row has:
    //    label             string
    //    amount            float  — opening liability balance
    //    rent_schedule     [{month, amount}]  — cash payments (outflow + reduces liability)
    //    interest_schedule [{month, amount}]  — interest accrual (P&L + increases liability)
    //
    //  BS balance[m] = opening + cumulative interest[0..m] − cumulative rent[0..m]
    //
    //  Returns:
    //    rent_monthly[0..11]
    //    interest_monthly[0..11]
    //    items[]
    // ─────────────────────────────────────────────────────────────────
    private function extractLeaseRentLiabilities(?object $ob): array
    {
        $empty = [
            'rent_monthly'     => array_fill(0, 12, 0.0),
            'interest_monthly' => array_fill(0, 12, 0.0),
            'items'            => [],
        ];

        if (! $ob) return $empty;

        $items        = $this->decodeJson($ob->lease_rent_liabilities ?? null, []);
        $rentTotal    = array_fill(0, 12, 0.0);
        $interestTotal= array_fill(0, 12, 0.0);

        foreach ($items as $item) {
            foreach ($item['rent_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) {
                    $rentTotal[$mi] += (float) ($entry['amount'] ?? 0);
                }
            }
            foreach ($item['interest_schedule'] ?? [] as $entry) {
                $mi = $this->resolveMonthIndex($entry);
                if ($mi >= 0 && $mi < 12) {
                    $interestTotal[$mi] += (float) ($entry['amount'] ?? 0);
                }
            }
        }

        return [
            'rent_monthly'     => array_map(fn($v) => round($v, 2), $rentTotal),
            'interest_monthly' => array_map(fn($v) => round($v, 2), $interestTotal),
            'items'            => $items,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  CASH POLICY + ODA ENGINE
    // ─────────────────────────────────────────────────────────────────
    private function buildCashPolicyAndODA(
        array $cashCollected,
        array $obArCollected,
        array $nrCollected,
        array $otherRevCash,
        array $otherRevCostPayment,
        array $expensesPaid,
        array $netSalaryPaid,
        array $salaryTaxExpense,
        array $socialInsExpense,
        array $faSupplierPayment,
        array $faLoanDrawn,
        array $loanPrincipal,
        array $loanInterest,
        array $vatMonthly,
        float $obCash,
        float $obODA,
        float $obAP,
        array $obAPSchedule,
        array $obNPSchedule,
        array $minCashRequired,
        array $extraEquityInput,
        // NEW OB flows
        array $ltDividendMonthly,
        array $ltSettlementMonthly,
        array $leaseRentMonthly,
        array $leaseInterestMonthly,
        // OB Other Debtors / Creditors
        array $obOtherDebtorMonthly  = [],
        array $obOtherCreditorMonthly = [],
        array $obOtherLtAssetMonthly  = [],
        array $obOtherLtLiabMonthly   = []
    ): array {
        $odaRate = (float) ($this->plan->oda_interest_rate ?? 0) / 100 / 12;

        $netCashBeforePolicy         = array_fill(0, 12, 0.0);
        $extraCashInjectionsRequired = array_fill(0, 12, 0.0);
        $extraEquityInjection        = array_fill(0, 12, 0.0);
        $netCashAfterPolicy          = array_fill(0, 12, 0.0);
        $cumulativeCash              = array_fill(0, 12, 0.0);

        $odaOpening    = array_fill(0, 12, 0.0);
        $odaDrawdown   = array_fill(0, 12, 0.0);
        $odaSettlement = array_fill(0, 12, 0.0);
        $odaInterest   = array_fill(0, 12, 0.0);
        $odaEnding     = array_fill(0, 12, 0.0);
        $endingCash    = array_fill(0, 12, 0.0);

        $obAPMonthly = array_fill(0, 12, 0.0);
        foreach ($obAPSchedule as $entry) {
            $mi = (int) ($entry['month_index'] ?? -1);
            if ($mi >= 0 && $mi < 12) $obAPMonthly[$mi] += (float) ($entry['amount'] ?? 0);
        }

        $obNPMonthly = array_fill(0, 12, 0.0);
        foreach ($obNPSchedule as $entry) {
            $mi = (int) ($entry['month_index'] ?? -1);
            if ($mi >= 0 && $mi < 12) $obNPMonthly[$mi] += (float) ($entry['amount'] ?? 0);
        }

        $runningCash = $obCash;
        $runningODA  = $obODA;

        for ($m = 0; $m < 12; $m++) {
            $odaOpening[$m]  = round($runningODA, 2);
            $interest        = round($runningODA * $odaRate, 2);
            $odaInterest[$m] = $interest;

            $salaryTaxPaid = $m > 0 ? abs((float) ($salaryTaxExpense[$m - 1] ?? 0)) : 0.0;
            $socialInsPaid = $m > 0 ? abs((float) ($socialInsExpense[$m - 1]  ?? 0)) : 0.0;
            $vatPaid       = $m > 0 ? abs((float) ($vatMonthly[$m - 1]        ?? 0)) : 0.0;

            $inflow = ($cashCollected[$m]       ?? 0)
                    + ($obArCollected[$m]        ?? 0)
                    + ($nrCollected[$m]          ?? 0)
                    + ($obOtherDebtorMonthly[$m] ?? 0)   // OB Other Debtors collection
                    + ($otherRevCash[$m]         ?? 0)
                    + ($faLoanDrawn[$m]          ?? 0)
                    + ($ltDividendMonthly[$m]    ?? 0)   // LT investment dividends
                    + ($ltSettlementMonthly[$m]  ?? 0)   // LT investment settlement proceeds
                    + ($obOtherLtAssetMonthly[$m] ?? 0); // OB Other LT Assets settlement (cash in)

            $outflow = ($expensesPaid[$m]         ?? 0)
                     + ($otherRevCostPayment[$m]  ?? 0)
                     + ($netSalaryPaid[$m]         ?? 0)
                     + $salaryTaxPaid
                     + $socialInsPaid
                     + $vatPaid
                     + ($faSupplierPayment[$m]    ?? 0)
                     + ($loanPrincipal[$m]         ?? 0)
                     + ($loanInterest[$m]          ?? 0)
                     + ($obAPMonthly[$m]           ?? 0)
                     + ($obNPMonthly[$m]           ?? 0)
                     + ($leaseRentMonthly[$m]      ?? 0)  // IFRS 16 lease rent cash payment
                     + ($obOtherCreditorMonthly[$m] ?? 0) // OB Other Creditors payment
                     + ($obOtherLtLiabMonthly[$m]  ?? 0)  // OB Other LT Liabilities settlement (cash out)
                     + $interest;

            $netBefore = round($runningCash + $inflow - $outflow, 2);
            $netCashBeforePolicy[$m] = $netBefore;

            $minReq = (float) ($minCashRequired[$m] ?? 0);
            $extraNeeded = max(0.0, $minReq - $netBefore);
            $extraCashInjectionsRequired[$m] = round($extraNeeded, 2);

            $equityIn = (float) ($extraEquityInput[$m] ?? 0);
            $extraEquityInjection[$m] = round($equityIn, 2);

            $netAfter = round($netBefore + $equityIn, 2);

            if ($netAfter < 0) {
                $draw          = abs($netAfter);
                $odaDrawdown[$m] = round($draw, 2);
                $runningODA   += $draw;
                $netAfter      = 0.0;
            } elseif ($netAfter > 0 && $runningODA > 0) {
                $settle            = min($netAfter, $runningODA);
                $odaSettlement[$m] = round($settle, 2);
                $runningODA       -= $settle;
                $netAfter         -= $settle;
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
    //  P&L BUILDER
    //
    //  NEW sections:
    //    Other Income (below EBIT):
    //      - Dividends / (Loss) from LT Investments
    //    Finance Costs:
    //      - FA Loan Interest
    //      - ODA Interest
    //      - Lease Interest (IFRS 16)   ← NEW
    //    Depreciation & Amortization:
    //      - Depreciation (new + OB FA)
    //      - ROU Asset Amortization     ← NEW
    // ─────────────────────────────────────────────────────────────────
    private function buildPL(
        array $rev,
        array $otherRev,
        array $expenses,
        array $manpower,
        array $dep,
        array $odaInterest,
        array $ltDividendMonthly,
        array $rouAmortization,
        array $leaseInterest
    ): array {
        $corpTaxRate = (float) ($this->plan->corporate_tax_rate ?? 0) / 100;

        $grossRevenue  = $rev['gross_revenue'];
        $otherRevGross = $otherRev['other_revenue_gross'] ?? array_fill(0, 12, 0.0);
        $otherRevCosts = $otherRev['other_revenue_costs'] ?? array_fill(0, 12, 0.0);
        $otherRevNet   = $otherRev['other_revenue_net']   ?? array_fill(0, 12, 0.0);

        $totalRevenue = array_map(fn($g, $o) => round($g + $o, 2), $grossRevenue, $otherRevGross);

        $cosManpower   = $manpower['cos_gross']                  ?? array_fill(0, 12, 0.0);
        $cosExpenses   = $expenses['cos_expenses']               ?? array_fill(0, 12, 0.0);
        $directCust    = $expenses['direct_expenses']['monthly'] ?? array_fill(0, 12, 0.0);
        $costOfService = array_map(
            fn($m, $e, $d, $oc) => round($m + $e + $d + $oc, 2),
            $cosManpower, $cosExpenses, $directCust, $otherRevCosts
        );

        $grossProfit = array_map(fn($r, $c) => round($r - $c, 2), $totalRevenue, $costOfService);

        $salesManpower = $manpower['sales_gross']    ?? array_fill(0, 12, 0.0);
        $salesExpenses = $expenses['sales_expenses'] ?? array_fill(0, 12, 0.0);
        $totalSales    = array_map(fn($m, $e) => round($m + $e, 2), $salesManpower, $salesExpenses);

        $adminManpower = $manpower['admin_gross']    ?? array_fill(0, 12, 0.0);
        $adminExpenses = $expenses['admin_expenses'] ?? array_fill(0, 12, 0.0);
        $totalAdmin    = array_map(fn($m, $e) => round($m + $e, 2), $adminManpower, $adminExpenses);

        // Employee bonus — separate OpEx line (P&L recognition)
        $bonusMonthly = $expenses['bonus_monthly'] ?? array_fill(0, 12, 0.0);

        $totalOpex = array_map(fn($s, $a, $b) => round($s + $a + $b, 2), $totalSales, $totalAdmin, $bonusMonthly);

        $ebitda = array_map(fn($g, $o) => round($g - $o, 2), $grossProfit, $totalOpex);

        // Depreciation = FA depreciation (new + OB assets)
        $depreciation = $dep['depreciation'];

        // ROU Amortization — separate line, non-cash
        $rouAmort = $rouAmortization;

        // Total D&A for EBIT
        $totalDA = array_map(fn($d, $r) => round($d + $r, 2), $depreciation, $rouAmort);

        $ebit = array_map(fn($e, $da) => round($e - $da, 2), $ebitda, $totalDA);

        // Other Income section (below EBIT)
        // LT investment dividends: positive = income, negative = loss
        $ltDividends = $ltDividendMonthly;

        $ebitPlusOtherIncome = array_map(
            fn($e, $d) => round($e + $d, 2),
            $ebit,
            $ltDividends
        );

        // Finance Costs: FA loan interest + ODA interest + Lease interest
        $faLoanInterest = $dep['loan_interest'];
        $totalFinanceCosts = array_map(
            fn($f, $o, $l) => round($f + $o + $l, 2),
            $faLoanInterest, $odaInterest, $leaseInterest
        );

        // EBT = EBIT + Other Income − Finance Costs
        $ebt = array_map(
            fn($e, $fc) => round($e - $fc, 2),
            $ebitPlusOtherIncome,
            $totalFinanceCosts
        );

        // Corporate tax: December only if annual EBT > 0
        $annualEBT = array_sum($ebt);
        $incomeTax = array_fill(0, 12, 0.0);
        if ($annualEBT > 0) {
            // Whole-year tax = rate x annual EBT, booked in December (month index 11) only.
            $incomeTax[11] = round($annualEBT * $corpTaxRate, 2);
        }

        $netIncome = array_map(fn($e, $t) => round($e - $t, 2), $ebt, $incomeTax);

        $expenseLines = $expenses['expense_lines'] ?? [];
        $bonusLines   = $expenses['bonus_lines']   ?? [];

        return [
            'gross_revenue'        => $grossRevenue,
            'other_rev_gross'      => $otherRevGross,
            'other_rev_costs'      => $otherRevCosts,
            'other_rev_net'        => $otherRevNet,
            'total_revenue'        => $totalRevenue,
            'net_revenue'          => $rev['net_revenue'],
            'cost_of_service'      => $costOfService,
            'cos_manpower'         => $cosManpower,
            'cos_expenses'         => $cosExpenses,
            'direct_customer'      => $directCust,
            'other_rev_costs_cos'  => $otherRevCosts,
            'gross_profit'         => $grossProfit,
            'sales_manpower'       => $salesManpower,
            'sales_expenses'       => $salesExpenses,
            'total_sales'          => $totalSales,
            'admin_manpower'       => $adminManpower,
            'admin_expenses'       => $adminExpenses,
            'total_admin'          => $totalAdmin,
            'employee_bonus'       => $bonusMonthly,   // ← NEW separate bonus line
            'bonus_lines'          => $bonusLines,     // ← NEW drill-down rows
            'total_opex'           => $totalOpex,
            'ebitda'               => $ebitda,
            'depreciation'         => $depreciation,
            'rou_amortization'     => $rouAmort,
            'total_da'             => $totalDA,
            'ebit'                 => $ebit,
            'lt_dividends'         => $ltDividends,
            'fa_loan_interest'     => $faLoanInterest,
            'oda_interest'         => $odaInterest,
            'lease_interest'       => $leaseInterest,
            'total_interest'       => $totalFinanceCosts,
            'ebt'                  => $ebt,
            'income_tax'           => $incomeTax,
            'net_income'           => $netIncome,
            'expense_lines'        => $expenseLines,
            'annual'               => [
                'gross_revenue'      => round(array_sum($grossRevenue), 2),
                'other_rev_gross'    => round(array_sum($otherRevGross), 2),
                'other_rev_costs'    => round(array_sum($otherRevCosts), 2),
                'other_rev_net'      => round(array_sum($otherRevNet), 2),
                'total_revenue'      => round(array_sum($totalRevenue), 2),
                'net_revenue'        => round(array_sum($rev['net_revenue']), 2),
                'cost_of_service'    => round(array_sum($costOfService), 2),
                'gross_profit'       => round(array_sum($grossProfit), 2),
                'sales_expenses'     => round(array_sum($totalSales), 2),
                'admin_expenses'     => round(array_sum($totalAdmin), 2),
                'employee_bonus'     => round(array_sum($bonusMonthly), 2),  // ← NEW
                'total_admin_opex'   => round(array_sum($totalOpex), 2),
                'ebitda'             => round(array_sum($ebitda), 2),
                'depreciation'       => round(array_sum($depreciation), 2),
                'rou_amortization'   => round(array_sum($rouAmort), 2),
                'total_da'           => round(array_sum($totalDA), 2),
                'ebit'               => round(array_sum($ebit), 2),
                'lt_dividends'       => round(array_sum($ltDividends), 2),
                'fa_loan_interest'   => round(array_sum($faLoanInterest), 2),
                'oda_interest'       => round(array_sum($odaInterest), 2),
                'lease_interest'     => round(array_sum($leaseInterest), 2),
                'total_interest'     => round(array_sum($totalFinanceCosts), 2),
                'ebt'                => round($annualEBT, 2),
                'income_tax'         => round(array_sum($incomeTax), 2),
                'net_income'         => round(array_sum($netIncome), 2),
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  PRELIMINARY P&L — annual totals only, used for bonus computation
    //
    //  Computes company-wide and BU-level annual totals BEFORE bonus
    //  is factored in, to break the circular dependency.
    //
    //  BU Revenue: sum of service items belonging to each BU
    //    service_items.business_unit_name links item → BU.
    //    revenue_tree is keyed by service_item_id with monthly[0..11].
    //
    //  BU Direct Expenses: from plan_customer_direct_expenses.
    //    Each direct expense row has a customer_id → customer's service
    //    items → BU. We proxy: direct expenses go to BU proportional to
    //    BU revenue share (since direct expenses are per-customer, not
    //    per-BU explicitly).
    //
    //  BU Expenses from plan_expense_rows:
    //    percentage  → rate% × annual BU revenue for that service item
    //    fixed/onetime → annual amounts from bu_breakdown in plan_expense_results
    //    per_employee → dept.business_unit_name → full expense to that BU
    //
    //  BU GP     = BU Revenue − BU Direct Expenses − BU COS Expenses
    //  BU EBITDA = BU GP − BU OpEx Expenses (sales + admin allocated to BU)
    // ─────────────────────────────────────────────────────────────────
    private function buildPreliminaryPL(array $rev, array $manpower, array $expenses): array
    {
        // ── Company-wide annual totals ────────────────────────────────
        $annualRevenue = round(array_sum($rev['gross_revenue']), 2);

        $cosManpower   = $manpower['cos_gross']                  ?? array_fill(0, 12, 0.0);
        $cosExpenses   = $expenses['cos_expenses']               ?? array_fill(0, 12, 0.0);
        $directCust    = $expenses['direct_expenses']['monthly'] ?? array_fill(0, 12, 0.0);
        $otherRevCosts = array_fill(0, 12, 0.0); // not available at preliminary pass
        $costOfService = array_map(
            fn($m, $e, $d, $oc) => $m + $e + $d + $oc,
            $cosManpower, $cosExpenses, $directCust, $otherRevCosts
        );
        $grossProfit = array_map(fn($r, $c) => $r - $c, $rev['gross_revenue'], $costOfService);
        $annualGP    = round(array_sum($grossProfit), 2);

        $totalOpex   = $expenses['total_opex'] ?? array_fill(0, 12, 0.0);
        $ebitda      = array_map(fn($g, $o) => $g - $o, $grossProfit, $totalOpex);
        $annualEBITDA = round(array_sum($ebitda), 2);

        // Rough net profit (no bonus, no depreciation for prelim)
        $dep          = array_fill(0, 12, 0.0); // not available yet
        $ebit         = array_map(fn($e, $d) => $e - $d, $ebitda, $dep);
        $annualNetProfit = round(array_sum($ebit), 2); // pre-tax, pre-interest approximate

        // ── BU-level annual totals ────────────────────────────────────
        // Step 1: BU revenue from revenue_tree × service_items.business_unit_name
        $siToBU = DB::table('service_items')
            ->where('company_id', $this->plan->company_id)
            ->whereNotNull('business_unit_name')
            ->pluck('business_unit_name', 'id')
            ->toArray();

        $buAnnualRevenue = [];
        foreach ($rev['revenue_tree'] as $svc) {
            $siId  = $svc['id']  ?? null;
            $buName = $siId ? ($siToBU[$siId] ?? null) : null;
            if (!$buName) continue;
            $buAnnualRevenue[$buName] = ($buAnnualRevenue[$buName] ?? 0)
                + round(array_sum($svc['monthly']), 2);
        }

        // Step 2: BU expenses from plan_expense_rows
        // Load expense rows with metadata for BU attribution
        $expRows = DB::table('plan_expense_rows as r')
            ->where('r.plan_id', $this->plan->id)
            ->whereIn('r.tab_type', ['percentage', 'fixed_recurring', 'one_time', 'per_employee'])
            ->leftJoin('manpower_departments as d', 'd.id', '=', 'r.manpower_department_id')
            ->leftJoin('service_items as si', 'si.id', '=', 'r.service_item_id')
            ->select(
                'r.id', 'r.tab_type', 'r.rate', 'r.service_item_id', 'r.service_category_id',
                'r.variable_bonus_config',
                'd.business_unit_name as dept_bu',
                'si.business_unit_name as si_bu'
            )
            ->get();

        // Load bu_breakdown from plan_expense_results (for fixed/one_time)
        $buBreakdowns = DB::table('plan_expense_results')
            ->where('plan_id', $this->plan->id)
            ->get()
            ->reduce(function ($carry, $row) {
                $bd = json_decode($row->bu_breakdown ?? '[]', true) ?: [];
                foreach ($bd as $buName => $tabs) {
                    foreach ($tabs as $tab => $amt) {
                        $carry[$buName][$tab] = ($carry[$buName][$tab] ?? 0) + (float)$amt;
                    }
                }
                return $carry;
            }, []);

        // Service items in each service category → for category-scoped % rows
        $catToSiIds = DB::table('service_items')
            ->where('company_id', $this->plan->company_id)
            ->get(['id', 'service_category_id', 'business_unit_name'])
            ->groupBy('service_category_id')
            ->map(fn($items) => $items->pluck('business_unit_name', 'id')->toArray())
            ->toArray();

        $buAnnualExpenses = [];

        foreach ($expRows as $row) {
            $tab = $row->tab_type;

            if ($tab === 'percentage') {
                // Attribute to BU via service_item_id or service_category_id
                if ($row->service_item_id && isset($siToBU[$row->service_item_id])) {
                    $buName  = $siToBU[$row->service_item_id];
                    $buRev   = $buAnnualRevenue[$buName] ?? 0;
                    $amt     = round($buRev * (float)$row->rate / 100, 2);
                    $buAnnualExpenses[$buName] = ($buAnnualExpenses[$buName] ?? 0) + $amt;
                } elseif ($row->service_category_id && isset($catToSiIds[$row->service_category_id])) {
                    // All items in category — split by BU revenue proportion
                    $catItems = $catToSiIds[$row->service_category_id];
                    $catAnnualRev = 0;
                    foreach ($catItems as $siId => $sibuName) {
                        if ($sibuName) $catAnnualRev += $buAnnualRevenue[$sibuName] ?? 0;
                    }
                    if ($catAnnualRev > 0) {
                        foreach ($catItems as $siId => $sibuName) {
                            if (!$sibuName) continue;
                            $buRev = $buAnnualRevenue[$sibuName] ?? 0;
                            $amt   = round($buRev * (float)$row->rate / 100, 2);
                            $buAnnualExpenses[$sibuName] = ($buAnnualExpenses[$sibuName] ?? 0) + $amt;
                        }
                    }
                }
                // If no service item/category: company-level only, no BU attribution
            }

            if (in_array($tab, ['fixed_recurring', 'one_time'])) {
                // From bu_breakdown stored by ExpensesProjectionController::calculate()
                foreach ($buBreakdowns as $buName => $tabs) {
                    $amt = (float) ($tabs[$tab] ?? 0);
                    if ($amt > 0) {
                        $buAnnualExpenses[$buName] = ($buAnnualExpenses[$buName] ?? 0) + $amt;
                    }
                }
            }

            if ($tab === 'per_employee' && $row->dept_bu) {
                // All per_employee expense for this row goes to the dept's BU
                // Annual amount = sum across plan_expense_results row_breakdown for this row
                $annualAmt = DB::table('plan_expense_results')
                    ->where('plan_id', $this->plan->id)
                    ->get()
                    ->reduce(function ($carry, $result) use ($row) {
                        $bd = json_decode($result->row_breakdown ?? '[]', true) ?: [];
                        foreach ($bd as $entry) {
                            if (($entry['row_id'] ?? null) == $row->id) {
                                $carry += (float) ($entry['amount'] ?? 0);
                            }
                        }
                        return $carry;
                    }, 0.0);
                $buAnnualExpenses[$row->dept_bu] = ($buAnnualExpenses[$row->dept_bu] ?? 0) + $annualAmt;
            }
        }

        // Step 3: BU direct expenses — proxy by BU revenue share
        $annualDirectTotal = round(array_sum($expenses['direct_expenses']['monthly'] ?? []), 2);
        $buDirectExpenses  = [];
        if ($annualDirectTotal > 0 && $annualRevenue > 0) {
            foreach ($buAnnualRevenue as $buName => $buRev) {
                $share = $annualRevenue > 0 ? $buRev / $annualRevenue : 0;
                $buDirectExpenses[$buName] = round($annualDirectTotal * $share, 2);
            }
        }

        // Step 4: BU manpower — via manpower_departments.business_unit_name
        // plan_manpower_rows has: manpower_department_id, net_salary (per head),
        // monthly_count (JSON[0..11]). Annual net salary per row = net_salary × sum(monthly_count).
        $mpRows = DB::table('plan_manpower_rows as r')
            ->where('r.plan_id', $this->plan->id)
            ->leftJoin('manpower_departments as d', 'd.id', '=', 'r.manpower_department_id')
            ->select('r.net_salary', 'r.monthly_count', 'd.business_unit_name')
            ->get();

        $buManpower = [];
        foreach ($mpRows as $mpRow) {
            $buName = $mpRow->business_unit_name ?? null;
            if (!$buName) continue;
            $counts  = json_decode($mpRow->monthly_count ?? '[]', true) ?? [];
            $annual  = round((float) $mpRow->net_salary * array_sum($counts), 2);
            $buManpower[$buName] = ($buManpower[$buName] ?? 0) + $annual;
        }

        // Step 5: Build BU GP and EBITDA
        $buGrossProfit = [];
        $buEBITDA      = [];
        $allBUs        = array_unique(array_merge(
            array_keys($buAnnualRevenue),
            array_keys($buAnnualExpenses),
            array_keys($buManpower)
        ));

        foreach ($allBUs as $buName) {
            $buRev   = $buAnnualRevenue[$buName]  ?? 0;
            $buDir   = $buDirectExpenses[$buName]  ?? 0;
            $buMan   = $buManpower[$buName]        ?? 0;
            $buExp   = $buAnnualExpenses[$buName]  ?? 0;
            $buGP    = round($buRev - $buDir - $buMan, 2);
            $buGrossProfit[$buName] = $buGP;
            $buEBITDA[$buName]      = round($buGP - $buExp, 2);
        }

        return [
            'gross_revenue'    => $annualRevenue,
            'gross_profit'     => $annualGP,
            'ebitda'           => $annualEBITDA,
            'net_profit'       => $annualNetProfit,
            'bu_gross_revenue' => $buAnnualRevenue,
            'bu_gross_profit'  => $buGrossProfit,
            'bu_ebitda'        => $buEBITDA,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  EXECUTIVE KPI CARDS
    // ─────────────────────────────────────────────────────────────────
    private function buildKPIs(array $rev, array $pl, array $cashCol, array $cashFlow): array
    {
        return [
            [
                'key'     => 'gross_revenue',
                'label'   => 'Gross Revenue',
                'monthly' => $rev['gross_revenue'],
                'annual'  => $rev['annual_gross'],
                'format'  => 'currency',
                'color'   => 'teal',
            ],
            [
                'key'     => 'gross_profit',
                'label'   => 'Gross Profit',
                'monthly' => $pl['gross_profit'],
                'annual'  => $pl['annual']['gross_profit'],
                'format'  => 'currency',
                'color'   => $pl['annual']['gross_profit'] >= 0 ? 'teal' : 'red',
            ],
            [
                'key'     => 'ebitda',
                'label'   => 'EBITDA',
                'monthly' => $pl['ebitda'],
                'annual'  => $pl['annual']['ebitda'],
                'format'  => 'currency',
                'color'   => $pl['annual']['ebitda'] >= 0 ? 'teal' : 'red',
            ],
            [
                'key'     => 'net_income',
                'label'   => 'Net Income',
                'monthly' => $pl['net_income'],
                'annual'  => $pl['annual']['net_income'],
                'format'  => 'currency',
                'color'   => $pl['annual']['net_income'] >= 0 ? 'teal' : 'red',
            ],
            [
                'key'     => 'cash_inflow',
                'label'   => 'Total Cash Inflow',
                'monthly' => $cashFlow['total_inflow'],
                'annual'  => $cashFlow['annual']['total_inflow'],
                'format'  => 'currency',
                'color'   => 'gold',
            ],
            [
                'key'     => 'ending_cash',
                'label'   => 'Ending Cash',
                'monthly' => $cashFlow['cumulative_cash'],
                'annual'  => $cashFlow['cumulative_cash'][11],
                'format'  => 'currency',
                'color'   => $cashFlow['cumulative_cash'][11] >= 0 ? 'gold' : 'red',
                'note'    => 'End of year balance',
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  PLAN META
    // ─────────────────────────────────────────────────────────────────
    private function planMeta(string $stage): array
    {
        return [
            'id'                     => $this->plan->id,
            'name'                   => $this->plan->name,
            'plan_year'              => $this->plan->plan_year,
            'plan_basis'             => $this->plan->plan_basis,
            'currency'               => $this->plan->study_currency ?? 'EGP',
            'stage'                  => $stage,
            'stage_label'            => match ($stage) {
                'q1'    => 'Modified Q1',
                'q2'    => 'Modified Q2',
                'q3'    => 'Modified Q3',
                default => 'Master Plan',
            },
            'corporate_tax_rate'     => $this->plan->corporate_tax_rate,
            'oda_interest_rate'      => $this->plan->oda_interest_rate,
            'min_cash_balance'       => $this->decodeMonthlyArray($this->plan->min_cash_balance),
            'extra_equity_injection' => $this->decodeMonthlyArray($this->plan->extra_equity_injection),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────

    private function normalizeSchedule(array $schedule): array
    {
        if (empty($schedule)) return [];

        $planStart = $this->plan->start_date
            ? Carbon::parse($this->plan->start_date)->startOfMonth()
            : Carbon::create($this->plan->plan_year, 1, 1)->startOfMonth();

        $normalized = [];
        foreach ($schedule as $entry) {
            if (isset($entry['month_index'])) {
                $mi = (int) $entry['month_index'];
                if ($mi >= 0 && $mi < 12) {
                    $normalized[] = ['month_index' => $mi, 'amount' => (float) ($entry['amount'] ?? 0)];
                }
                continue;
            }
            if (isset($entry['month']) && is_string($entry['month'])) {
                try {
                    $entryMonth = Carbon::parse($entry['month'])->startOfMonth();
                    $mi = (int) $planStart->diffInMonths($entryMonth);
                    if ($mi >= 0 && $mi < 12) {
                        $normalized[] = ['month_index' => $mi, 'amount' => (float) ($entry['amount'] ?? 0)];
                    }
                } catch (\Exception $e) { }
                continue;
            }
        }
        return $normalized;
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

    private function decodeMonthlyArray(mixed $value): array
    {
        if (is_null($value)) return array_fill(0, 12, 0.0);
        $arr = is_array($value) ? $value : json_decode($value, true);
        if (!is_array($arr)) return array_fill(0, 12, 0.0);
        $result = array_fill(0, 12, 0.0);
        for ($i = 0; $i < 12; $i++) {
            $result[$i] = (float) ($arr[$i] ?? 0);
        }
        return $result;
    }

    /** Replace the locked months of a 12-month array with the actuals typed for that section/key. */
    private function blendLockedActuals(array $planned, array $locked, int $section, string $key): array
    {
        $rows = \App\Models\PlanActual::where('plan_id', $this->masterPlan->id)
            ->where('new_customer_slot', $section)
            ->where('new_customer_name', $key)
            ->get();
        if ($rows->isEmpty()) return $planned;

        foreach ($rows as $r) {
            $m = (int) $r->month - 1;
            if (in_array($m, $locked, true)) {
                $planned[$m] = round((float) $r->value, 2);
            }
        }
        return $planned;
    }

    private function lockedMonths(string $stage): array
    {
        return match ($stage) {
            'q1'    => range(0, 2),
            'q2'    => range(0, 5),
            'q3'    => range(0, 8),
            default => [],
        };
    }

    private function buildMonthLabels(): array
    {
        $labels = [];
        $start  = $this->plan->start_date
            ? Carbon::parse($this->plan->start_date)->startOfMonth()
            : Carbon::create($this->plan->plan_year, 1, 1);

        for ($i = 0; $i < 12; $i++) {
            $labels[] = $start->copy()->addMonths($i)->format('M y');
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