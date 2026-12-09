<?php

namespace Tests\Zavero\Phase2;

// ══════════════════════════════════════════════════════════════════
//  ManpowerTest
//
//  The Manpower Projection screen: the user enters, per job title, a net
//  monthly salary, the salary-tax % and social-insurance %, and a headcount
//  for each month. "Calculate" turns that into a 12-month cost schedule that
//  feeds the P&L, the Cash Flow and the Balance Sheet.
//
//  Rules checked here (all by hand-calculation):
//    Gross cost = Net salary / (1 - tax% - social insurance%)   ("grossed up")
//    Salary tax = gross x tax%       Social insurance = gross x insurance%
//    Net + tax + insurance = gross   (nothing lost, nothing counted twice)
//    Cost = per-head cost x that month's headcount (0 headcount = 0 cost)
//    Departments follow their cost centre into the P&L:
//        cost_of_service -> Cost of Service     sales_marketing -> Sales
//        admin_general   -> Admin               (unknown department -> Admin)
//    Cash: net salary is paid in the month; salary tax and social insurance
//          are paid the month after, and sit as payables until then.
//    Locked months of a Modified plan take the manpower ACTUALS instead.
//
//  Findings (ZSP-008 FIXED; ZSP-007 still pinned)
//    ZSP-007  "Annual increase %" is saved but the calculation ignores it.
//    ZSP-008  Tax % + insurance % of 100% or more crashes (division by
//             zero) instead of showing a friendly message.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\ZaveroTestCase;

