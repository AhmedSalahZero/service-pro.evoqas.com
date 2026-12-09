<?php

namespace Tests\Zavero\Phase6;

// ══════════════════════════════════════════════════════════════════
//  PlanCostSuggesterTest  (Price Calculator - suggested cost per day)
//
//  The calculator suggests a cost per day for each position, taken from the
//  LATEST Financial Annual Plan that is switched on (the plan the dashboard
//  uses):
//      gross per month = net salary / (1 - salary tax % - insurance %)
//      cost per day    = gross per month / 22 working days
//  Example: net 8,000, tax 10%, insurance 15%  ->  8,000 / 0.75 = 10,666.67
//           per month  ->  484.85 per day.
//
//  Checked: the maths, 22 days as the default and another number when asked,
//  the newest active plan wins, switched-off / deleted plans and other
//  companies are ignored, unusable salary rows are skipped.
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Services\Pricing\PlanCostSuggester;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class PlanCostSuggesterTest extends ZaveroTestCase
{
    private function row(FinancialAnnualPlan $plan, string $title, float $net, float $tax = 10, float $ins = 15, ?int $companyId = null, int $order = 0): void
    {
        DB::table('plan_manpower_rows')->insert([
            'plan_id'              => $plan->id,
            'company_id'           => $companyId ?? $plan->company_id,
            'manpower_title_id'    => null,
            'manpower_department_id' => null,
            'title_name'           => $title,
            'department_name'      => 'Delivery',
            'net_salary'           => $net,
            'salary_taxes_pct'     => $tax,
            'social_insurance_pct' => $ins,
            'annual_increase_pct'  => 0,
            'monthly_count'        => json_encode(array_fill(0, 12, 1)),
            'row_order'            => $order,
            'created_at'           => now(),
            'updated_at'           => now(),
        ]);
    }

    private function suggest(?int $companyId = null, float $days = 22): array
    {
        return (new PlanCostSuggester())->forCompany($companyId ?? $this->scn->companyId, $days);
    }

    public function test_cost_per_day_is_gross_salary_over_22_days(): void
    {
        $plan = $this->scn->plan(['name' => 'Budget 2026']);
        $this->row($plan, 'Senior Consultant', 8000, 10, 15);

        $r = $this->suggest();

        $this->assertSame($plan->id, $r['plan']['id']);
        $this->assertSame('Budget 2026', $r['plan']['name']);
        $this->assertEquals(22.0, $r['working_days']);
        $this->assertCount(1, $r['titles']);
        $this->assertSame('Senior Consultant', $r['titles'][0]['title_name']);
        $this->assertSame('Delivery', $r['titles'][0]['department_name']);
        $this->assertEqualsWithDelta(10666.67, $r['titles'][0]['monthly_gross'], 0.005);
        $this->assertEqualsWithDelta(484.85, $r['titles'][0]['cost_per_day'], 0.005);
    }

    public function test_another_number_of_working_days_changes_the_cost_per_day(): void
    {
        $plan = $this->scn->plan();
        $this->row($plan, 'Analyst', 8000, 10, 15);

        $r = $this->suggest(null, 26);

        $this->assertEquals(26.0, $r['working_days']);
        $this->assertEqualsWithDelta(10666.67 / 26, $r['titles'][0]['cost_per_day'], 0.01);
    }

    public function test_zero_or_negative_working_days_fall_back_to_22(): void
    {
        $plan = $this->scn->plan();
        $this->row($plan, 'Analyst', 8000, 10, 15);

        $this->assertEquals(22.0, $this->suggest(null, 0)['working_days']);
        $this->assertEquals(22.0, $this->suggest(null, -4)['working_days']);
    }

    public function test_every_title_of_the_plan_is_suggested_in_plan_order(): void
    {
        $plan = $this->scn->plan();
        $this->row($plan, 'Junior', 4000, 10, 15, null, 2);
        $this->row($plan, 'Partner', 20000, 10, 15, null, 1);

        $titles = array_column($this->suggest()['titles'], 'title_name');

        $this->assertSame(['Partner', 'Junior'], $titles);
    }

    public function test_the_newest_active_plan_is_used(): void
    {
        $old = $this->scn->plan(['name' => 'Old']);
        $this->row($old, 'Analyst', 6000, 10, 15);

        $new = $this->scn->plan(['name' => 'New']);
        $this->row($new, 'Analyst', 9000, 10, 15);

        $r = $this->suggest();

        $this->assertSame('New', $r['plan']['name']);
        $this->assertEqualsWithDelta(9000 / 0.75, $r['titles'][0]['monthly_gross'], 0.01);
    }

    public function test_a_plan_that_is_switched_off_is_ignored(): void
    {
        $active = $this->scn->plan(['name' => 'Active']);
        $this->row($active, 'Analyst', 6000, 10, 15);

        $off = $this->scn->plan(['name' => 'Switched off']);
        $this->row($off, 'Analyst', 99999, 10, 15);
        $off->update(['is_active' => false]);

        $this->assertSame('Active', $this->suggest()['plan']['name']);
    }

    public function test_a_deleted_plan_is_ignored(): void
    {
        $keep = $this->scn->plan(['name' => 'Keep']);
        $this->row($keep, 'Analyst', 6000, 10, 15);

        $gone = $this->scn->plan(['name' => 'Deleted']);
        $this->row($gone, 'Analyst', 99999, 10, 15);
        $gone->delete();

        $this->assertSame('Keep', $this->suggest()['plan']['name']);
    }

    public function test_no_active_plan_gives_no_suggestions(): void
    {
        $plan = $this->scn->plan();
        $this->row($plan, 'Analyst', 6000, 10, 15);
        $plan->update(['is_active' => false]);

        $r = $this->suggest();

        $this->assertNull($r['plan']);
        $this->assertSame([], $r['titles']);
    }

    public function test_a_company_with_no_plan_at_all_gets_nothing(): void
    {
        $r = $this->suggest();

        $this->assertNull($r['plan']);
        $this->assertSame([], $r['titles']);
    }

    public function test_another_companys_plan_is_never_used(): void
    {
        $other = new PlanScenario();
        $theirs = $other->plan(['name' => 'Their plan']);
        $this->row($theirs, 'Their Partner', 50000, 10, 15);

        $mine = $this->suggest();
        $this->assertNull($mine['plan']);
        $this->assertSame([], $mine['titles']);

        $this->assertSame('Their plan', $this->suggest($other->companyId)['plan']['name']);
    }

    public function test_rows_without_a_usable_salary_are_skipped(): void
    {
        $plan = $this->scn->plan();
        $this->row($plan, 'No salary', 0, 10, 15);
        $this->row($plan, 'Taxes eat it all', 5000, 60, 40);
        $this->row($plan, 'Fine', 5000, 10, 15);

        $titles = array_column($this->suggest()['titles'], 'title_name');

        $this->assertSame(['Fine'], $titles);
    }

    public function test_rows_saved_under_another_company_id_are_not_read(): void
    {
        $plan = $this->scn->plan();
        $other = new PlanScenario();
        $this->row($plan, 'Strange row', 5000, 10, 15, $other->companyId);

        $this->assertSame([], $this->suggest()['titles']);
    }
}
