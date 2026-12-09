<?php

namespace App\Http\Controllers;

use App\Http\Concerns\PlanHelpers;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Models\PlanActual;
use App\Services\FinancialResults\FinancialResultsAggregator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * VarianceReportController
 *
 * PLAN DATA — built entirely from FinancialResultsAggregator->build(), the same
 * engine that powers FinancialResultsController. Numbers are guaranteed identical.
 *
 * KEY MAPPING (planData flat map: calcKey → float[12]):
 *
 *   Revenue per entity     rev_c_{cid}_s_{siId} | rev_si_{siId} | rev_new_{slot}_s_{siId}
 *                          ← from revenue.revenue_tree per customer/service item
 *
 *   Manpower per dept      entity_key = 'mp_' + md5(dept_name)  (from EnterActualsController)
 *                          matched via manpowerRows[i].department_name == department_lines[j].name
 *                          value = department_lines[j].gross[0..11]
 *
 *   Expense per row        entity_key = 'exp_{row_id}'  (from EnterActualsController)
 *                          matched via expense_lines[j].id == row_id
 *                          value = expense_lines[j].monthly[0..11]
 *
 *   Expense payment        entity_key = 'exp_pay_{row_id}'  (NEW — for CF named rows)
 *                          value = expense_lines[j].payment_monthly[0..11]
 *
 *   Collection per entity  entity_key = 'cf_col_{label_hash}'  (NEW — for CF named rows)
 *                          built from cash_flow.collection_rows
 *
 *   Other rev              orev_{id}       ← other_rev.lines[j].monthly
 *   Other rev cost         orev_cost_{id}  ← other_rev.lines[j].costs
 *
 *   P&L totals             net_revenue, gross_profit, ebitda, net_income, etc.
 *   CF totals              total_inflow, total_outflow, net_cash
 *   CF scalar lines        cash_ob_ar_collected, cash_salary_tax_paid, etc.
 *   BS per key             bs_net_fa, bs_ar, bs_cash, etc.
 *   BS totals              total_assets, total_liabilities, total_equity, total_le
 *
 * ACTUAL DATA — from plan_actuals (entered by user via EnterActuals page).
 *
 * IMPORTANT — MODIFIED PLANS:
 *   Actuals are always entered and stored against the ROOT MASTER plan.
 *   Modified Q1/Q2/Q3 share the same plan_actuals rows as their master.
 *   The Variance Report must therefore always read actuals using the master
 *   plan's ID, regardless of which plan (master or modified) is being viewed.
 *   resolveActualsPlanId() walks the parent_plan_id chain to find the root.
 *
 * The Vue (VarianceReport.vue) is also updated to show:
 *   - Per-entity cash collection rows (by customer or service item)
 *   - Per-expense payment rows (by expense name)
 * These named rows read from planData/actualData using the keys above.
 */
class VarianceReportController extends Controller
{
    use PlanHelpers;

    // ─────────────────────────────────────────────────────────────────
    //  GET  /companies/{company}/plans/{plan}/variance
    // ─────────────────────────────────────────────────────────────────
    public function index(Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        // ── 1. Row definitions (same shape as EnterActualsController) ─
        $revenueRows      = $this->buildRevenueRows($company, $plan);
        $manpowerRows     = $this->buildManpowerRows($plan);
        $expenseRows      = $this->buildExpenseRows($plan);
        $otherRevRows     = $this->buildOtherRevRows($plan);
        $otherRevCostRows = $this->buildOtherRevCostRows($plan);
        $cashRowDefs      = $this->buildCashRowDefs($plan);
        $bsRowDefs        = $this->buildBsRowDefs($plan);

        // ── 2. Run FinancialResultsAggregator — same as FinancialResultsController ──
        $fr = (new FinancialResultsAggregator($plan))->build();

        // ── 3. Build planData from aggregator output ──────────────────
        $planData = $this->buildPlanData($fr, $manpowerRows, $expenseRows, $otherRevRows, $otherRevCostRows);

        // ── 4. Load all saved actuals ─────────────────────────────────
        //
        // FIX: Actuals are always stored against the ROOT MASTER plan.
        // Modified plans (Q1/Q2/Q3) have parent_plan_id pointing to their
        // parent. We walk up the chain to find the master plan's ID so
        // that actuals are never read as zeros on modified plan variance pages.
        //
        $actualsPlanId = $this->resolveActualsPlanId($plan);

        $actuals = PlanActual::where('plan_id', $actualsPlanId)->get();

        $revActuals = [];
        foreach ($actuals->filter(fn($a) => $a->customer_id !== null || $a->service_item_id !== null) as $a) {
            if ($a->is_new_customer) {
                $ek = "rev_new_{$a->new_customer_slot}_s_{$a->service_item_id}";
            } elseif ($a->customer_id) {
                $ek = "rev_c_{$a->customer_id}_s_{$a->service_item_id}";
            } else {
                $ek = "rev_si_{$a->service_item_id}";
            }
            $revActuals[$ek][$a->month - 1] = (float) $a->value;
            if ($a->is_new_customer) {
                // Per-customer total across all services (feeds the "New Customers" group)
                $ck = "rev_newc_{$a->new_customer_slot}";
                $revActuals[$ck] = $revActuals[$ck] ?? array_fill(0, 12, 0.0);
                $revActuals[$ck][$a->month - 1] += (float) $a->value;
            }
        }

        $sectionActuals = [];
        foreach ($actuals->filter(fn($a) => $a->customer_id === null && $a->service_item_id === null && !$a->is_new_customer) as $a) {
            $sectionActuals[$a->new_customer_name][$a->month - 1] = (float) $a->value;
        }
        // Modified plan: actuals are saved under the master's row ids - make this plan's rows find them.
        $sectionActuals = \App\Services\FinancialResults\ModifiedPlanActualsAlias::alias($plan, $actualsPlanId, $sectionActuals);

        // ── 5. Build actualData ───────────────────────────────────────
        $actualData = $this->buildActualData(
            $plan,
            $revenueRows, $manpowerRows, $expenseRows,
            $otherRevRows, $otherRevCostRows,
            $cashRowDefs, $bsRowDefs,
            $revActuals, $sectionActuals
        );

        // ── 6. Build named row lists for the Vue to render ────────────
        //    collection_rows: [{label, plan_key, actual_key}] per customer/service item
        //    expense_pay_rows: [{label, plan_key, actual_key}] per expense row
        $collectionRows  = $this->buildCollectionRowDefs($fr, $plan->plan_basis);
        $expensePayRows  = $this->buildExpensePayRowDefs($fr, $expenseRows);

        // ── 7. Saved notes ────────────────────────────────────────────
        $savedNotes = $this->loadNotes($plan->id);

        // ── 8. Month labels ───────────────────────────────────────────
        $year        = (int) $plan->plan_year;
        $monthLabels = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthLabels[] = date('M', mktime(0, 0, 0, $m, 1, $year));
        }

