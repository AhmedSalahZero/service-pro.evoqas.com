<?php

namespace App\Services\FinancialResults;

use App\Models\FinancialAnnualPlan;
use App\Models\PlanActual;
use Illuminate\Support\Facades\DB;

/**
 * ExpensesAggregator
 *
 * Reads plan_expense_results (persisted by ExpensesProjectionController::calculate)
 * and returns 12-month expense schedule broken down by COST CENTER and by item.
 *
 * FIXES APPLIED (6 April 2026 — session 2):
 *   BUG 1 — Direct expenses were being added to $cosExp[] AND read again as
 *            $expenses['direct_expenses']['monthly'] in buildPL(). This caused
 *            them to appear twice in Cost of Service, doubling the amount.
 *            FIX: Removed the loop that added $directExpenses into $cosExp.
 *            $cosExp now contains ONLY expenses from plan_expense_rows with
 *            cost_center = 'cost_of_service'. buildPL() adds direct_expenses
 *            separately as its own P&L line — that is the correct design.
 *
 *   BUG 2 — Direct expense payments were never included in payment_cash, so
 *            they were invisible in the Cash Flow statement.
 *            FIX: buildDirectExpenses() now applies payment_terms per row and
 *            returns a payment_cash[0..11] array. This is added to the
 *            aggregate payment_cash returned by build().
 *
 * NEW — Balance Sheet Other Debtors / Other Creditors (plan year expenses):
 *   Each expense line may have a timing difference between when it is
 *   RECOGNISED (P&L) and when it is PAID (Cash Flow).
 *
 *   Prepaid Expense (Other Debtor — Asset):
 *     Cash paid BEFORE expense recognised → paid_cumulative > recognised_cumulative
 *     Balance = paid_so_far − recognised_so_far  (positive = asset)
 *
 *   Accrued Expense (Other Creditor — Liability):
 *     Expense recognised BEFORE cash paid → recognised_cumulative > paid_cumulative
 *     Balance = recognised_so_far − paid_so_far  (positive = liability)
 *
 *   Output per expense line (in expense_lines[]):
 *     prepaid_balance[0..11]  — end-of-month prepaid asset balance (0 if accrual)
 *     accrual_balance[0..11]  — end-of-month accrual liability balance (0 if prepaid)
 *
 *   Aggregate output (new keys):
 *     prepaid_lines[]   — lines that have any prepaid balance (label + monthly[])
 *     accrual_lines[]   — lines that have any accrual balance (label + monthly[])
 *     total_prepaid[0..11]  — sum of all prepaid balances per month
 *     total_accrual[0..11]  — sum of all accrual balances per month
 *
 * Output:
 *   total_opex[0..11]                — sales + admin expenses (below Gross Profit)
 *   cos_expenses[0..11]              — cost_of_service category expenses ONLY
 *                                       (does NOT include direct_expenses)
 *   sales_expenses[0..11]            — sales_marketing category expenses
 *   admin_expenses[0..11]            — admin_general category expenses
 *
 *   expense_lines[]                  — ALL named rows with cost_center for P&L sections
 *     each: { id, label, cost_center, tab_type, monthly[0..11], annual,
 *             payment_monthly[0..11], prepaid_balance[0..11], accrual_balance[0..11] }
 *
 *   direct_expenses                  — from plan_customer_direct_expenses
 *     { monthly[0..11], payment_cash[0..11], annual, lines[] }
 *
 *   payment_cash[0..11]              — total cash paid (plan_expense_results + direct expenses)
 *   cos_payment_cash[0..11]          — cash paid for COS expenses
 *   sales_payment_cash[0..11]        — cash paid for Sales expenses
 *   admin_payment_cash[0..11]        — cash paid for Admin expenses
 *
 *   prepaid_lines[]                  — expense lines with prepaid asset balance
 *   accrual_lines[]                  — expense lines with accrual liability balance
 *   total_prepaid[0..11]             — aggregate prepaid asset per month
 *   total_accrual[0..11]             — aggregate accrual liability per month
 *
 *   annual_opex / annual_cos_expenses / annual_sales_expenses / annual_admin_expenses
 *   has_data
 */
class ExpensesAggregator
{
    private FinancialAnnualPlan $plan;
    private FinancialAnnualPlan $masterPlan; // root master — actuals always stored here
    private array $lockedMonths;

    /**
     * Preliminary annual P&L totals injected by FinancialResultsAggregator
     * BEFORE the main buildPL() run, to allow bonus computation that depends
     * on GP / EBITDA / Net Profit without circular dependency.
     *
     * Keys (all floats, annual totals):
     *   gross_revenue, gross_profit, ebitda, net_profit
     *
     * BU-level keys (arrays keyed by bu_name):
     *   bu_gross_revenue[bu_name]  → annual gross revenue for that BU
     *   bu_gross_profit[bu_name]   → annual GP for that BU
     *   bu_ebitda[bu_name]         → annual EBITDA for that BU
     */
    private array $preliminaryPL = [];

