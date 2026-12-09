<?php

namespace Tests\Zavero\Phase2;

// ══════════════════════════════════════════════════════════════════
//  ExpensesTest
//
//  The Expenses Projection screen has five kinds of rows:
//    Fixed Recurring  - an amount every month / quarter / half / year
//    Percentage       - a % of revenue (all, one category, or one service)
//    One-Time         - an amount spread (amortised) over N months
//    Per Employee     - an amount x that month's headcount
//    Employee Bonus   - fixed (months of salary) and/or variable (% of profit)
//  plus "direct to customer" expenses entered on the customer projections.
//
//  What must hold (each calculated by hand below):
//    - every kind produces the right amount in the right months
//    - an expense lands on the P&L line of its category's cost centre:
//        cost_of_service -> Cost of Service (above Gross Profit)
//        sales_marketing / admin_general -> operating expenses
//    - the payment terms move CASH, never the P&L: paid later = a liability
//      (accrued), paid earlier = an asset (prepaid); the books always balance
//    - Modified plans: locked months use ACTUAL expenses, and copying the
//      plan keeps every row and its payment terms
//
//  Findings (ZSP-009, 010, 036 FIXED)
//    ZSP-009  The screen offers "% Collection" but the database column only
//             accepts four other values, so a "% Collection" row cannot be
//             saved. (One test pins today's failure, one states the rule.)
//    ZSP-010  "Create Modified Plan" loses the payment terms of the
//             customer direct expenses (they come back as "cash").
//    ZSP-036  The Fixed Recurring row still shows an "Annual Inc. %" box but
//             the save ignores it (always stores 0).
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\ZaveroTestCase;

