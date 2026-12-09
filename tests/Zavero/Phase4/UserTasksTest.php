<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  UserTasksTest  (Step 2 - the personal task list)
//
//  A user's own to-do list. Proves a user only ever sees and changes their
//  OWN tasks (even colleagues of the same company cannot), the end-date
//  helpers, the overdue count shown on the menu badge, and (finding F11)
//  that a task can only be linked to the user's own company and the list of
//  companies offered never shows other clients' names.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class UserTasksTest extends ZaveroTestCase
{
    private PlanScenario $other;
    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-06-15 10:00:00'));
        $this->other = new PlanScenario();
        $this->me = User::findOrFail($this->scn->userId);
        $this->actingAs($this->me);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function task(array $o = [], ?int $user = null): int
    {
        return DB::table('user_tasks')->insertGetId($o + [
            'user_id' => $user ?? $this->me->id, 'company_id' => null, 'title' => 'Task ' . uniqid(), 'priority' => 'medium',
            'status' => 'not_started', 'reminder_enabled' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function body(array $o = []): array
    {
        return $o + ['title' => 'Prepare report', 'priority' => 'high', 'status' => 'not_started'];
    }

    private function props(): array
    {
        return json_decode(json_encode($this->withoutVite()->get('/tasks')->assertOk()->viewData('page')['props']), true);
    }

    private function colleague(): User
    {
        $id = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'analyst', 'is_active' => 1, 'name' => 'Colleague',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::findOrFail($id);
    }

    // ── The list ─────────────────────────────────────────────────────

    public function test_the_list_shows_only_my_tasks_in_status_then_priority_order(): void
    {
        $this->task(['title' => 'Done one', 'status' => 'completed', 'priority' => 'high']);
        $this->task(['title' => 'Low waiting', 'status' => 'not_started', 'priority' => 'low']);
        $this->task(['title' => 'High waiting', 'status' => 'not_started', 'priority' => 'high']);
        $this->task(['title' => 'Running', 'status' => 'in_progress', 'priority' => 'medium']);
        $this->task(['title' => 'Colleague task'], $this->colleague()->id);
        $this->task(['title' => 'Other company task'], $this->other->userId);

        $titles = array_column($this->props()['tasks'], 'title');

        $this->assertSame(['High waiting', 'Low waiting', 'Running', 'Done one'], $titles);
    }

    public function test_the_summary_counts(): void
    {
        $this->task(['status' => 'not_started']);
        $this->task(['status' => 'in_progress']);
        $this->task(['status' => 'completed']);
        $this->task(['status' => 'not_started', 'expected_end_date' => '2026-06-10']);   // overdue
        $this->task(['status' => 'completed', 'expected_end_date' => '2026-06-10']);     // finished, not overdue
        $this->task(['status' => 'in_progress', 'expected_end_date' => '2026-06-15']);   // due today

        $c = $this->props()['counts'];

        $this->assertSame(6, $c['total']);
        $this->assertSame(2, $c['not_started']);
        $this->assertSame(2, $c['in_progress']);
        $this->assertSame(2, $c['completed']);
        $this->assertSame(1, $c['overdue']);      // only the one due on the 10th; due today is not overdue (F14)
        $this->assertSame(1, $c['due_today']);
    }

    public function test_a_finished_task_is_never_overdue_and_a_late_one_is(): void
    {
        $this->task(['title' => 'Late', 'status' => 'in_progress', 'expected_end_date' => '2026-06-01']);
        $this->task(['title' => 'Finished late', 'status' => 'completed', 'expected_end_date' => '2026-06-01']);
        $this->task(['title' => 'Cancelled', 'status' => 'cancelled', 'expected_end_date' => '2026-06-01']);
        $this->task(['title' => 'Future', 'status' => 'in_progress', 'expected_end_date' => '2026-07-01']);
        $this->task(['title' => 'Due today', 'status' => 'in_progress', 'expected_end_date' => '2026-06-15']);
        $this->task(['title' => 'Due yesterday', 'status' => 'in_progress', 'expected_end_date' => '2026-06-14']);

        $by = collect($this->props()['tasks'])->keyBy('title');

        $this->assertTrue($by['Late']['is_overdue']);
        $this->assertFalse($by['Finished late']['is_overdue']);
        $this->assertFalse($by['Cancelled']['is_overdue']);
        $this->assertFalse($by['Future']['is_overdue']);
        // F14: due today is not overdue, due yesterday is.
        $this->assertFalse($by['Due today']['is_overdue']);
        $this->assertTrue($by['Due today']['is_due_today']);
        $this->assertTrue($by['Due yesterday']['is_overdue']);
        $this->assertFalse($by['Due yesterday']['is_due_today']);
    }

    public function test_the_delay_is_actual_end_against_expected_end(): void
    {
        $this->task(['title' => 'Late finish', 'status' => 'completed', 'expected_end_date' => '2026-06-01', 'actual_end_date' => '2026-06-04']);
        $this->task(['title' => 'No actual', 'expected_end_date' => '2026-06-01']);

        $by = collect($this->props()['tasks'])->keyBy('title');

        $this->assertEquals(3, $by['Late finish']['delay_days']);
        $this->assertNull($by['No actual']['delay_days']);
    }

    // ── The company list (F11) ───────────────────────────────────────

    public function test_a_normal_user_is_offered_only_their_own_company(): void
    {
        $companies = $this->props()['companies'];

        $this->assertSame([$this->scn->companyId], array_column($companies, 'id'));
        $this->assertNotContains($this->other->companyId, array_column($companies, 'id'));
    }

    public function test_a_super_admin_is_offered_every_company(): void
    {
        $id = DB::table('users')->insertGetId([
            'company_id' => null, 'is_super_admin' => 1, 'role' => 'company_admin', 'is_active' => 1, 'name' => 'Super',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::findOrFail($id));

        $ids = array_column($this->props()['companies'], 'id');

        $this->assertContains($this->scn->companyId, $ids);
        $this->assertContains($this->other->companyId, $ids);
    }

    public function test_a_task_can_be_linked_to_my_company_but_not_to_another(): void
    {
        $this->postJson('/tasks', $this->body(['company_id' => $this->scn->companyId]))->assertOk()->assertJson(['success' => true]);
        $this->postJson('/tasks', $this->body(['title' => 'Planted', 'company_id' => $this->other->companyId]))->assertStatus(422);

        $this->assertSame(0, DB::table('user_tasks')->where('title', 'Planted')->count());

        $mine = $this->task();
        $this->putJson("/tasks/$mine", $this->body(['company_id' => $this->other->companyId]))->assertStatus(422);
        $this->assertNull(DB::table('user_tasks')->where('id', $mine)->value('company_id'));
    }

    // ── Creating ─────────────────────────────────────────────────────

    public function test_a_task_is_created_for_me_whatever_owner_is_sent(): void
    {
        $r = $this->postJson('/tasks', $this->body(['user_id' => $this->other->userId, 'description' => 'Details']))->assertOk();

        $row = DB::table('user_tasks')->where('id', $r->json('task.id'))->first();
        $this->assertSame($this->me->id, (int) $row->user_id, 'A task must always belong to the user who created it.');
        $this->assertSame('Prepare report', $row->title);
        $this->assertSame('high', $row->priority);
        $this->assertSame('Details', $row->description);
    }

    public function test_the_end_date_is_worked_out_from_start_and_duration(): void
    {
        $r = $this->postJson('/tasks', $this->body(['expected_start_date' => '2026-06-01', 'expected_duration_days' => 5, 'actual_start_date' => '2026-06-02', 'actual_duration_days' => 3]))->assertOk();

        $this->assertSame('2026-06-05', $r->json('task.expected_end_date'));
        $this->assertSame('2026-06-04', $r->json('task.actual_end_date'));
    }

    public function test_an_end_date_typed_by_the_user_is_kept(): void
    {
        $r = $this->postJson('/tasks', $this->body(['expected_start_date' => '2026-06-01', 'expected_duration_days' => 5, 'expected_end_date' => '2026-06-20']))->assertOk();

        $this->assertSame('2026-06-20', $r->json('task.expected_end_date'));
    }

    public function test_task_rules(): void
    {
        $this->postJson('/tasks', $this->body(['title' => '']))->assertStatus(422)->assertJsonValidationErrors('title');
        $this->postJson('/tasks', $this->body(['title' => str_repeat('x', 256)]))->assertStatus(422)->assertJsonValidationErrors('title');
        $this->postJson('/tasks', $this->body(['priority' => 'urgent']))->assertStatus(422)->assertJsonValidationErrors('priority');
        $this->postJson('/tasks', $this->body(['status' => 'done']))->assertStatus(422)->assertJsonValidationErrors('status');
        $this->postJson('/tasks', $this->body(['expected_duration_days' => 0]))->assertStatus(422)->assertJsonValidationErrors('expected_duration_days');
        $this->postJson('/tasks', $this->body(['expected_start_date' => 'garbage']))->assertStatus(422)->assertJsonValidationErrors('expected_start_date');

        $this->assertSame(0, DB::table('user_tasks')->where('user_id', $this->me->id)->count());
    }

    // ── Changing ─────────────────────────────────────────────────────

    public function test_my_task_can_be_changed_and_its_status_switched(): void
    {
        $id = $this->task(['title' => 'Old']);

        $this->putJson("/tasks/$id", $this->body(['title' => 'New title', 'status' => 'in_progress']))->assertOk();
        $row = DB::table('user_tasks')->where('id', $id)->first();
        $this->assertSame('New title', $row->title);
        $this->assertSame('in_progress', $row->status);

        $this->patchJson("/tasks/$id/status", ['status' => 'completed'])->assertOk();
        $this->assertSame('completed', DB::table('user_tasks')->where('id', $id)->value('status'));

        $this->patchJson("/tasks/$id/status", ['status' => 'nonsense'])->assertStatus(422);
        $this->assertSame('completed', DB::table('user_tasks')->where('id', $id)->value('status'));
    }

    public function test_nobody_can_change_or_delete_someone_elses_task_even_in_the_same_company(): void
    {
        $theirs = $this->task(['title' => 'Theirs'], $this->colleague()->id);
        $foreign = $this->task(['title' => 'Foreign'], $this->other->userId);

        foreach ([$theirs, $foreign] as $id) {
            $this->putJson("/tasks/$id", $this->body(['title' => 'HACKED']))->assertForbidden();
            $this->patchJson("/tasks/$id/status", ['status' => 'completed'])->assertForbidden();
            $this->deleteJson("/tasks/$id")->assertForbidden();
        }

        $this->assertSame(['Theirs', 'Foreign'], DB::table('user_tasks')->whereIn('id', [$theirs, $foreign])->orderBy('id')->pluck('title')->all());
        $this->assertSame(['not_started', 'not_started'], DB::table('user_tasks')->whereIn('id', [$theirs, $foreign])->orderBy('id')->pluck('status')->all());
    }

    public function test_my_task_can_be_deleted(): void
    {
        $id = $this->task();

        $this->deleteJson("/tasks/$id")->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, DB::table('user_tasks')->where('id', $id)->count());
    }

    // ── The menu badge ───────────────────────────────────────────────

    public function test_the_badge_counts_my_open_tasks_due_today_or_earlier(): void
    {
        $this->task(['expected_end_date' => '2026-06-10']);                                // overdue: counted
        $this->task(['expected_end_date' => '2026-06-15', 'status' => 'in_progress']);     // due today: counted
        $this->task(['expected_end_date' => '2026-06-16']);                                // tomorrow: no
        $this->task(['expected_end_date' => '2026-06-01', 'status' => 'completed']);       // finished: no
        $this->task(['expected_end_date' => '2026-06-01', 'status' => 'cancelled']);       // cancelled: no
        $this->task([]);                                                                   // no date: no
        $this->task(['expected_end_date' => '2026-06-01'], $this->colleague()->id);        // someone else's: no

        $this->getJson('/tasks/badge-count')->assertOk()->assertExactJson(['count' => 2]);
    }
}