        return Inertia::render('FinancialPlan/VarianceReport', [
            'company'          => ['id' => $company->id, 'name' => $company->name],
            'plan'             => [
                'id'                 => $plan->id,
                'master_plan_id'     => $this->resolveMasterPlanId($plan),
                'name'               => $plan->name,
                'plan_year'          => $plan->plan_year,
                'plan_basis'         => $plan->plan_basis,
                'study_currency'     => $plan->study_currency ?? 'EGP',
                'corporate_tax_rate' => (float) ($plan->corporate_tax_rate ?? 0),
            ],
            'monthLabels'      => $monthLabels,
            'planData'         => $planData,
            'actualData'       => $actualData,
            'savedNotes'       => $savedNotes,
            'revenueRows'      => $revenueRows,
            'manpowerRows'     => $manpowerRows,
            'expenseRows'      => $expenseRows,
            'otherRevRows'     => $otherRevRows,
            'otherRevCostRows' => $otherRevCostRows,
            'cashRows'         => $cashRowDefs,
            'bsRows'           => $bsRowDefs,
            'collectionRows'   => $collectionRows,   // named CF collection rows
            'expensePayRows'   => $expensePayRows,   // named CF expense payment rows
            'planNav'          => $this->buildPlanNav($company, $plan),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────
    //  POST  /companies/{company}/plans/{plan}/variance-note
    // ─────────────────────────────────────────────────────────────────
    public function saveNote(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        $this->authorizePlan($company, $plan);

        $request->validate([
            'row_key' => 'required|string|max:100',
            'month'   => 'nullable|integer|min:1|max:12',
            'note'    => 'nullable|string|max:2000',
            'action'  => 'nullable|string|max:2000',
        ]);

        DB::table('plan_variance_notes')->updateOrInsert(
            ['plan_id' => $plan->id, 'row_key' => $request->input('row_key'), 'month' => $request->input('month')],
            ['note' => $request->input('note'), 'action' => $request->input('action'),
             'updated_by' => Auth::id(), 'updated_at' => now(), 'created_at' => now()]
        );

        return response()->json(['success' => true]);
    }

    // ─────────────────────────────────────────────────────────────────
    //  RESOLVE ACTUALS PLAN ID
    //
    //  Actuals are always entered and stored against the ROOT MASTER plan.
    //  A Modified Q1 has parent_plan_id = master.id
    //  A Modified Q2 has parent_plan_id = q1.id → root = master.id
    //  A Modified Q3 has parent_plan_id = q2.id → root = master.id
    //
    //  This method walks up the parent_plan_id chain and returns the
    //  ID of the plan that has no parent — the master plan.
    //  For a master plan itself, it returns its own ID unchanged.
    // ─────────────────────────────────────────────────────────────────
    private function resolveActualsPlanId(FinancialAnnualPlan $plan): int
    {
        $current = $plan;

        // Walk up at most 3 levels (master → Q1 → Q2 → Q3 is max depth)
        $maxDepth = 3;
        $depth    = 0;

        while ($current->parent_plan_id !== null && $depth < $maxDepth) {
            $parent = FinancialAnnualPlan::find($current->parent_plan_id);
            if (!$parent) {
                break; // Parent was deleted — stop here and use current
            }
            $current = $parent;
            $depth++;
        }

        return $current->id;
    }

    // ─────────────────────────────────────────────────────────────────
    //  BUILD PLAN DATA
    //  Extracts every monthly array from FinancialResultsAggregator output.
    //  Result: flat { calcKey => float[12] } map.
    // ─────────────────────────────────────────────────────────────────
    private function buildPlanData(
        array $fr,
        array $manpowerRows,
        array $expenseRows,
        array $otherRevRows,
        array $otherRevCostRows
    ): array {
        $z   = array_fill(0, 12, 0.0);
        $out = [];

        $arr = fn(array $src, string $key): array =>
            array_map(fn($v) => (float) round($v, 2), $src[$key] ?? $z);

        // ── Revenue per entity ────────────────────────────────────────
        $tree  = $fr['revenue']['revenue_tree'] ?? [];
        $basis = $fr['plan']['plan_basis'] ?? '';

        if ($basis === 'by_customer') {
            foreach ($tree as $svc) {
                foreach ($svc['customers'] ?? [] as $cust) {
                    // The revenue tree has no id for a new customer — its slot number is
                    // the number in its label ("New Customer 3"). Without this every new
                    // customer was filed under slot 0 and never matched its actuals.
                    $isNew = !empty($cust['is_new']) || empty($cust['id']);
                    $monthly = array_map(fn($v) => (float) round($v, 2), $cust['monthly'] ?? $z);
                    if ($isNew) {
                        $slot = $cust['slot'] ?? $cust['new_customer_slot']
                            ?? (preg_match('/(\d+)\s*$/', (string) ($cust['name'] ?? ''), $mm) ? (int) $mm[1] : 0);
                        $ek   = "rev_new_{$slot}_s_{$svc['id']}";
                        // Per-customer total across all services (feeds the "New Customers" group)
                        $ck = "rev_newc_{$slot}";
                        $out[$ck] = $out[$ck] ?? $z;
                        foreach ($monthly as $mi => $v) $out[$ck][$mi] = round($out[$ck][$mi] + $v, 2);
                    } else {
                        $ek = "rev_c_{$cust['id']}_s_{$svc['id']}";
                    }
                    $out[$ek] = $monthly;
                }
            }
        } else {
            foreach ($tree as $svc) {
                $out["rev_si_{$svc['id']}"] = array_map(fn($v) => (float) round($v, 2), $svc['monthly'] ?? $z);
            }
        }

        // ── Manpower per department ───────────────────────────────────
        // entity_key = 'mp_' + md5(dept_name) — built by EnterActualsController
        // department_lines[i].name = dept_name
        // We build a dept_name → department_line lookup, then match via manpowerRows
        $deptByName = [];
        foreach ($fr['manpower']['department_lines'] ?? [] as $dl) {
            $deptByName[$dl['name']] = $dl;
        }
        foreach ($manpowerRows as $row) {
            // manpowerRows has 'label' = dept_name (from buildManpowerRows in EnterActualsController)
            $deptName = $row['label'] ?? $row['department_name'] ?? '';
            $dl       = $deptByName[$deptName] ?? null;
            $out[$row['entity_key']] = $dl
                ? array_map(fn($v) => (float) round($v, 2), $dl['gross'])
                : $z;
        }

        // ── Expenses per row (P&L recognition) ───────────────────────
        // entity_key = 'exp_{row_id}' — value = expense_lines[j].monthly
        $expByRowId = [];
        foreach ($fr['expenses']['expense_lines'] ?? [] as $el) {
            $expByRowId[(int) $el['id']] = $el;
        }
        foreach ($expenseRows as $row) {
            $ek    = $row['entity_key'];
            $rowId = (int) str_replace('exp_', '', $ek);
            $el    = $expByRowId[$rowId] ?? null;
            $out[$ek] = $el
                ? array_map(fn($v) => (float) round($v, 2), $el['monthly'])
                : $z;

            // Also store payment monthly under 'exp_pay_{id}' for CF named rows
            $out['exp_pay_' . $rowId] = $el
                ? array_map(fn($v) => (float) round($v, 2), $el['payment_monthly'] ?? $el['monthly'])
                : $z;
        }

        // ── Collection rows — store per entity for CF named rows ──────
        // key = 'cf_col_{index}' matching the collectionRows array order
        foreach ($fr['cash_flow']['collection_rows'] ?? [] as $idx => $cr) {
            $ek       = 'cf_col_' . $idx;
            $out[$ek] = array_map(fn($v) => (float) round($v, 2), $cr['monthly'] ?? $z);
        }

        // ── Other revenues + costs ────────────────────────────────────
        // lines[] entries now carry 'id' (revenue row ID) AND 'cost_rows' (per-cost-row detail).
        // orev_{rev_id}       → line['monthly']
        // orev_cost_{cost_id} → found inside line['cost_rows'][j]['id'] == cost_id → ['monthly']
        $orevById     = [];  // plan_other_revenue_id → line
        $costRowById  = [];  // plan_other_revenue_cost_id → monthly[12]
        foreach ($fr['other_rev']['lines'] ?? [] as $line) {
            $orevById[(int) $line['id']] = $line;
            // Flatten cost_rows into a cost-row-ID-keyed map
            foreach ($line['cost_rows'] ?? [] as $cr) {
                $costRowById[(int) $cr['id']] = $cr['monthly'] ?? array_fill(0, 12, 0.0);
            }
        }
        foreach ($otherRevRows as $row) {
            $ek   = $row['entity_key'];               // 'orev_{rev_id}'
            $id   = (int) str_replace('orev_', '', $ek);
            $line = $orevById[$id] ?? null;
            $out[$ek] = $line
                ? array_map(fn($v) => (float) round($v, 2), $line['monthly'] ?? $z)
                : $z;
        }
        foreach ($otherRevCostRows as $row) {
            $ek     = $row['entity_key'];              // 'orev_cost_{cost_row_id}'
            $costId = (int) str_replace('orev_cost_', '', $ek);
            // Look up by COST ROW ID (not revenue ID) using the pre-built $costRowById map
            $monthly = $costRowById[$costId] ?? null;
            $out[$ek] = $monthly
                ? array_map(fn($v) => (float) round($v, 2), $monthly)
                : $z;
        }

        // ── P&L totals ────────────────────────────────────────────────
        $pl = $fr['pl'] ?? [];
        $out['net_revenue']      = $arr($pl, 'net_revenue');
        $out['other_rev_net']    = $arr($pl, 'other_rev_net');
        $out['total_revenue']    = $arr($pl, 'total_revenue');
        $out['total_cos']        = $arr($pl, 'cost_of_service');
        $out['gross_profit']     = $arr($pl, 'gross_profit');
        $out['total_sales']      = $arr($pl, 'total_sales');
        $out['total_admin']      = $arr($pl, 'total_admin');
        $out['total_opex']       = $arr($pl, 'total_opex');
        $out['employee_bonus']   = $arr($pl, 'employee_bonus');
        $out['ebitda']           = $arr($pl, 'ebitda');
        $out['depreciation']     = $arr($pl, 'depreciation');
        $out['rou_amortization'] = $arr($pl, 'rou_amortization');
        $out['ebit']             = $arr($pl, 'ebit');
        $out['lt_dividends']     = $arr($pl, 'lt_dividends');
        $out['fa_loan_interest'] = $arr($pl, 'fa_loan_interest');
        // VarianceReport.vue uses 'total_interest' calcKey for the ODA interest P&L row
        $out['total_interest']   = $arr($pl, 'oda_interest');
        $out['lease_interest']   = $arr($pl, 'lease_interest');
        $out['ebt']              = $arr($pl, 'ebt');
        $out['income_tax']       = $arr($pl, 'income_tax');
        $out['net_income']       = $arr($pl, 'net_income');

        // ── Cash Flow scalar lines ────────────────────────────────────
        $cf = $fr['cash_flow'] ?? [];

        // Total collections (sum of all collection_rows) for the summary total row
        $colTotal = $z;
        foreach ($cf['collection_rows'] ?? [] as $cr) {
            for ($m = 0; $m < 12; $m++) $colTotal[$m] += (float) ($cr['monthly'][$m] ?? 0);
        }
        $out['cash_cash_collections']       = array_map(fn($v) => round($v, 2), $colTotal);

        $out['cash_ob_ar_collected']        = $arr($cf, 'ob_ar_collected');
        $out['cash_nr_collected']           = $arr($cf, 'nr_collected');

        // Other debtors collected (opening balance) — sum of the named rows
        $debtorTotal = $z;
        foreach ($cf['other_debtor_rows'] ?? [] as $dr) {
            for ($m = 0; $m < 12; $m++) $debtorTotal[$m] += (float) ($dr['monthly'][$m] ?? 0);
        }
        $out['cash_other_debtors_collected'] = array_map(fn($v) => round($v, 2), $debtorTotal);
        $out['cash_other_rev_cash']         = $arr($cf, 'other_rev_cash');
        $out['cash_lt_dividends_received']  = $arr($cf, 'lt_dividends_received');
        $out['cash_lt_settlement_received'] = $arr($cf, 'lt_settlement_received');
        $out['cash_fa_loan_drawn']          = $arr($cf, 'fa_loan_drawn');
        $out['cash_oda_drawdown']           = $arr($cf, 'oda_drawdown');
        $out['cash_extra_equity']           = $arr($cf, 'extra_injection');
        $out['total_inflow']                = $arr($cf, 'total_inflow');

        $out['cash_net_salary_paid']        = $arr($cf, 'net_salary_paid');

        // Total expense payments (sum of all expense_detail_rows) for the summary total row
        $expPaidTotal = $z;
        foreach ($cf['expense_detail_rows'] ?? [] as $er) {
            for ($m = 0; $m < 12; $m++) $expPaidTotal[$m] += (float) ($er['monthly'][$m] ?? 0);
        }
        if (array_sum($expPaidTotal) === 0.0) {
            $expPaidTotal = $arr($cf, 'expenses_total_paid');
        }
        $out['cash_expenses_paid']          = array_map(fn($v) => round($v, 2), $expPaidTotal);

        // Other revenue cost payments
        $orcPaidTotal = $z;
        foreach ($cf['other_rev_cost_detail_rows'] ?? [] as $cr) {
            for ($m = 0; $m < 12; $m++) $orcPaidTotal[$m] += (float) ($cr['monthly'][$m] ?? 0);
        }
        if (array_sum($orcPaidTotal) === 0.0) {
            $orcPaidTotal = $arr($cf, 'other_rev_cost_paid');
        }
        $out['cash_other_rev_cost_paid']    = array_map(fn($v) => round($v, 2), $orcPaidTotal);

        $out['cash_salary_tax_paid']        = $arr($cf, 'salary_tax_paid');
        $out['cash_social_ins_paid']        = $arr($cf, 'social_ins_paid');
        $out['cash_vat_paid']               = $arr($cf, 'vat_paid');
        $out['cash_corp_tax_paid']          = $arr($cf, 'corporate_tax_paid');
        $out['cash_fa_payment']             = $arr($cf, 'fa_supplier_payment');
        $out['cash_fa_loan_principal']      = $arr($cf, 'fa_loan_principal');
        $out['cash_fa_loan_interest']       = $arr($cf, 'fa_loan_interest');
        $out['cash_oda_settlement']         = $arr($cf, 'oda_settlement');
        $out['cash_oda_interest']           = $arr($cf, 'oda_interest');
        $out['cash_ap_paid']                = $arr($cf, 'ap_paid');
        $out['cash_np_paid']                = $arr($cf, 'np_paid');
        $out['cash_lease_rent_paid']        = $arr($cf, 'lease_rent_paid');

        $creditorTotal = $z;
        foreach ($cf['other_creditor_rows'] ?? [] as $cr) {
            for ($m = 0; $m < 12; $m++) $creditorTotal[$m] += (float) ($cr['monthly'][$m] ?? 0);
        }
        $out['cash_other_creditors_paid']   = array_map(fn($v) => round($v, 2), $creditorTotal);
        $out['cash_ob_loans_paid']          = $arr($cf, 'ob_loans_paid');
        $out['cash_ob_other_lt_paid']       = $arr($cf, 'ob_other_lt_paid');
        $out['total_outflow']               = $arr($cf, 'total_outflow');
        $out['net_cash']                    = array_map(fn($a, $b) => round($a - $b, 2), $out['total_inflow'], $out['total_outflow']);

        // Bonus payment cash (from expenses)
        $out['cash_bonus_paid'] = array_map(fn($v) => (float) round($v, 2),
            $fr['cash_flow']['bonus_payment_cash'] ?? $fr['expenses']['bonus_payment_cash'] ?? $z);

        // ── Balance Sheet ─────────────────────────────────────────────
        $bsMonths = $fr['balance_sheet']['months'] ?? [];
        $bsArr = function (string $field) use ($bsMonths, $z): array {
            $vals = $z;
            foreach ($bsMonths as $snap) {
                $m = (int) ($snap['month_index'] ?? -1);
                if ($m >= 0 && $m < 12) $vals[$m] = (float) ($snap[$field] ?? 0);
            }
            return $vals;
        };

        $out['bs_net_fa']           = $bsArr('net_fixed_assets');
        $out['bs_lt_investments']   = $bsArr('lt_investments');
        $out['bs_rou_assets']       = $bsArr('rou_assets');
        $out['bs_other_lt_assets']  = $bsArr('other_lt_assets');
        $out['bs_ar']               = $bsArr('accounts_receivable');
        $out['bs_notes_receivable'] = $bsArr('notes_receivable');
        $out['bs_wht_rec']          = $bsArr('wht_receivable');
        $out['bs_other_debtors']    = $bsArr('other_debtors_total');
        $out['bs_cash']             = $bsArr('cash_bank');
        $out['total_assets']        = $bsArr('total_assets');
        $out['bs_fa_loan']          = $bsArr('fa_loan_balance');
        $out['bs_lease_liability']  = $bsArr('lease_liability');
        $out['bs_other_lt']         = $bsArr('other_lt_liabilities');
        $out['bs_oda']              = $bsArr('oda_balance');
        $out['bs_deferred_rev']     = $bsArr('deferred_revenue');
        $out['bs_ap']               = $bsArr('accounts_payable');
        $out['bs_notes_payable']    = $bsArr('notes_payable');
        $out['bs_vat_payable']      = $bsArr('vat_payable');
        $out['bs_salary_tax_pay']   = $bsArr('salary_tax_payable');
        $out['bs_soc_ins_pay']      = $bsArr('social_ins_payable');
        $out['bs_corp_tax_pay']     = $bsArr('corp_tax_payable');
        $out['bs_other_creditors']  = $bsArr('other_creditors_total');
        $out['total_liabilities']   = $bsArr('total_liabilities');
        $out['bs_opening_equity']   = $bsArr('opening_equity');
        $out['bs_extra_equity']     = $bsArr('extra_equity_injection');
        $out['bs_retained']         = $bsArr('retained_earnings');
        $out['bs_profit']           = $bsArr('profit_of_period');
        $out['total_equity']        = $bsArr('total_equity');
        $out['total_le']            = array_map(fn($l, $e) => round($l + $e, 2), $out['total_liabilities'], $out['total_equity']);

        return $out;
    }

    // ─────────────────────────────────────────────────────────────────
    //  BUILD COLLECTION ROW DEFS
    //  Returns array of {label, plan_key, actual_key} for the Vue to
    //  render per-entity collection rows in the Cash Flow tab.
    //  plan_key  = 'cf_col_{index}'  → matches what buildPlanData stored
    //  actual_key = 'cash_cash_collections_{index}'  → the Vue reads from actualData
    //  For actuals: the user enters one total 'cash_cash_collections' in EnterActuals,
    //  so actual named rows will all show 0 — only plan rows show detail.
    // ─────────────────────────────────────────────────────────────────
    private function buildCollectionRowDefs(array $fr, string $planBasis): array
    {
        $rows = [];
        foreach ($fr['cash_flow']['collection_rows'] ?? [] as $idx => $cr) {
            $rows[] = [
                'label'    => $cr['label'],
                'plan_key' => 'cf_col_' . $idx,
                // For actuals, there is no per-entity cash collection stored in plan_actuals.
                // The user enters one total under 'cash_cash_collections'.
                // We use null so the Vue shows 0 for actuals on these named rows.
                'actual_key' => null,
            ];
        }
        return $rows;
    }

    // ─────────────────────────────────────────────────────────────────
    //  BUILD EXPENSE PAYMENT ROW DEFS
    //  Returns array of {label, plan_key, actual_key} for the Vue to
    //  render per-expense payment rows in the Cash Flow tab.
    //  plan_key   = 'exp_pay_{row_id}'  → matches what buildPlanData stored
    //  actual_key = null  (EnterActuals stores one total, not per-expense)
    // ─────────────────────────────────────────────────────────────────
    private function buildExpensePayRowDefs(array $fr, array $expenseRows): array
    {
        $rows = [];
        // Use expense_detail_rows from CashFlowBuilder which has label + monthly
        foreach ($fr['cash_flow']['expense_detail_rows'] ?? [] as $er) {
            // Find the matching expense row to get the row_id for the plan_key
            // expense_detail_rows[i].label matches expense_lines[j].label
            // We match by label to find expense_lines[j].id
            $rowId = null;
            foreach ($fr['expenses']['expense_lines'] ?? [] as $el) {
                if (($el['label'] ?? '') === ($er['label'] ?? '')) {
                    $rowId = $el['id'];
                    break;
                }
            }
            $rows[] = [
                'label'      => $er['label'],
                'plan_key'   => $rowId ? 'exp_pay_' . $rowId : null,
                'actual_key' => null,  // no per-expense actuals stored
                // Also pass the monthly plan array directly to avoid key lookup complexity
                'plan_monthly' => array_map(fn($v) => (float) round($v, 2), $er['monthly'] ?? array_fill(0, 12, 0.0)),
                'plan_annual'  => round(array_sum($er['monthly'] ?? []), 2),
            ];
        }
        return $rows;
    }

    // ─────────────────────────────────────────────────────────────────
    //  BUILD ACTUAL DATA
    // ─────────────────────────────────────────────────────────────────
    private function buildActualData(
        FinancialAnnualPlan $plan,
        array $revenueRows, array $manpowerRows, array $expenseRows,
        array $otherRevRows, array $otherRevCostRows,
        array $cashRowDefs, array $bsRowDefs,
        array $revActuals, array $sectionActuals
    ): array {
        $z   = array_fill(0, 12, 0.0);
        $out = [];

        $sec = fn(string $ek): array =>
            array_values(array_replace($z, $sectionActuals[$ek] ?? []));

        // Revenue per entity
        foreach ($revenueRows as $r) {
            if ($r['type'] === 'customer') {
                $ek = $r['is_new_customer']
                    ? "rev_new_{$r['new_customer_slot']}_s_{$r['service_item_id']}"
                    : "rev_c_{$r['customer_id']}_s_{$r['service_item_id']}";
            } elseif ($r['type'] === 'service_item') {
                $ek = "rev_si_{$r['service_item_id']}";
            } else {
                continue;
            }
            $vals = $z;
            for ($m = 0; $m < 12; $m++) $vals[$m] = (float) ($revActuals[$ek][$m] ?? 0);
            $out[$ek] = $vals;
        }

        // Total per new customer (all services) - the parent/sub-rows of "New Customers"
        foreach ($revActuals as $k => $v) {
            if (str_starts_with($k, 'rev_newc_')) {
                $out[$k] = array_values(array_replace($z, $v));
            }
        }

        // Manpower, expenses, other rev, cash, BS per row
        foreach ($manpowerRows as $r)     { $out[$r['entity_key']] = $sec($r['entity_key']); }
        foreach ($expenseRows as $r)      { $out[$r['entity_key']] = $sec($r['entity_key']); }
        foreach ($otherRevRows as $r)     { $out[$r['entity_key']] = $sec($r['entity_key']); }
        foreach ($otherRevCostRows as $r) { $out[$r['entity_key']] = $sec($r['entity_key']); }
        foreach ($cashRowDefs as $r)      { $out[$r['entity_key']] = $sec($r['entity_key']); }
        foreach ($bsRowDefs as $r)        { $out[$r['entity_key']] = $sec($r['entity_key']); }

        // P&L totals from actuals
        $netRevenue = $z;
        foreach ($revenueRows as $r) {
            if ($r['type'] === 'customer') {
                $ek = $r['is_new_customer']
                    ? "rev_new_{$r['new_customer_slot']}_s_{$r['service_item_id']}"
                    : "rev_c_{$r['customer_id']}_s_{$r['service_item_id']}";
            } elseif ($r['type'] === 'service_item') {
                $ek = "rev_si_{$r['service_item_id']}";
            } else {
                continue;
            }
            for ($m = 0; $m < 12; $m++) $netRevenue[$m] += $out[$ek][$m] ?? 0;
        }

        $mpCC  = fn(string $cc) => array_reduce(
            array_filter($manpowerRows, fn($r) => ($r['cost_center'] ?? '') === $cc),
            fn($c, $r) => array_map(fn($a, $b) => $a + $b, $c, $out[$r['entity_key']] ?? $z), $z
        );
        $expCC = fn(string $cc) => array_reduce(
            array_filter($expenseRows, fn($r) => ($r['cost_center'] ?? '') === $cc && ($r['tab_type'] ?? '') !== 'employee_bonus'),
            fn($c, $r) => array_map(fn($a, $b) => $a + $b, $c, $out[$r['entity_key']] ?? $z), $z
        );

        $otherRevNet  = array_reduce($otherRevRows,     fn($c, $r) => array_map(fn($a, $b) => $a + $b, $c, $out[$r['entity_key']] ?? $z), $z);
        $otherRevCost = array_reduce($otherRevCostRows, fn($c, $r) => array_map(fn($a, $b) => $a + $b, $c, $out[$r['entity_key']] ?? $z), $z);
        $totalRevenue = array_map(fn($a, $b) => $a + $b, $netRevenue, $otherRevNet);
        $cosMp        = $mpCC('cost_of_service');
        $cosExp       = $expCC('cost_of_service');
        $totalCOS     = array_map(fn($a, $b, $c) => $a + $b + $c, $cosMp, $cosExp, $otherRevCost);
        $gp           = array_map(fn($a, $b) => $a - $b, $totalRevenue, $totalCOS);
        $salesMp      = $mpCC('sales_marketing');
        $salesExp     = $expCC('sales_marketing');
        $totalSales   = array_map(fn($a, $b) => $a + $b, $salesMp, $salesExp);
        $adminMp      = $mpCC('admin_general');
        $adminExp     = $expCC('admin_general');
        $totalAdmin   = array_map(fn($a, $b) => $a + $b, $adminMp, $adminExp);
        $totalOpex    = array_map(fn($a, $b) => $a + $b, $totalSales, $totalAdmin);

        // Employee bonus - what was actually entered for the bonus rows in Enter Actuals.
        // (It used to repeat the PLAN bonus, so the actual column ignored real bonuses.)
        $bonusMonthly = $z;
        foreach (app(EnterActualsController::class)->buildBonusRowsPublic($plan) as $r) {
            $bonusMonthly = array_map(fn($a, $b) => $a + $b, $bonusMonthly, $sec($r['entity_key']));
        }

        $ebitda = array_map(fn($a, $b, $c) => $a - $b - $c, $gp, $totalOpex, $bonusMonthly);

        $dep = $z;
        DB::table('plan_fixed_asset_calculations as c')->join('plan_fixed_asset_rows as r', 'r.id', '=', 'c.asset_row_id')->where('r.plan_id', $plan->id)->get()
            ->each(function ($row) use (&$dep) { for ($m = 1; $m <= 12; $m++) $dep[$m - 1] += (float) ($row->{"dep_m{$m}"} ?? 0); });

        // Same structure as the plan (FinancialResultsAggregator):
        //   EBIT = EBITDA − depreciation − ROU amortization
        //   EBT  = EBIT + LT dividends/(loss) − (FA loan interest + ODA interest + lease interest)
        $rouAmort  = $sec('exp_rou_amortization');
        $ltDiv     = $sec('cash_lt_dividends');
        $faInt     = $sec('cash_fa_loan_interest');
        $odaInt    = $sec('cash_oda_interest');
        $leaseInt  = $sec('cash_lease_interest');

        $ebit   = array_map(fn($a, $b, $c) => $a - $b - $c, $ebitda, $dep, $rouAmort);
        $ebt    = array_map(fn($e, $d, $f, $o, $l) => $e + $d - $f - $o - $l, $ebit, $ltDiv, $faInt, $odaInt, $leaseInt);
        $tax    = $sec('income_tax');
        $ni     = array_map(fn($a, $b) => $a - $b, $ebt, $tax);

        // CF totals
        $inKeys  = ['cash_cash_collections','cash_ob_ar_collected','cash_nr_collected','cash_other_debtors_collected','cash_other_rev_cash','cash_fa_loan_drawn','cash_lt_dividends_received','cash_lt_settlement_received','cash_oda_drawdown','cash_extra_equity'];
        $outKeys = ['cash_net_salary_paid','cash_bonus_paid','cash_expenses_paid','cash_other_rev_cost_paid','cash_salary_tax_paid','cash_social_ins_paid','cash_vat_paid','cash_corp_tax_paid','cash_fa_payment','cash_fa_loan_principal','cash_fa_loan_interest','cash_oda_settlement','cash_oda_interest','cash_ap_paid','cash_np_paid','cash_lease_rent_paid','cash_other_creditors_paid','cash_ob_loans_paid','cash_ob_other_lt_paid'];
        $totalInflow = array_reduce($inKeys,  fn($c, $k) => array_map(fn($a, $b) => $a + $b, $c, $out[$k] ?? $z), $z);
        $totalOutflow= array_reduce($outKeys, fn($c, $k) => array_map(fn($a, $b) => $a + $b, $c, $out[$k] ?? $z), $z);

        // BS totals
        $totalAssets = array_reduce(['bs_net_fa','bs_ar','bs_wht_rec','bs_other_debtors','bs_cash'], fn($c, $k) => array_map(fn($a, $b) => $a + $b, $c, $out[$k] ?? $z), $z);
        $totalLiab   = array_reduce(['bs_fa_loan','bs_oda','bs_deferred_rev','bs_ap','bs_vat_payable','bs_salary_tax_pay','bs_soc_ins_pay','bs_corp_tax_pay','bs_other_lt','bs_other_creditors'], fn($c, $k) => array_map(fn($a, $b) => $a + $b, $c, $out[$k] ?? $z), $z);
        $totalEquity = array_reduce(['bs_opening_equity','bs_extra_equity','bs_retained','bs_profit'], fn($c, $k) => array_map(fn($a, $b) => $a + $b, $c, $out[$k] ?? $z), $z);

        $out['net_revenue']       = $netRevenue;
        $out['other_rev_net']     = $otherRevNet;
        $out['total_revenue']     = $totalRevenue;
        $out['total_cos']         = $totalCOS;
        $out['gross_profit']      = $gp;
        $out['total_sales']       = $totalSales;
        $out['total_admin']       = $totalAdmin;
        $out['total_opex']        = $totalOpex;
        $out['employee_bonus']    = $bonusMonthly;
        $out['ebitda']            = $ebitda;
        $out['depreciation']      = $dep;
        $out['ebit']              = $ebit;
        $out['rou_amortization']  = $rouAmort;
        $out['lt_dividends']      = $ltDiv;
        $out['fa_loan_interest']  = $faInt;
        $out['total_interest']    = $odaInt;     // ODA interest only — FA loan interest has its own row
        $out['lease_interest']    = $leaseInt;
        $out['ebt']               = $ebt;
        $out['income_tax']        = $tax;
        $out['net_income']        = $ni;
        $out['total_inflow']      = $totalInflow;
        $out['total_outflow']     = $totalOutflow;
        $out['net_cash']          = array_map(fn($a, $b) => $a - $b, $totalInflow, $totalOutflow);
        $out['total_assets']      = $totalAssets;
        $out['total_liabilities'] = $totalLiab;
        $out['total_equity']      = $totalEquity;
        $out['total_le']          = array_map(fn($a, $b) => $a + $b, $totalLiab, $totalEquity);

        return $out;
    }

    // ─────────────────────────────────────────────────────────────────
    //  ROW DEFINITIONS — delegate to EnterActualsController
    // ─────────────────────────────────────────────────────────────────
    private function buildRevenueRows(Company $company, FinancialAnnualPlan $plan): array
    { return app(EnterActualsController::class)->buildRevenueRowsPublic($company, $plan); }

    private function buildManpowerRows(FinancialAnnualPlan $plan): array
    { return app(EnterActualsController::class)->buildManpowerRowsPublic($plan); }

    private function buildExpenseRows(FinancialAnnualPlan $plan): array
    { return app(EnterActualsController::class)->buildExpenseRowsPublic($plan); }

    private function buildOtherRevRows(FinancialAnnualPlan $plan): array
    { return app(EnterActualsController::class)->buildOtherRevRowsPublic($plan); }

    private function buildOtherRevCostRows(FinancialAnnualPlan $plan): array
    { return app(EnterActualsController::class)->buildOtherRevCostRowsPublic($plan); }

    private function buildCashRowDefs(FinancialAnnualPlan $plan): array
    { return app(EnterActualsController::class)->buildCashRowsPublic($plan); }

    private function buildBsRowDefs(FinancialAnnualPlan $plan): array
    { return app(EnterActualsController::class)->buildBsRowsPublic($plan); }

    // ─────────────────────────────────────────────────────────────────
    //  LOAD NOTES
    // ─────────────────────────────────────────────────────────────────
    private function loadNotes(int $planId): array
    {
        $map = [];
        DB::table('plan_variance_notes')->where('plan_id', $planId)->get()
            ->each(function ($row) use (&$map) {
                $map[$row->row_key . '_' . ($row->month ?? 'annual')] = ['note' => $row->note, 'action' => $row->action];
            });
        return $map;
    }

    // ─────────────────────────────────────────────────────────────────
    //  AUTHORIZE
    // ─────────────────────────────────────────────────────────────────
    private function authorizePlan(Company $company, FinancialAnnualPlan $plan): void
    {
        abort_unless($plan->company_id === $company->id, 404);
        abort_unless(Auth::user()->company_id === $company->id || Auth::user()->is_super_admin, 403);
    }

    private function buildPlanNav(Company $company, FinancialAnnualPlan $plan): array
    {
        // CRITICAL: Enter Actuals must always navigate to the ROOT MASTER plan.
        // Actuals are stored against the master plan ID — navigating to a Modified
        // plan's actuals page finds nothing.
        // resolveMasterPlanId() is provided by the PlanHelpers trait.
        $masterPlanId = $this->resolveMasterPlanId($plan);

        return [
            'companyId'    => $company->id,
            'planId'       => $plan->id,
            'masterPlanId' => $masterPlanId,
            'planBasis'    => $plan->plan_basis,
            'currentPage'  => 'variance',
            'salesItems'   => [],
            'statuses'     => [],
        ];
    }
}