<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  UsersTest  (Step 2 - the normal working path of user management)
//
//  The existing security tests only prove the wrong people are turned away.
//  This file proves the right people can do the job, and the business rules:
//   - Super Admin sees every company's users; a Company Admin only their own
//   - maximum 3 Company Admins per company
//   - a Company Admin's personal user-creation limit (max_users)
//   - passwords are stored hashed; blank password on edit keeps the old one
//   - email is unique; roles are limited to the five known roles
//   - nobody can delete or deactivate themselves
//   - Manager / Analyst / Viewer cannot manage users at all
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class UsersTest extends ZaveroTestCase
{
    private PlanScenario $other;
    private User $admin;      // Company Admin of $this->scn

    protected function setUp(): void
    {
        parent::setUp();
        $this->other = new PlanScenario();
        $this->admin = User::findOrFail($this->scn->userId);
        $this->actingAs($this->admin);
    }

    private function makeUser(PlanScenario $c, string $role = 'viewer', array $o = []): User
    {
        $id = DB::table('users')->insertGetId($o + [
            'company_id' => $c->companyId, 'is_super_admin' => 0, 'role' => $role, 'is_active' => 1,
            'name' => "User {$role} " . uniqid(), 'email' => uniqid() . '@zavero-tests.invalid',
            'password' => bcrypt('old-password'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::findOrFail($id);
    }

    private function superAdmin(): User
    {
        $id = DB::table('users')->insertGetId([
            'company_id' => null, 'is_super_admin' => 1, 'role' => 'company_admin', 'is_active' => 1, 'name' => 'Super',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::findOrFail($id);
    }

    private function body(array $o = []): array
    {
        return $o + [
            'name' => 'New Person', 'email' => 'new-' . uniqid() . '@zavero-tests.invalid',
            'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1',
            'company_id' => $this->scn->companyId, 'role' => 'analyst',
        ];
    }

    private function props(string $url): array
    {
        return json_decode(json_encode($this->withoutVite()->get($url)->assertOk()->viewData('page')['props']), true);
    }

    // ── The list ─────────────────────────────────────────────────────

    public function test_a_company_admin_sees_only_their_own_companys_users(): void
    {
        $mine = $this->makeUser($this->scn, 'analyst', ['name' => 'Mine Analyst']);
        $this->makeUser($this->other, 'viewer', ['name' => 'Theirs Viewer']);

        $names = array_column($this->props('/users')['users'], 'name');

        $this->assertContains('Mine Analyst', $names);
        $this->assertNotContains('Theirs Viewer', $names);
    }

    public function test_a_super_admin_sees_every_companys_users_but_not_super_admins(): void
    {
        $this->makeUser($this->scn, 'analyst', ['name' => 'Mine Analyst']);
        $this->makeUser($this->other, 'viewer', ['name' => 'Theirs Viewer']);
        $super = $this->superAdmin();
        $this->actingAs($super);

        $p = $this->props('/users');
        $names = array_column($p['users'], 'name');

        $this->assertContains('Mine Analyst', $names);
        $this->assertContains('Theirs Viewer', $names);
        $this->assertNotContains('Super', $names);
        $this->assertSame('super_admin', $p['authRole']);
        $this->assertNotEmpty($p['companies']);
    }

    public function test_only_company_admins_and_super_admins_can_open_the_user_pages(): void
    {
        foreach (['manager', 'sales_manager', 'analyst', 'viewer'] as $role) {
            $this->actingAs($this->makeUser($this->scn, $role));
            $this->get('/users')->assertForbidden();
            $this->get('/users/create')->assertForbidden();
            $this->post('/users', $this->body())->assertForbidden();
        }
    }

    public function test_the_create_page_offers_only_the_admins_own_company_and_shows_the_limit(): void
    {
        DB::table('users')->where('id', $this->admin->id)->update(['max_users' => 5]);
        $this->actingAs($this->admin->fresh());

        $p = $this->props('/users/create');

        $this->assertSame([$this->scn->companyId], array_column($p['companies'], 'id'));
        $this->assertSame(5, $p['userLimit']);
        $this->assertSame(1, $p['userCount']);
        $this->assertCount(5, $p['roles']);
    }

    // ── Creating ─────────────────────────────────────────────────────

    public function test_a_company_admin_creates_a_user_in_their_own_company(): void
    {
        $this->post('/users', $this->body(['email' => 'a@zavero-tests.invalid', 'job_title' => 'Accountant', 'phone' => '0100']))
            ->assertRedirect(route('users.index'));

        $u = User::where('email', 'a@zavero-tests.invalid')->first();
        $this->assertNotNull($u);
        $this->assertSame($this->scn->companyId, (int) $u->company_id);
        $this->assertSame('analyst', $u->role);
        $this->assertSame('Accountant', $u->job_title);
        $this->assertTrue((bool) $u->is_active);
        $this->assertFalse((bool) $u->is_super_admin);
        $this->assertNull($u->max_users);
        $this->assertNotSame('secret-pass-1', $u->password, 'The password must be stored hashed.');
        $this->assertTrue(Hash::check('secret-pass-1', $u->password));
    }

    public function test_a_company_admin_cannot_create_a_user_in_another_company(): void
    {
        $this->post('/users', $this->body(['company_id' => $this->other->companyId, 'email' => 'x@zavero-tests.invalid']))->assertForbidden();

        $this->assertSame(0, User::where('email', 'x@zavero-tests.invalid')->count());
    }

    public function test_user_rules(): void
    {
        $this->makeUser($this->scn, 'viewer', ['email' => 'taken@zavero-tests.invalid']);

        $this->post('/users', $this->body(['email' => 'taken@zavero-tests.invalid']))->assertSessionHasErrors('email');
        $this->post('/users', $this->body(['email' => 'not-an-email']))->assertSessionHasErrors('email');
        $this->post('/users', $this->body(['name' => '']))->assertSessionHasErrors('name');
        $this->post('/users', $this->body(['password' => 'short', 'password_confirmation' => 'short']))->assertSessionHasErrors('password');
        $this->post('/users', $this->body(['password_confirmation' => 'different-one']))->assertSessionHasErrors('password');
        $this->post('/users', $this->body(['role' => 'super_admin']))->assertSessionHasErrors('role');
        $this->post('/users', $this->body(['role' => 'boss']))->assertSessionHasErrors('role');
        $this->post('/users', $this->body(['company_id' => 999999]))->assertSessionHasErrors('company_id');
    }

    public function test_a_company_can_have_at_most_three_company_admins(): void
    {
        // the company already has 1 admin; two more are allowed
        $this->post('/users', $this->body(['role' => 'company_admin']))->assertRedirect();
        $this->post('/users', $this->body(['role' => 'company_admin']))->assertRedirect();
        $this->assertSame(3, User::where('company_id', $this->scn->companyId)->where('role', 'company_admin')->count());

        $this->post('/users', $this->body(['role' => 'company_admin', 'email' => 'fourth@zavero-tests.invalid']))->assertStatus(422);

        $this->assertSame(3, User::where('company_id', $this->scn->companyId)->where('role', 'company_admin')->count());
        $this->assertSame(0, User::where('email', 'fourth@zavero-tests.invalid')->count());
    }

    public function test_the_admin_limit_is_per_company(): void
    {
        $this->post('/users', $this->body(['role' => 'company_admin']));
        $this->post('/users', $this->body(['role' => 'company_admin']));

        $this->actingAs($this->superAdmin());
        $this->post('/users', $this->body(['role' => 'company_admin', 'company_id' => $this->other->companyId]))->assertRedirect();

        $this->assertSame(2, User::where('company_id', $this->other->companyId)->where('role', 'company_admin')->count());
    }

    public function test_a_company_admins_personal_user_limit_stops_creation(): void
    {
        DB::table('users')->where('id', $this->admin->id)->update(['max_users' => 2]);
        $this->actingAs($this->admin->fresh());

        $this->post('/users', $this->body(['email' => 'one@zavero-tests.invalid']))->assertRedirect();   // now 2 users = the limit
        $this->post('/users', $this->body(['email' => 'two@zavero-tests.invalid']))->assertStatus(422);

        $this->assertSame(0, User::where('email', 'two@zavero-tests.invalid')->count());
    }

    public function test_with_no_limit_set_a_company_admin_can_keep_adding_users(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/users', $this->body(['email' => "u$i@zavero-tests.invalid"]))->assertRedirect();
        }

        $this->assertSame(6, User::where('company_id', $this->scn->companyId)->count());
    }

    public function test_a_super_admin_can_create_users_in_any_company_and_set_a_limit_for_an_admin(): void
    {
        $this->actingAs($this->superAdmin());

        $this->post('/users', $this->body(['company_id' => $this->other->companyId, 'role' => 'company_admin', 'email' => 'boss@zavero-tests.invalid', 'max_users' => 7]))->assertRedirect();
        $this->post('/users', $this->body(['company_id' => $this->other->companyId, 'role' => 'viewer', 'email' => 'v@zavero-tests.invalid', 'max_users' => 7]))->assertRedirect();

        $this->assertSame(7, (int) User::where('email', 'boss@zavero-tests.invalid')->value('max_users'));
        $this->assertNull(User::where('email', 'v@zavero-tests.invalid')->value('max_users'), 'A limit only makes sense for a Company Admin.');
        $this->assertSame($this->other->companyId, (int) User::where('email', 'v@zavero-tests.invalid')->value('company_id'));
    }

    // ── Editing ──────────────────────────────────────────────────────

    public function test_a_user_can_be_edited_and_a_blank_password_keeps_the_old_one(): void
    {
        $u = $this->makeUser($this->scn, 'viewer');

        $this->put("/users/{$u->id}", $this->body(['name' => 'Renamed', 'email' => $u->email, 'role' => 'manager', 'password' => '', 'password_confirmation' => '']))
            ->assertRedirect(route('users.index'));

        $u->refresh();
        $this->assertSame('Renamed', $u->name);
        $this->assertSame('manager', $u->role);
        $this->assertTrue(Hash::check('old-password', $u->password), 'A blank password must not change the password.');
    }

    public function test_a_new_password_replaces_the_old_one(): void
    {
        $u = $this->makeUser($this->scn, 'viewer');

        $this->put("/users/{$u->id}", $this->body(['email' => $u->email, 'role' => 'viewer', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass']))->assertRedirect();

        $this->assertTrue(Hash::check('brand-new-pass', $u->fresh()->password));
    }

    public function test_an_edit_cannot_use_an_email_that_belongs_to_someone_else_but_can_keep_its_own(): void
    {
        $a = $this->makeUser($this->scn, 'viewer', ['email' => 'a@zavero-tests.invalid']);
        $b = $this->makeUser($this->scn, 'viewer', ['email' => 'b@zavero-tests.invalid']);

        $this->put("/users/{$b->id}", $this->body(['email' => 'a@zavero-tests.invalid', 'role' => 'viewer']))->assertSessionHasErrors('email');
        $this->put("/users/{$b->id}", $this->body(['email' => 'b@zavero-tests.invalid', 'role' => 'viewer']))->assertRedirect();
    }

    public function test_a_company_admin_cannot_move_a_user_to_another_company_or_edit_a_foreign_user(): void
    {
        $mine   = $this->makeUser($this->scn, 'viewer');
        $theirs = $this->makeUser($this->other, 'viewer');

        $this->put("/users/{$mine->id}", $this->body(['email' => $mine->email, 'company_id' => $this->other->companyId]))->assertForbidden();
        $this->put("/users/{$theirs->id}", $this->body(['email' => $theirs->email, 'company_id' => $this->other->companyId]))->assertForbidden();
        $this->get("/users/{$theirs->id}/edit")->assertForbidden();

        $this->assertSame($this->scn->companyId, (int) $mine->fresh()->company_id);
    }

    public function test_the_edit_page_opens_for_a_user_of_the_same_company(): void
    {
        $u = $this->makeUser($this->scn, 'analyst', ['name' => 'Edit Me']);

        $p = $this->props("/users/{$u->id}/edit");

        $this->assertSame('Edit Me', $p['user']['name']);
        $this->assertSame([$this->scn->companyId], array_column($p['companies'], 'id'));
    }

    public function test_promoting_a_user_to_company_admin_respects_the_limit_of_three(): void
    {
        $this->post('/users', $this->body(['role' => 'company_admin']));
        $this->post('/users', $this->body(['role' => 'company_admin']));   // now 3 admins
        $u = $this->makeUser($this->scn, 'viewer');

        $this->put("/users/{$u->id}", $this->body(['email' => $u->email, 'role' => 'company_admin']))->assertStatus(422);

        $this->assertSame('viewer', $u->fresh()->role);
    }

    public function test_an_existing_company_admin_can_be_edited_when_the_company_is_at_the_limit(): void
    {
        $this->post('/users', $this->body(['role' => 'company_admin', 'email' => 'second@zavero-tests.invalid']));
        $this->post('/users', $this->body(['role' => 'company_admin']));
        $second = User::where('email', 'second@zavero-tests.invalid')->first();

        $this->put("/users/{$second->id}", $this->body(['email' => $second->email, 'role' => 'company_admin', 'name' => 'Still admin']))->assertRedirect();

        $this->assertSame('Still admin', $second->fresh()->name);
    }

    public function test_only_a_super_admin_changes_the_user_limit_of_an_admin(): void
    {
        $second = $this->makeUser($this->scn, 'company_admin', ['max_users' => 3]);

        $this->put("/users/{$second->id}", $this->body(['email' => $second->email, 'role' => 'company_admin', 'max_users' => 50]))->assertRedirect();
        $this->assertSame(3, (int) $second->fresh()->max_users, 'A Company Admin must not raise a limit set by the Super Admin.');

        $this->actingAs($this->superAdmin());
        $this->put("/users/{$second->id}", $this->body(['email' => $second->email, 'role' => 'company_admin', 'max_users' => 50]))->assertRedirect();
        $this->assertSame(50, (int) $second->fresh()->max_users);

        $this->put("/users/{$second->id}", $this->body(['email' => $second->email, 'role' => 'manager', 'max_users' => 50]))->assertRedirect();
        $this->assertNull($second->fresh()->max_users);
    }

    // ── Deleting and switching on/off ────────────────────────────────

    public function test_a_company_admin_can_delete_a_colleague_but_not_themselves_or_a_foreign_user(): void
    {
        $mine   = $this->makeUser($this->scn, 'viewer');
        $theirs = $this->makeUser($this->other, 'viewer');

        $this->delete("/users/{$mine->id}")->assertRedirect(route('users.index'));
        $this->assertSame(0, User::where('id', $mine->id)->count());

        $this->delete("/users/{$this->admin->id}")->assertForbidden();
        $this->assertSame(1, User::where('id', $this->admin->id)->count());

        $this->delete("/users/{$theirs->id}")->assertForbidden();
        $this->assertSame(1, User::where('id', $theirs->id)->count());
    }

    public function test_a_user_can_be_switched_off_and_on_but_not_by_themselves(): void
    {
        $u = $this->makeUser($this->scn, 'viewer');

        $this->patch("/users/{$u->id}/toggle-active")->assertRedirect();
        $this->assertFalse((bool) $u->fresh()->is_active);

        $this->patch("/users/{$u->id}/toggle-active")->assertRedirect();
        $this->assertTrue((bool) $u->fresh()->is_active);

        $this->patch("/users/{$this->admin->id}/toggle-active")->assertForbidden();
        $this->assertTrue((bool) $this->admin->fresh()->is_active);
    }

    public function test_a_company_admin_cannot_switch_off_a_foreign_user(): void
    {
        $theirs = $this->makeUser($this->other, 'viewer');

        $this->patch("/users/{$theirs->id}/toggle-active")->assertForbidden();

        $this->assertTrue((bool) $theirs->fresh()->is_active);
    }

    public function test_a_super_admin_can_delete_and_switch_any_user(): void
    {
        $theirs = $this->makeUser($this->other, 'viewer');
        $this->actingAs($this->superAdmin());

        $this->patch("/users/{$theirs->id}/toggle-active")->assertRedirect();
        $this->assertFalse((bool) $theirs->fresh()->is_active);

        $this->delete("/users/{$theirs->id}")->assertRedirect();
        $this->assertSame(0, User::where('id', $theirs->id)->count());
    }
}
