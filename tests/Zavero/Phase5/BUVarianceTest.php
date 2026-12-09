<?php

namespace Tests\Zavero\Phase5;

// ══════════════════════════════════════════════════════════════════
//  BUVarianceTest  (Business Unit Variance report)
//
//  Same small company as BusinessUnitPLTest:
//    Advisory BU: Audit service   plan 100,000 a month
//    Training BU: Course service  plan  50,000 a month
//    one server depreciating 3,000 a month, tax 20%
//
//  Variance = ACTUAL - PLAN, month by month, for every line.
//
//  Checked:
//    - actual revenue per unit is what was typed in Enter Actuals
//    - variance is actual minus plan (negative = below plan)
//    - lines that have no actual of their own (depreciation, finance
//      costs, tax, direct expenses) stay at the plan value, so their
//      variance is zero - by design
//    - a Modified plan reads the actuals of its MASTER (finding F18)
//    - the unit list and the depreciation split are the BU P&L's own
//    - other companies cannot open it; a viewer can look
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class BUVarianceTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $plan;
    private int $audit;
    private int $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->audit  = $this->scn->serviceItem('Audit');
        $this->course = $this->scn->serviceItem('Course');
        DB::table('service_items')->where('id', $this->audit)->update(['business_unit_name' => 'Advisory']);
        DB::table('service_items')->where('id', $this->course)->update(['business_unit_name' => 'Training']);

        foreach ([['Audit Dept', 'Advisory'], ['Course Dept', 'Training']] as [$dept, $bu]) {
            DB::table('manpower_departments')->insert([
                'company_id' => $this->scn->companyId, 'department_name' => $dept, 'cost_center' => 'cost_of_service',
                'business_unit_name' => $bu, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->plan = $this->scn->plan(['tax' => 20]);
        $this->scn->forecast($this->plan, $this->audit, $this->flat(100000));
        $this->scn->forecast($this->plan, $this->course, $this->flat(50000));
        $this->scn->collectionTerm($this->plan, $this->audit, 'cash');
        $this->scn->collectionTerm($this->plan, $this->course, 'cash');
        $this->scn->openingBalance($this->plan, [
            'cash' => 200000, 'equity' => 320000, 'net_fa' => 120000,
            'fixed_assets' => [['name' => 'Servers', 'gross_amount' => 120000, 'accum_dep' => 0,
                                'monthly_dep_amount' => 3000, 'dep_months_remaining' => 12]],
        ]);

        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function url(?FinancialAnnualPlan $plan = null, ?PlanScenario $as = null): string
    {
        return route('company.plans.bu-variance', [($as ?? $this->scn)->companyId, ($plan ?? $this->plan)->id]);
    }

    private function near(float $expected): \Closure
    {
        return fn ($v) => abs((float) $v - $expected) < 0.02;
    }

    public function test_the_page_opens_with_both_units(): void
    {
        $this->get($this->url())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('FinancialPlan/BUVarianceReport')
            ->where('noBUs', false)
            ->where('businessUnits', ['Advisory', 'Training'])
            ->where('plan.stage_label', 'Master Plan')
            ->has('planData.Advisory')->has('actualData.Advisory')->has('varianceData.Advisory')
        );
    }

    public function test_actual_revenue_is_what_was_entered_and_variance_is_actual_minus_plan(): void
    {
        $this->scn->actual($this->plan, $this->audit, 1, 90000);
        $this->scn->actual($this->plan, $this->audit, 2, 110000);

        $this->get($this->url())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('planData.Advisory.revenue.0', $this->near(100000))
            ->where('actualData.Advisory.revenue.0', $this->near(90000))
            ->where('actualData.Advisory.revenue.1', $this->near(110000))
            ->where('actualData.Advisory.revenue.2', $this->near(0))
            ->where('varianceData.Advisory.revenue.0', $this->near(-10000))
            ->where('varianceData.Advisory.revenue.1', $this->near(10000))
            // no actual typed for March -> nothing happened -> 100,000 below plan
            ->where('varianceData.Advisory.revenue.2', $this->near(-100000))
        );
    }

    public function test_a_unit_with_no_actuals_shows_the_whole_plan_as_missing(): void
    {
        $this->get($this->url())->assertInertia(fn (Assert $page) => $page
            ->where('actualData.Training.revenue.0', $this->near(0))
            ->where('varianceData.Training.revenue.5', $this->near(-50000))
            ->where('varianceData.Training.ebitda.5', $this->near(-50000))
        );
    }

    public function test_profit_variance_follows_the_revenue_variance(): void
    {
        $this->scn->actual($this->plan, $this->audit, 1, 90000);

        // no costs in this company: EBITDA = revenue, EBIT = EBITDA - plan depreciation
        $this->get($this->url())->assertInertia(fn (Assert $page) => $page
            ->where('varianceData.Advisory.gross_profit.0', $this->near(-10000))
            ->where('varianceData.Advisory.ebitda.0', $this->near(-10000))
            ->where('actualData.Advisory.ebit.0', $this->near(90000 - 1500))   // 50% of 3,000 depreciation
            ->where('varianceData.Advisory.ebit.0', $this->near(-10000))
        );
    }

    public function test_lines_without_their_own_actuals_stay_at_plan_so_their_variance_is_zero(): void
    {
        $this->scn->actual($this->plan, $this->audit, 1, 90000);

        $this->get($this->url())->assertInertia(fn (Assert $page) => $page
            ->where('varianceData.Advisory.depreciation.0', $this->near(0))
            ->where('varianceData.Advisory.finance_costs.0', $this->near(0))
            ->where('varianceData.Advisory.direct_expenses.0', $this->near(0))
            ->where('varianceData.Advisory.income_tax.11', $this->near(0))
            ->where('actualData.Advisory.depreciation.0', $this->near(1500))
        );
    }

    public function test_the_depreciation_split_is_the_business_unit_pls_own(): void
    {
        $this->post(route('company.plans.bu-pl.allocation', [$this->scn->companyId, $this->plan->id]),
            ['allocation' => ['Advisory' => 70, 'Training' => 30]])->assertSessionHasNoErrors();

        $this->get($this->url())->assertInertia(fn (Assert $page) => $page
            ->where('allocation.Advisory', $this->near(70))
            ->where('planData.Advisory.depreciation.0', $this->near(2100))
            ->where('planData.Training.depreciation.0', $this->near(900))
        );
    }

    public function test_a_modified_plan_reads_the_actuals_stored_on_its_master(): void
    {
        // F18: the unit reports built their data from the Modified plan's own id,
        // where no actuals exist, so the closed months showed zero.
        for ($m = 1; $m <= 3; $m++) {
            $this->scn->actual($this->plan, $this->audit, $m, 80000);
        }
        $q1 = $this->scn->plan(['tax' => 20, 'parent' => $this->plan->id, 'stage' => 'q1', 'name' => 'Modified Q1']);
        $this->scn->forecast($q1, $this->audit, $this->flat(100000), 0, 0, null, 'plan_q1_forecasts');
        $this->scn->forecast($q1, $this->course, $this->flat(50000), 0, 0, null, 'plan_q1_forecasts');
        $this->scn->collectionTerm($q1, $this->audit, 'cash');
        $this->scn->collectionTerm($q1, $this->course, 'cash');

        $this->get($this->url($q1))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('plan.stage_label', 'Modified Q1')
            // plan side: closed months are the actuals, open months the new forecast
            ->where('planData.Advisory.revenue.0', $this->near(80000))
            ->where('planData.Advisory.revenue.3', $this->near(100000))
            // actual side: the same actuals
            ->where('actualData.Advisory.revenue.2', $this->near(80000))
            // so a closed month has no variance
            ->where('varianceData.Advisory.revenue.0', $this->near(0))
            ->where('varianceData.Advisory.revenue.2', $this->near(0))
            // an open month has no actual yet
            ->where('varianceData.Advisory.revenue.3', $this->near(-100000))
        );
    }

    public function test_a_company_without_business_units_gets_the_empty_page(): void
    {
        $lone = new PlanScenario();
        $si   = $lone->serviceItem('Solo');
        $plan = $lone->plan(['tax' => 0]);
        $lone->forecast($plan, $si, $this->flat(1000));
        $lone->openingBalance($plan);

        $this->actingAs(User::findOrFail($lone->userId));
        $this->get($this->url($plan, $lone))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('noBUs', true)->where('businessUnits', []));
    }

    public function test_another_companys_user_cannot_open_the_report(): void
    {
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->get($this->url())->assertForbidden();
        $this->get($this->url($this->plan, $other))->assertNotFound();
    }

    public function test_a_viewer_can_open_the_report(): void
    {
        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($viewer));

        $this->get($this->url())->assertOk();
    }

    // ── Corporate tax: estimated during the year, real at year end ─────

    private function propsOf(string $url): array
    {
        $props = [];
        $this->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
            return $page;
        });
        return $props;
    }

    private function enterTax(int $month, float $value): void
    {
        DB::table('plan_actuals')->insert([
            'plan_id' => $this->plan->id, 'customer_id' => null, 'service_item_id' => null, 'is_new_customer' => 0,
            'new_customer_slot' => 20, 'new_customer_name' => 'income_tax',
            'month' => $month, 'quantity' => 0, 'value' => $value, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_tax_typed_in_enter_actuals_is_shared_between_the_units_by_actual_profit(): void
    {
        $this->scn->actual($this->plan, $this->audit, 1, 100000);   // Advisory profit this month
        $this->scn->actual($this->plan, $this->course, 1, 50000);   // Training profit this month
        $this->enterTax(1, 30000);                                   // user's estimate for January

        $props = $this->propsOf($this->url());
        $a = $props['actualData']['Advisory']['income_tax'];
        $t = $props['actualData']['Training']['income_tax'];

        $this->assertEqualsWithDelta(30000, array_sum($a) + array_sum($t), 0.05, 'the units add up to the tax typed');
        $this->assertEqualsWithDelta(0, $a[1], 0.005, 'a month with no tax typed stays zero');
        $this->assertGreaterThan(array_sum($t), array_sum($a), 'the unit with the bigger profit carries more of the tax');
    }

    public function test_the_year_end_real_tax_replaces_the_estimate(): void
    {
        $this->scn->actual($this->plan, $this->audit, 1, 100000);
        $this->enterTax(1, 30000);
        $this->enterTax(12, -12000);   // year-end adjustment to the real tax

        $props = $this->propsOf($this->url());
        $total = array_sum($props['actualData']['Advisory']['income_tax']) + array_sum($props['actualData']['Training']['income_tax']);

        $this->assertEqualsWithDelta(18000, $total, 0.05);
    }

    public function test_with_no_tax_typed_the_tax_stays_at_plan(): void
    {
        $props = $this->propsOf($this->url());

        $this->assertEqualsWithDelta(
            array_sum($props['planData']['Advisory']['income_tax']),
            array_sum($props['actualData']['Advisory']['income_tax']), 0.05
        );
    }

    // ── ROU amortization and lease interest: typed in Enter Actuals ───

    private function withRouAndLease(): void
    {
        DB::table('plan_opening_balances')->where('plan_id', $this->plan->id)->update([
            'rou_assets'             => json_encode([['label' => 'Office', 'amount' => 120000,
                                                      'amortization_schedule' => $this->scn->schedRange(0, 11, 10000)]]),
            'lease_rent_liabilities' => json_encode([['label' => 'Office', 'amount' => 0,
                                                      'interest_schedule' => $this->scn->schedRange(0, 11, 500)]]),
        ]);
        $this->post(route('company.plans.bu-pl.allocation', [$this->scn->companyId, $this->plan->id]),
            ['allocation' => ['Advisory' => 70, 'Training' => 30]])->assertSessionHasNoErrors();
    }

    private function typedActual(int $section, string $key, int $month, float $value): void
    {
        DB::table('plan_actuals')->insert([
            'plan_id' => $this->plan->id, 'customer_id' => null, 'service_item_id' => null, 'is_new_customer' => 0,
            'new_customer_slot' => $section, 'new_customer_name' => $key,
            'month' => $month, 'quantity' => 0, 'value' => $value, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_typed_rou_amortization_is_split_between_the_units_by_the_allocation(): void
    {
        $this->withRouAndLease();
        $this->typedActual(20, 'exp_rou_amortization', 1, 12000);

        $props = $this->propsOf($this->url());

        $this->assertEqualsWithDelta(7000, $props['planData']['Advisory']['rou_amortization'][0], 0.02, 'plan 10,000 x 70%');
        $this->assertEqualsWithDelta(8400, $props['actualData']['Advisory']['rou_amortization'][0], 0.02, 'typed 12,000 x 70%');
        $this->assertEqualsWithDelta(3600, $props['actualData']['Training']['rou_amortization'][0], 0.02, 'typed 12,000 x 30%');
        $this->assertEqualsWithDelta(12000,
            $props['actualData']['Advisory']['rou_amortization'][0] + $props['actualData']['Training']['rou_amortization'][0], 0.05,
            'the units add up to the company figure typed');
    }

    public function test_typed_rou_amortization_reaches_the_units_depreciation_total_and_profit(): void
    {
        $this->withRouAndLease();
        $this->typedActual(20, 'exp_rou_amortization', 1, 12000);

        $props = $this->propsOf($this->url());
        $a = $props['actualData']['Advisory'];

        $this->assertEqualsWithDelta($a['depreciation'][0] + $a['rou_amortization'][0], $a['total_da'][0], 0.02);
        $this->assertEqualsWithDelta($a['ebitda'][0] - $a['total_da'][0], $a['ebit'][0], 0.02);
        $this->assertEqualsWithDelta($a['ebit'][0] - $a['finance_costs'][0] + $a['lt_dividends'][0], $a['ebt'][0], 0.02);
        $this->assertEqualsWithDelta(array_sum($a['rou_amortization']), $a['annual']['rou_amortization'], 0.02);
    }

    public function test_typed_lease_interest_replaces_the_plan_lease_interest_in_the_units_finance_costs(): void
    {
        $this->withRouAndLease();
        $this->typedActual(30, 'cash_lease_interest', 1, 600);

        $props = $this->propsOf($this->url());
        $planA = $props['planData']['Advisory']['finance_costs'][0];
        $actA  = $props['actualData']['Advisory']['finance_costs'][0];
        $planT = $props['planData']['Training']['finance_costs'][0];
        $actT  = $props['actualData']['Training']['finance_costs'][0];

        $this->assertEqualsWithDelta(70, $actA - $planA, 0.02, '(600 - 500) x 70%');
        $this->assertEqualsWithDelta(30, $actT - $planT, 0.02, '(600 - 500) x 30%');
    }

    public function test_with_nothing_typed_rou_and_lease_interest_stay_at_plan(): void
    {
        $this->withRouAndLease();

        $props = $this->propsOf($this->url());

        foreach (['Advisory', 'Training'] as $bu) {
            $this->assertEqualsWithDelta($props['planData'][$bu]['rou_amortization'][0], $props['actualData'][$bu]['rou_amortization'][0], 0.02);
            $this->assertEqualsWithDelta($props['planData'][$bu]['finance_costs'][0], $props['actualData'][$bu]['finance_costs'][0], 0.02);
        }
    }

    public function test_typing_only_the_lease_interest_leaves_the_rou_at_plan(): void
    {
        $this->withRouAndLease();
        $this->typedActual(30, 'cash_lease_interest', 1, 600);

        $props = $this->propsOf($this->url());

        $this->assertEqualsWithDelta($props['planData']['Advisory']['rou_amortization'][0], $props['actualData']['Advisory']['rou_amortization'][0], 0.02);
    }
}
