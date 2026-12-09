<?php

namespace Tests\Zavero\Phase6;

// ══════════════════════════════════════════════════════════════════
//  PriceCalculatorPagesTest  (Price Calculator - screens and saving)
//
//  Checked: the pages open, the SERVER works out the price (not the browser),
//  saving / editing / deleting, pricing plans (a plan that still has
//  calculators cannot be deleted), conversion to another currency, plain
//  error messages, the company wall and the viewer rule.
//
//  Worked example (same as the engine test): manpower 10 days x 1,000,
//  other costs 2,000, sales & marketing 10% of price, tax 20%, net profit 20%,
//  VAT 14%, 10 days  ->  price 18,461.54 ; with VAT 21,046.15.
// ══════════════════════════════════════════════════════════════════

use App\Models\PricingCalculator;
use App\Models\PricingPlan;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class PriceCalculatorPagesTest extends ZaveroTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionService::flush();
        $this->admin = User::findOrFail($this->scn->userId);
    }

    private function url(string $path = '', ?PlanScenario $c = null): string
    {
        $c ??= $this->scn;
        return "/companies/{$c->companyId}/tools/price-calculator" . $path;
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'name' => 'Audit', 'calc_date' => '2026-12-07', 'delivery_days' => 10,
            'corporate_tax_pct' => 20, 'net_profit_pct' => 20, 'vat_pct' => 14, 'price_sensitivity_pct' => 10,
            'lines' => [
                ['line_group' => 'manpower', 'label' => 'Consultant', 'quantity' => 10, 'unit_cost' => 1000],
                ['line_group' => 'other_direct', 'label' => 'Travel', 'quantity' => 1, 'unit_cost' => 2000, 'pct_of_price' => 0],
                ['line_group' => 'sales_marketing', 'label' => 'Commission', 'quantity' => 0, 'unit_cost' => 0, 'pct_of_price' => 10],
            ],
        ], $over);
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

    public function test_pages_open(): void
    {
        $this->actingAs($this->admin)->get($this->url())->assertOk();
        $this->actingAs($this->admin)->get($this->url('/create'))->assertOk();
    }

    public function test_the_server_works_out_the_price(): void
    {
        $r = $this->actingAs($this->admin)->postJson($this->url('/calculate'), $this->payload())->assertOk();
        $this->assertMoney(18461.54, $r->json('results.price_ex_vat'));
        $this->assertMoney(21046.15, $r->json('results.price_inc_vat'));
        $this->assertMoney(3692.31, $r->json('results.net_profit'));
        $this->assertNull($r->json('converted'));
    }

    public function test_freelancer_lines_count_only_when_switched_on(): void
    {
        $lines = $this->payload()['lines'];
        $lines[] = ['line_group' => 'freelancer', 'label' => 'Freelancer', 'quantity' => 5, 'unit_cost' => 400];

        $off = $this->actingAs($this->admin)->postJson($this->url('/calculate'), $this->payload(['lines' => $lines]))->json('results.total_fixed_cost');
        $on  = $this->actingAs($this->admin)->postJson($this->url('/calculate'), $this->payload(['lines' => $lines, 'use_freelancer' => true]))->json('results.total_fixed_cost');

        $this->assertMoney(12000, $off);
        $this->assertMoney(14000, $on);
    }

    public function test_conversion_to_another_currency(): void
    {
        $r = $this->actingAs($this->admin)->postJson($this->url('/calculate'),
            $this->payload(['foreign_currency' => 'USD', 'exchange_rate' => 50]))->assertOk();
        $this->assertSame('USD', $r->json('converted.currency'));
        $this->assertMoney(369.23, $r->json('converted.price_ex_vat'));
    }

    public function test_a_currency_needs_a_rate_and_only_listed_currencies_work(): void
    {
        $this->actingAs($this->admin)->postJson($this->url('/calculate'), $this->payload(['foreign_currency' => 'USD']))
            ->assertStatus(422)->assertJsonValidationErrors('exchange_rate');
        $this->actingAs($this->admin)->postJson($this->url('/calculate'), $this->payload(['foreign_currency' => 'JPY', 'exchange_rate' => 2]))
            ->assertStatus(422)->assertJsonValidationErrors('foreign_currency');
        $this->actingAs($this->admin)->postJson($this->url('/calculate'), $this->payload(['foreign_currency' => 'USD', 'exchange_rate' => 0]))
            ->assertStatus(422);
    }

    public function test_impossible_targets_give_a_plain_message_not_a_crash(): void
    {
        $r = $this->actingAs($this->admin)->postJson($this->url('/calculate'), $this->payload(['net_profit_pct' => 95, 'corporate_tax_pct' => 0]));
        $r->assertStatus(422);
        $this->assertStringContainsString('100%', $r->json('message'));
    }

    public function test_save_edit_and_delete(): void
    {
        $id = $this->actingAs($this->admin)->postJson($this->url(), $this->payload())->assertOk()->json('id');
        $this->assertMoney(18461.54, PricingCalculator::findOrFail($id)->price_ex_vat);
        $this->assertSame(3, PricingCalculator::findOrFail($id)->lines()->count());

        $lines = $this->payload()['lines'];
        $lines[1]['unit_cost'] = 4000;   // other costs 2,000 -> 4,000
        $this->actingAs($this->admin)->putJson($this->url("/{$id}"), $this->payload(['lines' => $lines]))->assertOk();
        $this->assertMoney(14000, PricingCalculator::findOrFail($id)->total_fixed_cost);
        $this->assertSame(3, PricingCalculator::findOrFail($id)->lines()->count());

        $this->actingAs($this->admin)->get($this->url("/{$id}/edit"))->assertOk();
        $this->actingAs($this->admin)->delete($this->url("/{$id}"))->assertRedirect();
        $this->assertNull(PricingCalculator::find($id));
        $this->assertSame(0, DB::table('pricing_calculator_lines')->where('pricing_calculator_id', $id)->count());
    }

    public function test_saving_needs_a_name_a_date_and_a_line(): void
    {
        $this->actingAs($this->admin)->postJson($this->url(), ['delivery_days' => 5])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'calc_date', 'lines']);
    }

    public function test_service_item_details_are_copied_from_the_company_data(): void
    {
        $si = $this->scn->serviceItem('Advisory');
        $id = $this->actingAs($this->admin)->postJson($this->url(), $this->payload(['service_item_id' => $si, 'service_nature' => 'retainer']))->json('id');
        $c = PricingCalculator::findOrFail($id);
        $this->assertSame('Advisory', $c->service_item_name);
        $this->assertSame('Consulting', $c->service_category_name);
    }

    public function test_pricing_plans_rename_and_delete_rule(): void
    {
        $this->actingAs($this->admin)->post($this->url('/plans'), ['name' => '2027 List'])->assertRedirect();
        $plan = PricingPlan::where('company_id', $this->scn->companyId)->firstOrFail();

        $this->actingAs($this->admin)->post($this->url('/plans'), ['name' => '2027 List'])->assertSessionHasErrors('name');

        $this->actingAs($this->admin)->put($this->url("/plans/{$plan->id}"), ['name' => '2028 List'])->assertRedirect();
        $this->assertSame('2028 List', $plan->fresh()->name);

        $id = $this->actingAs($this->admin)->postJson($this->url(), $this->payload(['pricing_plan_id' => $plan->id]))->json('id');
        $this->actingAs($this->admin)->delete($this->url("/plans/{$plan->id}"))->assertSessionHasErrors('plan');
        $this->assertNotNull(PricingPlan::find($plan->id));

        $this->actingAs($this->admin)->delete($this->url("/{$id}"));
        $this->actingAs($this->admin)->delete($this->url("/plans/{$plan->id}"))->assertRedirect();
        $this->assertNull(PricingPlan::find($plan->id));
    }

    public function test_another_companys_plan_or_item_cannot_be_used(): void
    {
        $other = new PlanScenario();
        $foreignPlan = PricingPlan::create(['company_id' => $other->companyId, 'name' => 'Theirs', 'created_by' => $other->userId]);

        $this->actingAs($this->admin)->postJson($this->url(), $this->payload(['pricing_plan_id' => $foreignPlan->id]))
            ->assertStatus(422)->assertJsonValidationErrors('pricing_plan_id');
        $this->actingAs($this->admin)->postJson($this->url(), $this->payload(['service_item_id' => $other->serviceItem('Theirs')]))
            ->assertStatus(422)->assertJsonValidationErrors('service_item_id');
        $this->actingAs($this->admin)->put($this->url("/plans/{$foreignPlan->id}"), ['name' => 'Mine now'])->assertNotFound();
    }

    public function test_another_companys_admin_is_locked_out(): void
    {
        $id = $this->actingAs($this->admin)->postJson($this->url(), $this->payload())->json('id');
        $other = new PlanScenario();
        $stranger = User::findOrFail($other->userId);

        $this->actingAs($stranger)->get($this->url())->assertForbidden();
        $this->actingAs($stranger)->get($this->url("/{$id}/edit"))->assertForbidden();
        $this->actingAs($stranger)->delete($this->url("/{$id}"))->assertForbidden();
        $this->assertNotNull(PricingCalculator::find($id));
    }

    public function test_a_viewer_can_look_and_calculate_but_not_save_or_delete(): void
    {
        $id = $this->actingAs($this->admin)->postJson($this->url(), $this->payload())->json('id');
        $viewer = $this->user('viewer');

        $this->actingAs($viewer)->get($this->url())->assertOk();
        $this->actingAs($viewer)->postJson($this->url('/calculate'), $this->payload())->assertOk();
        $this->actingAs($viewer)->postJson($this->url(), $this->payload())->assertForbidden();
        $this->actingAs($viewer)->putJson($this->url("/{$id}"), $this->payload())->assertForbidden();
        $this->actingAs($viewer)->delete($this->url("/{$id}"))->assertForbidden();
        $this->actingAs($viewer)->post($this->url('/plans'), ['name' => 'X'])->assertForbidden();
    }

    public function test_unknown_ids_give_404_not_500(): void
    {
        $this->actingAs($this->admin)->get($this->url('/999999/edit'))->assertNotFound();
        $this->actingAs($this->admin)->delete($this->url('/999999'))->assertNotFound();
        $this->actingAs($this->admin)->delete($this->url('/plans/999999'))->assertNotFound();
    }
}
