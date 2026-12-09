<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  PriorIncomeStatementTest
//
//  The optional "Last 12 Months Income Statement" form (before Opening
//  Balances) and the comparison it feeds in Financial Results.
//
//   - the page: 12 labels (the months before the plan), the lines, nothing saved
//   - saving month by month or as one figure; once per plan; bad numbers refused
//   - Modified plans open and save the MASTER's form
//   - other companies cannot read or change it; a viewer can only look
//   - removing it clears the data
//   - the plan-nav dot follows whether it is saved
//   - comparison maths: Change = Plan - Last 12 months; % of |last year|;
//     no % when last year is zero; monthly figures only in monthly mode
//   - nothing is built when the form was not filled
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\PlanPriorIncomeStatement;
use App\Models\User;
use App\Services\FinancialResults\PriorComparisonBuilder;
use App\Services\FinancialResults\PriorIncomeStatementLines;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class PriorIncomeStatementTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $plan;
    private int $si;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->si   = $this->scn->serviceItem('Audit');
        $this->plan = $this->scn->plan(['tax' => 0]);
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function url(?FinancialAnnualPlan $plan = null, ?PlanScenario $as = null): string
    {
        return route('company.plans.prior-income-statement', [($as ?? $this->scn)->companyId, ($plan ?? $this->plan)->id]);
    }

    private function saveUrl(?FinancialAnnualPlan $plan = null, ?PlanScenario $as = null): string
    {
        return route('company.plans.prior-income-statement.save', [($as ?? $this->scn)->companyId, ($plan ?? $this->plan)->id]);
    }

    private function deleteUrl(?FinancialAnnualPlan $plan = null): string
    {
        return route('company.plans.prior-income-statement.delete', [$this->scn->companyId, ($plan ?? $this->plan)->id]);
    }

    private function revKey(): string
    {
        return 'rev_si_' . $this->si;
    }

    private function row(?FinancialAnnualPlan $plan = null): ?PlanPriorIncomeStatement
    {
        return PlanPriorIncomeStatement::where('plan_id', ($plan ?? $this->plan)->id)->first();
    }

    private function monthlyPayload(): array
    {
        return ['mode' => 'monthly', 'notes' => 'Management accounts', 'values' => [
            $this->revKey()   => array_fill(0, 12, 1000),
            'cos_manpower'    => array_fill(0, 12, 300),
            'admin_expenses'  => array_fill(0, 12, 100),
            'depreciation'    => array_fill(0, 12, 50),
            'income_tax'      => array_fill(0, 12, 10),
        ]];
    }

    // ── The page ─────────────────────────────────────────────────────

    public function test_the_page_lists_the_twelve_months_before_the_plan_and_the_company_lines(): void
    {
        $this->get($this->url())->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('FinancialPlan/PriorIncomeStatement')
            ->where('priorMonths.0', 'Jan 2025')
            ->where('priorMonths.11', 'Dec 2025')
            ->where('saved', null)
            ->has('lines')
        );

        $keys = PriorIncomeStatementLines::keys($this->scn->companyId);
        $this->assertContains($this->revKey(), $keys);
        foreach (['rev_other', 'cos_manpower', 'bonus', 'depreciation', 'rou_amortization', 'other_income', 'finance_costs', 'income_tax'] as $k) {
            $this->assertContains($k, $keys);
        }
    }

    public function test_a_plan_starting_in_april_shows_the_months_from_april_of_the_year_before(): void
    {
        $this->plan->update(['start_date' => '2026-04-01', 'end_date' => '2027-03-31']);

        $this->get($this->url())->assertInertia(fn (Assert $p) => $p
            ->where('priorMonths.0', 'Apr 2025')
            ->where('priorMonths.11', 'Mar 2026')
        );
    }

    // ── Saving ───────────────────────────────────────────────────────

    public function test_saving_month_by_month_stores_twelve_numbers_per_line(): void
    {
        $this->postJson($this->saveUrl(), $this->monthlyPayload())->assertOk()->assertJson(['success' => true]);

        $row = $this->row();
        $this->assertSame('monthly', $row->mode);
        $this->assertCount(12, $row->data[$this->revKey()]);
        $this->assertEquals(1000.0, $row->data[$this->revKey()][5]);
        $this->assertSame('Management accounts', $row->notes);
        $this->assertSame($this->scn->companyId, (int) $row->company_id);
    }

    public function test_saving_one_figure_for_the_whole_period(): void
    {
        $this->postJson($this->saveUrl(), ['mode' => 'annual', 'values' => [$this->revKey() => 12000, 'cos_manpower' => 3600]])->assertOk();

        $row = $this->row();
        $this->assertSame('annual', $row->mode);
        $this->assertEquals(12000.0, $row->data[$this->revKey()]);
        $this->assertEquals(3600.0, $row->data['cos_manpower']);
    }

    public function test_saving_again_updates_the_same_row_and_unknown_lines_are_dropped(): void
    {
        $this->postJson($this->saveUrl(), $this->monthlyPayload())->assertOk();
        $this->postJson($this->saveUrl(), ['mode' => 'annual', 'values' => ['cos_manpower' => 5, 'not_a_line' => 9]])->assertOk();

        $this->assertSame(1, PlanPriorIncomeStatement::where('plan_id', $this->plan->id)->count());
        $row = $this->row();
        $this->assertSame('annual', $row->mode);
        $this->assertArrayNotHasKey('not_a_line', $row->data);
        $this->assertArrayNotHasKey($this->revKey(), $row->data);
    }

    public function test_bad_input_is_refused(): void
    {
        $this->postJson($this->saveUrl(), ['mode' => 'weekly', 'values' => []])->assertStatus(422);
        $this->postJson($this->saveUrl(), ['mode' => 'monthly', 'values' => ['cos_manpower' => [1, 2, 3]]])->assertStatus(422);
        $this->postJson($this->saveUrl(), ['mode' => 'annual', 'values' => ['cos_manpower' => 'abc']])->assertStatus(422);
        $this->assertNull($this->row());
    }

    public function test_the_saved_figures_are_shown_back(): void
    {
        $this->postJson($this->saveUrl(), $this->monthlyPayload())->assertOk();

        $this->get($this->url())->assertInertia(fn (Assert $p) => $p
            ->where('saved.mode', 'monthly')
            ->where('saved.notes', 'Management accounts')
            ->has('saved.values.cos_manpower', 12)
        );
    }

    public function test_removing_clears_the_figures(): void
    {
        $this->postJson($this->saveUrl(), $this->monthlyPayload())->assertOk();
        $this->deleteJson($this->deleteUrl())->assertOk();

        $this->assertNull($this->row());
    }

    // ── Modified plans use the master's form ─────────────────────────

    public function test_a_modified_plan_opens_and_saves_the_masters_form(): void
    {
        $modified = $this->scn->plan(['parent' => $this->plan->id, 'stage' => 'q1']);

        $this->get($this->url($modified))->assertRedirect($this->url($this->plan));

        $this->postJson($this->saveUrl($modified), $this->monthlyPayload())->assertOk();
        $this->assertNotNull($this->row($this->plan), 'saved on the master');
        $this->assertNull($this->row($modified), 'never on the modified plan');
    }

    // ── Access ───────────────────────────────────────────────────────

    public function test_another_companys_user_cannot_read_or_change_it(): void
    {
        $this->postJson($this->saveUrl(), $this->monthlyPayload())->assertOk();

        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->get($this->url())->assertForbidden();
        $this->postJson($this->saveUrl(), ['mode' => 'annual', 'values' => ['cos_manpower' => 1]])->assertForbidden();
        $this->deleteJson($this->deleteUrl())->assertForbidden();
        $this->assertNotNull($this->row());
    }

    public function test_a_viewer_can_look_but_not_save(): void
    {
        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($viewer));

        $this->get($this->url())->assertOk();
        $this->postJson($this->saveUrl(), $this->monthlyPayload())->assertForbidden();
        $this->assertNull($this->row());
    }

    // ── Plan nav ─────────────────────────────────────────────────────

    public function test_the_nav_dot_follows_whether_it_is_saved(): void
    {
        $this->get($this->url())->assertInertia(fn (Assert $p) => $p->where('planNav.statuses.prior_income_statement.is_saved', false));

        $this->postJson($this->saveUrl(), $this->monthlyPayload())->assertOk();

        $this->get($this->url())->assertInertia(fn (Assert $p) => $p->where('planNav.statuses.prior_income_statement.is_saved', true));
    }

    // ── Comparison maths ─────────────────────────────────────────────

    private function compare(string $mode, array $data, array $pl, array $tree = []): array
    {
        return PriorComparisonBuilder::compute($mode, $data, $this->scn->companyId, $pl, $tree);
    }

    private function line(array $cmp, string $key): array
    {
        foreach ($cmp['rows'] as $r) {
            if ($r['key'] === $key) {
                return $r;
            }
        }
        $this->fail("row $key missing");
    }

    private function plPlan(): array
    {
        $m = fn ($v) => array_fill(0, 12, (float) $v);
        return [
            'other_rev_net' => $m(0), 'cos_manpower' => $m(400), 'cos_expenses' => $m(0), 'direct_customer' => $m(0),
            'sales_manpower' => $m(0), 'sales_expenses' => $m(0), 'admin_manpower' => $m(0), 'admin_expenses' => $m(100),
            'employee_bonus' => $m(0), 'depreciation' => $m(50), 'rou_amortization' => $m(0), 'lt_dividends' => $m(0),
            'total_interest' => $m(0), 'income_tax' => $m(0),
            'total_revenue' => $m(1200), 'gross_profit' => $m(800), 'ebitda' => $m(700), 'ebit' => $m(650), 'ebt' => $m(650), 'net_income' => $m(650),
        ];
    }

    public function test_change_is_plan_minus_last_year_and_percent_is_of_last_year(): void
    {
        $tree = [$this->si => ['monthly' => array_fill(0, 12, 1200.0)]];
        $cmp  = $this->compare('annual', [$this->revKey() => 12000, 'cos_manpower' => 3600], $this->plPlan(), $tree);

        $rev = $this->line($cmp, $this->revKey());
        $this->assertMoney(12000, $rev['prior']);
        $this->assertMoney(14400, $rev['plan']);
        $this->assertMoney(2400, $rev['change']);
        $this->assertEqualsWithDelta(20.0, $rev['change_pct'], 0.05);

        $cos = $this->line($cmp, 'cos_manpower');
        $this->assertMoney(3600, $cos['prior']);
        $this->assertMoney(4800, $cos['plan']);
        $this->assertMoney(1200, $cos['change']);
        $this->assertEqualsWithDelta(33.3, $cos['change_pct'], 0.05);
    }

    public function test_percent_is_empty_when_last_year_was_zero(): void
    {
        $cmp = $this->compare('annual', ['cos_manpower' => 0], $this->plPlan());

        $row = $this->line($cmp, 'admin_expenses');
        $this->assertMoney(0, $row['prior']);
        $this->assertMoney(1200, $row['plan']);
        $this->assertNull($row['change_pct']);
    }

    public function test_a_fall_shows_a_negative_change_and_percent(): void
    {
        $cmp = $this->compare('annual', ['cos_manpower' => 6000], $this->plPlan());

        $row = $this->line($cmp, 'cos_manpower');
        $this->assertMoney(-1200, $row['change']);
        $this->assertEqualsWithDelta(-20.0, $row['change_pct'], 0.05);
    }

    public function test_subtotals_of_last_year_follow_the_pl_formulas(): void
    {
        $cmp = $this->compare('annual', [
            $this->revKey() => 10000, 'cos_manpower' => 3000, 'admin_expenses' => 1000, 'depreciation' => 500,
            'other_income' => 200, 'finance_costs' => 100, 'income_tax' => 150,
        ], $this->plPlan());

        $this->assertMoney(10000, $this->line($cmp, 'total_revenue')['prior']);
        $this->assertMoney(7000, $this->line($cmp, 'gross_profit')['prior']);
        $this->assertMoney(6000, $this->line($cmp, 'ebitda')['prior']);
        $this->assertMoney(5500, $this->line($cmp, 'ebit')['prior']);
        $this->assertMoney(5600, $this->line($cmp, 'ebt')['prior']);
        $this->assertMoney(5450, $this->line($cmp, 'net_income')['prior']);
        // the plan side is taken straight from the plan P&L (12 x 650)
        $this->assertMoney(7800, $this->line($cmp, 'net_income')['plan']);
    }

    public function test_monthly_mode_lines_up_each_plan_month_with_the_same_month_of_last_year(): void
    {
        $cos = [100, 200, 300, 400, 500, 600, 700, 800, 900, 1000, 1100, 1200];
        $cmp = $this->compare('monthly', ['cos_manpower' => $cos], $this->plPlan());

        $row = $this->line($cmp, 'cos_manpower');
        $this->assertMonths($cos, $row['prior_monthly'], 'last year');
        $this->assertMonths(array_fill(0, 12, 400), $row['plan_monthly'], 'plan');
        $this->assertMonths(array_map(fn ($c) => 400 - $c, $cos), $row['change_monthly'], 'change');
        $this->assertEqualsWithDelta(300.0, $row['change_pct_monthly'][0], 0.05);   // (400-100)/100
        $this->assertMoney(7800, $row['prior']);
        $this->assertMoney(4800, $row['plan']);
    }

    public function test_whole_period_mode_has_no_monthly_figures(): void
    {
        $cmp = $this->compare('annual', ['cos_manpower' => 3600], $this->plPlan());

        $this->assertArrayNotHasKey('prior_monthly', $this->line($cmp, 'cos_manpower'));
        $this->assertSame('annual', $cmp['mode']);
    }

    public function test_nothing_is_built_when_the_form_was_not_filled(): void
    {
        $this->assertNull(PriorComparisonBuilder::build($this->plan->id, $this->scn->companyId, $this->plPlan(), []));
    }

    public function test_financial_results_receives_the_comparison_only_when_saved(): void
    {
        $this->scn->openingBalance($this->plan, ['cash' => 1000, 'equity' => 1000]);
        $url = route('company.plans.results', [$this->scn->companyId, $this->plan->id]);

        $this->get($url)->assertInertia(fn (Assert $p) => $p->where('priorComparison', null));

        $this->postJson($this->saveUrl(), $this->monthlyPayload())->assertOk();

        $this->get($url)->assertInertia(fn (Assert $p) => $p
            ->where('priorComparison.mode', 'monthly')
            ->has('priorComparison.rows')
        );
    }

    public function test_a_modified_plan_compares_against_the_masters_figures(): void
    {
        $this->scn->openingBalance($this->plan, ['cash' => 1000, 'equity' => 1000]);
        $this->postJson($this->saveUrl(), $this->monthlyPayload())->assertOk();
        $modified = $this->scn->plan(['parent' => $this->plan->id, 'stage' => 'q1']);

        $this->get(route('company.plans.results', [$this->scn->companyId, $modified->id]))
            ->assertInertia(fn (Assert $p) => $p->where('priorComparison.mode', 'monthly'));
    }
}
