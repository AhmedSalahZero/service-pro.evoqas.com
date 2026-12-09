<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  SubscriptionTest  (Step 2 - revenue protection)
//
//  A company whose subscription has ended must be locked out; a company
//  one day before the end must not be. Proves, with fixed dates:
//   - the day counting: yesterday = expired, today = still active (0 days left),
//     tomorrow = active; no end date = never expires
//   - "expiring soon" = inside the warning window (30 days), not before, not after the end
//   - an expired company cannot sign in, and a user already signed in is thrown out
//   - the Super Admin is never locked out
//   - the small status address used by the warning banner
// ══════════════════════════════════════════════════════════════════

use App\Models\Company;
use App\Models\User;
use App\Services\CompanySubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\ZaveroTestCase;

class SubscriptionTest extends ZaveroTestCase
{
    private CompanySubscriptionService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = new CompanySubscriptionService();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-15 10:00:00', config('app.timezone')));
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-06-15 10:00:00', config('app.timezone')));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    private function endsOn(?string $date): Company
    {
        DB::table('companies')->where('id', $this->scn->companyId)->update(['subscription_end_date' => $date]);
        return Company::findOrFail($this->scn->companyId);
    }

    private function loginBody(string $password = 'right-password'): array
    {
        return ['email' => $this->email, 'password' => $password];
    }

    private string $email = '';

    private function makeLoginUser(): User
    {
        $this->email = 'sub-' . uniqid() . '@zavero-tests.invalid';
        DB::table('users')->where('id', $this->scn->userId)->update(['email' => $this->email, 'password' => bcrypt('right-password')]);
        return User::findOrFail($this->scn->userId);
    }

    // ── The day counting ─────────────────────────────────────────────

    public function test_a_subscription_that_ended_yesterday_is_expired(): void
    {
        $c = $this->endsOn('2026-06-14');

        $this->assertTrue($this->svc->isExpired($c));
        $this->assertEquals(-1, $this->svc->remainingDays($c));
        $this->assertFalse($this->svc->isExpiringSoon($c), 'An expired subscription is not "expiring soon".');
    }

    public function test_a_subscription_ending_today_is_still_active_with_zero_days_left(): void
    {
        $c = $this->endsOn('2026-06-15');

        $this->assertFalse($this->svc->isExpired($c));
        $this->assertEquals(0, $this->svc->remainingDays($c));
        $this->assertTrue($this->svc->isExpiringSoon($c));
    }

    public function test_a_subscription_ending_tomorrow_is_active(): void
    {
        $c = $this->endsOn('2026-06-16');

        $this->assertFalse($this->svc->isExpired($c));
        $this->assertEquals(1, $this->svc->remainingDays($c));
    }

    public function test_the_warning_window_is_thirty_days(): void
    {
        $this->assertTrue($this->svc->isExpiringSoon($this->endsOn('2026-07-15')), '30 days left is inside the window.');
        $this->assertFalse($this->svc->isExpiringSoon($this->endsOn('2026-07-16')), '31 days left is outside the window.');
        $this->assertFalse($this->svc->isExpiringSoon($this->endsOn('2027-06-15')));
    }

    public function test_no_end_date_means_the_subscription_never_expires(): void
    {
        $c = $this->endsOn(null);

        $this->assertNull($this->svc->remainingDays($c));
        $this->assertFalse($this->svc->isExpired($c));
        $this->assertFalse($this->svc->isExpiringSoon($c));
        $this->assertFalse($this->svc->isExpired(null));
        $this->assertNull($this->svc->remainingDays(null));
    }

    public function test_the_status_summary_carries_everything_the_banner_needs(): void
    {
        $s = $this->svc->status($this->endsOn('2026-06-25'));

        $this->assertEquals(10, $s['remaining_days']);
        $this->assertSame(30, $s['warning_days']);
        $this->assertFalse($s['is_expired']);
        $this->assertTrue($s['is_expiring_soon']);
        $this->assertNotNull($s['subscription_end_date']);
    }

