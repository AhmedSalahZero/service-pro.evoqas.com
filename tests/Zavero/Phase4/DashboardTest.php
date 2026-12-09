<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  DashboardTest  (Company Dashboard)
//
//  The four performance cards (Contracts, Sales, Expenses, Profitability)
//  for the month and year picked at the top, and the Annual Plan vs
//  Actual section for the company's active plan. Figures are worked out
//  by hand. "Today" is fixed at 15 June 2026 so results never depend on
//  the day the tests are run.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class DashboardTest extends ZaveroTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 10:00:00');
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function page(array $q = []): array
    {
        $props = $this->withoutVite()->get(route('dashboard', $q))->assertOk()->viewData('page')['props'];
        return json_decode(json_encode($props), true);
    }

    private function sale(string $date, float $amount, ?int $company = null): void
    {
        $company ??= $this->scn->companyId;
        static $uploads = [];
        $uploads[$company] ??= DB::table('sales_uploads')->insertGetId([
            'company_id' => $company, 'file_path' => 'x', 'stored_filename' => 'x', 'original_filename' => 'x', 'period_from' => '2026-01-01',
            'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD', 'status' => 'completed', 'row_count' => 0,
            'uploaded_by' => $this->scn->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('sales_data')->insert([
            'company_id' => $company, 'upload_id' => $uploads[$company], 'date' => $date, 'document_number' => uniqid(),
            'customer_name' => 'C', 'net_sales_value' => $amount, 'sales_value' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function expense(string $date, float $amount, ?int $company = null): void
    {
        $company ??= $this->scn->companyId;
        static $uploads = [];
        $uploads[$company] ??= DB::table('expense_uploads')->insertGetId([
            'company_id' => $company, 'uploaded_by' => $this->scn->userId, 'file_path' => 'x', 'period_from' => '2026-01-01',
            'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD', 'row_count' => 0, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('expense_data')->insert([
            'company_id' => $company, 'upload_id' => $uploads[$company], 'date' => $date, 'expense_category' => 'Staff',
            'expense_name' => 'Salaries', 'expense_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function contract(string $start, float $value, string $status = 'active', ?int $company = null): void
    {
        $company ??= $this->scn->companyId;
        static $uploads = [];
        $uploads[$company] ??= DB::table('contract_uploads')->insertGetId([
            'company_id' => $company, 'uploaded_by' => $this->scn->userId, 'original_filename' => 'x.xlsx', 'stored_filename' => 'x',
            'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD', 'row_count' => 0, 'status' => 'done',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('contract_data')->insert([
            'company_id' => $company, 'upload_id' => $uploads[$company], 'customer_name' => 'Alpha', 'contract_start_date' => $start,
            'value' => $value, 'value_main_currency' => $value, 'contract_status' => $status, 'renewal_flag' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Sales: Dec-25 50 | Jan-31 100 | Feb 200 | Mar 300 | Apr-30 40 | May-31 10 */
    private function seedSales(): void
    {
        foreach (['2025-12-20' => 50, '2026-01-31' => 100, '2026-02-10' => 200, '2026-03-05' => 300, '2026-04-30' => 40, '2026-05-31' => 10] as $d => $v) {
            $this->sale($d, $v);
        }
    }

    // ── Who sees which company ────────────────────────────────────

    public function test_a_user_sees_their_own_company(): void
    {
        $p = $this->page();
        $this->assertSame($this->scn->companyId, $p['currentCompany']['id']);
        $this->assertSame('EGP', $p['currentCompany']['currency']);
        $this->assertSame([], $p['companies'], 'only a super admin gets the company list');
    }

    public function test_a_normal_user_cannot_look_at_another_company_by_changing_the_address(): void
    {
        $other = new PlanScenario();
        $this->sale('2026-03-05', 999, $other->companyId);
        $p = $this->page(['company_id' => $other->companyId, 'year' => 2026, 'month' => 3]);
        $this->assertSame($this->scn->companyId, $p['currentCompany']['id']);
        $this->assertFalse($p['performance']['sales']['has_data']);
    }

    public function test_a_user_without_a_company_gets_an_empty_dashboard(): void
    {
        $id = DB::table('users')->insertGetId([
            'company_id' => null, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Nobody',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($id));
        $p = $this->page();
        $this->assertNull($p['currentCompany']);
        $this->assertNull($p['performance']);
        $this->assertNull($p['annualPlan']);
        $this->assertSame([], $p['availableYears']);
    }

    public function test_a_super_admin_picks_a_company_and_gets_the_company_list(): void
    {
        $admin = DB::table('users')->insertGetId([
            'company_id' => null, 'is_super_admin' => 1, 'role' => 'company_admin', 'is_active' => 1, 'name' => 'Boss',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($admin));
        $this->get(route('dashboard'))->assertRedirect(route('companies.index'));

        $p = $this->page(['company_id' => $this->scn->companyId]);
        $this->assertSame($this->scn->companyId, $p['currentCompany']['id']);
        $this->assertContains($this->scn->companyId, array_column($p['companies'], 'id'));

        $this->assertNull($this->page(['company_id' => 99999999])['currentCompany'], 'an unknown company gives the empty dashboard');
    }

    public function test_a_visitor_who_is_not_signed_in_goes_to_login(): void
    {
        auth()->logout();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    // ── Picker and defaults ───────────────────────────────────────

    public function test_the_picker_defaults_to_today_and_a_wrong_month_is_kept_in_range(): void
    {
        $p = $this->page();
        $this->assertSame([2026, 6], [$p['selectedYear'], $p['selectedMonth']]);
        $this->assertSame('June 2026', $p['performance']['as_of_label']);

        $this->assertSame(12, $this->page(['year' => 2026, 'month' => 99])['selectedMonth']);
        $this->assertSame(1, $this->page(['year' => 2026, 'month' => 0])['selectedMonth']);
        $this->assertSame('March 2025', $this->page(['year' => 2025, 'month' => 3])['performance']['as_of_label']);
    }

    public function test_the_year_list_runs_from_the_oldest_data_to_this_year(): void
    {
        $this->assertSame([2026], $this->page()['availableYears']);
        $this->sale('2024-05-01', 1);
        $this->expense('2025-02-01', 1);
        $this->contract('2023-07-01', 1);
        $this->assertSame([2023, 2024, 2025, 2026], $this->page()['availableYears']);
    }

    // ── Sales card ────────────────────────────────────────────────

    public function test_the_sales_card_for_march(): void
    {
        $this->seedSales();
        $s = $this->page(['year' => 2026, 'month' => 3])['performance']['sales'];
        $this->assertTrue($s['has_data']);
        $this->assertEqualsWithDelta(300.0, $s['current'], 0.001);
        $this->assertEqualsWithDelta(200.0, $s['prev'], 0.001);
        $this->assertEqualsWithDelta(50.0, $s['mom_pct'], 0.05);
        $this->assertEqualsWithDelta(600.0, $s['l3'], 0.001, 'Jan + Feb + Mar');
        $this->assertEqualsWithDelta(600.0, $s['ytd'], 0.001, 'last December is not in this year');
        $this->assertEquals(['Jan 2026' => 100, 'Feb 2026' => 200, 'Mar 2026' => 300], $s['monthly']);
    }

    public function test_sales_on_the_last_day_of_a_month_are_counted_in_that_month(): void
    {
        $this->seedSales();
        $may = $this->page(['year' => 2026, 'month' => 5])['performance']['sales'];
        $this->assertEqualsWithDelta(10.0, $may['current'], 0.001, '31 May is in May');
        $this->assertEqualsWithDelta(40.0, $may['prev'], 0.001, '30 April is in April');
        $this->assertEqualsWithDelta(-75.0, $may['mom_pct'], 0.05);
        $this->assertEqualsWithDelta(350.0, $may['l3'], 0.001, 'Mar 300 + Apr 40 + May 10');
        $this->assertEqualsWithDelta(650.0, $may['ytd'], 0.001);

        $mar = $this->page(['year' => 2026, 'month' => 3])['performance']['sales'];
        $this->assertArrayHasKey('Jan 2026', $mar['monthly'], '31 January is inside the last-3-months window of March');
    }

    public function test_the_previous_month_can_be_last_year_and_a_zero_base_gives_no_percentage(): void
    {
        $this->seedSales();
        $jan = $this->page(['year' => 2026, 'month' => 1])['performance']['sales'];
        $this->assertEqualsWithDelta(100.0, $jan['current'], 0.001);
        $this->assertEqualsWithDelta(50.0, $jan['prev'], 0.001, 'December 2025');
        $this->assertEqualsWithDelta(100.0, $jan['mom_pct'], 0.05);
        $this->assertEqualsWithDelta(150.0, $jan['l3'], 0.001, 'Nov-25 to Jan-26');

        $feb25 = $this->page(['year' => 2025, 'month' => 12])['performance']['sales'];
        $this->assertEqualsWithDelta(50.0, $feb25['current'], 0.001);
        $this->assertNull($feb25['mom_pct'], 'nothing in November, so no percentage');
    }

    // ── Expenses and profitability cards ──────────────────────────

    public function test_the_expenses_card(): void
    {
        $this->expense('2026-02-10', 60);
        $this->expense('2026-03-10', 120);
        $e = $this->page(['year' => 2026, 'month' => 3])['performance']['expenses'];
        $this->assertEqualsWithDelta(120.0, $e['current'], 0.001);
        $this->assertEqualsWithDelta(60.0, $e['prev'], 0.001);
        $this->assertEqualsWithDelta(100.0, $e['mom_pct'], 0.05);
        $this->assertEqualsWithDelta(180.0, $e['ytd'], 0.001);
    }

    public function test_profitability_is_sales_less_expenses(): void
    {
        $this->seedSales();
        $this->expense('2026-02-10', 60);
        $this->expense('2026-03-10', 120);
        $pr = $this->page(['year' => 2026, 'month' => 3])['performance']['profitability'];
        $this->assertEqualsWithDelta(180.0, $pr['current'], 0.001, '300 - 120');
        $this->assertEqualsWithDelta(140.0, $pr['prev'], 0.001, '200 - 60');
        $this->assertEqualsWithDelta(28.6, $pr['mom_pct'], 0.05);
        $this->assertEqualsWithDelta(420.0, $pr['l3'], 0.001, '600 - 180');
        $this->assertEqualsWithDelta(420.0, $pr['ytd'], 0.001);
        $this->assertEquals(['Jan 2026' => 100, 'Feb 2026' => 140, 'Mar 2026' => 180], $pr['monthly']);
    }

    public function test_with_only_expenses_profit_is_negative_and_the_percentage_uses_the_size_of_the_loss(): void
    {
        $this->expense('2026-02-10', 60);
        $this->expense('2026-03-10', 120);
        $pr = $this->page(['year' => 2026, 'month' => 3])['performance']['profitability'];
        $this->assertTrue($pr['has_data']);
        $this->assertEqualsWithDelta(-120.0, $pr['current'], 0.001);
        $this->assertEqualsWithDelta(-60.0, $pr['prev'], 0.001);
        $this->assertEqualsWithDelta(-100.0, $pr['mom_pct'], 0.05, 'the loss doubled');
        $this->assertFalse($this->page(['year' => 2026, 'month' => 3])['performance']['sales']['has_data']);
    }

    // ── Contracts card ────────────────────────────────────────────

    public function test_the_contracts_card_shows_the_active_portfolio_and_new_contracts_in_the_period(): void
    {
        $this->contract('2026-03-10', 1000);
        $this->contract('2026-02-20', 500);
        $this->contract('2026-03-15', 700, 'completed');
        $this->contract('2025-01-01', 300);
        $c = $this->page(['year' => 2026, 'month' => 3])['performance']['contracts'];

        $this->assertEqualsWithDelta(1800.0, $c['active_value'], 0.001, 'active contracts only, whatever the month');
        $this->assertSame(3, $c['active_count']);
        $this->assertEqualsWithDelta(1700.0, $c['current'], 0.001, 'signed in March (the completed one still counts as signed in March)');
        $this->assertEqualsWithDelta(500.0, $c['prev'], 0.001);
        $this->assertEqualsWithDelta(240.0, $c['mom_pct'], 0.05);
        $this->assertEqualsWithDelta(2200.0, $c['l3'], 0.001);
        $this->assertEquals(['Feb 2026' => 500, 'Mar 2026' => 1700], $c['monthly']);

        $other = $this->page(['year' => 2026, 'month' => 8])['performance']['contracts'];
        $this->assertEqualsWithDelta(1800.0, $other['active_value'], 0.001, 'the portfolio does not change with the picker');
        $this->assertEqualsWithDelta(0.0, $other['current'], 0.001);
    }

    public function test_a_company_with_no_data_has_empty_cards(): void
    {
        $perf = $this->page()['performance'];
        foreach (['contracts', 'sales', 'expenses', 'profitability'] as $k) {
            $this->assertFalse($perf[$k]['has_data'], $k);
            $this->assertEquals(0, $perf[$k]['current'], $k);
            $this->assertNull($perf[$k]['mom_pct'], $k);
            $this->assertSame([], $perf[$k]['monthly'], $k);
        }
    }

    public function test_the_cards_never_include_another_companys_figures(): void
    {
        $this->seedSales();
        $other = new PlanScenario();
        $this->sale('2026-03-05', 99999, $other->companyId);
        $this->expense('2026-03-05', 99999, $other->companyId);
        $this->contract('2026-03-05', 99999, 'active', $other->companyId);
        $p = $this->page(['year' => 2026, 'month' => 3])['performance'];
        $this->assertEqualsWithDelta(300.0, $p['sales']['current'], 0.001);
        $this->assertFalse($p['expenses']['has_data']);
        $this->assertFalse($p['contracts']['has_data']);
    }

    // ── Annual plan vs actual ─────────────────────────────────────

    /**
     * Master plan for 2026, "today" is June → 6 months have passed.
     *   Revenue 1,000 a month   → YTD budget 6,000    annual 12,000
     *   Manpower  300 a month   → YTD budget 1,800    annual  3,600
     *   Expenses  100 a month   → YTD budget   600    annual  1,200
     *   Depreciation 50 a month → YTD budget   300    annual    600
     */
    private function plannedCompany(): \App\Models\FinancialAnnualPlan
    {
        $plan = $this->scn->plan(['name' => 'Plan 2026']);
        $si   = $this->scn->serviceItem();
        $this->scn->forecast($plan, $si, array_fill(0, 12, 1000));

        for ($m = 1; $m <= 12; $m++) {
            DB::table('plan_manpower_results')->insert([
                'plan_id' => $plan->id, 'month_index' => $m, 'month_label' => "M$m", 'gross_salary_cost' => 300, 'net_salary_cost' => 250,
                'salary_taxes_expense' => 0, 'social_ins_expense' => 0, 'salary_taxes_payable' => 0, 'social_ins_payable' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('plan_expense_results')->insert([
                'plan_id' => $plan->id, 'month_index' => $m, 'month_label' => "M$m", 'total_percentage' => 0, 'total_fixed_recurring' => 100,
                'total_one_time' => 0, 'total_per_employee' => 0, 'total_employee_bonus' => 0, 'total_opex' => 100,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $asset = DB::table('plan_fixed_asset_rows')->insertGetId([
            'plan_id' => $plan->id, 'asset_type' => 'general', 'asset_name' => 'Laptop', 'unit_cost' => 600, 'total_cost' => 600,
            'depreciation_years' => 1, 'start_date' => '2026-01', 'equity_pct' => 100, 'debt_pct' => 0, 'interest_pct' => 0,
            'payment_term' => 'cash', 'installment_interval' => 'monthly', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $calc = ['plan_id' => $plan->id, 'asset_row_id' => $asset, 'total_depreciation' => 600, 'created_at' => now(), 'updated_at' => now()];
        for ($m = 1; $m <= 12; $m++) {
            $calc["dep_m$m"] = 50;
        }
        DB::table('plan_fixed_asset_calculations')->insert($calc);

        return $plan;
    }

    private function planRows(array $p): array
    {
        return collect($p['annualPlan']['rows'])->keyBy('key')->all();
    }

    public function test_there_is_no_annual_plan_section_without_an_active_plan(): void
    {
        $this->assertNull($this->page()['annualPlan']);
        $plan = $this->plannedCompany();
        DB::table('financial_annual_plans')->where('id', $plan->id)->update(['is_active' => 0]);
        $this->assertNull($this->page()['annualPlan']);
        DB::table('financial_annual_plans')->where('id', $plan->id)->update(['is_active' => 1, 'deleted_at' => now()]);
        $this->assertNull($this->page()['annualPlan'], 'a deleted plan is not shown');
    }

    public function test_the_plan_budget_for_the_months_that_have_passed_and_for_the_whole_year(): void
    {
        $plan = $this->plannedCompany();
        $p    = $this->page();
        $this->assertSame($plan->id, $p['annualPlan']['plan_id']);
        $this->assertSame('Plan 2026', $p['annualPlan']['plan_name']);
        $this->assertSame(2026, $p['annualPlan']['plan_year']);
        $this->assertSame(6, $p['annualPlan']['months_elapsed']);

        $r = $this->planRows($p);
        $this->assertEqualsWithDelta(6000.0, $r['revenue']['ytd_budget'], 0.01);
        $this->assertEqualsWithDelta(12000.0, $r['revenue']['annual_budget'], 0.01);
        $this->assertEqualsWithDelta(1800.0, $r['manpower']['ytd_budget'], 0.01);
        $this->assertEqualsWithDelta(3600.0, $r['manpower']['annual_budget'], 0.01);
        $this->assertEqualsWithDelta(600.0, $r['expenses']['ytd_budget'], 0.01);
        $this->assertEqualsWithDelta(1200.0, $r['expenses']['annual_budget'], 0.01);
        $this->assertEqualsWithDelta(3600.0, $r['ebitda']['ytd_budget'], 0.01, '6,000 - 1,800 - 600');
        $this->assertEqualsWithDelta(7200.0, $r['ebitda']['annual_budget'], 0.01);
        $this->assertEqualsWithDelta(3300.0, $r['net_profit']['ytd_budget'], 0.01, 'EBITDA less 300 of depreciation');
        $this->assertEqualsWithDelta(6600.0, $r['net_profit']['annual_budget'], 0.01);
    }

    public function test_the_annual_plan_follows_the_month_and_year_picker(): void
    {
        $this->plannedCompany();                                    // "today" is June 2026
        $r = $this->planRows($this->page(['year' => 2026, 'month' => 3]));
        $this->assertEqualsWithDelta(3000.0, $r['revenue']['ytd_budget'], 0.01, 'March picked: 3 months of 1,000');
        $this->assertEqualsWithDelta(900.0, $r['manpower']['ytd_budget'], 0.01);
        $this->assertEqualsWithDelta(12000.0, $r['revenue']['annual_budget'], 0.01, 'the full-year budget never changes');
        $this->assertSame(3, $this->page(['year' => 2026, 'month' => 3])['annualPlan']['months_elapsed']);

        $this->assertSame(12, $this->page(['year' => 2027, 'month' => 5])['annualPlan']['months_elapsed'], 'after the plan year: all 12 months');
        $this->assertSame(0, $this->page(['year' => 2025, 'month' => 12])['annualPlan']['months_elapsed'], 'before the plan starts: none');
        $this->assertSame(6, $this->page()['annualPlan']['months_elapsed'], 'no picker: today');
    }

    public function test_revenue_manpower_and_expense_actuals_are_compared_with_the_budget(): void
    {
        $plan = $this->plannedCompany();
        $si   = DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->value('service_item_id');
        foreach ([1 => 1200, 2 => 900, 3 => 1000] as $m => $v) {
            $this->scn->actual($plan, $si, $m, $v);
        }
        $this->scn->actual($plan, $si, 8, 5000);     // a month that has not happened yet: not counted
        foreach ([1 => 250, 2 => 350] as $m => $v) { // manpower actuals live under section 10
            DB::table('plan_actuals')->insert(['plan_id' => $plan->id, 'is_new_customer' => 0, 'new_customer_slot' => 10, 'month' => $m, 'quantity' => 0, 'value' => $v, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('plan_actuals')->insert(['plan_id' => $plan->id, 'is_new_customer' => 0, 'new_customer_slot' => 20, 'month' => 1, 'quantity' => 0, 'value' => 130, 'created_at' => now(), 'updated_at' => now()]);

        $p = $this->page();
        $r = $this->planRows($p);
        $this->assertSame(8, $p['annualPlan']['max_actual_month']);

        $this->assertEqualsWithDelta(3100.0, $r['revenue']['ytd_actual'], 0.01);
        $this->assertEqualsWithDelta(-2900.0, $r['revenue']['ytd_var'], 0.01, 'revenue behind budget: 3,100 - 6,000');
        $this->assertEqualsWithDelta(-48.3, $r['revenue']['ytd_var_pct'], 0.05);

        $this->assertEqualsWithDelta(600.0, $r['manpower']['ytd_actual'], 0.01);
        $this->assertEqualsWithDelta(1200.0, $r['manpower']['ytd_var'], 0.01, 'a cost under budget is favourable: 1,800 - 600');
        $this->assertEqualsWithDelta(130.0, $r['expenses']['ytd_actual'], 0.01);
        $this->assertEqualsWithDelta(470.0, $r['expenses']['ytd_var'], 0.01);

        $this->assertEqualsWithDelta(3100 - 600 - 130, $r['ebitda']['ytd_actual'], 0.01);
        $this->assertEqualsWithDelta(3100 - 600 - 130, $r['net_profit']['ytd_actual'], 0.01, 'depreciation has no actuals');
        $this->assertTrue($r['manpower']['is_cost']);
        $this->assertFalse($r['revenue']['is_cost']);
    }

    public function test_an_over_budget_cost_is_unfavourable(): void
    {
        $plan = $this->plannedCompany();
        DB::table('plan_actuals')->insert(['plan_id' => $plan->id, 'is_new_customer' => 0, 'new_customer_slot' => 20, 'month' => 1, 'quantity' => 0, 'value' => 900, 'created_at' => now(), 'updated_at' => now()]);
        $r = $this->planRows($this->page());
        $this->assertEqualsWithDelta(-300.0, $r['expenses']['ytd_var'], 0.01, '600 budget - 900 spent');
        $this->assertEqualsWithDelta(-50.0, $r['expenses']['ytd_var_pct'], 0.05);
    }

    public function test_before_the_plan_starts_nothing_has_elapsed(): void
    {
        Carbon::setTestNow('2025-11-10');
        $this->plannedCompany();
        $p = $this->page();
        $this->assertSame(0, $p['annualPlan']['months_elapsed']);
        $r = $this->planRows($p);
        $this->assertEqualsWithDelta(0.0, $r['revenue']['ytd_budget'], 0.01);
        $this->assertEqualsWithDelta(12000.0, $r['revenue']['annual_budget'], 0.01, 'the full-year budget is still shown');
        $this->assertNull($r['revenue']['ytd_var_pct']);
    }

    public function test_a_modified_plan_uses_its_own_forecast_table(): void
    {
        $master = $this->plannedCompany();
        DB::table('financial_annual_plans')->where('id', $master->id)->update(['is_active' => 0]);
        $mod = $this->scn->plan(['name' => 'Modified Q1', 'parent' => $master->id, 'stage' => 'q1']);
        $si  = $this->scn->serviceItem('Other');
        $this->scn->forecast($mod, $si, array_fill(0, 12, 2000), 0, 0, null, 'plan_q1_forecasts');

        $p = $this->page();
        $this->assertSame('q1', $p['annualPlan']['modified_stage']);
        $this->assertSame($mod->id, $p['annualPlan']['plan_id']);
        $this->assertEqualsWithDelta(24000.0, $this->planRows($p)['revenue']['annual_budget'], 0.01);
    }

    public function test_the_plan_section_never_shows_another_companys_plan(): void
    {
        $other = new PlanScenario();
        $plan  = $other->plan(['name' => 'Theirs']);
        $other->forecast($plan, $other->serviceItem(), array_fill(0, 12, 777));
        $this->assertNull($this->page()['annualPlan']);
    }
}
