<?php

namespace Tests\Zavero\Phase5;

// ══════════════════════════════════════════════════════════════════
//  AllocationApiTest  (Business Unit expense allocation)
//
//  A shared expense (say Rent, actual 10,000 in January) can be split
//  between Business Units by percentage. The Enter Actuals screen's
//  allocation window uses four addresses:
//
//    overview  - every expense row x month, with how much is allocated
//    cell      - one row in one month, with each unit's share
//    save      - store the shares (must total 100%)
//    reset     - remove the shares of one cell
//
//  Checked:
//    - amounts are percentage x the ACTUAL typed for that row and month
//    - saving again updates, never duplicates
//    - totals other than 100, shares outside 0..100 are refused
//    - only this company's own units, each named once (finding F16: a unit
//      of another company used to be skipped silently while the screen
//      still said "saved")
//    - a bad or missing month is refused, not a crash
//    - the recalculation job re-prices the shares when actuals change
//    - other companies and viewers
// ══════════════════════════════════════════════════════════════════

use App\Jobs\RecalculateAllocationsJob;
use App\Models\FinancialAnnualPlan;
use App\Models\User;
use App\Services\PlanAllocationService;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class AllocationApiTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $plan;
    private int $row;
    private int $advisory;
    private int $training;

    protected function setUp(): void
    {
        parent::setUp();

        $si = $this->scn->serviceItem('Audit');
        DB::table('service_items')->where('id', $si)->update(['business_unit_name' => 'Advisory']);
        DB::table('manpower_departments')->insert([
            'company_id' => $this->scn->companyId, 'department_name' => 'Course Dept', 'cost_center' => 'cost_of_service',
            'business_unit_name' => 'Training', 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->plan = $this->scn->plan(['tax' => 0]);

        $cat = $this->scn->expenseCategory('Premises', 'admin_general');
        $item = $this->scn->expenseItem($cat, 'Rent');
        $this->row = $this->expenseRow($this->plan, $cat, $item);
        $this->actual($this->plan, $this->row, 1, 10000);

        $this->actingAs(User::findOrFail($this->scn->userId));

        // the units are created the first time they are asked for
        $units = app(PlanAllocationService::class)->businessUnitsForCompany(\App\Models\Company::find($this->scn->companyId));
        $this->advisory = (int) $units->firstWhere('name', 'Advisory')->id;
        $this->training = (int) $units->firstWhere('name', 'Training')->id;
    }

    // ── helpers ──────────────────────────────────────────────────────

    private function expenseRow(FinancialAnnualPlan $plan, int $cat, int $item, ?PlanScenario $in = null): int
    {
        return DB::table('plan_expense_rows')->insertGetId([
            'plan_id' => $plan->id, 'company_id' => ($in ?? $this->scn)->companyId, 'tab_type' => 'fixed_recurring',
            'expense_category_id' => $cat, 'expense_item_id' => $item, 'amount' => 10000, 'row_order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The "actual expense" the user typed in Enter Actuals for one row and month. */
    private function actual(FinancialAnnualPlan $plan, int $row, int $month, float $value): void
    {
        DB::table('plan_actuals')->insert([
            'plan_id' => $plan->id, 'customer_id' => null, 'service_item_id' => null, 'is_new_customer' => 0,
            'new_customer_slot' => 20, 'new_customer_name' => 'exp_' . $row, 'month' => $month,
            'quantity' => 0, 'value' => $value, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function url(string $name, array $extra = [], ?FinancialAnnualPlan $plan = null, ?PlanScenario $as = null): string
    {
        return route("api.company.plans.allocations.$name", array_merge([($as ?? $this->scn)->companyId, ($plan ?? $this->plan)->id], $extra));
    }

    private function shares(float|string $advisory, float|string $training): array
    {
        return [
            ['business_unit_id' => $this->advisory, 'percentage' => $advisory],
            ['business_unit_id' => $this->training, 'percentage' => $training],
        ];
    }

    private function save(array $allocations, string $month = '2026-01-01', ?int $row = null)
    {
        return $this->postJson($this->url('save', [$row ?? $this->row]), ['month' => $month, 'allocations' => $allocations]);
    }

    private function saved(string $month = '2026-01-01'): \Illuminate\Support\Collection
    {
        return DB::table('plan_allocations')->where('plan_id', $this->plan->id)->where('financial_row_id', $this->row)
            ->whereDate('month', $month)->get()->keyBy('business_unit_id');
    }

    // ── Reading ──────────────────────────────────────────────────────

    public function test_the_overview_lists_units_months_and_rows_with_nothing_allocated_yet(): void
    {
        $res = $this->getJson($this->url('overview'))->assertOk();

        $this->assertSame(['Advisory', 'Training'], array_column($res->json('business_units'), 'name'));
        $this->assertCount(12, $res->json('months'));
        $this->assertSame('Jan 2026', $res->json('months.0.label'));

        $row = $res->json('rows.0');
        $this->assertSame($this->row, $row['id']);
        $this->assertSame('Rent', $row['label']);
        $this->assertEquals(10000.0, $row['months'][0]['actual_value']);
        $this->assertSame('none', $row['months'][0]['status']);
        $this->assertEquals(0.0, $row['months'][1]['actual_value']);
    }

    public function test_a_cell_shows_each_units_share_of_the_actual(): void
    {
        $this->save($this->shares(60, 40))->assertOk();

        $res = $this->getJson($this->url('cell', [$this->row]) . '?month=2026-01-01')->assertOk();

        $this->assertEquals(10000.0, $res->json('actual_value'));
        $byName = collect($res->json('allocations'))->keyBy('business_unit_name');
        $this->assertEquals(60.0, $byName['Advisory']['percentage']);
        $this->assertEquals(6000.0, $byName['Advisory']['amount']);
        $this->assertEquals(40.0, $byName['Training']['percentage']);
        $this->assertEquals(4000.0, $byName['Training']['amount']);
    }

    public function test_a_cell_with_nothing_saved_shows_zero_shares(): void
    {
        $res = $this->getJson($this->url('cell', [$this->row]) . '?month=2026-01-01')->assertOk();

        foreach ($res->json('allocations') as $a) {
            $this->assertEquals(0.0, $a['percentage']);
            $this->assertEquals(0.0, $a['amount']);
        }
    }

    public function test_a_missing_or_bad_month_is_refused_not_a_crash(): void
    {
        $this->getJson($this->url('cell', [$this->row]))->assertStatus(422);
        $this->getJson($this->url('cell', [$this->row]) . '?month=not-a-date')->assertStatus(422);
    }

    // ── Saving ───────────────────────────────────────────────────────

    public function test_shares_are_saved_as_amounts_of_the_actual(): void
    {
        $this->save($this->shares(60, 40))->assertOk()->assertJson(['message' => 'Allocation saved successfully.']);

        $rows = $this->saved();
        $this->assertCount(2, $rows);
        $this->assertEquals(6000.0, (float) $rows[$this->advisory]->amount);
        $this->assertEquals(4000.0, (float) $rows[$this->training]->amount);
        $this->assertEquals(10000.0, (float) $rows[$this->advisory]->actual_value_snapshot);
        $this->assertSame($this->scn->companyId, (int) $rows[$this->advisory]->company_id);
        $this->assertSame($this->scn->userId, (int) $rows[$this->advisory]->created_by);
    }

    public function test_a_fully_allocated_cell_is_reported_as_full_and_a_partial_one_is_not(): void
    {
        $this->save($this->shares(60, 40))->assertOk();
        $this->assertSame('full', $this->getJson($this->url('overview'))->json('rows.0.months.0.status'));
        $this->assertEquals(100.0, $this->getJson($this->url('overview'))->json('rows.0.months.0.percentage'));

        // a cell saved with only one unit at 100% is full too
        $this->save([['business_unit_id' => $this->advisory, 'percentage' => 100]], '2026-02-01')->assertOk();
        $this->assertSame('full', $this->getJson($this->url('overview'))->json('rows.0.months.1.status'));
    }

    public function test_saving_again_updates_the_same_rows(): void
    {
        $this->save($this->shares(60, 40))->assertOk();
        $this->save($this->shares(25, 75))->assertOk();

        $rows = $this->saved();
        $this->assertCount(2, $rows, 'never duplicated');
        $this->assertEquals(25.0, (float) $rows[$this->advisory]->percentage);
        $this->assertEquals(7500.0, (float) $rows[$this->training]->amount);
    }

    public function test_each_month_is_its_own_cell(): void
    {
        $this->actual($this->plan, $this->row, 2, 2000);
        $this->save($this->shares(60, 40), '2026-01-01')->assertOk();
        $this->save($this->shares(50, 50), '2026-02-15')->assertOk();   // any day in the month

        $this->assertEquals(6000.0, (float) $this->saved('2026-01-01')[$this->advisory]->amount);
        $this->assertEquals(1000.0, (float) $this->saved('2026-02-01')[$this->advisory]->amount);
    }

    public function test_a_total_other_than_100_is_refused_and_nothing_is_saved(): void
    {
        $this->save($this->shares(60, 30))->assertStatus(422)->assertJson(['message' => 'Allocation percentages must total 100%.']);
        $this->save($this->shares(70, 40))->assertStatus(422);
        $this->assertCount(0, $this->saved());
    }

    public function test_shares_outside_zero_to_hundred_are_refused(): void
    {
        $this->save($this->shares(150, -50))->assertStatus(422);
        $this->save($this->shares(101, -1))->assertStatus(422);
        $this->save($this->shares(50, 'half'))->assertStatus(422);
        $this->assertCount(0, $this->saved());
    }

    public function test_a_missing_list_or_month_is_refused(): void
    {
        $this->postJson($this->url('save', [$this->row]), ['month' => '2026-01-01'])->assertStatus(422);
        $this->postJson($this->url('save', [$this->row]), ['month' => '2026-01-01', 'allocations' => []])->assertStatus(422);
        $this->postJson($this->url('save', [$this->row]), ['allocations' => $this->shares(50, 50)])->assertStatus(422);
        $this->postJson($this->url('save', [$this->row]), ['month' => 'soon', 'allocations' => $this->shares(50, 50)])->assertStatus(422);
        $this->assertCount(0, $this->saved());
    }

    public function test_a_unit_that_does_not_exist_is_refused(): void
    {
        $this->save([['business_unit_id' => 999999, 'percentage' => 100]])->assertStatus(422);
        $this->assertCount(0, $this->saved());
    }

    public function test_another_companys_unit_is_refused_instead_of_being_skipped(): void
    {
        // F16: "Advisory 40% + a foreign unit 60%" used to answer "saved" while storing only the 40%.
        $other = new PlanScenario();
        $foreign = DB::table('business_units')->insertGetId([
            'company_id' => $other->companyId, 'name' => 'Secret', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->save([
            ['business_unit_id' => $this->advisory, 'percentage' => 40],
            ['business_unit_id' => $foreign, 'percentage' => 60],
        ])->assertStatus(422);
        $this->save([['business_unit_id' => $foreign, 'percentage' => 100]])->assertStatus(422);

        $this->assertCount(0, $this->saved());
        $this->assertSame(0, DB::table('plan_allocations')->where('business_unit_id', $foreign)->count());
    }

    public function test_a_unit_named_twice_is_refused(): void
    {
        $this->save([
            ['business_unit_id' => $this->advisory, 'percentage' => 50],
            ['business_unit_id' => $this->advisory, 'percentage' => 50],
        ])->assertStatus(422);
        $this->assertCount(0, $this->saved());
    }

    public function test_a_row_of_another_plan_is_not_found(): void
    {
        $other = new PlanScenario();
        $otherPlan = $other->plan();
        $cat = $other->expenseCategory('X', 'admin_general');
        $foreignRow = $this->expenseRow($otherPlan, $cat, $other->expenseItem($cat, 'Y'), $other);

        $this->save($this->shares(50, 50), '2026-01-01', $foreignRow)->assertNotFound();
        $this->getJson($this->url('cell', [$foreignRow]) . '?month=2026-01-01')->assertNotFound();
        $this->deleteJson($this->url('reset', [$foreignRow]), ['month' => '2026-01-01'])->assertNotFound();
    }

    // ── Reset ────────────────────────────────────────────────────────

    public function test_reset_removes_one_cell_only(): void
    {
        $this->actual($this->plan, $this->row, 2, 2000);
        $this->save($this->shares(60, 40), '2026-01-01')->assertOk();
        $this->save($this->shares(60, 40), '2026-02-01')->assertOk();

        $this->deleteJson($this->url('reset', [$this->row]), ['month' => '2026-01-01'])
            ->assertOk()->assertJson(['message' => 'Allocation reset successfully.']);

        $this->assertCount(0, $this->saved('2026-01-01'));
        $this->assertCount(2, $this->saved('2026-02-01'));
    }

    public function test_reset_needs_a_month(): void
    {
        $this->save($this->shares(60, 40))->assertOk();
        $this->deleteJson($this->url('reset', [$this->row]), [])->assertStatus(422);
        $this->assertCount(2, $this->saved());
    }

    // ── Recalculation ────────────────────────────────────────────────

    public function test_the_job_re_prices_the_shares_when_the_actual_changes(): void
    {
        $this->save($this->shares(60, 40))->assertOk();
        DB::table('plan_actuals')->where('plan_id', $this->plan->id)->where('new_customer_name', 'exp_' . $this->row)->update(['value' => 20000]);

        (new RecalculateAllocationsJob($this->plan->id))->handle(app(PlanAllocationService::class));

        $rows = $this->saved();
        $this->assertEquals(12000.0, (float) $rows[$this->advisory]->amount);
        $this->assertEquals(8000.0, (float) $rows[$this->training]->amount);
        $this->assertEquals(20000.0, (float) $rows[$this->advisory]->actual_value_snapshot);
        $this->assertEquals(60.0, (float) $rows[$this->advisory]->percentage, 'the percentages themselves never change');
    }

    public function test_the_job_ignores_a_plan_that_no_longer_exists(): void
    {
        (new RecalculateAllocationsJob(99999999))->handle(app(PlanAllocationService::class));
        $this->assertTrue(true);
    }

    // ── Who may use it ───────────────────────────────────────────────

    public function test_another_companys_user_is_refused_everywhere(): void
    {
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->getJson($this->url('overview'))->assertForbidden();
        $this->getJson($this->url('cell', [$this->row]) . '?month=2026-01-01')->assertForbidden();
        $this->save($this->shares(60, 40))->assertForbidden();
        $this->deleteJson($this->url('reset', [$this->row]), ['month' => '2026-01-01'])->assertForbidden();

        // through their own company address the plan is not theirs
        $this->getJson($this->url('overview', [], $this->plan, $other))->assertNotFound();
        $this->assertCount(0, $this->saved());
    }

    public function test_a_viewer_can_look_but_not_save_or_reset(): void
    {
        $this->save($this->shares(60, 40))->assertOk();

        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($viewer));

        $this->getJson($this->url('overview'))->assertOk();
        $this->getJson($this->url('cell', [$this->row]) . '?month=2026-01-01')->assertOk();
        $this->save($this->shares(10, 90))->assertForbidden();
        $this->deleteJson($this->url('reset', [$this->row]), ['month' => '2026-01-01'])->assertForbidden();

        $this->assertEquals(60.0, (float) $this->saved()[$this->advisory]->percentage);
    }
}
