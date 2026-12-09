<?php

namespace Tests\Zavero\Phase5;

// ══════════════════════════════════════════════════════════════════
//  BusinessUnitPLTest
//
//  The Business Unit P&L splits the company's Income Statement between
//  its Business Units (BUs).
//
//    Revenue            -> by the BU of each service item
//    Depreciation       -> by the % the user types (must total 100%)
//    Finance costs      -> by each BU's share of revenue
//    Corporate tax      -> per BU, December only, only on a positive year
//
//  Small known company used below (no manpower, no expenses):
//
//    Advisory BU   Audit service   100,000 a month   = 1,200,000 a year
//    Training BU   Course service   50,000 a month   =   600,000 a year
//    Existing server, depreciation 3,000 a month     =    36,000 a year
//    Corporate tax 20%
//
//  With the default 50 / 50 depreciation split:
//    Advisory  EBIT 1,200,000 - 18,000 = 1,182,000  tax 236,400  net 945,600
//    Training  EBIT   600,000 - 18,000 =   582,000  tax 116,400  net 465,600
//
//  Also checked: the allocation save (refuses text, negatives, unknown BUs,
//  totals other than 100), a Modified plan blends actuals into the BU
//  revenue, and the totals of the BUs agree with the company P&L.
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class BusinessUnitPLTest extends ZaveroTestCase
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

        $this->department('Audit Dept', 'cost_of_service', 'Advisory');
        $this->department('Course Dept', 'cost_of_service', 'Training');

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

    private function department(string $name, string $costCenter, ?string $bu, ?PlanScenario $in = null): int
    {
        return DB::table('manpower_departments')->insertGetId([
            'company_id' => ($in ?? $this->scn)->companyId, 'department_name' => $name, 'cost_center' => $costCenter,
            'business_unit_name' => $bu, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pageUrl(?FinancialAnnualPlan $plan = null, ?PlanScenario $as = null): string
    {
        return route('company.plans.bu-pl', [($as ?? $this->scn)->companyId, ($plan ?? $this->plan)->id]);
    }

    private function saveUrl(?FinancialAnnualPlan $plan = null, ?PlanScenario $as = null): string
    {
        return route('company.plans.bu-pl.allocation', [($as ?? $this->scn)->companyId, ($plan ?? $this->plan)->id]);
    }

    private function near(float $expected): \Closure
    {
        return fn ($v) => abs((float) $v - $expected) < 0.02;
    }

    private function props(?FinancialAnnualPlan $plan = null): array
    {
        $res = $this->get($this->pageUrl($plan))->assertOk();
        return $res->viewData('page')['props'];
    }

    // ── The page ─────────────────────────────────────────────────────

    public function test_the_page_lists_the_business_units_alphabetically(): void
    {
        $this->get($this->pageUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('FinancialPlan/BusinessUnitPL')
            ->where('noBUs', false)
            ->where('businessUnits', ['Advisory', 'Training'])
            ->where('plan.stage_label', 'Master Plan')
        );
    }

    public function test_revenue_goes_to_the_business_unit_of_each_service_item(): void
    {
        $this->get($this->pageUrl())->assertInertia(fn (Assert $page) => $page
            ->where('buData.Advisory.annual.revenue', $this->near(1200000))
            ->where('buData.Training.annual.revenue', $this->near(600000))
            ->where('buData.Advisory.rev_share_pct', $this->near(66.67))
            ->where('buData.Training.rev_share_pct', $this->near(33.33))
            ->where('buData.Advisory.revenue.0', $this->near(100000))
            ->where('buData.Training.revenue.11', $this->near(50000))
        );
    }

    public function test_the_default_split_gives_each_unit_half_the_depreciation(): void
    {
        $this->get($this->pageUrl())->assertInertia(fn (Assert $page) => $page
            ->where('allocation.Advisory', $this->near(50))
            ->where('allocation.Training', $this->near(50))
            ->where('buData.Advisory.annual.depreciation', $this->near(18000))
            ->where('buData.Training.annual.depreciation', $this->near(18000))
            ->where('companyDepreciation.0', $this->near(3000))
        );
    }

    public function test_the_income_statement_of_each_unit_works_out_line_by_line(): void
    {
        $this->get($this->pageUrl())->assertInertia(fn (Assert $page) => $page
            ->where('buData.Advisory.annual.gross_profit', $this->near(1200000))
            ->where('buData.Advisory.annual.ebitda', $this->near(1200000))
            ->where('buData.Advisory.annual.ebit', $this->near(1182000))
            ->where('buData.Advisory.annual.ebt', $this->near(1182000))
            ->where('buData.Advisory.annual.income_tax', $this->near(236400))
            ->where('buData.Advisory.annual.net_income', $this->near(945600))
            ->where('buData.Training.annual.ebit', $this->near(582000))
            ->where('buData.Training.annual.income_tax', $this->near(116400))
            ->where('buData.Training.annual.net_income', $this->near(465600))
        );
    }

    public function test_tax_is_booked_in_december_only(): void
    {
        $this->get($this->pageUrl())->assertInertia(fn (Assert $page) => $page
            ->where('buData.Advisory.income_tax', function ($m) {
                $m = collect($m)->values()->all();
                return count($m) === 12 && array_sum(array_slice($m, 0, 11)) == 0 && abs($m[11] - 236400) < 0.02;
            })
        );
    }

    public function test_a_company_with_no_tax_rate_pays_no_unit_tax(): void
    {
        $this->plan->update(['corporate_tax_rate' => 0]);

        $this->get($this->pageUrl())->assertInertia(fn (Assert $page) => $page
            ->where('buData.Advisory.annual.income_tax', $this->near(0))
            ->where('buData.Advisory.annual.net_income', $this->near(1182000))
        );
    }

    public function test_the_units_add_up_to_the_company_income_statement(): void
    {
        $company = $this->scn->results($this->plan)['pl']['annual'];
        $bu = $this->props()['buData'];

        foreach (['revenue' => 'gross_revenue', 'depreciation' => 'depreciation', 'ebitda' => 'ebitda', 'ebit' => 'ebit', 'income_tax' => 'income_tax', 'net_income' => 'net_income'] as $buKey => $coKey) {
            $sum = $bu['Advisory']['annual'][$buKey] + $bu['Training']['annual'][$buKey];
            $this->assertEqualsWithDelta((float) $company[$coKey], $sum, 0.05, "units must add up to the company: $buKey");
        }
    }

    // ── Saving the depreciation split ────────────────────────────────

    public function test_a_saved_split_changes_each_units_depreciation_and_profit(): void
    {
        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 70, 'Training' => 30]])
            ->assertRedirect($this->pageUrl())->assertSessionHas('success');

        $this->assertEquals(['Advisory' => 70.0, 'Training' => 30.0], array_map('floatval', $this->plan->fresh()->bu_depreciation_allocation));

        $this->get($this->pageUrl())->assertInertia(fn (Assert $page) => $page
            ->where('allocation.Advisory', $this->near(70))
            ->where('buData.Advisory.annual.depreciation', $this->near(25200))
            ->where('buData.Training.annual.depreciation', $this->near(10800))
            ->where('buData.Advisory.annual.ebit', $this->near(1174800))
            ->where('buData.Training.annual.ebit', $this->near(589200))
        );
    }

    public function test_all_the_depreciation_can_go_to_one_unit(): void
    {
        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 100, 'Training' => 0]])->assertSessionHasNoErrors();

        $this->get($this->pageUrl())->assertInertia(fn (Assert $page) => $page
            ->where('buData.Advisory.annual.depreciation', $this->near(36000))
            ->where('buData.Training.annual.depreciation', $this->near(0))
        );
    }

    public function test_saving_again_replaces_the_split(): void
    {
        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 70, 'Training' => 30]]);
        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 20, 'Training' => 80]]);

        $this->assertEquals(20.0, (float) $this->plan->fresh()->bu_depreciation_allocation['Advisory']);
        $this->assertSame(1, DB::table('financial_annual_plans')->where('id', $this->plan->id)->count());
    }

    public function test_a_split_that_does_not_total_100_is_refused(): void
    {
        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 60, 'Training' => 30]])->assertSessionHasErrors('allocation');
        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 70, 'Training' => 40]])->assertSessionHasErrors('allocation');
        $this->assertNull($this->plan->fresh()->bu_depreciation_allocation);
    }

    public function test_negative_text_and_empty_splits_are_refused(): void
    {
        // 150 and -50 add up to 100 but are not a real split
        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 150, 'Training' => -50]])->assertSessionHasErrors();
        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 'half', 'Training' => 50]])->assertSessionHasErrors();
        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 101, 'Training' => -1]])->assertSessionHasErrors();
        $this->post($this->saveUrl(), ['allocation' => []])->assertSessionHasErrors();
        $this->post($this->saveUrl(), [])->assertSessionHasErrors();

        $this->assertNull($this->plan->fresh()->bu_depreciation_allocation);
    }

    public function test_a_unit_that_does_not_exist_is_refused(): void
    {
        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 50, 'Invented' => 50]])->assertSessionHasErrors('allocation');
        $this->assertNull($this->plan->fresh()->bu_depreciation_allocation);
    }

    public function test_another_companys_unit_name_is_refused(): void
    {
        $other = new PlanScenario();
        $this->department('Their Dept', 'admin_general', 'SecretUnit', $other);

        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 50, 'SecretUnit' => 50]])->assertSessionHasErrors('allocation');
        $this->assertNull($this->plan->fresh()->bu_depreciation_allocation);
    }

    // ── Special cases ────────────────────────────────────────────────

    public function test_a_company_without_business_units_gets_the_empty_page(): void
    {
        $lone = new PlanScenario();
        $si = $lone->serviceItem('Solo');
        $plan = $lone->plan(['tax' => 0]);
        $lone->forecast($plan, $si, $this->flat(1000));
        $lone->openingBalance($plan);

        $this->actingAs(User::findOrFail($lone->userId));
        $this->get($this->pageUrl($plan, $lone))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('noBUs', true)
            ->where('businessUnits', [])
        );
    }

    public function test_a_modified_plan_blends_actuals_into_the_unit_revenue(): void
    {
        // Actual Audit revenue Jan-Mar was 80,000 a month; the Q1 forecast says 100,000.
        for ($m = 1; $m <= 3; $m++) {
            $this->scn->actual($this->plan, $this->audit, $m, 80000);
        }
        $q1 = $this->scn->plan(['tax' => 20, 'parent' => $this->plan->id, 'stage' => 'q1', 'name' => 'Modified Q1']);
        $this->scn->forecast($q1, $this->audit, $this->flat(100000), 0, 0, null, 'plan_q1_forecasts');
        $this->scn->forecast($q1, $this->course, $this->flat(50000), 0, 0, null, 'plan_q1_forecasts');
        $this->scn->collectionTerm($q1, $this->audit, 'cash');
        $this->scn->collectionTerm($q1, $this->course, 'cash');

        $this->get($this->pageUrl($q1))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('plan.stage_label', 'Modified Q1')
            ->where('buData.Advisory.revenue.0', $this->near(80000))
            ->where('buData.Advisory.revenue.2', $this->near(80000))
            ->where('buData.Advisory.revenue.3', $this->near(100000))
            ->where('buData.Advisory.annual.revenue', $this->near(3 * 80000 + 9 * 100000))
            // Training has no actuals typed: its closed months are zero, not the forecast
            ->where('buData.Training.revenue.0', $this->near(0))
            ->where('buData.Training.revenue.3', $this->near(50000))
        );
    }

    // ── Who may use it ───────────────────────────────────────────────

    public function test_another_companys_user_cannot_open_or_change_the_split(): void
    {
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->get($this->pageUrl())->assertForbidden();
        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 100, 'Training' => 0]])->assertForbidden();
        $this->get($this->pageUrl($this->plan, $other))->assertNotFound();
        $this->post($this->saveUrl($this->plan, $other), ['allocation' => ['Advisory' => 100]])->assertNotFound();

        $this->assertNull($this->plan->fresh()->bu_depreciation_allocation);
    }

    public function test_a_viewer_can_look_but_not_save(): void
    {
        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($viewer));

        $this->get($this->pageUrl())->assertOk();
        $this->post($this->saveUrl(), ['allocation' => ['Advisory' => 100, 'Training' => 0]])->assertForbidden();
        $this->assertNull($this->plan->fresh()->bu_depreciation_allocation);
    }
}