class ExpensesTest extends ZaveroTestCase
{
    private int $cos;      // category ids
    private int $sales;
    private int $admin;
    private int $rent;     // item ids
    private int $ads;
    private int $subs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail($this->scn->userId));

        $this->cos   = $this->scn->expenseCategory('Delivery costs', 'cost_of_service');
        $this->sales = $this->scn->expenseCategory('Marketing', 'sales_marketing');
        $this->admin = $this->scn->expenseCategory('Premises', 'admin_general');
        $this->subs  = $this->scn->expenseItem($this->cos, 'Subcontractors');
        $this->ads   = $this->scn->expenseItem($this->sales, 'Advertising');
        $this->rent  = $this->scn->expenseItem($this->admin, 'Rent');
    }

    private function url(string $name, $plan): string
    {
        return route("company.plans.$name", [$this->scn->companyId, $plan->id]);
    }

    /** A plan with 100,000 revenue every month, collected in cash, and plenty of opening cash. */
    private function plan(float $revenue = 100000, array $extra = []): array
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0] + $extra);
        $this->scn->forecast($plan, $si, $this->flat($revenue));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 5000000, 'equity' => 5000000]);

        return [$plan, $si];
    }

    // Row builders - exactly what the screen sends.
    private function fixed(int $item, int $cat, float $amount, string $freq = 'monthly', ?string $start = '2026-01', ?string $end = null, array $pay = ['preset' => 'cash']): array
    {
        return ['tab_type' => 'fixed_recurring', 'expense_category_id' => $cat, 'expense_item_id' => $item,
            'amount' => $amount, 'frequency' => $freq, 'start_month' => $start, 'end_month' => $end, 'payment_policy' => $pay];
    }

    private function oneTime(int $item, int $cat, float $amount, int $months, string $start): array
    {
        return ['tab_type' => 'one_time', 'expense_category_id' => $cat, 'expense_item_id' => $item,
            'amount' => $amount, 'amortization_months' => $months, 'start_month' => $start, 'payment_policy' => ['preset' => 'cash']];
    }

    private function percent(int $item, int $cat, float $rate, array $more = []): array
    {
        return $more + ['tab_type' => 'percentage', 'expense_category_id' => $cat, 'expense_item_id' => $item,
            'pct_basis' => 'pct_revenue', 'rate' => $rate, 'payment_policy' => ['preset' => 'cash']];
    }

    private function save($plan, array $rows, array $bonusPayment = ['fixed_months' => [], 'variable_months' => []])
    {
        $this->postJson($this->url('expenses.save', $plan), ['rows' => $rows, 'bonus_payment' => $bonusPayment])->assertOk();
        return $this->postJson($this->url('expenses.calculate', $plan))->assertOk();
    }

    /** Monthly P&L-side amounts of the one expense line with this label. */
    private function line(array $r, string $label): array
    {
        foreach ($r['expenses']['expense_lines'] as $l) {
            if ($l['label'] === $label) {
                return $l;
            }
        }
        $this->fail("No expense line called '$label'");
    }

    // ── Fixed recurring ──────────────────────────────────────────────

    public function test_fixed_monthly_expense_is_the_amount_every_month(): void
    {
        [$plan] = $this->plan();
        $res = $this->save($plan, [$this->fixed($this->rent, $this->admin, 5000)])->json('results');

        $this->assertMonths($this->flat(5000), array_column($res, 'total_fixed_recurring'), 'fixed recurring');
        $this->assertMonths($this->flat(5000), array_column($res, 'total_opex'), 'total opex');
    }

    public function test_a_fixed_expense_only_runs_between_its_start_and_end_month(): void
    {
        [$plan] = $this->plan();
        $res = $this->save($plan, [$this->fixed($this->rent, $this->admin, 5000, 'monthly', '2026-04', '2026-09')])->json('results');

        $this->assertMonths([0, 0, 0, 5000, 5000, 5000, 5000, 5000, 5000, 0, 0, 0], array_column($res, 'total_fixed_recurring'), 'April to September');
    }

    public function test_quarterly_semi_annual_and_annual_expenses_fall_in_the_right_months(): void
    {
        [$plan] = $this->plan();
        $res = $this->save($plan, [
            $this->fixed($this->rent, $this->admin, 3000, 'quarterly', '2026-02'),
            $this->fixed($this->ads, $this->sales, 6000, 'semi_annual', '2026-01'),
            $this->fixed($this->subs, $this->cos, 12000, 'annual', '2026-03'),
        ])->json('results');

        $r = $this->scn->results($plan)['expenses']['expense_lines'];
        $by = array_column($r, 'monthly', 'label');

        // Quarterly from February: Feb, May, Aug, Nov.
        $this->assertMonths([0, 3000, 0, 0, 3000, 0, 0, 3000, 0, 0, 3000, 0], $by['Rent'], 'quarterly');
        // Semi-annual from January: Jan, Jul.
        $this->assertMonths([6000, 0, 0, 0, 0, 0, 6000, 0, 0, 0, 0, 0], $by['Advertising'], 'semi-annual');
        // Annual from March: once, in March.
        $this->assertMonths([0, 0, 12000, 0, 0, 0, 0, 0, 0, 0, 0, 0], $by['Subcontractors'], 'annual');
    }

    private function increaseRow(): array
    {
        return $this->fixed($this->rent, $this->admin, 1000, 'monthly', '2025-03') + ['annual_increase_pct' => 10];
    }

    public function test_ZSP036_FIXED_a_yearly_increase_applies_to_each_full_year_since_the_start_month(): void
    {
        [$plan] = $this->plan();
        $res = $this->save($plan, [$this->increaseRow()])->json('results');
        $this->assertMoney(10, DB::table('plan_expense_rows')->where('plan_id', $plan->id)->value('annual_increase_pct'), 'the typed value is kept');
        // Started March 2025: Jan-Feb 2026 are still year 1 (1,000); from March 2026 year 2 (1,000 x 1.10).
        $this->assertMonths([1000, 1000, 1100, 1100, 1100, 1100, 1100, 1100, 1100, 1100, 1100, 1100], array_column($res, 'total_fixed_recurring'), 'with 10% a year');
    }

    public function test_a_row_with_no_start_month_starts_with_the_plan(): void
    {
        [$plan] = $this->plan();
        $res = $this->save($plan, [$this->fixed($this->rent, $this->admin, 1000, 'monthly', null)])->json('results');
        $this->assertMonths($this->flat(1000), array_column($res, 'total_fixed_recurring'), 'from January');
    }

    // ── One-time (amortised) ─────────────────────────────────────────

    public function test_a_one_time_expense_is_spread_evenly_over_its_amortisation_months(): void
    {
        [$plan] = $this->plan();
        $res = $this->save($plan, [$this->oneTime($this->ads, $this->sales, 12000, 6, '2026-03')])->json('results');

        // 12,000 over 6 months from March: 2,000 in Mar..Aug.
        $this->assertMonths([0, 0, 2000, 2000, 2000, 2000, 2000, 2000, 0, 0, 0, 0], array_column($res, 'total_one_time'), 'one-time');
    }

    public function test_a_one_time_expense_with_one_month_lands_entirely_in_its_start_month(): void
    {
        [$plan] = $this->plan();
        $res = $this->save($plan, [$this->oneTime($this->ads, $this->sales, 9000, 1, '2026-05')])->json('results');
        $this->assertMonths([0, 0, 0, 0, 9000, 0, 0, 0, 0, 0, 0, 0], array_column($res, 'total_one_time'), 'one-time');
    }

    // ── Percentage of revenue ────────────────────────────────────────

    public function test_percentage_of_total_revenue(): void
    {
        [$plan] = $this->plan(100000);
        $res = $this->save($plan, [$this->percent($this->ads, $this->sales, 5)])->json('results');
        $this->assertMonths($this->flat(5000), array_column($res, 'total_percentage'), '5% of 100,000');
    }

    public function test_percentage_of_one_service_item_uses_only_that_items_revenue(): void
    {
        [$plan, $si1] = $this->plan(100000);
        $si2 = $this->scn->serviceItem('Training');
        $this->scn->forecast($plan, $si2, $this->flat(40000));
        $this->scn->collectionTerm($plan, $si2, 'cash');

        $res = $this->save($plan, [$this->percent($this->ads, $this->sales, 10, ['service_item_id' => $si2])])->json('results');
        $this->assertMonths($this->flat(4000), array_column($res, 'total_percentage'), '10% of Training only');
    }

    public function test_percentage_of_a_whole_service_category_adds_its_items(): void
    {
        [$plan, $si1] = $this->plan(100000);
        $otherCat = DB::table('service_categories')->insertGetId(['company_id' => $this->scn->companyId, 'category_name' => 'Other', 'created_at' => now(), 'updated_at' => now()]);
        $si2 = DB::table('service_items')->insertGetId(['company_id' => $this->scn->companyId, 'service_category_id' => $otherCat, 'item_name' => 'Other item', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->scn->forecast($plan, $si2, $this->flat(40000));
        $this->scn->collectionTerm($plan, $si2, 'cash');

        // 'all_in_category' = the user picked the category, not one item.
        $res = $this->save($plan, [$this->percent($this->ads, $this->sales, 10, [
            'service_category_id' => $this->scn->categoryId, 'service_item_id' => 'all_in_category',
        ])])->json('results');

        $this->assertMonths($this->flat(10000), array_column($res, 'total_percentage'), '10% of the Consulting category (100,000)');
    }

    public function test_percentage_follows_a_changing_revenue(): void
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0]);
        $this->scn->forecast($plan, $si, [0, 10000, 20000, 30000, 0, 0, 0, 0, 0, 0, 0, 100000]);
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 1000000, 'equity' => 1000000]);

        $res = $this->save($plan, [$this->percent($this->ads, $this->sales, 2.5)])->json('results');
        $this->assertMonths([0, 250, 500, 750, 0, 0, 0, 0, 0, 0, 0, 2500], array_column($res, 'total_percentage'), '2.5%');
    }

    // ── Findings: % Collection ───────────────────────────────────────

    public function test_ZSP009_FIXED_percent_of_collection_uses_cash_collected_including_vat(): void
    {
        [$plan] = $this->plan(100000);
        // 14% VAT on revenue, collected in cash -> gross cash 114,000; 10% = 11,400.
        DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->update(['vat_pct' => 14]);
        $res = $this->save($plan, [$this->percent($this->ads, $this->sales, 10, ['pct_basis' => 'pct_collection'])])->json('results');
        $this->assertMonths($this->flat(11400), array_column($res, 'total_percentage'), '10% of gross cash collected');
        $this->assertSame('pct_collection', DB::table('plan_expense_rows')->where('plan_id', $plan->id)->value('pct_basis'), 'the row is saved');
    }

    // ── Per employee ─────────────────────────────────────────────────

    public function test_per_employee_expense_is_the_amount_times_the_headcount_of_the_chosen_department(): void
    {
        [$plan] = $this->plan();
        $deptA = $this->scn->department('Delivery', 'cost_of_service');
        $deptB = $this->scn->department('Finance', 'admin_general');
        $this->postJson(route('company.plans.manpower.save', [$this->scn->companyId, $plan->id]), ['rows' => [
            ['title_name' => 'A', 'department_name' => 'Delivery', 'manpower_dept_id' => $deptA, 'net_salary' => 1000, 'salary_taxes_pct' => 10, 'social_insurance_pct' => 10,
                'monthly_count' => [1, 1, 2, 2, 2, 2, 3, 3, 3, 3, 3, 3]],
            ['title_name' => 'B', 'department_name' => 'Finance', 'manpower_dept_id' => $deptB, 'net_salary' => 1000, 'salary_taxes_pct' => 10, 'social_insurance_pct' => 10,
                'monthly_count' => $this->flat(5)],
        ]])->assertOk();

        // 300 per head, only for the Delivery department.
        $row = ['tab_type' => 'per_employee', 'expense_category_id' => $this->admin, 'expense_item_id' => $this->rent,
            'amount' => 300, 'applied_department_ids' => [$deptA], 'start_month' => '2026-01', 'payment_policy' => ['preset' => 'cash']];
        $res = $this->save($plan, [$row])->json('results');

        $this->assertMonths([300, 300, 600, 600, 600, 600, 900, 900, 900, 900, 900, 900], array_column($res, 'total_per_employee'), 'per employee');
    }

    public function test_per_employee_expense_respects_its_start_and_end_month(): void
    {
        [$plan] = $this->plan();
        $dept = $this->scn->department('Delivery', 'cost_of_service');
        $this->postJson(route('company.plans.manpower.save', [$this->scn->companyId, $plan->id]), ['rows' => [
            ['title_name' => 'A', 'department_name' => 'Delivery', 'manpower_dept_id' => $dept, 'net_salary' => 1000, 'salary_taxes_pct' => 10, 'social_insurance_pct' => 10, 'monthly_count' => $this->flat(2)],
        ]])->assertOk();

        $row = ['tab_type' => 'per_employee', 'expense_category_id' => $this->admin, 'expense_item_id' => $this->rent,
            'amount' => 100, 'applied_department_ids' => [$dept], 'start_month' => '2026-03', 'end_month' => '2026-05', 'payment_policy' => ['preset' => 'cash']];
        $res = $this->save($plan, [$row])->json('results');

        $this->assertMonths([0, 0, 200, 200, 200, 0, 0, 0, 0, 0, 0, 0], array_column($res, 'total_per_employee'), 'March to May');
    }

    // ── Calculate / save mechanics ───────────────────────────────────

    public function test_calculating_with_no_rows_gives_twelve_zero_months(): void
    {
        [$plan] = $this->plan();
        $res = $this->save($plan, [])->json('results');
        $this->assertCount(12, $res);
        $this->assertMonths($this->flat(0), array_column($res, 'total_opex'), 'opex');
    }

    public function test_recalculating_replaces_the_results_and_never_duplicates(): void
    {
        [$plan] = $this->plan();
        $this->save($plan, [$this->fixed($this->rent, $this->admin, 5000)]);
        $this->postJson($this->url('expenses.calculate', $plan))->assertOk();
        $this->save($plan, [$this->fixed($this->rent, $this->admin, 7000)]);

        $this->assertSame(12, DB::table('plan_expense_results')->where('plan_id', $plan->id)->count());
        $this->assertMoney(7000, DB::table('plan_expense_results')->where('plan_id', $plan->id)->where('month_index', 1)->value('total_opex'));
    }

    public function test_saving_replaces_all_rows_and_marks_the_section_done(): void
    {
        [$plan] = $this->plan();
        $plan->update(['has_expenses' => false]);
        $this->save($plan, [$this->fixed($this->rent, $this->admin, 1), $this->fixed($this->ads, $this->sales, 2)]);
        $this->assertSame(2, DB::table('plan_expense_rows')->where('plan_id', $plan->id)->count());
        $this->assertTrue((bool) $plan->fresh()->has_expenses);

        $this->save($plan, [$this->fixed($this->rent, $this->admin, 1)]);
        $this->assertSame(1, DB::table('plan_expense_rows')->where('plan_id', $plan->id)->count());
    }

    // ── Into the P&L ─────────────────────────────────────────────────

    public function test_each_expense_lands_on_the_line_of_its_cost_centre(): void
    {
        [$plan] = $this->plan(100000);
        $this->save($plan, [
            $this->fixed($this->subs, $this->cos, 10000),     // cost of service
            $this->fixed($this->ads, $this->sales, 4000),     // sales & marketing
            $this->fixed($this->rent, $this->admin, 6000),    // admin
        ]);

        $pl = $this->scn->results($plan)['pl'];

        $this->assertMonths($this->flat(10000), $pl['cos_expenses'], 'cost of service expenses');
        $this->assertMonths($this->flat(4000), $pl['sales_expenses'], 'sales expenses');
        $this->assertMonths($this->flat(6000), $pl['admin_expenses'], 'admin expenses');
        $this->assertMonths($this->flat(90000), $pl['gross_profit'], 'gross profit = revenue - cost of service');
        $this->assertMonths($this->flat(80000), $pl['ebitda'], 'EBITDA = gross profit - sales - admin');
    }

    public function test_an_item_is_reported_under_its_own_name(): void
    {
        [$plan] = $this->plan();
        $this->save($plan, [$this->fixed($this->rent, $this->admin, 6000)]);
        $line = $this->line($this->scn->results($plan), 'Rent');
        $this->assertSame('admin_general', $line['cost_center']);
        $this->assertSame('fixed_recurring', $line['tab_type']);
        $this->assertMoney(72000, $line['annual']);
    }

    // ── Payment terms: cash moves, the P&L does not ──────────────────

    public function test_paid_on_net30_the_cash_leaves_a_month_later_and_the_last_month_stays_owed(): void
    {
        [$plan] = $this->plan();
        $this->save($plan, [$this->fixed($this->rent, $this->admin, 1000, 'monthly', '2026-01', null, ['preset' => 'net30'])]);

        $r = $this->scn->results($plan);
        $line = $this->line($r, 'Rent');

        $this->assertMonths($this->flat(1000), $line['monthly'], 'recognised');
        $this->assertMonths(array_merge([0], array_fill(0, 11, 1000)), $line['payment_monthly'], 'paid a month later');
        // Owed (accrued) at each month end: this month's bill.
        $this->assertMonths($this->flat(1000), $line['accrual_balance'], 'accrual');
        foreach ($r['balance_sheet']['months'] as $i => $m) {
            $this->assertTrue($m['is_balanced'], 'balanced, month '.($i + 1));
        }
    }

    public function test_paid_quarterly_in_advance_creates_a_prepaid_asset_that_runs_down(): void
    {
        [$plan] = $this->plan();
        // 1,000 a month recognised, but 3,000 paid on the first month of each quarter.
        $this->save($plan, [$this->fixed($this->rent, $this->admin, 1000, 'monthly', '2026-01', null, ['preset' => 'quarterly'])]);

        $r = $this->scn->results($plan);
        $line = $this->line($r, 'Rent');

        $this->assertMonths([3000, 0, 0, 3000, 0, 0, 3000, 0, 0, 3000, 0, 0], $line['payment_monthly'], 'paid in advance');
        // Prepaid after each month: Jan 3,000-1,000; Feb 3,000-2,000; Mar 0 ...
        $this->assertMonths([2000, 1000, 0, 2000, 1000, 0, 2000, 1000, 0, 2000, 1000, 0], $line['prepaid_balance'], 'prepaid asset');
        $this->assertMonths($this->flat(0), $line['accrual_balance'], 'nothing owed');
        foreach ($r['balance_sheet']['months'] as $i => $m) {
            $this->assertTrue($m['is_balanced'], 'balanced, month '.($i + 1));
        }
    }

    public function test_a_payment_term_never_changes_the_profit(): void
    {
        [$planA] = $this->plan();
        [$planB] = $this->plan();
        $this->save($planA, [$this->fixed($this->rent, $this->admin, 1000, 'monthly', '2026-01', null, ['preset' => 'cash'])]);
        $this->save($planB, [$this->fixed($this->rent, $this->admin, 1000, 'monthly', '2026-01', null, ['preset' => 'net90'])]);

        $a = $this->scn->results($planA)['pl'];
        $b = $this->scn->results($planB)['pl'];

        $this->assertMonths($a['net_income'], $b['net_income'], 'net income');
        $this->assertMonths($a['ebitda'], $b['ebitda'], 'EBITDA');
    }

    public function test_an_advance_payment_pays_the_advance_a_month_before_and_the_rest_in_the_month(): void
    {
        [$plan] = $this->plan();
        // 40% advance: for each month's 1,000 -> 400 paid one month earlier, 600 in the month.
        $this->save($plan, [$this->fixed($this->rent, $this->admin, 1000, 'monthly', '2026-01', null, ['preset' => 'advance', 'advance_pct' => 40])]);

        $line = $this->line($this->scn->results($plan), 'Rent');
        // Jan: 600 own + 400 (January's own advance, which cannot be paid before the plan starts)
        //      + 400 (February's advance) = 1,400. Feb..Nov: 600 + next month's 400 = 1,000.
        // Dec: 600 only (no January next year). Total paid = 12,000 = total expense.
        $this->assertMonths([1400, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 600], $line['payment_monthly'], 'cash paid');
        $this->assertMoney(12000, array_sum($line['payment_monthly']));
    }

    // ── Employee bonus ───────────────────────────────────────────────

    private function bonusPlan(): array
    {
        [$plan] = $this->plan(100000);
        $dept = $this->scn->department('Delivery', 'cost_of_service');
        // Two heads all year, net salary 5,000 each -> 10,000 net a month.
        $this->postJson(route('company.plans.manpower.save', [$this->scn->companyId, $plan->id]), ['rows' => [
            ['title_name' => 'Consultant', 'department_name' => 'Delivery', 'manpower_dept_id' => $dept, 'manpower_title_id' => null,
                'net_salary' => 5000, 'salary_taxes_pct' => 10, 'social_insurance_pct' => 10, 'monthly_count' => $this->flat(2)],
        ]])->assertOk();
        $this->postJson(route('company.plans.manpower.calculate', [$this->scn->companyId, $plan->id]))->assertOk();

        return [$plan, $dept];
    }

    public function test_a_fixed_bonus_is_months_of_net_salary_paid_in_the_chosen_months(): void
    {
        [$plan, $dept] = $this->bonusPlan();

        // 2 months of salary = 2 x 10,000 = 20,000, paid half in June and half in December.
        $this->save($plan, [[
            'tab_type' => 'employee_bonus', 'manpower_department_id' => $dept, 'department_name' => 'Delivery',
            'manpower_title_id' => null, 'title_name' => 'Consultant', 'fixed_bonus_months' => 2,
            'variable_bonus_config' => ['enabled' => false],
        ]], ['fixed_months' => [6, 12], 'variable_months' => []]);

        $x = $this->scn->results($plan)['expenses'];

        $this->assertMonths([0, 0, 0, 0, 0, 10000, 0, 0, 0, 0, 0, 10000], $x['bonus_monthly'], 'bonus');
        $this->assertMoney(20000, $x['annual_bonus']);
        $this->assertMonths([0, 0, 0, 0, 0, 10000, 0, 0, 0, 0, 0, 10000], $x['bonus_payment_cash'], 'bonus cash');
    }

    public function test_a_variable_bonus_is_a_percentage_of_the_annual_revenue_paid_in_the_chosen_month(): void
    {
        [$plan, $dept] = $this->bonusPlan();

        // 2% of annual revenue 1,200,000 = 24,000, paid in December.
        $this->save($plan, [[
            'tab_type' => 'employee_bonus', 'manpower_department_id' => $dept, 'department_name' => 'Delivery',
            'manpower_title_id' => null, 'title_name' => 'Consultant', 'fixed_bonus_months' => 0,
            'variable_bonus_config' => ['enabled' => true, 'pct' => 2, 'basis' => 'revenues', 'scope' => 'total'],
        ]], ['fixed_months' => [], 'variable_months' => [12]]);

        $x = $this->scn->results($plan)['expenses'];
        $this->assertMonths(array_merge(array_fill(0, 11, 0), [24000]), $x['bonus_monthly'], 'bonus');
    }

    public function test_the_bonus_is_an_operating_expense_on_the_pl_and_reduces_ebitda(): void
    {
        [$plan, $dept] = $this->bonusPlan();
        $this->save($plan, [[
            'tab_type' => 'employee_bonus', 'manpower_department_id' => $dept, 'department_name' => 'Delivery',
            'manpower_title_id' => null, 'title_name' => 'Consultant', 'fixed_bonus_months' => 1,
            'variable_bonus_config' => ['enabled' => false],
        ]], ['fixed_months' => [12], 'variable_months' => []]);

        $pl = $this->scn->results($plan)['pl'];
        $this->assertMoney(10000, $pl['employee_bonus'][11], 'December bonus on the P&L');
        $this->assertMoney(10000, $pl['total_opex'][11] - $pl['total_sales'][11] - $pl['total_admin'][11], 'it sits in operating expenses');
    }

    // ── Direct expenses of a customer ────────────────────────────────

    private function directExpense($plan, array $monthly, array $terms = ['preset' => 'cash']): void
    {
        $customer = $this->scn->customer();
        DB::table('plan_customer_direct_expenses')->insert([
            'plan_id' => $plan->id, 'customer_id' => $customer, 'new_customer_slot' => 0, 'sort_order' => 0,
            'expense_type' => 'fixed', 'expense_name' => 'Travel', 'monthly_amount' => 0, 'rate_pct' => 0,
            'monthly_values' => json_encode($monthly), 'payment_terms' => json_encode($terms),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_direct_customer_expense_is_cost_of_service_and_counted_once(): void
    {
        [$plan] = $this->plan(100000);
        $this->directExpense($plan, $this->flat(2000));

        $pl = $this->scn->results($plan)['pl'];

        $this->assertMonths($this->flat(2000), $pl['direct_customer'], 'direct customer cost');
        $this->assertMonths($this->flat(2000), $pl['cost_of_service'], 'cost of service (not doubled)');
        $this->assertMonths($this->flat(98000), $pl['gross_profit'], 'gross profit');
    }

    public function test_a_direct_expense_on_net30_is_paid_a_month_later(): void
    {
        [$plan] = $this->plan();
        $this->directExpense($plan, [0, 0, 5000, 0, 0, 0, 0, 0, 0, 0, 0, 0], ['preset' => 'net30']);

        $d = $this->scn->results($plan)['expenses']['direct_expenses'];

        $this->assertMonths([0, 0, 5000, 0, 0, 0, 0, 0, 0, 0, 0, 0], $d['monthly'], 'cost');
        $this->assertMonths([0, 0, 0, 5000, 0, 0, 0, 0, 0, 0, 0, 0], $d['payment_cash'], 'cash');
    }

    // ── Modified plans ───────────────────────────────────────────────

    public function test_locked_months_use_actual_expenses_and_open_months_the_forecast(): void
    {
        [$master, $si] = $this->plan(100000);
        $this->save($master, [$this->fixed($this->rent, $this->admin, 5000)]);
        $rentRowId = DB::table('plan_expense_rows')->where('plan_id', $master->id)->value('id');

        $this->postJson(route('company.plans.create-modified', [$this->scn->companyId, $master->id]), ['name' => 'Q1'])->assertSessionHasNoErrors();
        $q1 = \App\Models\FinancialAnnualPlan::where('parent_plan_id', $master->id)->first();

        // Actual rent paid: 4,000 / 4,500 / 5,500 in Jan-Mar, entered against the MASTER row.
        foreach ([1 => 4000, 2 => 4500, 3 => 5500] as $month => $value) {
            DB::table('plan_actuals')->insert([
                'plan_id' => $master->id, 'customer_id' => null, 'service_item_id' => null, 'is_new_customer' => 0,
                'new_customer_slot' => 20, 'new_customer_name' => 'exp_'.$rentRowId,
                'month' => $month, 'quantity' => 0, 'value' => $value, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $line = $this->line($this->scn->results($q1), 'Rent');
        $this->assertMonths([4000, 4500, 5500, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000], $line['monthly'], 'Q1 rent');
    }

    public function test_creating_a_modified_plan_copies_every_expense_row_and_the_results(): void
    {
        [$master] = $this->plan(100000);
        $this->save($master, [
            $this->fixed($this->rent, $this->admin, 5000, 'monthly', '2026-01', null, ['preset' => 'net30']),
            $this->percent($this->ads, $this->sales, 5),
        ]);

        $this->postJson(route('company.plans.create-modified', [$this->scn->companyId, $master->id]), ['name' => 'Q1'])->assertSessionHasNoErrors();
        $q1 = \App\Models\FinancialAnnualPlan::where('parent_plan_id', $master->id)->first();

        $this->assertSame(2, DB::table('plan_expense_rows')->where('plan_id', $q1->id)->count());
        $this->assertSame(12, DB::table('plan_expense_results')->where('plan_id', $q1->id)->count());

        // With no actuals the open months equal the master; locked months show 0 (no actuals yet).
        $m = $this->scn->results($master)['expenses'];
        $q = $this->scn->results($q1)['expenses'];
        $this->assertSame(
            'net30',
            json_decode(DB::table('plan_expense_rows')->where('plan_id', $q1->id)->where('tab_type', 'fixed_recurring')->value('payment_policy'), true)['preset']
        );
        for ($i = 3; $i < 12; $i++) {
            $this->assertMoney($m['admin_expenses'][$i], $q['admin_expenses'][$i], 'admin expenses month '.($i + 1));
            $this->assertMoney($m['sales_expenses'][$i], $q['sales_expenses'][$i], 'sales expenses month '.($i + 1));
        }
    }

    public function test_ZSP010_FIXED_a_modified_plan_keeps_the_payment_terms_of_direct_expenses(): void
    {
        [$master] = $this->plan();
        $this->directExpense($master, $this->flat(1000), ['preset' => 'net60']);
        $this->postJson(route('company.plans.create-modified', [$this->scn->companyId, $master->id]), ['name' => 'Q1'])->assertSessionHasNoErrors();
        $q1 = \App\Models\FinancialAnnualPlan::where('parent_plan_id', $master->id)->first();

        $terms = json_decode(DB::table('plan_customer_direct_expenses')->where('plan_id', $q1->id)->value('payment_terms'), true);
        $this->assertSame('net60', $terms['preset']);
    }

    // ── Who may do this ──────────────────────────────────────────────

    public function test_another_companys_user_cannot_save_or_calculate(): void
    {
        [$plan] = $this->plan();
        $other = new \Tests\Zavero\Support\PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->postJson($this->url('expenses.save', $plan), ['rows' => [$this->fixed($this->rent, $this->admin, 1)]])->assertForbidden();
        $this->postJson($this->url('expenses.calculate', $plan))->assertForbidden();
        $this->assertSame(0, DB::table('plan_expense_rows')->where('plan_id', $plan->id)->count());
    }

    public function test_the_page_opens_for_the_plans_own_company(): void
    {
        [$plan] = $this->plan();
        $this->save($plan, [$this->fixed($this->rent, $this->admin, 5000)]);

        $this->withoutVite()->get($this->url('expenses', $plan))->assertOk()
            ->assertInertia(fn ($p) => $p->component('FinancialPlan/ExpensesProjection'));
    }
}
