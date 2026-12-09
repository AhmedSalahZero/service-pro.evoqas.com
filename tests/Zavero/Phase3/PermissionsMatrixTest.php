<?php

namespace Tests\Zavero\Phase3;

// ══════════════════════════════════════════════════════════════════
//  PermissionsMatrixTest
//  The Company Admin decides, per role and per feature, who may
//  View / Create / Edit / Delete. Company Admin is always allowed.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class PermissionsMatrixTest extends ZaveroTestCase
{
    private PlanScenario $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scn->plan();
        $this->other = new PlanScenario();
        PermissionService::flush();
    }

    private function user(string $role, ?PlanScenario $c = null): User
    {
        $c ??= $this->scn;
        $id = DB::table('users')->insertGetId([
            'company_id' => $c->companyId, 'is_super_admin' => 0, 'role' => $role, 'is_active' => 1,
            'name' => "T {$role}", 'email' => uniqid() . '@zavero-tests.invalid',
            'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::findOrFail($id);
    }

    private function cell(string $role, string $feature, array $flags, ?int $companyId = null): void
    {
        $companyId ??= $this->scn->companyId;
        $m = PermissionService::matrix($companyId, $role);
        $m[$feature] = array_merge($m[$feature], $flags);
        PermissionService::save($companyId, $role, $m);
        PermissionService::flush();
    }

    private function url(string $path): string { return "/companies/{$this->scn->companyId}/{$path}"; }

    public function test_company_admin_may_always_do_everything(): void
    {
        $admin = $this->user('company_admin');
        $this->assertNull(PermissionService::forUser($admin));
        $this->actingAs($admin)->get($this->url('settings'))->assertOk();
    }

    public function test_a_viewer_may_view_but_not_write_by_default(): void
    {
        $v = $this->user('viewer');
        $this->actingAs($v)->get($this->url('settings'))->assertOk();
        $this->actingAs($v)->post($this->url('settings/customers'), ['customer_name' => 'X'])->assertForbidden();
    }

    public function test_view_off_closes_the_screen(): void
    {
        $this->cell('viewer', 'settings', ['view' => false]);
        $this->actingAs($this->user('viewer'))->get($this->url('settings'))->assertForbidden();
    }

    public function test_switching_create_on_lets_a_viewer_create_but_not_change_or_delete(): void
    {
        $this->cell('viewer', 'settings', ['view' => true, 'create' => true]);
        $m = PermissionService::matrix($this->scn->companyId, 'viewer')['settings'];
        $this->assertTrue($m['create']);
        $this->assertFalse($m['edit']);
        $this->assertFalse($m['delete']);
        $this->assertTrue(PermissionService::can($this->user('viewer'), 'settings', 'create'));
        $this->assertFalse(PermissionService::can($this->user('viewer'), 'settings', 'delete'));
    }

    public function test_an_analyst_can_be_given_delete(): void
    {
        $a = $this->user('analyst');
        $this->assertFalse(PermissionService::can($a, 'contracts', 'delete'));
        $this->cell('analyst', 'contracts', ['delete' => true]);
        $this->assertTrue(PermissionService::can($a, 'contracts', 'delete'));
    }

    public function test_create_edit_delete_without_view_are_forced_off(): void
    {
        PermissionService::save($this->scn->companyId, 'analyst', ['sales' => ['view' => false, 'create' => true, 'edit' => true, 'delete' => true]]);
        PermissionService::flush();
        $this->assertSame(
            ['view' => false, 'create' => false, 'edit' => false, 'delete' => false],
            PermissionService::matrix($this->scn->companyId, 'analyst')['sales']
        );
    }

    public function test_the_matrix_belongs_to_one_company_only(): void
    {
        $this->cell('viewer', 'settings', ['view' => false]);
        $this->assertFalse(PermissionService::can($this->user('viewer'), 'settings', 'view'));
        $this->assertTrue(PermissionService::can($this->user('viewer', $this->other), 'settings', 'view'));
    }

    public function test_reset_goes_back_to_the_standard_permissions(): void
    {
        $this->cell('viewer', 'settings', ['view' => false]);
        PermissionService::reset($this->scn->companyId, 'viewer');
        PermissionService::flush();
        $this->assertTrue(PermissionService::can($this->user('viewer'), 'settings', 'view'));
    }

    public function test_only_the_company_admin_can_open_and_save_the_permissions_page(): void
    {
        foreach (['manager', 'sales_manager', 'analyst', 'viewer'] as $role) {
            $this->actingAs($this->user($role))->get($this->url('permissions'))->assertForbidden();
            $this->actingAs($this->user($role))->put($this->url('permissions/viewer'), ['matrix' => []])->assertForbidden();
        }
        $this->actingAs($this->user('company_admin'))->get($this->url('permissions'))->assertOk();
    }

    public function test_company_admin_saves_a_role_through_the_page(): void
    {
        $matrix = PermissionService::matrix($this->scn->companyId, 'viewer');
        $matrix['settings'] = ['view' => false, 'create' => false, 'edit' => false, 'delete' => false];
        $this->actingAs($this->user('company_admin'))
            ->put($this->url('permissions/viewer'), ['matrix' => $matrix])->assertRedirect();
        PermissionService::flush();
        $this->assertFalse(PermissionService::can($this->user('viewer'), 'settings', 'view'));
    }

    public function test_an_unknown_role_cannot_be_saved_and_company_admin_cannot_be_edited(): void
    {
        $admin = $this->user('company_admin');
        $this->actingAs($admin)->put($this->url('permissions/company_admin'), ['matrix' => []])->assertNotFound();
        $this->actingAs($admin)->put($this->url('permissions/nonsense'), ['matrix' => []])->assertNotFound();
    }

    public function test_another_company_admin_cannot_change_this_companys_permissions(): void
    {
        $x = $this->user('company_admin', $this->other);
        $this->actingAs($x)->put($this->url('permissions/viewer'), ['matrix' => []])->assertForbidden();
        $this->actingAs($x)->get($this->url('permissions'))->assertForbidden();
    }

    public function test_the_logged_in_page_receives_the_users_permissions(): void
    {
        $this->cell('viewer', 'settings', ['view' => false]);
        $this->actingAs($this->user('viewer'))->get('/dashboard')
            ->assertInertia(fn ($p) => $p->where('auth.permissions.settings.view', false)->where('auth.permissions.contracts.view', true));
    }

    public function test_a_refusal_names_the_feature_in_plain_words(): void
    {
        $v = $this->user('viewer');
        $this->actingAs($v)->get($this->url('permissions'))
            ->assertForbidden()->assertSee('Company Admin area', false)->assertDontSee('_admin', false);
        $this->cell('viewer', 'contracts', ['view' => false]);
        $this->actingAs($v)->get($this->url('contracts'))
            ->assertForbidden()->assertSee('Contract Analysis', false);
    }
}
