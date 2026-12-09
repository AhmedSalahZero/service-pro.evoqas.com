<?php

namespace Tests\Zavero\Phase3;

// ══════════════════════════════════════════════════════════════════
//  SecurityTest  (Phase 3 - who can see and change what)
//
//  The rules checked here:
//    1. A visitor who is not logged in can reach nothing but the login pages.
//    2. A user can only see and change data of THEIR OWN company.
//       (Another company's id typed in the address bar must be refused.)
//    3. A Viewer is read-only - cannot create, change or delete.
//    4. Only the Super Admin manages companies.
//    5. Nobody can create themselves an account from outside.
//
//  A test that FAILS here is a real security finding, not a test mistake:
//  the failure message lists exactly which screens let the wrong person in.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class SecurityTest extends ZaveroTestCase
{
    private PlanScenario $other;   // a second, unrelated company
    private $plan;                 // a plan of the first company ($this->scn)

    protected function setUp(): void
    {
        parent::setUp();
        $this->plan  = $this->scn->plan();
        $this->other = new PlanScenario();
    }

    private function user(string $role, PlanScenario $company): User
    {
        $id = DB::table('users')->insertGetId([
            'company_id' => $company->companyId, 'is_super_admin' => 0, 'role' => $role,
            'is_active' => 1, 'name' => "Test {$role}", 'email' => uniqid() . '@zavero-tests.invalid',
            'password' => bcrypt('x'), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::findOrFail($id);
    }

    /** Fill a route's {placeholders}: our company + plan are real, everything else is a made-up id. */
    private function fill(string $uri): string
    {
        $ids = ['company' => $this->scn->companyId, 'plan' => $this->plan->id];
        return '/' . preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $ids[$m[1]] ?? 999999, $uri);
    }

    private function companyRoutes(?string $method = null): array
    {
        $found = [];
        foreach (Route::getRoutes() as $r) {
            if (! str_contains($r->uri(), '{company}')) continue;
            $m = $r->methods()[0];
            if ($method === 'GET' && $m !== 'GET') continue;
            if ($method === 'WRITE' && $m === 'GET') continue;
            $found[] = [$m, $r->uri()];
        }
        return $found;
    }

    private function seedNote(string $text = 'PRIVATE-NOTE'): int
    {
        return DB::table('contract_dashboard_notes')->insertGetId([
            'company_id' => $this->scn->companyId, 'date_from' => '2026-01-01', 'date_to' => '2026-12-31',
            'note' => $text, 'created_by' => $this->scn->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ── 1. Visitors ──────────────────────────────────────────────────

    public function test_visitor_is_sent_to_login_on_every_protected_screen(): void
    {
        $open = [];
        foreach (Route::getRoutes() as $r) {
            $mw = implode(',', $r->gatherMiddleware());
            if (! str_contains($mw, 'Authenticate') && ! str_contains($mw, 'auth')) continue;
            $m = $r->methods()[0];
            $resp = $this->call($m, $this->fill($r->uri()));
            $ok = in_array($resp->getStatusCode(), [401, 403, 419], true)
                || ($resp->isRedirect() && str_contains((string) $resp->headers->get('Location'), 'login'));
            if (! $ok) $open[] = "$m {$r->uri()} -> " . $resp->getStatusCode();
        }
        $this->assertSame([], $open, "Screens a visitor can reach without logging in:\n" . implode("\n", $open));
    }

    // ── 2. Company isolation ─────────────────────────────────────────

    public function test_user_of_another_company_cannot_open_any_screen_of_this_company(): void
    {
        $this->actingAs($this->user('company_admin', $this->other));
        $leaks = [];
        foreach ($this->companyRoutes('GET') as [$m, $uri]) {
            try { $st = $this->call($m, $this->fill($uri))->getStatusCode(); } catch (\Throwable $e) { continue; }
            if ($st >= 200 && $st < 300) $leaks[] = "$m $uri";
        }
        $this->assertSame([], $leaks, count($leaks) . " screens opened for a user of ANOTHER company:\n" . implode("\n", $leaks));
    }

    public function test_user_of_another_company_cannot_read_this_companys_notes(): void
    {
        $this->seedNote('SECRET-NOTE');
        $this->actingAs($this->user('company_admin', $this->other));
        $r = $this->get("/companies/{$this->scn->companyId}/contracts/notes?date_from=2026-01-01&date_to=2026-12-31");
        $this->assertStringNotContainsString('SECRET-NOTE', $r->getContent(), 'Another company can read this company\'s notes.');
    }

    public function test_user_of_another_company_cannot_write_a_note_into_this_company(): void
    {
        $this->actingAs($this->user('company_admin', $this->other));
        $this->post("/companies/{$this->scn->companyId}/contracts/notes", [
            'date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'note' => 'INTRUDER',
        ]);
        $this->assertFalse(
            DB::table('contract_dashboard_notes')->where('company_id', $this->scn->companyId)->where('note', 'INTRUDER')->exists(),
            'Another company wrote a note into this company.'
        );
    }

    public function test_user_of_another_company_cannot_change_this_companys_opening_balance(): void
    {
        $before = DB::table('plan_opening_balances')->count();
        $this->actingAs($this->user('company_admin', $this->other));
        $this->post("/companies/{$this->scn->companyId}/plans/{$this->plan->id}/opening-balance", ['ob_cash' => 777]);
        $this->assertSame($before, DB::table('plan_opening_balances')->count(), 'Another company saved an opening balance on this plan.');
    }

    public function test_user_of_another_company_cannot_delete_this_companys_plan(): void
    {
        $this->actingAs($this->user('company_admin', $this->other));
        $this->delete("/companies/{$this->scn->companyId}/plans/{$this->plan->id}");
        $this->assertTrue(DB::table('financial_annual_plans')->where('id', $this->plan->id)->whereNull('deleted_at')->exists());
    }

    public function test_a_plan_cannot_be_reached_through_another_companys_url(): void
    {
        // Own company id in the address, but somebody else's plan id.
        $me = $this->user('company_admin', $this->other);
        $this->actingAs($me);
        foreach (['edit', 'opening-balance', 'results', 'variance', 'manpower', 'expenses'] as $page) {
            $st = $this->get("/companies/{$this->other->companyId}/plans/{$this->plan->id}/$page")->getStatusCode();
            $this->assertContains($st, [403, 404], "plan page '$page' opened through a foreign company URL (status $st)");
        }
    }

    // ── 3. Viewer is read-only ───────────────────────────────────────

    public function test_viewer_cannot_delete_a_note(): void
    {
        $id = $this->seedNote();
        $this->actingAs($this->user('viewer', $this->scn));
        $this->delete("/companies/{$this->scn->companyId}/contracts/notes/$id");
        $this->assertTrue(DB::table('contract_dashboard_notes')->where('id', $id)->exists(), 'A Viewer deleted a note.');
    }

    public function test_viewer_cannot_delete_a_plan(): void
    {
        $this->actingAs($this->user('viewer', $this->scn));
        $this->delete("/companies/{$this->scn->companyId}/plans/{$this->plan->id}");
        $this->assertTrue(DB::table('financial_annual_plans')->where('id', $this->plan->id)->whereNull('deleted_at')->exists(), 'A Viewer deleted a plan.');
    }

    public function test_viewer_cannot_save_a_note(): void
    {
        $this->actingAs($this->user('viewer', $this->scn));
        $this->post("/companies/{$this->scn->companyId}/contracts/notes", [
            'date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'note' => 'BY-VIEWER',
        ]);
        $this->assertFalse(DB::table('contract_dashboard_notes')->where('note', 'BY-VIEWER')->exists(), 'A Viewer saved a note.');
    }

    public function test_viewer_cannot_create_a_customer_in_company_settings(): void
    {
        $before = DB::table('customers')->where('company_id', $this->scn->companyId)->count();
        $this->actingAs($this->user('viewer', $this->scn));
        $this->post("/companies/{$this->scn->companyId}/settings/customers", ['customer_name' => 'Viewer Customer', 'name' => 'Viewer Customer']);
        $this->assertSame($before, DB::table('customers')->where('company_id', $this->scn->companyId)->count(), 'A Viewer created a customer.');
    }

    public function test_viewer_cannot_change_a_plan(): void
    {
        $this->actingAs($this->user('viewer', $this->scn));
        $name = DB::table('financial_annual_plans')->where('id', $this->plan->id)->value('name');
        $this->put("/companies/{$this->scn->companyId}/plans/{$this->plan->id}", ['name' => 'RENAMED-BY-VIEWER']);
        $this->assertSame($name, DB::table('financial_annual_plans')->where('id', $this->plan->id)->value('name'), 'A Viewer renamed a plan.');
    }

    // ── 4. Company management is Super Admin only ────────────────────

    public function test_company_admin_cannot_manage_companies(): void
    {
        $this->actingAs($this->user('company_admin', $this->scn));
        $open = [];
        foreach ([['GET', '/companies'], ['GET', '/companies/create']] as [$m, $u]) {
            $st = $this->call($m, $u)->getStatusCode();
            if ($st >= 200 && $st < 300) $open[] = "$m $u -> $st";
        }
        $this->call('PATCH', "/companies/{$this->other->companyId}/toggle-active");
        $this->assertTrue((bool) DB::table('companies')->where('id', $this->other->companyId)->value('is_active'), 'A company admin switched off another company.');
        $this->call('DELETE', "/companies/{$this->other->companyId}");
        $this->assertTrue(DB::table('companies')->where('id', $this->other->companyId)->exists(), 'A company admin deleted another company.');
        $this->assertSame([], $open, "Company-management screens open to a company admin:\n" . implode("\n", $open));
    }

    public function test_company_admin_cannot_edit_a_user_of_another_company(): void
    {
        $victim = $this->user('viewer', $this->other);
        $this->actingAs($this->user('company_admin', $this->scn));
        $this->put("/users/{$victim->id}", ['name' => 'HACKED', 'email' => $victim->email, 'role' => 'viewer']);
        $this->assertNotSame('HACKED', DB::table('users')->where('id', $victim->id)->value('name'), 'A company admin edited a user of another company.');
        $this->delete("/users/{$victim->id}");
        $this->assertTrue(DB::table('users')->where('id', $victim->id)->exists(), 'A company admin deleted a user of another company.');
    }

    public function test_normal_user_cannot_make_himself_super_admin(): void
    {
        $me = $this->user('company_admin', $this->scn);
        $this->actingAs($me);
        $this->patch('/profile', ['name' => 'X', 'email' => $me->email, 'is_super_admin' => 1, 'role' => 'company_admin', 'company_id' => $this->other->companyId]);
        $row = DB::table('users')->where('id', $me->id)->first();
        $this->assertSame(0, (int) $row->is_super_admin);
        $this->assertSame($this->scn->companyId, (int) $row->company_id);
    }

    // ── 5. Accounts and sessions ─────────────────────────────────────

    public function test_nobody_can_register_a_new_account_from_outside(): void
    {
        $before = DB::table('users')->count();
        $this->post('/register', ['name' => 'Outsider', 'email' => 'outsider@zavero-tests.invalid', 'password' => 'Password123!', 'password_confirmation' => 'Password123!']);
        $this->assertSame($before, DB::table('users')->count(), 'Anyone on the internet can create an account.');
    }

    public function test_deactivated_user_cannot_log_in(): void
    {
        $u = $this->user('manager', $this->scn);
        DB::table('users')->where('id', $u->id)->update(['is_active' => 0, 'password' => bcrypt('Secret123!')]);
        $this->post('/login', ['email' => $u->email, 'password' => 'Secret123!']);
        $this->assertFalse(auth()->check(), 'A deactivated user could log in.');
    }

    public function test_user_of_a_deactivated_company_cannot_log_in(): void
    {
        $u = $this->user('manager', $this->scn);
        DB::table('users')->where('id', $u->id)->update(['password' => bcrypt('Secret123!')]);
        DB::table('companies')->where('id', $this->scn->companyId)->update(['is_active' => 0]);
        $this->post('/login', ['email' => $u->email, 'password' => 'Secret123!']);
        $this->assertFalse(auth()->check(), 'A user of a deactivated company could log in.');
    }

    public function test_wrong_passwords_are_throttled(): void
    {
        $u = $this->user('manager', $this->scn);
        DB::table('users')->where('id', $u->id)->update(['password' => bcrypt('Secret123!')]);
        for ($i = 0; $i < 8; $i++) {
            $this->post('/login', ['email' => $u->email, 'password' => 'wrong' . $i]);
        }
        // After many wrong guesses even the CORRECT password must be refused for a while.
        $this->post('/login', ['email' => $u->email, 'password' => 'Secret123!']);
        $this->assertFalse(auth()->check(), 'Unlimited password guesses are allowed.');
    }

    public function test_passwords_are_never_sent_to_the_browser(): void
    {
        $me = $this->user('company_admin', $this->scn);
        $this->actingAs($me);
        $body = $this->get('/dashboard')->getContent();
        $decoded = html_entity_decode($body);
        // the user's stored password hash (bcrypt) must never appear in the page data
        $this->assertStringNotContainsString(DB::table('users')->where('id', $me->id)->value('password'), $decoded);
        $this->assertDoesNotMatchRegularExpression('/"password"\s*:\s*"\$2y\$/', $decoded);
        $this->assertStringNotContainsString('remember_token', $decoded);
    }

    // ── 6. Role rules in detail (what each role MAY and MAY NOT do) ──

    private function note(string $by): array
    {
        return ['date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'note' => $by];
    }

    public function test_analyst_can_write_but_not_delete_and_not_change_settings(): void
    {
        $this->actingAs($this->user('analyst', $this->scn));
        $this->post("/companies/{$this->scn->companyId}/contracts/notes", $this->note('BY-ANALYST'));
        $this->assertTrue(DB::table('contract_dashboard_notes')->where('note', 'BY-ANALYST')->exists(), 'An Analyst must be able to write.');

        $this->delete("/companies/{$this->scn->companyId}/plans/{$this->plan->id}");
        $this->assertTrue(DB::table('financial_annual_plans')->where('id', $this->plan->id)->whereNull('deleted_at')->exists(), 'An Analyst deleted a plan.');

        $this->post("/companies/{$this->scn->companyId}/settings/customers", ['customer_name' => 'By Analyst', 'name' => 'By Analyst']);
        $this->assertFalse(DB::table('customers')->where('company_id', $this->scn->companyId)->where('customer_name', 'By Analyst')->exists(), 'An Analyst changed company settings.');
    }

    public function test_sales_manager_can_change_contracts_and_sales_only(): void
    {
        $this->actingAs($this->user('sales_manager', $this->scn));
        $this->post("/companies/{$this->scn->companyId}/contracts/notes", $this->note('BY-SALES-MGR'));
        $this->assertTrue(DB::table('contract_dashboard_notes')->where('note', 'BY-SALES-MGR')->exists(), 'A Sales Manager must be able to write contract notes.');

        $this->delete("/companies/{$this->scn->companyId}/plans/{$this->plan->id}");
        $this->assertTrue(DB::table('financial_annual_plans')->where('id', $this->plan->id)->whereNull('deleted_at')->exists(), 'A Sales Manager deleted a plan.');

        $r = $this->post("/companies/{$this->scn->companyId}/plans/{$this->plan->id}/opening-balance", ['ob_cash' => 5]);
        $this->assertSame(403, $r->getStatusCode(), 'A Sales Manager changed financial-plan data.');
    }

    public function test_manager_and_company_admin_can_write(): void
    {
        foreach (['manager', 'company_admin'] as $role) {
            $this->actingAs($this->user($role, $this->scn));
            $this->post("/companies/{$this->scn->companyId}/contracts/notes", $this->note("BY-$role"));
            $this->assertTrue(DB::table('contract_dashboard_notes')->where('note', "BY-$role")->exists(), "$role must be able to write.");
        }
    }

    public function test_viewer_can_still_run_reports(): void
    {
        $this->actingAs($this->user('viewer', $this->scn));
        $r = $this->post("/companies/{$this->scn->companyId}/expenses/breakeven/calculate", []);
        $this->assertNotSame(403, $r->getStatusCode(), 'A Viewer must still be able to run a report/calculation that saves nothing.');
    }

    public function test_viewer_cannot_save_plan_calculations(): void
    {
        $this->actingAs($this->user('viewer', $this->scn));
        $r = $this->post("/companies/{$this->scn->companyId}/plans/{$this->plan->id}/manpower/calculate", []);
        $this->assertSame(403, $r->getStatusCode(), 'A Viewer ran a plan calculation that writes results.');
    }

    public function test_super_admin_can_still_enter_any_company(): void
    {
        $id = DB::table('users')->insertGetId([
            'company_id' => null, 'is_super_admin' => 1, 'role' => 'company_admin', 'is_active' => 1,
            'name' => 'Super', 'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'),
            'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::findOrFail($id));
        $st = $this->get("/companies/{$this->scn->companyId}/plans/{$this->plan->id}/opening-balance")->getStatusCode();
        $this->assertSame(200, $st);
    }

    // ── 7. Switching someone off takes effect at once ────────────────

    public function test_user_deactivated_while_logged_in_is_thrown_out(): void
    {
        $u = $this->user('manager', $this->scn);
        $this->actingAs($u);
        $this->assertSame(200, $this->get('/dashboard')->getStatusCode());
        DB::table('users')->where('id', $u->id)->update(['is_active' => 0]);
        $this->actingAs(User::findOrFail($u->id));   // a real request re-reads the user from the database
        $r = $this->get('/dashboard');
        $this->assertTrue($r->isRedirect() && str_contains((string) $r->headers->get('Location'), 'login'), 'A deactivated user kept working.');
    }

    public function test_company_deactivated_while_users_are_logged_in_throws_them_out(): void
    {
        $u = $this->user('manager', $this->scn);
        $this->actingAs($u);
        DB::table('companies')->where('id', $this->scn->companyId)->update(['is_active' => 0]);
        $r = $this->get('/dashboard');
        $this->assertTrue($r->isRedirect() && str_contains((string) $r->headers->get('Location'), 'login'), 'Users of a deactivated company kept working.');
    }
}
