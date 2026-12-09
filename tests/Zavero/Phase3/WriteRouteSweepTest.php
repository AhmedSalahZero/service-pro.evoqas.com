<?php

namespace Tests\Zavero\Phase3;

// ══════════════════════════════════════════════════════════════════
//  WriteRouteSweepTest
//
//  The existing security sweep only tries to READ other companies' screens.
//  This one tries to CHANGE things - on EVERY save / change / delete address
//  of the company area (all addresses that contain a company number).
//  It automatically includes any address added in the future.
//
//    1. Another company's admin tries every write address of this company
//       -> must be refused (403/404) every time.
//    2. A read-only user (Viewer) of the SAME company tries every write
//       address -> must be refused, except the few report/calculation
//       requests that only read data (listed by the app itself).
//    3. The company's own admin sends an EMPTY form to every save address
//       -> the app may say "please fill the form", but must never crash (500).
//       (Delete addresses are skipped here; they are covered by 1 and 2.)
//
//  A failure message lists the exact addresses. Test 3 can show genuine
//  crashes the app has today - that is a finding, not a test mistake.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class WriteRouteSweepTest extends ZaveroTestCase
{
    private $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();
        $this->plan = $this->scn->plan();
    }

    /** Every company-area address that saves, changes or deletes: [method, uri, route name]. */
    private function writeRoutes(): array
    {
        $found = [];
        foreach (Route::getRoutes() as $r) {
            if (! str_contains($r->uri(), '{company}')) continue;
            foreach ($r->methods() as $m) {
                if (in_array($m, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    $found[] = [$m, $r->uri(), (string) $r->getName()];
                    break;
                }
            }
        }
        return $found;
    }

    /** Real company and plan, made-up number for anything else. */
    private function fill(string $uri): string
    {
        $ids = ['company' => $this->scn->companyId, 'plan' => $this->plan->id];
        return '/' . preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $ids[$m[1]] ?? 999999, $uri);
    }

    private function userOf(PlanScenario $company, string $role): User
    {
        $id = DB::table('users')->insertGetId([
            'company_id' => $company->companyId, 'is_super_admin' => 0, 'role' => $role,
            'is_active' => 1, 'name' => "Sweep {$role}", 'email' => uniqid() . '@zavero-tests.invalid',
            'password' => bcrypt('x'), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::findOrFail($id);
    }

    private function viewOnlyRouteNames(): array
    {
        return (new \ReflectionClass(PermissionService::class))->getReflectionConstant('VIEW_ONLY_POSTS')->getValue();
    }

    public function test_the_sweep_really_finds_the_write_addresses(): void
    {
        // protects against a silent "all green because nothing was tested"
        $this->assertGreaterThan(90, count($this->writeRoutes()), 'Fewer write addresses found than expected.');
    }

    // ── 1. Another company ───────────────────────────────────────────

    public function test_admin_of_another_company_cannot_write_anywhere_in_this_company(): void
    {
        $this->actingAs($this->userOf(new PlanScenario(), 'company_admin'));

        $leaks = [];
        foreach ($this->writeRoutes() as [$m, $uri]) {
            try { $st = $this->call($m, $this->fill($uri))->getStatusCode(); } catch (\Throwable $e) { $st = 500; }
            if (! in_array($st, [403, 404], true)) $leaks[] = "$m $uri -> $st";
        }

        $this->assertSame([], $leaks, count($leaks) . " write addresses NOT refused for a user of another company:\n" . implode("\n", $leaks));
    }

    // ── 2. Read-only user of the same company ────────────────────────

    public function test_a_viewer_cannot_write_anywhere(): void
    {
        $this->actingAs($this->userOf($this->scn, 'viewer'));
        $readOnlyPosts = $this->viewOnlyRouteNames();

        $leaks = [];
        foreach ($this->writeRoutes() as [$m, $uri, $name]) {
            if (in_array($name, $readOnlyPosts, true)) continue;   // these only read data
            try { $st = $this->call($m, $this->fill($uri))->getStatusCode(); } catch (\Throwable $e) { $st = 500; }
            if (! in_array($st, [403, 404], true)) $leaks[] = "$m $uri ($name) -> $st";
        }

        $this->assertSame([], $leaks, count($leaks) . " write addresses a read-only Viewer was NOT refused on:\n" . implode("\n", $leaks));
    }

    // ── 3. Empty form must never crash the app ───────────────────────

    public function test_an_empty_form_never_crashes_any_save_address(): void
    {
        $this->actingAs(User::findOrFail($this->scn->userId));   // the company's own admin

        $crashes = [];
        foreach ($this->writeRoutes() as [$m, $uri]) {
            if ($m === 'DELETE') continue;
            try {
                $st = $this->call($m, $this->fill($uri))->getStatusCode();
            } catch (\Throwable $e) {
                $crashes[] = "$m $uri -> crashed: " . substr(str_replace("\n", ' ', $e->getMessage()), 0, 120);
                continue;
            }
            if ($st >= 500) $crashes[] = "$m $uri -> $st";
        }

        $this->assertSame([], $crashes, count($crashes) . " save addresses crash on an empty form:\n" . implode("\n", $crashes));
    }
}