    public function __construct(FinancialAnnualPlan $plan, array $lockedMonths = [], ?FinancialAnnualPlan $masterPlan = null)
    {
        $this->plan         = $plan;
        $this->masterPlan   = $masterPlan ?? $plan;
        $this->lockedMonths = $lockedMonths;
    }

    public function setPreliminaryPL(array $data): void
    {
        $this->preliminaryPL = $data;
    }

    public function build(): array
    {
        // ── Load persisted monthly results (month_index is 1-based: 1 to 12) ──
        $results = DB::table('plan_expense_results')
            ->where('plan_id', $this->plan->id)
            ->orderBy('month_index')
            ->get()
            ->keyBy('month_index'); // key 1..12

        // ── For Modified Plans: load expense actuals for locked months ──
        // CRITICAL: actuals are always stored against the ROOT MASTER plan ID,
        // and the entity_key is 'exp_{master_plan_row_id}'.
        // When createModifiedPlan() copies expense rows, new IDs are assigned.
        // We must map modified_row_id → master_row_id so the actuals lookup
        // uses the correct key.
        $expenseActuals = []; // [entity_key_with_master_id][monthIndex 0-based] => value
        $modifiedToMasterRowId = []; // modified_plan row_id => master_plan row_id

        if (!empty($this->lockedMonths)) {
            // Build a cross-reference: for each row in THIS plan, find the corresponding
            // row in the MASTER plan using (tab_type, expense_category_id, expense_item_id, row_order)
            // as the stable composite key — these values are preserved during the copy.
            if ($this->masterPlan->id !== $this->plan->id) {
                $masterRows   = DB::table('plan_expense_rows')
                    ->where('plan_id', $this->masterPlan->id)
                    ->where('tab_type', '!=', 'employee_bonus')
                    ->orderBy('row_order')
                    ->get();

                $modifiedRows = DB::table('plan_expense_rows')
                    ->where('plan_id', $this->plan->id)
                    ->where('tab_type', '!=', 'employee_bonus')
                    ->orderBy('row_order')
                    ->get();

                // Index master rows by composite key
                $masterRowIndex = [];
                foreach ($masterRows as $mr) {
                    $compositeKey = $mr->tab_type . '|' . ($mr->expense_category_id ?? '') . '|' . ($mr->expense_item_id ?? '') . '|' . $mr->row_order;
                    $masterRowIndex[$compositeKey] = $mr->id;
                }

                // Map each modified row → its corresponding master row ID
                foreach ($modifiedRows as $mr) {
                    $compositeKey = $mr->tab_type . '|' . ($mr->expense_category_id ?? '') . '|' . ($mr->expense_item_id ?? '') . '|' . $mr->row_order;
                    if (isset($masterRowIndex[$compositeKey])) {
                        $modifiedToMasterRowId[$mr->id] = $masterRowIndex[$compositeKey];
                    }
                }
            }

            $actualsRows = PlanActual::where('plan_id', $this->masterPlan->id)
                ->whereNull('customer_id')
                ->whereNull('service_item_id')
                ->whereIn('month', array_map(fn($m) => $m + 1, $this->lockedMonths))
                ->where('new_customer_slot', 20) // SECTION_EXPENSE = 20
                ->get();

            foreach ($actualsRows as $a) {
                // new_customer_name stores the entity_key = 'exp_{master_row_id}'
                $rowKey = $a->new_customer_name;
                $expenseActuals[$rowKey][$a->month - 1] = (float) $a->value;
            }
        }

        // ── Load expense category cost_center map ─────────────────────
        $catCostCenter = DB::table('expense_categories')
            ->where('company_id', $this->plan->company_id)
            ->pluck('cost_center', 'id')
            ->toArray();

        // ── Initialize totals by cost center ─────────────────────────
        $cosExp    = array_fill(0, 12, 0.0);
        $salesExp  = array_fill(0, 12, 0.0);
        $adminExp  = array_fill(0, 12, 0.0);
        $totalOpex = array_fill(0, 12, 0.0);

        $cosPayment   = array_fill(0, 12, 0.0);
        $salesPayment = array_fill(0, 12, 0.0);
        $adminPayment = array_fill(0, 12, 0.0);
        $totalPayment = array_fill(0, 12, 0.0);

        // ── Build row monthly map from row_breakdown JSON ─────────────
        $rowMonthlyMap = [];
        for ($m = 0; $m < 12; $m++) {
            $result = $results[$m + 1] ?? null;
            if (!$result) continue;
            $breakdown = json_decode($result->row_breakdown ?? '[]', true) ?: [];
            foreach ($breakdown as $entry) {
                $rowId = $entry['row_id'] ?? null;
                if (!$rowId) continue;
                $rowMonthlyMap[$rowId][$m] = (float) ($entry['amount'] ?? 0);
            }
        }

        // ── Load row metadata ─────────────────────────────────────────
        // employee_bonus rows are handled exclusively in buildBonusLines().
        // Excluding them here prevents phantom zero-value "Expense" rows
        // from leaking into the P&L drill-down and Cash Flow expense detail.
        $rows = DB::table('plan_expense_rows as r')
            ->leftJoin('expense_categories as c', 'c.id', '=', 'r.expense_category_id')
            ->leftJoin('expense_items as i', 'i.id', '=', 'r.expense_item_id')
            ->where('r.plan_id', $this->plan->id)
            ->where('r.tab_type', '!=', 'employee_bonus')
            ->select(
                'r.id',
                'r.tab_type',
                'r.expense_category_id',
                'r.row_order',
                'r.payment_policy',
                'c.category_name',
                'c.cost_center',
                'i.item_name'
            )
            ->orderBy('c.cost_center')
            ->orderBy('r.tab_type')
            ->orderBy('r.row_order')
            ->get();

        // ── Build expense lines + accumulate cost center totals ───────
        $expenseLines = [];

        foreach ($rows as $row) {
            $monthly = [];
            for ($m = 0; $m < 12; $m++) {
                if (in_array($m, $this->lockedMonths)) {
                    // Actuals are stored with key = 'exp_{master_row_id}'.
                    // $row->id is the MODIFIED plan's row ID — map it to master row ID first.
                    $masterRowId = $modifiedToMasterRowId[$row->id] ?? $row->id;
                    $aKey        = 'exp_' . $masterRowId;
                    $monthly[$m] = (float) ($expenseActuals[$aKey][$m] ?? 0.0);
                } else {
                    $monthly[$m] = round($rowMonthlyMap[$row->id][$m] ?? 0.0, 2);
                }
            }

            $costCenter     = $row->cost_center ?? 'admin_general';
            $label          = $row->item_name ?? $row->category_name ?? 'Expense';
            $annual         = round(array_sum($monthly), 2);

            // Apply payment_policy from plan_expense_rows to compute actual payment timing.
            // Previously this was hardcoded to $monthly (same-month cash) which meant
            // advance, net30/60/90, custom, quarterly etc. were all treated as cash.
            // payment_policy is stored as JSON: { preset, advance_pct, tranches }
            $paymentPolicy  = is_array($row->payment_policy)
                ? $row->payment_policy
                : (json_decode($row->payment_policy ?? '{}', true) ?: []);
            $paymentMonthly = $this->applyTermExpense($monthly, $paymentPolicy);

            // Accumulate by cost center
            for ($m = 0; $m < 12; $m++) {
                switch ($costCenter) {
                    case 'cost_of_service':
                        $cosExp[$m]     += $monthly[$m];
                        $cosPayment[$m] += $paymentMonthly[$m];
                        break;
                    case 'sales_marketing':
                        $salesExp[$m]     += $monthly[$m];
                        $salesPayment[$m] += $paymentMonthly[$m];
                        $totalOpex[$m]    += $monthly[$m];
                        break;
                    case 'admin_general':
                    default:
                        $adminExp[$m]     += $monthly[$m];
                        $adminPayment[$m] += $paymentMonthly[$m];
                        $totalOpex[$m]    += $monthly[$m];
                        break;
                }
                $totalPayment[$m] += $paymentMonthly[$m];
            }

            // ── Prepaid / Accrual balance per expense line ────────────
            // Compare cumulative recognised vs cumulative paid end-of-month.
            // prepaid_balance[m] = max(0, cumPaid − cumRecognised)  → Asset
            // accrual_balance[m] = max(0, cumRecognised − cumPaid)  → Liability
            $prepaidBalance = array_fill(0, 12, 0.0);
            $accrualBalance = array_fill(0, 12, 0.0);
            $cumRecognised  = 0.0;
            $cumPaid        = 0.0;
            for ($m = 0; $m < 12; $m++) {
                $cumRecognised += $monthly[$m];
                $cumPaid       += $paymentMonthly[$m];
                $diff           = round($cumPaid - $cumRecognised, 2);
                if ($diff > 0) {
                    $prepaidBalance[$m] = $diff;  // paid more than recognised → asset
                } elseif ($diff < 0) {
                    $accrualBalance[$m] = abs($diff); // recognised more than paid → liability
                }
            }

            $expenseLines[] = [
                'id'              => $row->id,
                'label'           => $label,
                'cost_center'     => $costCenter,
                'tab_type'        => $row->tab_type,
                'monthly'         => $monthly,
                'payment_monthly' => $paymentMonthly,
                'annual'          => $annual,
                'prepaid_balance' => $prepaidBalance,
                'accrual_balance' => $accrualBalance,
            ];
        }

        // ── Aggregate payment_cash from per-row payment timing ────────
        // payment_schedule in plan_expense_results is always saved as [] by the
        // controller — it never computes payment timing. The correct source is
        // payment_policy on each plan_expense_row, which applyTermExpense() above
        // has already applied per row into $paymentMonthly. We sum those up here.
        $paymentCash = array_fill(0, 12, 0.0);
        foreach ($expenseLines as $line) {
            for ($m = 0; $m < 12; $m++) {
                $paymentCash[$m] += (float) ($line['payment_monthly'][$m] ?? 0);
            }
        }
        $paymentCash = array_map(fn($v) => round($v, 2), $paymentCash);

        // ── Direct-to-customer expenses (always COS) ──────────────────
        $directExpenses = $this->buildDirectExpenses();

        // Add direct expense payment cash to aggregate
        for ($m = 0; $m < 12; $m++) {
            $paymentCash[$m] = round(
                $paymentCash[$m] + (float) ($directExpenses['payment_cash'][$m] ?? 0),
                2
            );
        }

        // ── Aggregate prepaid and accrual balances across all lines ───
        $totalPrepaid  = array_fill(0, 12, 0.0);
        $totalAccrual  = array_fill(0, 12, 0.0);
        $prepaidLines  = [];
        $accrualLines  = [];

        foreach ($expenseLines as $line) {
            $hasPrepaid = array_sum($line['prepaid_balance']) > 0;
            $hasAccrual = array_sum($line['accrual_balance']) > 0;

            for ($m = 0; $m < 12; $m++) {
                $totalPrepaid[$m] += $line['prepaid_balance'][$m];
                $totalAccrual[$m] += $line['accrual_balance'][$m];
            }

            if ($hasPrepaid) {
                $prepaidLines[] = [
                    'label'   => $line['label'],
                    'monthly' => $line['prepaid_balance'],
                    'annual'  => end($line['prepaid_balance']), // end-of-year balance
                ];
            }
            if ($hasAccrual) {
                $accrualLines[] = [
                    'label'   => $line['label'],
                    'monthly' => $line['accrual_balance'],
                    'annual'  => end($line['accrual_balance']),
                ];
            }
        }

        // Also include direct expense lines in prepaid/accrual if applicable
        foreach ($directExpenses['lines'] as $dLine) {
            $prepaidBal = array_fill(0, 12, 0.0);
            $accrualBal = array_fill(0, 12, 0.0);
            $cumR = 0.0;
            $cumP = 0.0;
            for ($m = 0; $m < 12; $m++) {
                $cumR += (float) ($dLine['monthly'][$m]      ?? 0);
                $cumP += (float) ($dLine['payment_cash'][$m] ?? 0);
                $diff  = round($cumP - $cumR, 2);
                if ($diff > 0)      $prepaidBal[$m] = $diff;
                elseif ($diff < 0)  $accrualBal[$m] = abs($diff);
            }
            if (array_sum($prepaidBal) > 0) {
                $label = ($dLine['customer_name'] ?? '') . ' — ' . ($dLine['expense_name'] ?? '');
                $prepaidLines[] = ['label' => $label, 'monthly' => $prepaidBal, 'annual' => end($prepaidBal)];
                for ($m = 0; $m < 12; $m++) $totalPrepaid[$m] += $prepaidBal[$m];
            }
            if (array_sum($accrualBal) > 0) {
                $label = ($dLine['customer_name'] ?? '') . ' — ' . ($dLine['expense_name'] ?? '');
                $accrualLines[] = ['label' => $label, 'monthly' => $accrualBal, 'annual' => end($accrualBal)];
                for ($m = 0; $m < 12; $m++) $totalAccrual[$m] += $accrualBal[$m];
            }
        }

        // ── Employee Bonus ────────────────────────────────────────────
        // Computed here using preliminaryPL data injected before build().
        // If preliminaryPL is empty (e.g. called without injection), bonus = zeros.
        $bonus = $this->buildBonusLines();

        // Add bonus cash payment to aggregate payment_cash
        for ($m = 0; $m < 12; $m++) {
            $paymentCash[$m] = round($paymentCash[$m] + ($bonus['payment_cash'][$m] ?? 0), 2);
        }

        return [
            // Totals by cost center
            'cos_expenses'        => array_map(fn($v) => round($v, 2), $cosExp),
            'sales_expenses'      => array_map(fn($v) => round($v, 2), $salesExp),
            'admin_expenses'      => array_map(fn($v) => round($v, 2), $adminExp),
            'total_opex'          => array_map(fn($v) => round($v, 2), $totalOpex),

            // Cash payment schedules
            'payment_cash'        => array_map(fn($v) => round($v, 2), $paymentCash),
            'cos_payment_cash'    => array_map(fn($v) => round($v, 2), $cosPayment),
            'sales_payment_cash'  => array_map(fn($v) => round($v, 2), $salesPayment),
            'admin_payment_cash'  => array_map(fn($v) => round($v, 2), $adminPayment),

            // Named rows for P&L drill-down
            'expense_lines'       => $expenseLines,

            // Direct-to-customer (COS section)
            'direct_expenses'     => $directExpenses,

            // ── Employee Bonus ────────────────────────────────────────
            'bonus_lines'         => $bonus['lines'],         // named rows for P&L drill-down
            'bonus_monthly'       => $bonus['monthly'],       // total bonus recognised per month [0..11]
            'bonus_payment_cash'  => $bonus['payment_cash'],  // total bonus cash paid per month [0..11]
            'annual_bonus'        => round(array_sum($bonus['monthly']), 2),

            // ── Balance Sheet prepaid / accrual ──────────────────────
            'prepaid_lines'       => $prepaidLines,
            'accrual_lines'       => $accrualLines,
            'total_prepaid'       => array_map(fn($v) => round($v, 2), $totalPrepaid),
            'total_accrual'       => array_map(fn($v) => round($v, 2), $totalAccrual),

            // Annual totals
            'annual_cos_expenses'   => round(array_sum($cosExp), 2),
            'annual_sales_expenses' => round(array_sum($salesExp), 2),
            'annual_admin_expenses' => round(array_sum($adminExp), 2),
            'annual_opex'           => round(array_sum($totalOpex), 2),
            'annual_payment_cash'   => round(array_sum($paymentCash), 2),

            'has_data'            => $results->isNotEmpty(),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  EMPLOYEE BONUS COMPUTATION
    //
    //  Reads plan_expense_rows with tab_type = 'employee_bonus'.
    //  Each row targets a manpower_department_id + manpower_title_id.
    //
    //  FIXED BONUS:
    //    Amount = fixed_bonus_months × title's avg monthly net salary
    //             (from plan_manpower_results for that dept/title)
    //    Distributed equally across fixed_months[] from bonus_payment_config.
    //
    //  VARIABLE BONUS:
    //    Amount = pct% × annual basis (revenues / gross_profit / ebitda / net_profit)
    //             scoped to total company OR a specific business unit.
    //    BU scoping uses:
    //      - BU revenue  = sum of service items with business_unit_name = that BU
    //      - BU expenses = percentage rows (rate% × BU revenue for that service item)
    //                    + fixed/one_time rows (from bu_breakdown in plan_expense_results)
    //                    + per_employee rows (dept.business_unit_name = that BU)
    //      - BU GP       = BU revenue − BU direct expenses
    //      - BU EBITDA   = BU GP − BU expenses
    //    Distributed equally across variable_months[] from bonus_payment_config.
    //
    //  Returns:
    //    lines[]         — [{label, monthly[0..11], payment_monthly[0..11], annual}]
    //    monthly[0..11]  — total bonus recognised (P&L)
    //    payment_cash[0..11] — total bonus cash paid (Cash Flow)
    // ─────────────────────────────────────────────────────────────────
    private function buildBonusLines(): array
    {
        $empty = [
            'lines'        => [],
            'monthly'      => array_fill(0, 12, 0.0),
            'payment_cash' => array_fill(0, 12, 0.0),
        ];

        // ── Load bonus rows ───────────────────────────────────────────
        $bonusRows = DB::table('plan_expense_rows as r')
            ->where('r.plan_id', $this->plan->id)
            ->where('r.tab_type', 'employee_bonus')
            ->leftJoin('manpower_departments as d', 'd.id', '=', 'r.manpower_department_id')
            ->leftJoin('manpower_titles as t', 't.id', '=', 'r.manpower_title_id')
            ->select(
                'r.id', 'r.manpower_department_id', 'r.manpower_title_id',
                'r.department_name', 'r.title_name',
                'r.fixed_bonus_months', 'r.variable_bonus_config',
                'd.business_unit_name'
            )
            ->get();

        if ($bonusRows->isEmpty()) return $empty;

        // ── Load bonus payment config from plan ───────────────────────
        $bonusConfig = DB::table('financial_annual_plans')
            ->where('id', $this->plan->id)
            ->value('bonus_payment_config');
        $bonusConfig    = is_string($bonusConfig) ? (json_decode($bonusConfig, true) ?? []) : ($bonusConfig ?? []);
        $fixedMonths    = array_map(fn($m) => (int)$m - 1, $bonusConfig['fixed_months']    ?? []); // convert 1-based to 0-based
        $variableMonths = array_map(fn($m) => (int)$m - 1, $bonusConfig['variable_months'] ?? []);

        // ── Load manpower rows for net salary per dept/title ─────────
        // plan_manpower_rows has: net_salary (per head per month), monthly_count (JSON[0..11])
        // Fixed bonus per row = fixed_bonus_months × net_salary × average headcount
        // We key by dept_id + title_id to match bonus rows.
        $manpowerRows = DB::table('plan_manpower_rows')
            ->where('plan_id', $this->plan->id)
            ->get()
            ->groupBy(function ($r) {
                return ($r->manpower_department_id ?? 0) . '_' . ($r->manpower_title_id ?? 0);
            });

        // ── Preliminary P&L totals (company-wide) ────────────────────
        $annualRevenue   = (float) ($this->preliminaryPL['gross_revenue']  ?? 0);
        $annualGP        = (float) ($this->preliminaryPL['gross_profit']   ?? 0);
        $annualEBITDA    = (float) ($this->preliminaryPL['ebitda']         ?? 0);
        $annualNetProfit = (float) ($this->preliminaryPL['net_profit']     ?? 0);

        // ── BU-level annual totals ────────────────────────────────────
        $buRevenue   = (array) ($this->preliminaryPL['bu_gross_revenue'] ?? []);
        $buGP        = (array) ($this->preliminaryPL['bu_gross_profit']  ?? []);
        $buEBITDA    = (array) ($this->preliminaryPL['bu_ebitda']        ?? []);

        // ── Build output arrays ───────────────────────────────────────
        $totalMonthly     = array_fill(0, 12, 0.0);
        $totalPaymentCash = array_fill(0, 12, 0.0);
        $lines            = [];

        foreach ($bonusRows as $row) {
            $deptId  = $row->manpower_department_id;
            $titleId = $row->manpower_title_id;
            $label   = trim(($row->department_name ?? '') . ' — ' . ($row->title_name ?? ''));

            $fixedAmt    = 0.0;
            $variableAmt = 0.0;

            // ── FIXED BONUS ───────────────────────────────────────────
            $fixedBonusMonths = (float) $row->fixed_bonus_months;
            if ($fixedBonusMonths > 0) {
                // Get net salary per head and average headcount for this dept/title
                $mpKey  = ($deptId ?? 0) . '_' . ($titleId ?? 0);
                $mpRows = $manpowerRows->get($mpKey, collect());

                $avgMonthlyNetSalary = 0.0;
                foreach ($mpRows as $mpRow) {
                    $counts     = json_decode($mpRow->monthly_count ?? '[]', true) ?? [];
                    $nonZero    = array_filter($counts, fn($c) => $c > 0);
                    $avgCount   = count($nonZero) > 0 ? array_sum($nonZero) / count($nonZero) : 0;
                    // net_salary is per head per month
                    $avgMonthlyNetSalary += (float) $mpRow->net_salary * $avgCount;
                }

                $fixedAmt = round($fixedBonusMonths * $avgMonthlyNetSalary, 2);
            }

            // ── VARIABLE BONUS ────────────────────────────────────────
            $varConfig = is_string($row->variable_bonus_config)
                ? (json_decode($row->variable_bonus_config, true) ?? [])
                : ($row->variable_bonus_config ?? []);

            if (!empty($varConfig['enabled'])) {
                $pct      = (float) ($varConfig['pct']   ?? 0) / 100;
                $basis    = $varConfig['basis']           ?? 'revenues';
                $scope    = $varConfig['scope']           ?? 'total';
                $buName   = $varConfig['business_unit_name'] ?? null;

                if ($scope === 'business_unit' && $buName) {
                    // BU-scoped basis
                    $basisValue = match ($basis) {
                        'revenues'     => (float) ($buRevenue[$buName] ?? 0),
                        'gross_profit' => (float) ($buGP[$buName]      ?? 0),
                        'ebitda'       => (float) ($buEBITDA[$buName]   ?? 0),
                        'net_profit'   => (float) ($buEBITDA[$buName]   ?? 0), // BU net profit = BU EBITDA (no per-BU tax/interest)
                        default        => (float) ($buRevenue[$buName] ?? 0),
                    };
                } else {
                    // Company-wide basis
                    $basisValue = match ($basis) {
                        'revenues'     => $annualRevenue,
                        'gross_profit' => $annualGP,
                        'ebitda'       => $annualEBITDA,
                        'net_profit'   => $annualNetProfit,
                        default        => $annualRevenue,
                    };
                }

                $variableAmt = round($pct * $basisValue, 2);
            }

            // ── Build monthly recognised and payment arrays ────────────
            // Recognition: bonus is an annual charge.
            // We spread it equally across the payment months for simplicity
            // (recognised when paid — typical for bonuses).
            $rowMonthly     = array_fill(0, 12, 0.0);
            $rowPaymentCash = array_fill(0, 12, 0.0);

            // Fixed bonus — split equally across fixedMonths
            if ($fixedAmt > 0 && !empty($fixedMonths)) {
                $perMonth = round($fixedAmt / count($fixedMonths), 2);
                foreach ($fixedMonths as $mi) {
                    if ($mi >= 0 && $mi < 12) {
                        $rowMonthly[$mi]     += $perMonth;
                        $rowPaymentCash[$mi] += $perMonth;
                    }
                }
            }

            // Variable bonus — split equally across variableMonths
            if ($variableAmt > 0 && !empty($variableMonths)) {
                $perMonth = round($variableAmt / count($variableMonths), 2);
                foreach ($variableMonths as $mi) {
                    if ($mi >= 0 && $mi < 12) {
                        $rowMonthly[$mi]     += $perMonth;
                        $rowPaymentCash[$mi] += $perMonth;
                    }
                }
            }

            $annualRow = round(array_sum($rowMonthly), 2);
            if ($annualRow == 0) continue;

            $lines[] = [
                'label'           => $label,
                'fixed_amount'    => $fixedAmt,
                'variable_amount' => $variableAmt,
                'monthly'         => $rowMonthly,
                'payment_monthly' => $rowPaymentCash,
                'annual'          => $annualRow,
            ];

            for ($m = 0; $m < 12; $m++) {
                $totalMonthly[$m]     += $rowMonthly[$m];
                $totalPaymentCash[$m] += $rowPaymentCash[$m];
            }
        }

        return [
            'lines'        => $lines,
            'monthly'      => array_map(fn($v) => round($v, 2), $totalMonthly),
            'payment_cash' => array_map(fn($v) => round($v, 2), $totalPaymentCash),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  Direct-to-customer expenses (always Cost of Service)
    // ─────────────────────────────────────────────────────────────────
    private function buildDirectExpenses(): array
    {
        $rows = DB::table('plan_customer_direct_expenses as d')
            ->leftJoin('customers as c', 'c.id', '=', 'd.customer_id')
            ->where('d.plan_id', $this->plan->id)
            ->select('d.*', 'c.customer_name')
            ->get();

        $monthly     = array_fill(0, 12, 0.0);
        $paymentCash = array_fill(0, 12, 0.0);
        $lines       = [];

        foreach ($rows as $row) {
            $vals       = json_decode($row->monthly_values ?? '[]', true) ?: [];
            $rowMonthly = array_pad(array_values($vals), 12, 0.0);

            for ($m = 0; $m < 12; $m++) {
                $monthly[$m] += (float) ($rowMonthly[$m] ?? 0);
            }

            $terms      = json_decode($row->payment_terms ?? '{}', true) ?: [];
            $preset     = $terms['preset']    ?? 'cash';
            $advancePct = (float) ($terms['advance_pct'] ?? 0) / 100;
            $tranches   = $terms['tranches']  ?? [];
            $rowPayment = array_fill(0, 12, 0.0);

            switch ($preset) {
                case 'cash':
                    for ($m = 0; $m < 12; $m++) {
                        $rowPayment[$m] = (float) ($rowMonthly[$m] ?? 0);
                    }
                    break;

                case 'advance':
                    for ($m = 0; $m < 12; $m++) {
                        $amt = (float) ($rowMonthly[$m] ?? 0);
                        if ($amt == 0) continue;
                        $advAmt = round($amt * $advancePct, 2);
                        $remAmt = round($amt - $advAmt, 2);
                        $rowPayment[0] += $advAmt;
                        $rowPayment[$m] += $remAmt;
                    }
                    break;

                case 'custom':
                    for ($m = 0; $m < 12; $m++) {
                        $amt = (float) ($rowMonthly[$m] ?? 0);
                        if ($amt == 0) continue;
                        foreach ($tranches as $tranche) {
                            $pct    = (float) ($tranche['pct']  ?? 0) / 100;
                            $days   = (int)   ($tranche['days'] ?? 0);
                            $offset = (int) round($days / 30);
                            $pmIdx  = min($m + $offset, 11);
                            $rowPayment[$pmIdx] += round($amt * $pct, 2);
                        }
                    }
                    break;

                default:
                    $offsetMonths = match ($preset) {
                        'net30' => 1, 'net60' => 2, 'net90' => 3, default => 0,
                    };
                    for ($m = 0; $m < 12; $m++) {
                        $amt = (float) ($rowMonthly[$m] ?? 0);
                        if ($amt == 0) continue;
                        $pmIdx = min($m + $offsetMonths, 11);
                        $rowPayment[$pmIdx] += round($amt, 2);
                    }
                    break;
            }

            for ($m = 0; $m < 12; $m++) {
                $paymentCash[$m] += $rowPayment[$m];
            }

            $lines[] = [
                'customer_name' => $row->customer_name ?? 'Customer',
                'expense_name'  => $row->expense_name  ?? '—',
                'cost_center'   => 'cost_of_service',
                'monthly'       => array_map(fn($v) => round($v, 2), $rowMonthly),
                'payment_cash'  => array_map(fn($v) => round($v, 2), $rowPayment),
                'annual'        => round(array_sum($rowMonthly), 2),
            ];
        }

        return [
            'monthly'      => array_map(fn($v) => round($v, 2), $monthly),
            'payment_cash' => array_map(fn($v) => round($v, 2), $paymentCash),
            'annual'       => round(array_sum($monthly), 2),
            'lines'        => $lines,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  APPLY PAYMENT TERM TO A MONTHLY EXPENSE ARRAY → payment[0..11]
    //
    //  Mirrors CashCollectionsBuilder::applyTerm() exactly.
    //
    //  $monthly — expense recognised per month [0..11]
    //  $terms   — payment_policy array from plan_expense_rows:
    //               preset      : cash | advance | net30 | net60 | net90 |
    //                             quarterly | semi_annually | annually | custom
    //               advance_pct : % paid in advance (for preset=advance)
    //               tranches    : [{ pct, days }] (for preset=custom)
    //
    //  advance:
    //    advance_pct% paid in month BEFORE expense (max(0, m−1)).
    //    Remaining balance paid in expense month m.
    //
    //  custom:
    //    Each tranche: offset = round(days / 30) months from expense month.
    //    Uses days ?? month_offset fallback. pct as 0–100.
    //
    //  quarterly / semi_annually / annually:
    //    Entire period paid at start of period (same as revenue collection).
    // ─────────────────────────────────────────────────────────────────
    private function applyTermExpense(array $monthly, array $terms): array
    {
        $preset     = $terms['preset']      ?? 'cash';
        $advancePct = (float) ($terms['advance_pct'] ?? 0);
        $tranches   = $terms['tranches']    ?? [];

        $payment = array_fill(0, 12, 0.0);

        // ── Period-advance: paid at period start ──────────────────────
        if (in_array($preset, ['quarterly', 'semi_annually', 'annually'])) {
            $periodSize = match ($preset) {
                'quarterly'     => 3,
                'semi_annually' => 6,
                'annually'      => 12,
            };
            for ($m = 0; $m < 12; $m++) {
                $amt = (float) ($monthly[$m] ?? 0);
                if ($amt == 0) continue;
                $periodStart = (int) floor($m / $periodSize) * $periodSize;
                $payment[$periodStart] += $amt;
            }
            return $payment;
        }

        for ($m = 0; $m < 12; $m++) {
            $amt = (float) ($monthly[$m] ?? 0);
            if ($amt == 0) continue;

            switch ($preset) {
                case 'cash':
                case 'monthly':
                    $payment[$m] += $amt;
                    break;

                case 'advance':
                    $advAmt  = ($advancePct > 0) ? round($amt * $advancePct / 100, 2) : 0.0;
                    $balance = round($amt - $advAmt, 4);
                    if ($advAmt > 0) {
                        $payment[max(0, $m - 1)] += $advAmt;
                    }
                    if ($balance > 0) {
                        $payment[$m] += $balance;
                    }
                    break;

                case 'net30':
                    if ($m + 1 < 12) $payment[$m + 1] += $amt;
                    break;

                case 'net60':
                    if ($m + 2 < 12) $payment[$m + 2] += $amt;
                    break;

                case 'net90':
                    if ($m + 3 < 12) $payment[$m + 3] += $amt;
                    break;

                case 'custom':
                    foreach ($tranches as $tranche) {
                        $pct    = (float) ($tranche['pct']  ?? 0);
                        $days   = (int) ($tranche['days'] ?? $tranche['month_offset'] ?? 0);
                        $offset = (int) round($days / 30);
                        $target = $m + $offset;
                        if ($target < 12 && $pct > 0) {
                            $payment[$target] += round($amt * $pct / 100, 2);
                        }
                    }
                    break;

                default:
                    $payment[$m] += $amt;
            }
        }

        return $payment;
    }
}