<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  ProjectsTest  (Projects & Tasks module)
//
//  Covers projects, tasks (order, assignees, dependencies), time logs,
//  external expenses with receipts, user cost rates, and the cost maths:
//    internal cost = hours x the person's hourly rate (or daily rate / 8)
//    total cost    = internal cost + external expenses
//  Plus the rule that one company can never read or change another
//  company's projects, even by mixing ids in the address.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class ProjectsTest extends ZaveroTestCase
{
    private array $receiptDirs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    protected function tearDown(): void
    {
        foreach ($this->receiptDirs as $dir) {
            Storage::disk('local')->deleteDirectory($dir);
        }
        parent::tearDown();
    }

    private function url(string $name, array $extra = [], ?int $company = null): string
    {
        return route("company.projects.$name", array_merge([$company ?? $this->scn->companyId], $extra));
    }

    private function newUser(string $role = 'manager', ?int $company = null, bool $active = true): int
    {
        return DB::table('users')->insertGetId([
            'company_id' => $company ?? $this->scn->companyId, 'is_super_admin' => 0, 'role' => $role, 'is_active' => $active ? 1 : 0,
            'name' => ucfirst($role) . ' ' . uniqid(), 'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'),
            'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function project(array $o = [], ?int $company = null): int
    {
        return DB::table('projects')->insertGetId($o + [
            'company_id' => $company ?? $this->scn->companyId, 'created_by' => $this->scn->userId, 'name' => 'Project ' . uniqid(),
            'status' => 'in_progress', 'currency' => 'USD', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function task(int $project, array $o = []): int
    {
        return DB::table('project_tasks')->insertGetId($o + [
            'project_id' => $project, 'created_by' => $this->scn->userId, 'name' => 'Task ' . uniqid(), 'status' => 'not_started',
            'priority' => 'medium', 'order' => 1, 'progress_pct' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function log(int $task, int $user, float $hours, string $date = '2026-03-10'): int
    {
        return DB::table('project_task_logs')->insertGetId([
            'project_task_id' => $task, 'user_id' => $user, 'log_date' => $date, 'hours' => $hours, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function expense(int $project, float $amount, string $cat = 'travel'): int
    {
        return DB::table('project_expenses')->insertGetId([
            'project_id' => $project, 'created_by' => $this->scn->userId, 'category' => $cat, 'description' => 'Cost',
            'amount' => $amount, 'expense_date' => '2026-03-10', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function rate(int $user, ?float $hourly, ?float $daily = null, ?int $company = null): void
    {
        DB::table('user_cost_rates')->insert([
            'user_id' => $user, 'company_id' => $company ?? $this->scn->companyId, 'hourly_rate' => $hourly, 'daily_rate' => $daily,
            'currency' => 'USD', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function valid(array $o = []): array
    {
        return $o + ['name' => 'Alpha rollout', 'status' => 'not_started'];
    }

    private function validTask(array $o = []): array
    {
        return $o + ['name' => 'Design', 'priority' => 'high', 'status' => 'not_started'];
    }

    // ── Index ─────────────────────────────────────────────────────

    public function test_the_list_shows_this_companys_projects_with_task_counts_and_costs(): void
    {
        $other = new PlanScenario();
        $p     = $this->project(['name' => 'Mine']);
        $this->task($p, ['status' => 'completed']);
        $this->task($p, ['status' => 'completed']);
        $this->task($p, ['status' => 'in_progress']);
        $this->expense($p, 100);
        $this->expense($p, 50.5);
        $this->project(['name' => 'Theirs'], $other->companyId);

        $props = $this->withoutVite()->get($this->url('index'))->assertOk()->viewData('page')['props'];
        $list  = json_decode(json_encode($props['projects']), true);
        $this->assertCount(1, $list);
        $this->assertSame('Mine', $list[0]['name']);
        $this->assertSame(3, $list[0]['task_total']);
        $this->assertSame(2, $list[0]['task_done']);
        $this->assertEqualsWithDelta(150.5, $list[0]['total_cost'], 0.001);
    }

    public function test_the_list_offers_only_active_colleagues_of_this_company_and_their_rates(): void
    {
        $other  = new PlanScenario();
        $active = $this->newUser();
        $this->newUser('manager', null, false);
        $this->newUser('manager', $other->companyId);
        $this->rate($active, 40);

        $props = $this->withoutVite()->get($this->url('index'))->assertOk()->viewData('page')['props'];
        $ids   = array_column(json_decode(json_encode($props['companyUsers']), true), 'id');
        $this->assertContains($active, $ids);
        $this->assertContains($this->scn->userId, $ids);
        $this->assertCount(2, $ids, 'the inactive user and the other company\'s user are not offered');
        $this->assertArrayHasKey((string) $active, json_decode(json_encode($props['costRates']), true));
    }

    // ── Create / change / delete a project ────────────────────────

    public function test_a_project_can_be_created_for_this_company(): void
    {
        $id = $this->postJson($this->url('store'), $this->valid(['phase' => 'Design', 'start_date' => '2026-01-01', 'end_date' => '2026-06-30', 'currency' => 'EGP']))
            ->assertOk()->assertJson(['success' => true])->json('id');
        $row = DB::table('projects')->find($id);
        $this->assertSame($this->scn->companyId, (int) $row->company_id);
        $this->assertSame($this->scn->userId, (int) $row->created_by);
        $this->assertSame('Alpha rollout', $row->name);
        $this->assertSame('EGP', $row->currency);
    }

    public function test_project_rules(): void
    {
        $this->postJson($this->url('store'), $this->valid(['name' => '']))->assertStatus(422);
        $this->postJson($this->url('store'), $this->valid(['status' => 'banana']))->assertStatus(422);
        $this->postJson($this->url('store'), $this->valid(['start_date' => 'someday']))->assertStatus(422);
        $this->postJson($this->url('store'), ['name' => 'No status'])->assertStatus(422);
        $this->assertSame(0, DB::table('projects')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_a_project_can_be_updated_and_deleted_with_its_work(): void
    {
        $p = $this->project(['name' => 'Old']);
        $t = $this->task($p);
        $this->putJson($this->url('update', [$p]), $this->valid(['name' => 'New', 'status' => 'completed']))->assertOk();
        $this->assertSame('New', DB::table('projects')->where('id', $p)->value('name'));
        $this->putJson($this->url('update', [$p]), $this->valid(['status' => 'banana']))->assertStatus(422);

        $this->deleteJson($this->url('destroy', [$p]))->assertOk();
        $this->assertFalse(DB::table('projects')->where('id', $p)->exists());
        $this->assertFalse(DB::table('project_tasks')->where('id', $t)->exists(), 'its tasks go with it');
    }

    // ── Show and cost maths ───────────────────────────────────────

    public function test_the_project_page_shows_tasks_logs_expenses_and_the_cost_maths(): void
    {
        $p  = $this->project(['name' => 'Costed']);
        $t1 = $this->task($p, ['name' => 'First', 'order' => 1]);
        $t2 = $this->task($p, ['name' => 'Second', 'order' => 2]);
        $hourly = $this->newUser();   // 50 / hour           → 10h = 500
        $daily  = $this->newUser();   // 800 / day = 100 / h → 4h  = 400
        $none   = $this->newUser();   // no rate             → 5h  = 0
        $this->rate($hourly, 50);
        $this->rate($daily, null, 800);
        $this->log($t1, $hourly, 10);
        $this->log($t1, $daily, 4);
        $this->log($t2, $none, 5);
        $this->expense($p, 250, 'travel');

        $page = $this->withoutVite()->get($this->url('show', [$p]))->assertOk()->viewData('page')['props'];
        $proj = json_decode(json_encode($page['project']), true);
        $this->assertSame('Costed', $proj['name']);
        $this->assertSame(['First', 'Second'], array_column($proj['tasks'], 'name'));
        $this->assertEqualsWithDelta(14.0, $proj['tasks'][0]['total_hours'], 0.001);
        $this->assertCount(2, $proj['tasks'][0]['logs']);
        $this->assertEqualsWithDelta(250.0, $proj['total_external_cost'], 0.001);
        $this->assertEqualsWithDelta(900.0, $proj['total_internal_cost'], 0.001, '10h x 50 + 4h x (800/8) + 5h x no rate');
        $this->assertEqualsWithDelta(1150.0, $proj['total_project_cost'], 0.001);
    }

    public function test_an_hourly_rate_wins_over_a_daily_rate_and_other_companies_rates_are_ignored(): void
    {
        $p = $this->project();
        $t = $this->task($p);
        $u = $this->newUser();
        $this->rate($u, 20, 800);
        $other = new PlanScenario();
        $this->rate($u, 1000, null, $other->companyId);   // same person, rate set by a different company
        $this->log($t, $u, 3);
        $proj = $this->getJson($this->url('refresh', [$p]))->assertOk()->json();
        $this->assertEqualsWithDelta(60.0, $proj['total_internal_cost'], 0.001);
    }

    public function test_an_expense_shows_its_readable_category_or_the_custom_one(): void
    {
        $p = $this->project();
        $this->postJson($this->url('store-expense', [$p]), ['category' => 'saas_subscription', 'description' => 'Tool', 'amount' => 10, 'expense_date' => '2026-03-01']);
        $this->postJson($this->url('store-expense', [$p]), ['category' => 'other', 'custom_category' => 'Gifts', 'description' => 'Box', 'amount' => 5, 'expense_date' => '2026-03-02']);
        $labels = array_column($this->getJson($this->url('refresh', [$p]))->json('expenses'), 'display_category');
        $this->assertContains('Gifts', $labels);
        $this->assertCount(2, $labels);
        $this->assertNotContains('saas_subscription', $labels, 'the raw code is not shown');
    }

    public function test_a_missing_project_is_not_found(): void
    {
        $this->get($this->url('show', [999999]))->assertNotFound();
        $this->getJson($this->url('refresh', [999999]))->assertNotFound();
    }

    // ── Tasks ─────────────────────────────────────────────────────

    public function test_a_task_is_added_at_the_end_with_its_assignees(): void
    {
        $p = $this->project();
        $a = $this->newUser();
        $b = $this->newUser();
        $first  = $this->postJson($this->url('store-task', [$p]), $this->validTask(['assignee_ids' => [$a, $b], 'estimated_days' => 3, 'due_date' => '2026-05-01']))->assertOk()->json('id');
        $second = $this->postJson($this->url('store-task', [$p]), $this->validTask(['name' => 'Build']))->assertOk()->json('id');

        $row = DB::table('project_tasks')->find($first);
        $this->assertSame(1, (int) $row->order);
        $this->assertSame(0, (int) $row->progress_pct);
        $this->assertSame(3, (int) $row->estimated_days);
        $this->assertSame(2, (int) DB::table('project_tasks')->find($second)->order);
        $this->assertEqualsCanonicalizing([$a, $b], DB::table('project_task_assignees')->where('project_task_id', $first)->pluck('user_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_task_rules(): void
    {
        $p = $this->project();
        $this->postJson($this->url('store-task', [$p]), $this->validTask(['name' => '']))->assertStatus(422);
        $this->postJson($this->url('store-task', [$p]), $this->validTask(['priority' => 'urgent']))->assertStatus(422);
        $this->postJson($this->url('store-task', [$p]), $this->validTask(['status' => 'done']))->assertStatus(422);
        $this->postJson($this->url('store-task', [$p]), $this->validTask(['estimated_days' => 0]))->assertStatus(422);
        $this->postJson($this->url('store-task', [$p]), $this->validTask(['assignee_ids' => [999999]]))->assertStatus(422);
        $this->assertSame(0, DB::table('project_tasks')->where('project_id', $p)->count());
    }

    public function test_a_task_can_depend_only_on_a_task_of_the_same_project(): void
    {
        $p     = $this->project();
        $mine  = $this->task($p);
        $other = $this->task($this->project());
        $this->postJson($this->url('store-task', [$p]), $this->validTask(['depends_on_task_id' => $mine]))->assertOk();
        $this->postJson($this->url('store-task', [$p]), $this->validTask(['depends_on_task_id' => $other]))->assertStatus(422);
        $this->putJson($this->url('update-task', [$p, $mine]), $this->validTask(['depends_on_task_id' => $mine]))->assertStatus(422);
    }

    public function test_only_people_of_this_company_can_be_assigned(): void
    {
        $p     = $this->project();
        $other = new PlanScenario();
        $this->postJson($this->url('store-task', [$p]), $this->validTask(['assignee_ids' => [$other->userId]]))->assertStatus(422);
        $this->assertSame(0, DB::table('project_task_assignees')->count());
    }

    public function test_a_task_can_be_updated_and_its_assignees_replaced(): void
    {
        $p = $this->project();
        $t = $this->task($p, ['name' => 'Old']);
        $a = $this->newUser();
        $b = $this->newUser();
        $this->putJson($this->url('update-task', [$p, $t]), $this->validTask(['name' => 'New', 'status' => 'in_progress', 'progress_pct' => 40, 'assignee_ids' => [$a]]))->assertOk();
        $this->putJson($this->url('update-task', [$p, $t]), $this->validTask(['name' => 'New', 'status' => 'in_progress', 'progress_pct' => 40, 'assignee_ids' => [$b]]))->assertOk();
        $row = DB::table('project_tasks')->find($t);
        $this->assertSame('New', $row->name);
        $this->assertSame(40, (int) $row->progress_pct);
        $this->assertSame([$b], DB::table('project_task_assignees')->where('project_task_id', $t)->pluck('user_id')->map(fn ($v) => (int) $v)->all());

        $this->putJson($this->url('update-task', [$p, $t]), $this->validTask(['progress_pct' => 101]))->assertStatus(422);
    }

    public function test_a_task_can_be_deleted_and_reordered(): void
    {
        $p  = $this->project();
        $t1 = $this->task($p, ['order' => 1]);
        $t2 = $this->task($p, ['order' => 2]);
        $t3 = $this->task($p, ['order' => 3]);
        $this->postJson($this->url('reorder-tasks', [$p]), ['order' => [$t3, $t1, $t2]])->assertOk();
        $this->assertSame([$t3, $t1, $t2], DB::table('project_tasks')->where('project_id', $p)->orderBy('order')->pluck('id')->map(fn ($v) => (int) $v)->all());

        $this->deleteJson($this->url('destroy-task', [$p, $t1]))->assertOk();
        $this->assertFalse(DB::table('project_tasks')->where('id', $t1)->exists());
        $this->postJson($this->url('reorder-tasks', [$p]), [])->assertStatus(422);
    }

    // ── Time logs ─────────────────────────────────────────────────

    public function test_time_is_logged_against_the_person_and_can_move_the_progress(): void
    {
        $p = $this->project();
        $t = $this->task($p);
        $id = $this->postJson($this->url('store-log', [$p, $t]), ['log_date' => '2026-03-10', 'hours' => 2.5, 'notes' => 'Worked', 'progress_pct' => 60])->assertOk()->json('id');
        $row = DB::table('project_task_logs')->find($id);
        $this->assertSame($this->scn->userId, (int) $row->user_id);
        $this->assertEqualsWithDelta(2.5, (float) $row->hours, 0.001);
        $this->assertSame(60, (int) DB::table('project_tasks')->find($t)->progress_pct);

        $this->postJson($this->url('store-log', [$p, $t]), ['log_date' => '2026-03-11', 'hours' => 1]);
        $this->assertSame(60, (int) DB::table('project_tasks')->find($t)->progress_pct, 'a log without progress leaves it alone');
    }

    public function test_log_rules_and_deleting_a_log(): void
    {
        $p = $this->project();
        $t = $this->task($p);
        $this->postJson($this->url('store-log', [$p, $t]), ['log_date' => '2026-03-10', 'hours' => 0.1])->assertStatus(422);
        $this->postJson($this->url('store-log', [$p, $t]), ['log_date' => '2026-03-10', 'hours' => 25])->assertStatus(422);
        $this->postJson($this->url('store-log', [$p, $t]), ['hours' => 1])->assertStatus(422);
        $this->postJson($this->url('store-log', [$p, $t]), ['log_date' => '2026-03-10', 'hours' => 1, 'progress_pct' => 150])->assertStatus(422);
        $this->assertSame(0, DB::table('project_task_logs')->count());

        $log = $this->log($t, $this->scn->userId, 2);
        $this->deleteJson($this->url('destroy-log', [$p, $t, $log]))->assertOk();
        $this->assertFalse(DB::table('project_task_logs')->where('id', $log)->exists());
    }

    // ── Expenses and receipts ─────────────────────────────────────

    public function test_an_expense_is_saved_and_rules_are_enforced(): void
    {
        $p  = $this->project();
        $id = $this->postJson($this->url('store-expense', [$p]), ['category' => 'travel', 'description' => 'Flights', 'amount' => 1234.56, 'expense_date' => '2026-03-01'])->assertOk()->json('id');
        $row = DB::table('project_expenses')->find($id);
        $this->assertEqualsWithDelta(1234.56, (float) $row->amount, 0.001);
        $this->assertSame($this->scn->userId, (int) $row->created_by);

        $base = ['category' => 'travel', 'description' => 'x', 'amount' => 1, 'expense_date' => '2026-03-01'];
        $this->postJson($this->url('store-expense', [$p]), ['category' => 'yacht'] + $base)->assertStatus(422);
        $this->postJson($this->url('store-expense', [$p]), ['amount' => -1] + $base)->assertStatus(422);
        $this->postJson($this->url('store-expense', [$p]), ['description' => ''] + $base)->assertStatus(422);
        $this->postJson($this->url('store-expense', [$p]), ['expense_date' => 'soon'] + $base)->assertStatus(422);
        $this->postJson($this->url('store-expense', [$p]), ['receipt' => UploadedFile::fake()->create('bad.exe', 10)] + $base)->assertStatus(422);
        $this->assertSame(1, DB::table('project_expenses')->where('project_id', $p)->count());
    }

    public function test_a_receipt_is_stored_privately_and_removed_with_the_expense(): void
    {
        $p = $this->project();
        $this->receiptDirs[] = "project-receipts/$p";
        $id = $this->postJson($this->url('store-expense', [$p]), [
            'category' => 'travel', 'description' => 'Taxi', 'amount' => 20, 'expense_date' => '2026-03-01',
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf'),
        ])->assertOk()->json('id');
        $path = DB::table('project_expenses')->where('id', $id)->value('receipt_path');
        $this->assertStringStartsWith("project-receipts/$p/", $path);
        $this->assertTrue(Storage::disk('local')->exists($path));

        $this->deleteJson($this->url('destroy-expense', [$p, $id]))->assertOk();
        $this->assertFalse(DB::table('project_expenses')->where('id', $id)->exists());
        $this->assertFalse(Storage::disk('local')->exists($path));
    }

    // ── Cost rates ────────────────────────────────────────────────

    public function test_cost_rates_are_saved_updated_and_defaulted(): void
    {
        $u = $this->newUser();
        $this->postJson($this->url('cost-rates'), ['rates' => [['user_id' => $u, 'hourly_rate' => 45]]])->assertOk();
        $row = DB::table('user_cost_rates')->where('user_id', $u)->where('company_id', $this->scn->companyId)->first();
        $this->assertEqualsWithDelta(45.0, (float) $row->hourly_rate, 0.001);
        $this->assertNull($row->daily_rate);
        $this->assertSame('USD', $row->currency);

        $this->postJson($this->url('cost-rates'), ['rates' => [['user_id' => $u, 'daily_rate' => 800, 'currency' => 'EGP']]])->assertOk();
        $this->assertSame(1, DB::table('user_cost_rates')->where('user_id', $u)->where('company_id', $this->scn->companyId)->count());
        $row = DB::table('user_cost_rates')->where('user_id', $u)->first();
        $this->assertEqualsWithDelta(800.0, (float) $row->daily_rate, 0.001);
        $this->assertNull($row->hourly_rate, 'a save replaces both rates');
        $this->assertSame('EGP', $row->currency);
    }

    public function test_cost_rate_rules(): void
    {
        $u     = $this->newUser();
        $other = new PlanScenario();
        $this->postJson($this->url('cost-rates'), [])->assertStatus(422);
        $this->postJson($this->url('cost-rates'), ['rates' => [['user_id' => $u, 'hourly_rate' => -1]]])->assertStatus(422);
        $this->postJson($this->url('cost-rates'), ['rates' => [['user_id' => 999999]]])->assertStatus(422);
        $this->postJson($this->url('cost-rates'), ['rates' => [['user_id' => $other->userId, 'hourly_rate' => 5]]])->assertStatus(422);
        $this->assertSame(0, DB::table('user_cost_rates')->count());
    }

    // ── One company can never reach another's projects ────────────

    private function theirs(): array
    {
        $other = new PlanScenario();
        $p     = $this->project(['name' => 'Theirs'], $other->companyId);
        $t     = $this->task($p, ['name' => 'Their task']);
        $log   = $this->log($t, $other->userId, 3);
        $exp   = $this->expense($p, 77);
        return [$other, $p, $t, $log, $exp];
    }

    public function test_your_own_address_with_their_project_number_finds_nothing(): void
    {
        [, $p, $t, $log, $exp] = $this->theirs();
        $this->get($this->url('show', [$p]))->assertNotFound();
        $this->getJson($this->url('refresh', [$p]))->assertNotFound();
        $this->putJson($this->url('update', [$p]), $this->valid(['name' => 'Hijacked']))->assertNotFound();
        $this->postJson($this->url('store-task', [$p]), $this->validTask())->assertNotFound();
        $this->putJson($this->url('update-task', [$p, $t]), $this->validTask(['name' => 'Hijacked']))->assertNotFound();
        $this->postJson($this->url('store-log', [$p, $t]), ['log_date' => '2026-03-10', 'hours' => 1])->assertNotFound();
        $this->postJson($this->url('store-expense', [$p]), ['category' => 'travel', 'description' => 'x', 'amount' => 1, 'expense_date' => '2026-03-01'])->assertNotFound();
        $this->postJson($this->url('reorder-tasks', [$p]), ['order' => [$t]])->assertNotFound();
        $this->deleteJson($this->url('destroy-log', [$p, $t, $log]))->assertNotFound();
        $this->deleteJson($this->url('destroy-expense', [$p, $exp]))->assertNotFound();
        $this->deleteJson($this->url('destroy-task', [$p, $t]))->assertNotFound();
        $this->deleteJson($this->url('destroy', [$p]))->assertOk();   // already filtered by company: deletes nothing

        $this->assertSame('Theirs', DB::table('projects')->where('id', $p)->value('name'));
        $this->assertSame('Their task', DB::table('project_tasks')->where('id', $t)->value('name'));
        $this->assertSame(1, DB::table('project_task_logs')->where('id', $log)->count());
        $this->assertSame(1, DB::table('project_expenses')->where('id', $exp)->count());
        $this->assertSame(1, DB::table('project_tasks')->where('project_id', $p)->count());
    }

    public function test_mixing_your_project_with_their_task_log_or_expense_finds_nothing(): void
    {
        [, , $theirTask, $theirLog, $theirExp] = $this->theirs();
        $mine = $this->project();
        $myTask = $this->task($mine);
        $this->putJson($this->url('update-task', [$mine, $theirTask]), $this->validTask(['name' => 'Hijacked']))->assertNotFound();
        $this->postJson($this->url('store-log', [$mine, $theirTask]), ['log_date' => '2026-03-10', 'hours' => 1])->assertNotFound();
        $this->deleteJson($this->url('destroy-task', [$mine, $theirTask]))->assertOk();
        $this->deleteJson($this->url('destroy-log', [$mine, $myTask, $theirLog]))->assertOk();
        $this->deleteJson($this->url('destroy-expense', [$mine, $theirExp]))->assertNotFound();
        $this->postJson($this->url('reorder-tasks', [$mine]), ['order' => [$theirTask]])->assertStatus(422);

        $this->assertSame('Their task', DB::table('project_tasks')->where('id', $theirTask)->value('name'));
        $this->assertSame(1, DB::table('project_task_logs')->where('id', $theirLog)->count());
        $this->assertSame(1, DB::table('project_expenses')->where('id', $theirExp)->count());
        $this->assertSame(0, (int) DB::table('project_tasks')->where('id', $theirTask)->value('order') - 1, 'their order is untouched');
    }

    public function test_another_companys_user_is_refused_everywhere_in_this_module(): void
    {
        $p     = $this->project();
        $t     = $this->task($p);
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));
        $this->get($this->url('index'))->assertForbidden();
        $this->get($this->url('show', [$p]))->assertForbidden();
        $this->getJson($this->url('refresh', [$p]))->assertForbidden();
        $this->postJson($this->url('store'), $this->valid())->assertForbidden();
        $this->putJson($this->url('update', [$p]), $this->valid(['name' => 'Hijacked']))->assertForbidden();
        $this->postJson($this->url('store-task', [$p]), $this->validTask())->assertForbidden();
        $this->deleteJson($this->url('destroy-task', [$p, $t]))->assertForbidden();
        $this->postJson($this->url('cost-rates'), ['rates' => []])->assertForbidden();
        $this->assertTrue(DB::table('projects')->where('id', $p)->where('name', '!=', 'Hijacked')->exists());
        $this->assertTrue(DB::table('project_tasks')->where('id', $t)->exists());
    }

    public function test_a_viewer_can_look_but_not_change_and_a_switched_off_module_is_closed(): void
    {
        $p      = $this->project(['name' => 'Keep']);
        $viewer = $this->newUser('viewer');
        $this->actingAs(User::find($viewer));
        $this->withoutVite()->get($this->url('show', [$p]))->assertOk();
        $this->putJson($this->url('update', [$p]), $this->valid(['name' => 'Changed']))->assertForbidden();
        $this->postJson($this->url('store-task', [$p]), $this->validTask())->assertForbidden();
        $this->deleteJson($this->url('destroy', [$p]))->assertForbidden();
        $this->assertSame('Keep', DB::table('projects')->where('id', $p)->value('name'));

        $this->actingAs(User::find($this->scn->userId));
        DB::table('companies')->where('id', $this->scn->companyId)->update(['enabled_modules' => json_encode(['kpis'])]);
        $this->get($this->url('index'))->assertForbidden();
    }
}