class ManpowerTest extends ZaveroTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function url(string $name, $plan): string
    {
        return route("company.plans.manpower.$name", [$this->scn->companyId, $plan->id]);
    }

    /** One title row as the screen sends it. */
    private function row(string $dept, float $net, array $counts, float $tax = 10, float $ins = 26, string $title = 'Consultant', float $increase = 0): array
    {
        return [
            'title_name' => $title, 'department_name' => $dept,
            'net_salary' => $net, 'salary_taxes_pct' => $tax, 'social_insurance_pct' => $ins,
            'annual_increase_pct' => $increase, 'monthly_count' => $counts,
        ];
    }

    private function saveAndCalculate($plan, array $rows)
    {
        $this->postJson($this->url('save', $plan), ['rows' => $rows])->assertOk();
        return $this->postJson($this->url('calculate', $plan));
    }

    private function planWithRevenue(float $monthlyRevenue = 100000): array
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0]);
        $this->scn->forecast($plan, $si, $this->flat($monthlyRevenue));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 1000000, 'equity' => 1000000]);

        return [$plan, $si];
    }

    // ── The calculation ──────────────────────────────────────────────

    public function test_gross_cost_is_net_grossed_up_for_tax_and_insurance(): void
    {
        [$plan] = $this->planWithRevenue();
        $this->scn->department('Delivery', 'cost_of_service');

        // Net 6,400 with 10% tax + 26% insurance -> gross 6,400 / 0.64 = 10,000 per head.
        $res = $this->saveAndCalculate($plan, [$this->row('Delivery', 6400, array_fill(0, 12, 2))])
            ->assertOk()->json('results');

        $this->assertCount(12, $res);
        $jan = $res[0];
        $this->assertSame(1, $jan['month_index']);
        $this->assertMoney(12800, $jan['net_salary_cost']);          // 2 heads x 6,400
        $this->assertMoney(20000, $jan['gross_salary_cost']);        // 2 x 10,000
        $this->assertMoney(2000, $jan['salary_taxes_expense']);      // 10% of 20,000
        $this->assertMoney(5200, $jan['social_ins_expense']);        // 26% of 20,000
        $this->assertMoney(
            $jan['gross_salary_cost'],
            $jan['net_salary_cost'] + $jan['salary_taxes_expense'] + $jan['social_ins_expense'],
            'net + tax + insurance must equal gross'
        );
    }

    public function test_cost_follows_the_monthly_headcount(): void
    {
        [$plan] = $this->planWithRevenue();
        $this->scn->department('Delivery', 'cost_of_service');

        // 0 heads Jan-Feb, 1 head Mar-Jun, 3 heads Jul-Dec.
        $counts = [0, 0, 1, 1, 1, 1, 3, 3, 3, 3, 3, 3];
        $res = $this->saveAndCalculate($plan, [$this->row('Delivery', 6400, $counts)])->json('results');

        $gross = array_column($res, 'gross_salary_cost');
        $this->assertMonths([0, 0, 10000, 10000, 10000, 10000, 30000, 30000, 30000, 30000, 30000, 30000], $gross, 'gross');
    }

    public function test_titles_in_the_same_department_add_up_and_are_split_in_the_breakdown(): void
    {
        [$plan] = $this->planWithRevenue();
        $this->scn->department('Delivery', 'cost_of_service');
        $this->scn->department('Finance', 'admin_general');

        $res = $this->saveAndCalculate($plan, [
            $this->row('Delivery', 6400, $this->flat(1), 10, 26, 'Senior'),     // gross 10,000
            $this->row('Delivery', 3200, $this->flat(2), 10, 26, 'Junior'),     // 2 x 5,000
            $this->row('Finance', 6400, $this->flat(1), 10, 26, 'Accountant'),  // 10,000
        ])->json('results');

        $jan = $res[0];
        $this->assertMoney(30000, $jan['gross_salary_cost']);
        $this->assertMoney(20000, $jan['department_breakdown']['Delivery']['gross']);
        $this->assertMoney(10000, $jan['department_breakdown']['Finance']['gross']);
        $this->assertMoney(19200, $jan['net_salary_cost'], 'net = 6,400 + 2 x 3,200 + 6,400');
    }

    public function test_a_row_can_use_its_own_tax_and_insurance_rates(): void
    {
        [$plan] = $this->planWithRevenue();
        $this->scn->department('Delivery', 'cost_of_service');

        // 0% tax, 20% insurance: gross = 8,000 / 0.8 = 10,000.
        $res = $this->saveAndCalculate($plan, [$this->row('Delivery', 8000, $this->flat(1), 0, 20)])->json('results');

        $this->assertMoney(10000, $res[0]['gross_salary_cost']);
        $this->assertMoney(0, $res[0]['salary_taxes_expense']);
        $this->assertMoney(2000, $res[0]['social_ins_expense']);
    }

    public function test_no_rows_means_calculate_is_refused(): void
    {
        [$plan] = $this->planWithRevenue();

        $this->postJson($this->url('calculate', $plan))->assertStatus(422)->assertJson(['success' => false]);
        $this->assertSame(0, DB::table('plan_manpower_results')->where('plan_id', $plan->id)->count());
    }

    public function test_recalculating_replaces_the_old_schedule_and_never_duplicates(): void
    {
        [$plan] = $this->planWithRevenue();
        $this->scn->department('Delivery', 'cost_of_service');

        $this->saveAndCalculate($plan, [$this->row('Delivery', 6400, $this->flat(1))]);
        $this->postJson($this->url('calculate', $plan))->assertOk();
        $res = $this->saveAndCalculate($plan, [$this->row('Delivery', 6400, $this->flat(3))])->json('results');

        $this->assertSame(12, DB::table('plan_manpower_results')->where('plan_id', $plan->id)->count());
        $this->assertMoney(30000, $res[0]['gross_salary_cost']);
    }

    public function test_saving_replaces_the_rows_and_marks_the_section_done(): void
    {
        [$plan] = $this->planWithRevenue();
        $plan->update(['has_manpower' => false]);

        $this->postJson($this->url('save', $plan), ['rows' => [
            $this->row('Delivery', 6400, $this->flat(1)), $this->row('Delivery', 3200, $this->flat(1), 10, 26, 'Junior'),
        ]])->assertOk()->assertJson(['success' => true]);
        $this->assertSame(2, DB::table('plan_manpower_rows')->where('plan_id', $plan->id)->count());
        $this->assertTrue((bool) $plan->fresh()->has_manpower);

        $this->postJson($this->url('save', $plan), ['rows' => [$this->row('Delivery', 6400, $this->flat(1))]])->assertOk();
        $this->assertSame(1, DB::table('plan_manpower_rows')->where('plan_id', $plan->id)->count());
    }

    // ── Findings ─────────────────────────────────────────────────────

    public function test_ZSP007_today_annual_increase_percent_is_saved_but_not_used(): void
    {
        // PINS CURRENT BEHAVIOUR. A 10% annual increase changes nothing in the costs.
        // To confirm with the business: should it raise salaries from a given month?
        [$plan] = $this->planWithRevenue();
        $this->scn->department('Delivery', 'cost_of_service');

        $with    = $this->saveAndCalculate($plan, [$this->row('Delivery', 6400, $this->flat(1), 10, 26, 'A', 10)])->json('results');
        $without = $this->saveAndCalculate($plan, [$this->row('Delivery', 6400, $this->flat(1), 10, 26, 'A', 0)])->json('results');

        $this->assertSame(array_column($without, 'gross_salary_cost'), array_column($with, 'gross_salary_cost'));
        $this->postJson($this->url('save', $plan), ['rows' => [$this->row('Delivery', 6400, $this->flat(1), 10, 26, 'A', 10)]]);
        $this->assertMoney(10, DB::table('plan_manpower_rows')->where('plan_id', $plan->id)->value('annual_increase_pct'), 'it is stored');
    }

    public function test_ZSP008_FIXED_rates_totalling_100_percent_are_refused_with_a_clear_message(): void
    {
        [$plan] = $this->planWithRevenue();

        foreach ([[74, 26], [80, 30], [100, 0]] as [$tax, $ins]) {
            $this->postJson($this->url('save', $plan), ['rows' => [$this->row('Delivery', 6400, $this->flat(1), $tax, $ins)]])
                ->assertStatus(422)->assertJsonValidationErrors('rows.0.salary_taxes_pct');
        }
        $this->postJson($this->url('save', $plan), ['rows' => [$this->row('Delivery', 6400, $this->flat(1), -5, 10)]])
            ->assertStatus(422)->assertJsonValidationErrors('rows.0.salary_taxes_pct');
        $this->postJson($this->url('save', $plan), ['rows' => [$this->row('Delivery', 6400, $this->flat(1), 10, 120)]])
            ->assertStatus(422)->assertJsonValidationErrors('rows.0.social_insurance_pct');

        // Nothing was saved, and just under 100% is still allowed.
        $this->assertSame(0, DB::table('plan_manpower_rows')->where('plan_id', $plan->id)->count());
        $this->postJson($this->url('save', $plan), ['rows' => [$this->row('Delivery', 6400, $this->flat(1), 74, 25.5)]])->assertOk();
        $this->postJson($this->url('calculate', $plan))->assertOk();
    }

    public function test_ZSP008_FIXED_a_row_already_saved_with_impossible_rates_gives_a_message_not_a_crash(): void
    {
        [$plan] = $this->planWithRevenue();
        $this->postJson($this->url('save', $plan), ['rows' => [$this->row('Delivery', 6400, $this->flat(1))]])->assertOk();
        DB::table('plan_manpower_rows')->where('plan_id', $plan->id)->update(['salary_taxes_pct' => 74, 'social_insurance_pct' => 26]);

        $this->postJson($this->url('calculate', $plan))->assertStatus(422)->assertJsonPath('success', false);
    }

    // ── Into the P&L, Cash Flow and Balance Sheet ────────────────────

    public function test_each_department_lands_on_its_cost_centre_line_of_the_pl(): void
    {
        [$plan] = $this->planWithRevenue(100000);
        $this->scn->department('Delivery', 'cost_of_service');
        $this->scn->department('BizDev', 'sales_marketing');
        $this->scn->department('Finance', 'admin_general');

        $this->saveAndCalculate($plan, [
            $this->row('Delivery', 6400, $this->flat(1)),                    // 10,000
            $this->row('BizDev', 6400, $this->flat(2), 10, 26, 'Seller'),    // 20,000
            $this->row('Finance', 6400, $this->flat(3), 10, 26, 'Acct'),     // 30,000
        ]);

        $pl = $this->scn->results($plan)['pl'];

        $this->assertMonths($this->flat(10000), $pl['cos_manpower'], 'cost of service manpower');
        $this->assertMonths($this->flat(20000), $pl['sales_manpower'], 'sales manpower');
        $this->assertMonths($this->flat(30000), $pl['admin_manpower'], 'admin manpower');
        // Gross profit takes only the cost-of-service staff off revenue.
        $this->assertMonths($this->flat(90000), $pl['gross_profit'], 'gross profit');
        // EBITDA also takes sales + admin staff: 100,000 - 10,000 - 20,000 - 30,000.
        $this->assertMonths($this->flat(40000), $pl['ebitda'], 'EBITDA');
    }

    public function test_a_department_with_no_cost_centre_setting_is_treated_as_admin(): void
    {
        [$plan] = $this->planWithRevenue(100000);
        // 'Mystery' was never set up in Company Settings.
        $this->saveAndCalculate($plan, [$this->row('Mystery', 6400, $this->flat(1))]);

        $pl = $this->scn->results($plan)['pl'];
        $this->assertMonths($this->flat(10000), $pl['admin_manpower'], 'admin manpower');
        $this->assertMonths($this->flat(0), $pl['cos_manpower'], 'cost of service manpower');
    }

    public function test_the_pl_charges_gross_once_not_gross_plus_tax_and_insurance_again(): void
    {
        [$plan] = $this->planWithRevenue(100000);
        $this->scn->department('Finance', 'admin_general');
        $this->saveAndCalculate($plan, [$this->row('Finance', 6400, $this->flat(1))]);   // gross 10,000

        $r = $this->scn->results($plan);
        $this->assertMonths($this->flat(10000), $r['manpower']['total_manpower_cost'], 'manpower cost');
        $this->assertMoney(120000, array_sum($r['pl']['admin_manpower']), 'annual admin manpower');
    }

    public function test_cash_pays_net_salary_now_and_salary_tax_and_insurance_next_month(): void
    {
        [$plan] = $this->planWithRevenue(100000);
        $this->scn->department('Finance', 'admin_general');
        // Staff only in January and February, gross 10,000: net 6,400, tax 1,000, insurance 2,600.
        $this->saveAndCalculate($plan, [$this->row('Finance', 6400, [1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0])]);

        $cf = $this->scn->results($plan)['cash_flow'];

        $this->assertMonths([6400, 6400, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $cf['net_salary_paid'], 'net salary paid');
        // Tax and insurance for January are paid in February, for February in March.
        $this->assertMonths([0, 1000, 1000, 0, 0, 0, 0, 0, 0, 0, 0, 0], $cf['salary_tax_paid'], 'salary tax paid');
        $this->assertMonths([0, 2600, 2600, 0, 0, 0, 0, 0, 0, 0, 0, 0], $cf['social_ins_paid'], 'social insurance paid');
    }

    public function test_unpaid_salary_tax_and_insurance_show_as_payables_and_the_books_balance(): void
    {
        [$plan] = $this->planWithRevenue(100000);
        $this->scn->department('Finance', 'admin_general');
        $this->saveAndCalculate($plan, [$this->row('Finance', 6400, $this->flat(1))]);

        $bs = $this->scn->results($plan)['balance_sheet']['months'];

        foreach ($bs as $i => $month) {
            // Each month's own tax (1,000) and insurance (2,600) are still owed at month end.
            $this->assertMoney(1000, $month['salary_tax_payable'], 'salary tax payable, month '.($i + 1));
            $this->assertTrue($month['is_balanced'], 'balance sheet balances, month '.($i + 1));
        }
    }

    // ── Modified plans: locked months use the manpower actuals ───────

    public function test_locked_months_of_a_modified_plan_use_actual_manpower_cost(): void
    {
        [$master, $si] = $this->planWithRevenue(100000);
        $this->scn->department('Finance', 'admin_general');

        $mod = $this->scn->plan(['tax' => 0, 'parent' => $master->id, 'stage' => 'q1', 'name' => 'Modified Q1']);
        $this->scn->forecast($mod, $si, $this->flat(100000), 0, 0, null, 'plan_q1_forecasts');
        $this->scn->collectionTerm($mod, $si, 'cash');
        // The modified plan's own forecast manpower: gross 10,000 a month.
        $this->saveAndCalculate($mod, [$this->row('Finance', 6400, $this->flat(1))]);

        // Actuals for Jan-Mar live on the MASTER plan, keyed by department hash, section 10.
        foreach ([1 => 7000, 2 => 7500, 3 => 8000] as $month => $value) {
            DB::table('plan_actuals')->insert([
                'plan_id' => $master->id, 'customer_id' => null, 'service_item_id' => null, 'is_new_customer' => 0,
                'new_customer_slot' => 10, 'new_customer_name' => 'mp_'.md5('Finance'),
                'month' => $month, 'quantity' => 0, 'value' => $value, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $r = $this->scn->results($mod);

        // Jan-Mar: the actual amounts. Apr-Dec: the forecast (10,000).
        $this->assertMonths([7000, 7500, 8000, 10000, 10000, 10000, 10000, 10000, 10000, 10000, 10000, 10000], $r['manpower']['total_manpower_cost'], 'manpower cost');
        // Actuals are entered as GROSS cost (8 Dec 2026). Net salary is worked out with the plan's own
        // ratio for that month: forecast net 6,400 / gross 10,000 = 64%.
        $this->assertMonths([4480, 4800, 5120, 6400, 6400, 6400, 6400, 6400, 6400, 6400, 6400, 6400], $r['manpower']['net_salary'], 'net salary');
    }

    // ── Who may do this ──────────────────────────────────────────────

    public function test_a_user_of_another_company_cannot_read_or_change_the_plan(): void
    {
        [$plan] = $this->planWithRevenue();
        $other = new \Tests\Zavero\Support\PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->postJson($this->url('save', $plan), ['rows' => [$this->row('Delivery', 6400, $this->flat(1))]])->assertForbidden();
        $this->postJson($this->url('calculate', $plan))->assertForbidden();
        $this->get($this->url('index', $plan))->assertForbidden();
        $this->assertSame(0, DB::table('plan_manpower_rows')->where('plan_id', $plan->id)->count());
    }

    public function test_a_plan_cannot_be_reached_through_another_companys_address(): void
    {
        [$plan] = $this->planWithRevenue();
        $other = new \Tests\Zavero\Support\PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        // The user's own company in the address, somebody else's plan id.
        $url = route('company.plans.manpower.save', [$other->companyId, $plan->id]);
        $this->postJson($url, ['rows' => []])->assertNotFound();
    }

    public function test_the_page_opens_and_shows_the_saved_rows_and_results(): void
    {
        [$plan] = $this->planWithRevenue();
        $this->scn->department('Delivery', 'cost_of_service');
        $this->saveAndCalculate($plan, [$this->row('Delivery', 6400, $this->flat(1))]);

        $this->withoutVite()->get($this->url('index', $plan))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('FinancialPlan/ManpowerProjection')
                ->has('savedRows', 1)
                ->has('savedResults', 12)
                ->where('savedResults.0.gross_salary_cost', 10000)
                ->has('monthLabels', 12));
    }
}
