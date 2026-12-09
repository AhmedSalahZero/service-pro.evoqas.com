<?php

namespace Tests\Zavero\Phase3;

// ══════════════════════════════════════════════════════════════════
//  AuthFlowTest  (Step 2 - signing in, passwords, profile)
//
//  Replaces the old starter tests (tests/Feature/Auth, ProfileTest) which are
//  outside the test run and still expect open registration. Covers:
//   - signing in and out
//   - forgot password -> reset link -> new password (the link works once)
//   - changing your password; confirming your password
//   - your profile: change name/email, delete your own account
//   - the email-verification addresses do not crash (finding F12)
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\Zavero\ZaveroTestCase;

class AuthFlowTest extends ZaveroTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('users')->where('id', $this->scn->userId)->update([
            'email' => 'person-' . uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('Right-Pass-1'),
        ]);
        $this->user = User::findOrFail($this->scn->userId);
    }

    // ── Signing in and out ───────────────────────────────────────────

    public function test_the_login_page_opens_for_a_visitor_and_not_for_a_signed_in_user(): void
    {
        $this->get('/login')->assertOk();

        $this->actingAs($this->user);
        $this->get('/login')->assertRedirect();
    }

    public function test_the_right_email_and_password_sign_you_in(): void
    {
        $this->post('/login', ['email' => $this->user->email, 'password' => 'Right-Pass-1'])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($this->user);
    }

    public function test_a_wrong_password_or_unknown_email_does_not_sign_you_in(): void
    {
        $this->post('/login', ['email' => $this->user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 'nobody@zavero-tests.invalid', 'password' => 'Right-Pass-1'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => '', 'password' => ''])->assertSessionHasErrors(['email', 'password']);
    }

    public function test_the_wrong_password_and_unknown_email_get_the_same_answer(): void
    {
        $this->post('/login', ['email' => $this->user->email, 'password' => 'wrong']);
        $first = session('errors')->get('email')[0];
        $this->post('/login', ['email' => 'nobody@zavero-tests.invalid', 'password' => 'wrong']);
        $second = session('errors')->get('email')[0];

        $this->assertSame($first, $second, 'The sign-in message must not reveal whether an email exists.');
    }

    public function test_signing_out_ends_the_session(): void
    {
        $this->actingAs($this->user);

        $this->post('/logout')->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_a_visitor_cannot_use_the_sign_out_address(): void
    {
        $this->post('/logout')->assertRedirect(route('login'));
    }

    // ── Forgot and reset password ────────────────────────────────────

    public function test_the_forgot_password_page_opens(): void
    {
        $this->get('/forgot-password')->assertOk();
    }

    public function test_a_reset_link_is_sent_to_a_known_email_only(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => $this->user->email])->assertSessionHas('status');
        Notification::assertSentTo($this->user, ResetPassword::class);

        // F13: an unknown email gets the very same answer, but no email is sent.
        Notification::fake();
        $this->post('/forgot-password', ['email' => 'nobody@zavero-tests.invalid'])
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();
        Notification::assertNothingSent();

        $this->post('/forgot-password', ['email' => 'not-an-email'])->assertSessionHasErrors('email');
    }

    public function test_the_answer_is_identical_for_known_and_unknown_emails(): void
    {
        Notification::fake();

        $known = $this->post('/forgot-password', ['email' => $this->user->email]);
        $unknown = $this->post('/forgot-password', ['email' => 'nobody@zavero-tests.invalid']);

        $expected = 'Reset Link has been sent to your email – if you do not receive please make sure you type your email correctly';
        $known->assertSessionHas('status', $expected);
        $unknown->assertSessionHas('status', $expected);
        $this->assertSame($known->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame($known->headers->get('Location'), $unknown->headers->get('Location'));
    }

    public function test_asking_twice_in_a_row_does_not_reveal_the_account(): void
    {
        // The broker throttles a second request for a real user; that must
        // look exactly like a request for an address that does not exist.
        Notification::fake();
        $this->post('/forgot-password', ['email' => $this->user->email]);
        $this->post('/forgot-password', ['email' => $this->user->email])
            ->assertSessionHas('status')->assertSessionHasNoErrors();
    }

    public function test_the_reset_page_opens_with_the_token(): void
    {
        $this->get('/reset-password/some-token?email=' . urlencode($this->user->email))->assertOk();
    }

    public function test_a_valid_link_sets_a_new_password_and_works_only_once(): void
    {
        $token = Password::broker()->createToken($this->user);
        $body = ['token' => $token, 'email' => $this->user->email, 'password' => 'Brand-New-Pass-2', 'password_confirmation' => 'Brand-New-Pass-2'];

        $this->post('/reset-password', $body)->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('Brand-New-Pass-2', $this->user->fresh()->password));
        $this->assertFalse(Hash::check('Right-Pass-1', $this->user->fresh()->password));

        $again = ['password' => 'Another-Pass-3', 'password_confirmation' => 'Another-Pass-3'] + $body;
        $this->post('/reset-password', $again)->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('Brand-New-Pass-2', $this->user->fresh()->password), 'A used reset link must not work a second time.');
    }

    public function test_a_wrong_token_or_a_weak_password_changes_nothing(): void
    {
        $token = Password::broker()->createToken($this->user);

        $this->post('/reset-password', ['token' => 'wrong-token', 'email' => $this->user->email, 'password' => 'Brand-New-Pass-2', 'password_confirmation' => 'Brand-New-Pass-2'])
            ->assertSessionHasErrors('email');
        $this->post('/reset-password', ['token' => $token, 'email' => $this->user->email, 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->post('/reset-password', ['token' => $token, 'email' => $this->user->email, 'password' => 'Brand-New-Pass-2', 'password_confirmation' => 'Different-Pass-9'])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('Right-Pass-1', $this->user->fresh()->password));
    }

    // ── Changing and confirming the password ─────────────────────────

    public function test_the_password_can_be_changed_with_the_current_one(): void
    {
        $this->actingAs($this->user);

        $this->put('/password', ['current_password' => 'Right-Pass-1', 'password' => 'Changed-Pass-4', 'password_confirmation' => 'Changed-Pass-4'])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('Changed-Pass-4', $this->user->fresh()->password));
    }

    public function test_the_password_is_not_changed_with_a_wrong_current_one_or_a_weak_new_one(): void
    {
        $this->actingAs($this->user);

        $this->put('/password', ['current_password' => 'wrong', 'password' => 'Changed-Pass-4', 'password_confirmation' => 'Changed-Pass-4'])
            ->assertSessionHasErrors('current_password');
        $this->put('/password', ['current_password' => 'Right-Pass-1', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->put('/password', ['current_password' => 'Right-Pass-1', 'password' => 'Changed-Pass-4', 'password_confirmation' => 'nope'])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('Right-Pass-1', $this->user->fresh()->password));
    }

    public function test_confirming_the_password(): void
    {
        $this->actingAs($this->user);

        $this->get('/confirm-password')->assertOk();
        $this->post('/confirm-password', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post('/confirm-password', ['password' => 'Right-Pass-1'])->assertRedirect()->assertSessionHas('auth.password_confirmed_at');
    }

    // ── Profile ──────────────────────────────────────────────────────

    public function test_the_profile_page_opens_and_the_name_and_email_can_be_changed(): void
    {
        $this->actingAs($this->user);
        $this->get('/profile')->assertOk();

        $this->patch('/profile', ['name' => 'New Name', 'email' => 'changed-' . uniqid() . '@zavero-tests.invalid'])->assertRedirect(route('profile.edit'));

        $this->assertSame('New Name', $this->user->fresh()->name);
    }

    public function test_after_changing_the_email_the_user_is_not_locked_out(): void
    {
        $this->actingAs($this->user);

        $this->patch('/profile', ['name' => 'Same', 'email' => 'moved-' . uniqid() . '@zavero-tests.invalid'])->assertRedirect();

        $this->assertNull($this->user->fresh()->email_verified_at);
        $this->get('/profile')->assertOk();
        $this->get("/companies/{$this->scn->companyId}/statistica")->assertOk();
    }

    public function test_profile_rules(): void
    {
        $takenEmail = 'taken-' . uniqid() . '@zavero-tests.invalid';
        DB::table('users')->insert([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Other',
            'email' => $takenEmail, 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->user);

        $this->patch('/profile', ['name' => '', 'email' => $this->user->email])->assertSessionHasErrors('name');
        $this->patch('/profile', ['name' => 'X', 'email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->patch('/profile', ['name' => 'X', 'email' => $takenEmail])->assertSessionHasErrors('email');
        $this->patch('/profile', ['name' => 'X', 'email' => 'UPPER@zavero-tests.invalid'])->assertSessionHasErrors('email');
    }

    public function test_the_user_can_keep_their_own_email_when_saving_the_profile(): void
    {
        $this->actingAs($this->user);

        $this->patch('/profile', ['name' => 'Renamed', 'email' => $this->user->email])->assertSessionHasNoErrors();

        $this->assertSame('Renamed', $this->user->fresh()->name);
    }

    public function test_a_user_can_delete_their_own_account_only_with_the_password(): void
    {
        $this->actingAs($this->user);

        $this->delete('/profile', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertSame(1, User::where('id', $this->user->id)->count());

        $this->delete('/profile', ['password' => 'Right-Pass-1'])->assertRedirect('/');

        $this->assertSame(0, User::where('id', $this->user->id)->count());
        $this->assertGuest();
    }

    // ── Email verification addresses (F12) ───────────────────────────

    public function test_the_email_verification_addresses_do_not_crash(): void
    {
        $this->actingAs($this->user);

        $this->get('/verify-email')->assertRedirect();
        $this->post('/email/verification-notification')->assertRedirect();
    }

    public function test_an_unsigned_verification_link_is_refused(): void
    {
        $this->actingAs($this->user);

        $this->get("/verify-email/{$this->user->id}/" . sha1($this->user->email))->assertForbidden();
    }
}