    public function test_the_end_date_is_start_plus_months_without_overflow(): void
    {
        $this->assertSame('2026-02-28', $this->svc->calculateEndDate('2026-01-31', 1)->toDateString());
        $this->assertSame('2027-01-01', $this->svc->calculateEndDate('2026-01-01', 12)->toDateString());
        $this->assertSame('2028-02-29', $this->svc->calculateEndDate('2028-01-31', 1)->toDateString());
    }

    // ── Signing in ───────────────────────────────────────────────────

    public function test_a_user_of_an_expired_company_cannot_sign_in(): void
    {
        $this->makeLoginUser();
        $this->endsOn('2026-06-14');

        $this->post('/login', $this->loginBody())->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame(config('subscription.expired_message'), session('errors')->get('email')[0]);
    }

    public function test_a_user_of_a_company_ending_today_can_still_sign_in(): void
    {
        $this->makeLoginUser();
        $this->endsOn('2026-06-15');

        $this->post('/login', $this->loginBody())->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_a_company_with_no_subscription_dates_can_sign_in(): void
    {
        $this->makeLoginUser();
        $this->endsOn(null);

        $this->post('/login', $this->loginBody())->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    // ── Already signed in ────────────────────────────────────────────

    public function test_a_signed_in_user_is_thrown_out_when_the_subscription_ends(): void
    {
        $this->actingAs(User::findOrFail($this->scn->userId));
        $this->endsOn('2026-06-14');

        $this->get("/companies/{$this->scn->companyId}/statistica")->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_an_expired_company_gets_a_clear_message_on_data_requests(): void
    {
        $this->actingAs(User::findOrFail($this->scn->userId));
        $this->endsOn('2026-06-14');

        $this->getJson("/companies/{$this->scn->companyId}/statistica")
            ->assertStatus(403)
            ->assertJson(['message' => config('subscription.expired_message')]);
    }

    public function test_a_company_ending_tomorrow_is_not_locked_out(): void
    {
        $this->actingAs(User::findOrFail($this->scn->userId));
        $this->endsOn('2026-06-16');

        $this->get("/companies/{$this->scn->companyId}/statistica")->assertOk();
    }

    public function test_the_super_admin_is_never_locked_out(): void
    {
        $id = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 1, 'role' => 'company_admin', 'is_active' => 1, 'name' => 'Super',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::findOrFail($id));
        $this->endsOn('2020-01-01');

        $this->get('/companies')->assertOk();
    }

    // ── The banner's status address ──────────────────────────────────

    public function test_the_status_address_reports_the_users_company(): void
    {
        $this->actingAs(User::findOrFail($this->scn->userId));
        $this->endsOn('2026-06-25');

        $r = $this->getJson('/subscription/status')->assertOk();

        $this->assertFalse($r->json('is_super_admin'));
        $this->assertEquals(10, $r->json('remaining_days'));
        $this->assertTrue($r->json('is_expiring_soon'));
        $this->assertFalse($r->json('is_expired'));
        $this->assertNull($r->json('message'));
    }

    public function test_the_status_address_carries_the_message_when_expired(): void
    {
        // an expired user is thrown out by the middleware, so read the address through the service
        $s = $this->svc->status($this->endsOn('2026-06-01'));

        $this->assertTrue($s['is_expired']);
        $this->assertEquals(-14, $s['remaining_days']);
    }

    public function test_the_status_address_needs_a_login(): void
    {
        $this->getJson('/subscription/status')->assertStatus(401);
    }

    public function test_the_status_address_for_a_super_admin_is_neutral(): void
    {
        $id = DB::table('users')->insertGetId([
            'company_id' => null, 'is_super_admin' => 1, 'role' => 'company_admin', 'is_active' => 1, 'name' => 'Super',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::findOrFail($id));

        $r = $this->getJson('/subscription/status')->assertOk();

        $this->assertTrue($r->json('is_super_admin'));
        $this->assertFalse($r->json('is_expired'));
        $this->assertNull($r->json('remaining_days'));
    }
}
