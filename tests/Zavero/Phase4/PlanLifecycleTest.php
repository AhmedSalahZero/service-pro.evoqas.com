<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  PlanLifecycleTest  (Financial Annual Plan - create, edit, delete,
//                      activate, and Modified Q1 / Q2 / Q3 plans)
//
//  The projection screens and the calculation engine have their own
//  tests; this file covers the plan record itself: the Create/Edit form,
//  what is cleaned up when items are removed, deleting a plan with
//  everything under it, the one-active-plan rule, and how a Modified
//  plan is seeded from actuals and the previous stage.
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class PlanLifecycleTest extends ZaveroTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function url(string $name, array $extra = [], ?int $company = null): string
    {
        return route("company.plans.$name", array_merge(['company' => $company ?? $this->scn->companyId], $extra));
    }

    private function arr($v)
    {
        return json_decode(json_encode($v), true);
    }

    private function props(string $url): array
    {
        return $this->arr($this->withoutVite()->get($url)->assertOk()->viewData('page')['props']);
    }

    private function ids(string $table, array $where, string $col): array
    {
        return DB::table($table)->where($where)->orderBy($col)->pluck($col)->map(fn ($v) => (int) $v)->all();
    }

    private function base(array $o = []): array
    {
        return $o + [
            'name' => 'Plan 2026', 'study_currency' => 'EGP', 'start_date' => '2026-04', 'corporate_tax_rate' => 22.5,
            'salary_tax_rate' => 10, 'social_insurance_rate' => 18.75,
        ];
    }

    // ── Index and Create page ─────────────────────────────────────

    public function test_the_list_shows_this_companys_plans_newest_first_with_progress_and_stage(): void
    {
        $other = new PlanScenario();
        $other->plan(['name' => 'Theirs']);
        $a = $this->scn->plan(['name' => 'Older']);
        $b = $this->scn->plan(['name' => 'Newer']);
        DB::table('financial_annual_plans')->where('id', $a->id)->update(['created_at' => now()->subDay(), 'has_opening_balance' => 0, 'has_sales_projection' => 1]);
        DB::table('financial_annual_plans')->where('id', $b->id)->update(['created_at' => now(), 'has_sales_projection' => 1, 'has_manpower' => 1, 'has_expenses' => 1, 'has_fixed_assets' => 1, 'has_opening_balance' => 1]);

        $p = $this->props($this->url('index'));
        $this->assertSame(['Newer', 'Older'], array_column($p['plans'], 'name'));
        $this->assertSame(100, $p['plans'][0]['progress']);
        $this->assertSame('Ready for Results', $p['plans'][0]['stage']);
        $this->assertSame(20, $p['plans'][1]['progress'], 'one step of five done');
        $this->assertSame('Manpower', $p['plans'][1]['stage']);
        $this->assertSame(User::find($this->scn->userId)->name, $p['plans'][0]['created_by_name']);
    }

    public function test_the_list_reports_what_the_company_has_set_up(): void
    {
        $r = $this->props($this->url('index'))['readiness'];
        $this->assertSame(['has_service_items' => false, 'has_service_categories' => true, 'has_manpower' => false, 'has_expense_categories' => false], $r);
        $this->scn->serviceItem();
        $this->scn->department('Audit', 'cost_of_service');
        $this->scn->expenseCategory('Rent', 'admin_general');
        $this->assertSame(['has_service_items' => true, 'has_service_categories' => true, 'has_manpower' => true, 'has_expense_categories' => true], $this->props($this->url('index'))['readiness']);
    }

    public function test_the_create_page_offers_only_this_companys_active_customers_and_services(): void
    {
        $other = new PlanScenario();
        $mine  = $this->scn->serviceItem('Audit');
        $this->scn->serviceItem('Hidden');
        DB::table('service_items')->where('item_name', 'Hidden')->update(['is_active' => 0]);
        $other->serviceItem('Theirs');
        $c1 = $this->scn->customer('Alpha');
        $c2 = $this->scn->customer('Dormant');
        DB::table('customers')->where('id', $c2)->update(['is_active' => 0]);
        $other->customer('Theirs');

        $p = $this->props($this->url('create'));
        $this->assertSame(['Alpha'], array_column($p['customers'], 'name'));
        $items = array_column(array_merge(...array_column($p['serviceCategories'], 'items')), 'name');
        $this->assertSame(['Audit'], $items);
        $this->assertSame($mine, $p['serviceCategories'][0]['items'][0]['id']);
        $this->assertSame($c1, $p['customers'][0]['id']);
    }

    // ── Store ─────────────────────────────────────────────────────

    public function test_a_by_service_plan_is_created_for_twelve_months_from_the_chosen_month(): void
    {
        $s1  = $this->scn->serviceItem('Audit');
        $s2  = $this->scn->serviceItem('Tax');
        $res = $this->post($this->url('store'), $this->base(['plan_basis' => 'by_service', 'selected_service_items' => [$s2, $s1]]));

        $plan = FinancialAnnualPlan::where('company_id', $this->scn->companyId)->firstOrFail();
        $res->assertRedirect($this->url('service-items.status', ['plan' => $plan->id]));
        $this->assertSame('2026-04-01', $plan->start_date->format('Y-m-d'));
        $this->assertSame('2027-03-31', $plan->end_date->format('Y-m-d'));
        $this->assertSame('by_service', $plan->plan_basis);
        $this->assertSame($this->scn->userId, (int) $plan->created_by);
        $this->assertEqualsWithDelta(22.5, (float) $plan->corporate_tax_rate, 0.001);
        $this->assertEqualsWithDelta(18.75, (float) $plan->social_insurance_rate, 0.001);
        $this->assertNull($plan->parent_plan_id);
        $this->assertSame([$s2, $s1], DB::table('plan_selected_service_items')->where('plan_id', $plan->id)->orderBy('sort_order')->pluck('service_item_id')->map(fn ($v) => (int) $v)->all(), 'chosen order is kept');
    }

    public function test_a_by_customer_plan_keeps_each_customer_service_pair_and_the_new_customer_slots(): void
    {
        $s1 = $this->scn->serviceItem('Audit');
        $s2 = $this->scn->serviceItem('Tax');
        $c1 = $this->scn->customer('Alpha');
        $c2 = $this->scn->customer('Beta');
        $res = $this->post($this->url('store'), $this->base([
            'plan_basis' => 'by_customer', 'new_customer_count' => 2, 'new_customer_service_item_ids' => [$s1],
            'selected_customers' => [['customer_id' => $c1, 'service_item_ids' => [$s1, $s2]], ['customer_id' => $c2, 'service_item_ids' => [$s1]]],
        ]));

        $plan = FinancialAnnualPlan::where('company_id', $this->scn->companyId)->firstOrFail();
        $res->assertRedirect($this->url('customers.status', ['plan' => $plan->id]));
        $this->assertSame(2, (int) $plan->new_customer_count);
        $rows = DB::table('plan_selected_customers')->where('plan_id', $plan->id)->orderBy('sort_order')->get();
        $this->assertCount(4, $rows);
        $this->assertSame([[$c1, $s1], [$c1, $s2], [$c2, $s1]], $rows->take(3)->map(fn ($r) => [(int) $r->customer_id, (int) $r->service_item_id])->all());
        $this->assertNull($rows[3]->customer_id);
        $this->assertSame(1, (int) $rows[3]->is_new_customer);
    }

    public function test_plan_rules(): void
    {
        $s = $this->scn->serviceItem();
        $ok = $this->base(['plan_basis' => 'by_service', 'selected_service_items' => [$s]]);
        $this->postJson($this->url('store'), array_merge($ok, ['name' => '']))->assertStatus(422);
        $this->postJson($this->url('store'), array_merge($ok, ['start_date' => '2026-04-01']))->assertStatus(422);
        $this->postJson($this->url('store'), array_merge($ok, ['start_date' => '2026-13']))->assertStatus(422);
        $this->postJson($this->url('store'), array_merge($ok, ['plan_basis' => 'by_magic']))->assertStatus(422);
        $this->postJson($this->url('store'), array_merge($ok, ['corporate_tax_rate' => 101]))->assertStatus(422);
        $this->postJson($this->url('store'), array_merge($ok, ['salary_tax_rate' => -1]))->assertStatus(422);
        $this->postJson($this->url('store'), array_merge($ok, ['study_currency' => str_repeat('x', 11)]))->assertStatus(422);
        $this->postJson($this->url('store'), array_merge($ok, ['selected_service_items' => []]))->assertStatus(422);
        $this->postJson($this->url('store'), $this->base(['plan_basis' => 'by_customer']))->assertStatus(422);
        $this->postJson($this->url('store'), $this->base(['plan_basis' => 'by_customer', 'selected_customers' => [['customer_id' => $this->scn->customer(), 'service_item_ids' => []]]]))->assertStatus(422);
        $this->postJson($this->url('store'), array_merge($ok, ['selected_service_items' => [999999]]))->assertStatus(422);
        $this->assertSame(0, FinancialAnnualPlan::where('company_id', $this->scn->companyId)->count());
    }

    public function test_a_plan_cannot_be_built_from_another_companys_customers_or_services(): void
    {
        $other = new PlanScenario();
        $theirService  = $other->serviceItem('Secret service');
        $theirCustomer = $other->customer('Secret customer');
        $mine          = $this->scn->serviceItem();
        $myCustomer    = $this->scn->customer('Mine');

        $this->postJson($this->url('store'), $this->base(['plan_basis' => 'by_service', 'selected_service_items' => [$theirService]]))->assertStatus(422);
        $this->postJson($this->url('store'), $this->base(['plan_basis' => 'by_customer', 'selected_customers' => [['customer_id' => $theirCustomer, 'service_item_ids' => [$mine]]]]))->assertStatus(422);
        $this->postJson($this->url('store'), $this->base(['plan_basis' => 'by_customer', 'selected_customers' => [['customer_id' => $myCustomer, 'service_item_ids' => [$theirService]]]]))->assertStatus(422);
        $this->postJson($this->url('store'), $this->base(['plan_basis' => 'by_customer', 'new_customer_service_item_ids' => [$theirService], 'selected_customers' => [['customer_id' => $myCustomer, 'service_item_ids' => [$mine]]]]))->assertStatus(422);
        $this->assertSame(0, FinancialAnnualPlan::where('company_id', $this->scn->companyId)->count());
        $this->assertSame(0, DB::table('plan_selected_service_items')->where('service_item_id', $theirService)->count());
    }

    public function test_the_basis_fields_of_the_other_mode_are_ignored(): void
    {
        $s = $this->scn->serviceItem();
        $this->post($this->url('store'), $this->base(['plan_basis' => 'by_service', 'selected_service_items' => [$s], 'selected_customers' => [['customer_id' => 999999, 'service_item_ids' => [999999]]]]));
        $plan = FinancialAnnualPlan::where('company_id', $this->scn->companyId)->firstOrFail();
        $this->assertSame(0, DB::table('plan_selected_customers')->where('plan_id', $plan->id)->count());
        $this->assertSame(1, DB::table('plan_selected_service_items')->where('plan_id', $plan->id)->count());
    }

    // ── Edit page ─────────────────────────────────────────────────

    public function test_the_edit_page_shows_the_current_choices_and_where_work_already_exists(): void
    {
        $plan = $this->scn->plan(['name' => 'Edit me']);
        $s1   = $this->scn->serviceItem('Audit');
        $s2   = $this->scn->serviceItem('Tax');
        $this->scn->forecast($plan, $s1, array_fill(0, 12, 100));
        DB::table('plan_selected_service_items')->insert(['plan_id' => $plan->id, 'service_item_id' => $s2, 'sort_order' => 5, 'created_at' => now(), 'updated_at' => now()]);

        $p = $this->props($this->url('edit', ['plan' => $plan->id]));
        $this->assertSame('Edit me', $p['plan']['name']);
        $this->assertSame('2026-01', $p['plan']['start_date']);
        $this->assertSame([$s1, $s2], $p['plan']['selected_service_items']);
        $this->assertSame([(string) $s1 => true], $p['hasProjectionMap'], 'only Audit has projection data (a red warning dot on removal)');
    }

    public function test_the_edit_page_groups_services_by_customer_and_lists_new_customer_services(): void
    {
        $plan = $this->scn->plan(['basis' => 'by_customer']);
        $s1   = $this->scn->serviceItem('Audit');
        $s2   = $this->scn->serviceItem('Tax');
        $c    = $this->scn->customer('Alpha');
        foreach ([[$c, $s1, 0, 0], [$c, $s2, 1, 0], [null, $s1, 2, 1]] as [$cid, $sid, $ord, $new]) {
            DB::table('plan_selected_customers')->insert(['plan_id' => $plan->id, 'customer_id' => $cid, 'service_item_id' => $sid, 'is_new_customer' => $new, 'sort_order' => $ord, 'created_at' => now(), 'updated_at' => now()]);
        }
        $p = $this->props($this->url('edit', ['plan' => $plan->id]));
        $this->assertSame([['customer_id' => $c, 'service_item_ids' => [$s1, $s2]]], $p['plan']['selected_customers']);
        $this->assertSame([$s1], $p['plan']['new_customer_service_item_ids']);
    }

    // ── Update ────────────────────────────────────────────────────

    private function byServicePlan(): array
    {
        $plan = $this->scn->plan(['name' => 'Base']);
        $s1   = $this->scn->serviceItem('Audit');
        $s2   = $this->scn->serviceItem('Tax');
        $this->scn->forecast($plan, $s1, array_fill(0, 12, 100));
        $this->scn->forecast($plan, $s2, array_fill(0, 12, 200));
        $this->scn->collectionTerm($plan, $s1);
        $this->scn->collectionTerm($plan, $s2);
        $this->scn->actual($plan, $s1, 1, 90);
        $this->scn->actual($plan, $s2, 1, 190);
        DB::table('financial_annual_plans')->where('id', $plan->id)->update(['has_sales_projection' => 1, 'has_expenses' => 1]);
        DB::table('plan_expense_results')->insert(['plan_id' => $plan->id, 'month_index' => 1, 'month_label' => 'Jan', 'total_percentage' => 5, 'total_fixed_recurring' => 0, 'total_one_time' => 0, 'total_per_employee' => 0, 'total_employee_bonus' => 0, 'total_opex' => 5, 'created_at' => now(), 'updated_at' => now()]);
        return [$plan, $s1, $s2];
    }

    public function test_the_settings_can_be_changed_and_the_twelve_months_move_with_the_start(): void
    {
        [$plan, $s1, $s2] = $this->byServicePlan();
        $res = $this->put($this->url('update', ['plan' => $plan->id]), $this->base(['name' => 'Renamed', 'start_date' => '2026-07', 'corporate_tax_rate' => 30, 'selected_service_items' => [$s1, $s2]]));
        $res->assertRedirect($this->url('index'))->assertSessionHas('success');
        $fresh = $plan->fresh();
        $this->assertSame('Renamed', $fresh->name);
        $this->assertSame('2026-07-01', $fresh->start_date->format('Y-m-d'));
        $this->assertSame('2027-06-30', $fresh->end_date->format('Y-m-d'));
        $this->assertEqualsWithDelta(30.0, (float) $fresh->corporate_tax_rate, 0.001);
        $this->assertSame(1, (int) $fresh->has_sales_projection, 'nothing was removed, so the progress is kept');
        $this->assertSame(1, (int) $fresh->has_expenses);
        $this->assertSame(1, DB::table('plan_expense_results')->where('plan_id', $plan->id)->count());
    }

    public function test_the_plan_basis_can_never_be_changed(): void
    {
        [$plan, $s1, $s2] = $this->byServicePlan();
        $this->put($this->url('update', ['plan' => $plan->id]), $this->base(['plan_basis' => 'by_customer', 'selected_service_items' => [$s1, $s2]]));
        $this->assertSame('by_service', $plan->fresh()->plan_basis);
    }

    public function test_removing_a_service_removes_its_work_and_resets_the_progress(): void
    {
        [$plan, $s1, $s2] = $this->byServicePlan();
        $this->put($this->url('update', ['plan' => $plan->id]), $this->base(['selected_service_items' => [$s1]]))->assertRedirect();

        $this->assertSame([$s1], $this->ids('plan_selected_service_items', ['plan_id' => $plan->id], 'service_item_id'));
        $this->assertSame([$s1], $this->ids('plan_master_forecasts', ['plan_id' => $plan->id], 'service_item_id'));
        $this->assertSame([$s1], $this->ids('plan_collection_terms', ['plan_id' => $plan->id], 'service_item_id'));
        $this->assertSame([$s1], $this->ids('plan_actuals', ['plan_id' => $plan->id], 'service_item_id'));
        $fresh = $plan->fresh();
        $this->assertSame(0, (int) $fresh->has_sales_projection, 'revenue changed, so the sales step must be redone');
        $this->assertSame(0, (int) $fresh->has_expenses, '% of revenue expenses are now on a wrong base');
        $this->assertSame(0, DB::table('plan_expense_results')->where('plan_id', $plan->id)->count());
    }

    public function test_removing_a_service_also_clears_it_from_the_modified_plans(): void
    {
        [$plan, $s1, $s2] = $this->byServicePlan();
        foreach (['plan_q1_forecasts', 'plan_q2_forecasts', 'plan_q3_forecasts'] as $t) {
            DB::table($t)->insert(['plan_id' => $plan->id, 'service_item_id' => $s2, 'is_new_customer' => 0, 'contract_type' => 'retainer', 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->put($this->url('update', ['plan' => $plan->id]), $this->base(['selected_service_items' => [$s1]]));
        foreach (['plan_q1_forecasts', 'plan_q2_forecasts', 'plan_q3_forecasts'] as $t) {
            $this->assertSame(0, DB::table($t)->where('plan_id', $plan->id)->count(), $t);
        }
    }

    public function test_adding_a_service_appends_it_and_keeps_everything_else(): void
    {
        [$plan, $s1, $s2] = $this->byServicePlan();
        $s3 = $this->scn->serviceItem('Advisory');
        DB::table('plan_selected_service_items')->where('plan_id', $plan->id)->where('service_item_id', $s1)->update(['sort_order' => 0]);
        DB::table('plan_selected_service_items')->where('plan_id', $plan->id)->where('service_item_id', $s2)->update(['sort_order' => 1]);
        $this->put($this->url('update', ['plan' => $plan->id]), $this->base(['selected_service_items' => [$s1, $s2, $s3]]))->assertRedirect();
        $this->assertSame([$s1, $s2, $s3], DB::table('plan_selected_service_items')->where('plan_id', $plan->id)->orderBy('sort_order')->pluck('service_item_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(2, DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->count());
        $this->assertSame(1, (int) $plan->fresh()->has_sales_projection);
    }

    private function byCustomerPlan(): array
    {
        $plan = $this->scn->plan(['basis' => 'by_customer']);
        $s1   = $this->scn->serviceItem('Audit');
        $s2   = $this->scn->serviceItem('Tax');
        $c1   = $this->scn->customer('Alpha');
        $c2   = $this->scn->customer('Beta');
        foreach ([[$c1, $s1], [$c1, $s2], [$c2, $s1]] as [$c, $s]) {
            $this->scn->forecast($plan, $s, array_fill(0, 12, 100), 0, 0, $c);
            $this->scn->collectionTerm($plan, $s, 'cash', $c);
            $this->scn->actual($plan, $s, 1, 90, $c);
        }
        DB::table('financial_annual_plans')->where('id', $plan->id)->update(['has_sales_projection' => 1]);
        return [$plan, $s1, $s2, $c1, $c2];
    }

    private function directExpense(int $plan, int $customer, array $serviceIds, string $name): int
    {
        return DB::table('plan_customer_direct_expenses')->insertGetId([
            'plan_id' => $plan, 'customer_id' => $customer, 'sort_order' => 0, 'expense_type' => 'fixed', 'expense_name' => $name,
            'applied_service_ids' => json_encode($serviceIds), 'rate_pct' => 0, 'monthly_amount' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customerPayload(array $pairs, array $extra = []): array
    {
        $by = [];
        foreach ($pairs as [$c, $s]) {
            $by[$c][] = $s;
        }
        $list = [];
        foreach ($by as $c => $ss) {
            $list[] = ['customer_id' => $c, 'service_item_ids' => $ss];
        }
        return $this->base(['selected_customers' => $list] + $extra);
    }

    public function test_removing_a_whole_customer_removes_all_of_their_work(): void
    {
        [$plan, $s1, $s2, $c1, $c2] = $this->byCustomerPlan();
        $this->directExpense($plan->id, $c1, [$s1], 'Travel');
        $this->put($this->url('update', ['plan' => $plan->id]), $this->customerPayload([[$c2, $s1]]))->assertRedirect();

        foreach (['plan_selected_customers', 'plan_master_forecasts', 'plan_collection_terms', 'plan_actuals'] as $t) {
            $this->assertSame([$c2], $this->ids($t, ['plan_id' => $plan->id], 'customer_id'), $t);
        }
        $this->assertSame(0, DB::table('plan_customer_direct_expenses')->where('plan_id', $plan->id)->count());
        $this->assertSame(0, (int) $plan->fresh()->has_sales_projection);
    }

    public function test_removing_one_service_of_a_customer_works_and_tidies_their_direct_expenses(): void
    {
        [$plan, $s1, $s2, $c1, $c2] = $this->byCustomerPlan();
        $both   = $this->directExpense($plan->id, $c1, [$s1, $s2], 'Shared travel');
        $onlyS2 = $this->directExpense($plan->id, $c1, [$s2], 'Tax only');
        $other  = $this->directExpense($plan->id, $c2, [$s1], 'Beta travel');

        $this->put($this->url('update', ['plan' => $plan->id]), $this->customerPayload([[$c1, $s1], [$c2, $s1]]))->assertRedirect($this->url('index'));

        $this->assertSame([$s1], $this->ids('plan_master_forecasts', ['plan_id' => $plan->id, 'customer_id' => $c1], 'service_item_id'));
        $this->assertSame([$s1], $this->ids('plan_collection_terms', ['plan_id' => $plan->id, 'customer_id' => $c1], 'service_item_id'));
        $this->assertSame([$s1], $this->ids('plan_actuals', ['plan_id' => $plan->id, 'customer_id' => $c1], 'service_item_id'));
        $this->assertSame([$s1], $this->ids('plan_master_forecasts', ['plan_id' => $plan->id, 'customer_id' => $c2], 'service_item_id'), 'Beta untouched');
        $this->assertSame([$s1], $this->arr(json_decode(DB::table('plan_customer_direct_expenses')->where('id', $both)->value('applied_service_ids'), true)), 'the expense stays, for Audit only');
        $this->assertFalse(DB::table('plan_customer_direct_expenses')->where('id', $onlyS2)->exists(), 'an expense that applied only to the removed service goes');
        $this->assertTrue(DB::table('plan_customer_direct_expenses')->where('id', $other)->exists());
        $this->assertSame(0, (int) $plan->fresh()->has_sales_projection);
    }

    public function test_adding_customers_and_services_in_edit(): void
    {
        [$plan, $s1, $s2, $c1, $c2] = $this->byCustomerPlan();
        $c3 = $this->scn->customer('Gamma');
        $this->put($this->url('update', ['plan' => $plan->id]), $this->customerPayload([[$c1, $s1], [$c1, $s2], [$c2, $s1], [$c2, $s2], [$c3, $s1]]))->assertRedirect();
        $pairs = DB::table('plan_selected_customers')->where('plan_id', $plan->id)->whereNotNull('customer_id')->get()->map(fn ($r) => (int) $r->customer_id . '-' . (int) $r->service_item_id)->sort()->values()->all();
        $this->assertSame(collect(["$c1-$s1", "$c1-$s2", "$c2-$s1", "$c2-$s2", "$c3-$s1"])->sort()->values()->all(), $pairs);
        $this->assertSame(1, (int) $plan->fresh()->has_sales_projection, 'nothing removed, progress kept');
    }

    public function test_new_customer_services_can_be_added_and_removed(): void
    {
        [$plan, $s1, $s2, $c1, $c2] = $this->byCustomerPlan();
        $keep = [[$c1, $s1], [$c1, $s2], [$c2, $s1]];
        $this->put($this->url('update', ['plan' => $plan->id]), $this->customerPayload($keep, ['new_customer_service_item_ids' => [$s1, $s2]]))->assertRedirect();
        $this->assertSame([$s1, $s2], $this->ids('plan_selected_customers', ['plan_id' => $plan->id, 'is_new_customer' => 1], 'service_item_id'));

        DB::table('plan_master_forecasts')->insert(['plan_id' => $plan->id, 'service_item_id' => $s2, 'is_new_customer' => 1, 'new_customer_slot' => 1, 'contract_type' => 'retainer', 'created_at' => now(), 'updated_at' => now()]);
        $this->put($this->url('update', ['plan' => $plan->id]), $this->customerPayload($keep, ['new_customer_service_item_ids' => [$s1]]))->assertRedirect();
        $this->assertSame([$s1], $this->ids('plan_selected_customers', ['plan_id' => $plan->id, 'is_new_customer' => 1], 'service_item_id'));
        $this->assertSame(0, DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->where('is_new_customer', 1)->count(), 'the removed slot service loses its forecast');
        $this->assertSame(0, (int) $plan->fresh()->has_sales_projection);
    }

    public function test_an_edit_cannot_bring_in_another_companys_items_or_change_another_companys_plan(): void
    {
        [$plan, $s1, $s2] = $this->byServicePlan();
        $other = new PlanScenario();
        $theirService = $other->serviceItem();
        $this->putJson($this->url('update', ['plan' => $plan->id]), $this->base(['selected_service_items' => [$s1, $theirService]]))->assertStatus(422);

        $theirPlan = $other->plan(['name' => 'Theirs']);
        $this->putJson($this->url('update', ['plan' => $theirPlan->id]), $this->base(['name' => 'Hijacked', 'selected_service_items' => [$s1]]))->assertNotFound();
        $this->getJson($this->url('edit', ['plan' => $theirPlan->id]))->assertNotFound();
        $this->assertSame('Theirs', $theirPlan->fresh()->name);
        $this->assertSame(2, DB::table('plan_selected_service_items')->where('plan_id', $plan->id)->count());
    }

    public function test_update_rules(): void
    {
        [$plan, $s1] = $this->byServicePlan();
        $u = $this->url('update', ['plan' => $plan->id]);
        $this->putJson($u, $this->base(['name' => '', 'selected_service_items' => [$s1]]))->assertStatus(422);
        $this->putJson($u, $this->base(['start_date' => 'April', 'selected_service_items' => [$s1]]))->assertStatus(422);
        $this->putJson($u, $this->base(['social_insurance_rate' => 150, 'selected_service_items' => [$s1]]))->assertStatus(422);
        $this->assertSame('Base', $plan->fresh()->name);
    }

    // ── Delete ────────────────────────────────────────────────────

    public function test_deleting_a_plan_removes_everything_under_it_and_nothing_else(): void
    {
        [$plan, $s1, $s2] = $this->byServicePlan();
        $keep = $this->scn->plan(['name' => 'Keep']);
        $this->scn->forecast($keep, $s1, array_fill(0, 12, 50));
        DB::table('plan_variance_notes')->insert(['plan_id' => $plan->id, 'created_at' => now(), 'updated_at' => now()] + $this->noteColumns());

        $this->delete($this->url('destroy', ['plan' => $plan->id]))->assertRedirect($this->url('index'))->assertSessionHas('success');
        $this->assertNull(FinancialAnnualPlan::withTrashed()->find($plan->id), 'permanently removed, not just hidden');
        foreach (['plan_selected_service_items', 'plan_master_forecasts', 'plan_collection_terms', 'plan_actuals', 'plan_expense_results', 'plan_variance_notes'] as $t) {
            $this->assertSame(0, DB::table($t)->where('plan_id', $plan->id)->count(), $t);
        }
        $this->assertSame(1, DB::table('plan_master_forecasts')->where('plan_id', $keep->id)->count());
        $this->assertNotNull(FinancialAnnualPlan::find($keep->id));
    }

    private function noteColumns(): array
    {
        $cols = collect(DB::select('show columns from plan_variance_notes'))->filter(fn ($c) => $c->Null === 'NO' && $c->Default === null && $c->Extra !== 'auto_increment' && !in_array($c->Field, ['plan_id', 'created_at', 'updated_at']));
        $out = [];
        foreach ($cols as $c) {
            $out[$c->Field] = str_contains($c->Type, 'int') ? 1 : (str_contains($c->Type, 'enum') ? explode("','", trim(preg_replace('/^enum\(|\)$/', '', $c->Type), "'"))[0] : 'x');
        }
        return $out;
    }

    public function test_deleting_a_master_plan_removes_its_modified_plans_and_their_forecasts(): void
    {
        [$master, $s1] = $this->masterWithActuals();
        $this->post($this->url('create-modified', ['plan' => $master->id]), ['name' => 'Q1 plan']);
        $child = FinancialAnnualPlan::where('parent_plan_id', $master->id)->firstOrFail();
        $this->assertGreaterThan(0, DB::table('plan_q1_forecasts')->where('plan_id', $child->id)->count());

        $this->delete($this->url('destroy', ['plan' => $master->id]))->assertRedirect();
        $this->assertNull(FinancialAnnualPlan::withTrashed()->find($child->id));
        $this->assertSame(0, DB::table('plan_q1_forecasts')->where('plan_id', $child->id)->count(), 'no orphan forecast rows are left behind');
    }

    public function test_another_companys_plan_cannot_be_deleted(): void
    {
        $other = new PlanScenario();
        $theirs = $other->plan();
        $other->forecast($theirs, $other->serviceItem(), array_fill(0, 12, 5));
        $this->delete($this->url('destroy', ['plan' => $theirs->id]))->assertNotFound();
        $this->assertNotNull($theirs->fresh());
        $this->assertSame(1, DB::table('plan_master_forecasts')->where('plan_id', $theirs->id)->count());
    }

    // ── Active plan ───────────────────────────────────────────────

    public function test_only_one_plan_is_active_and_other_companies_are_not_affected(): void
    {
        $other = new PlanScenario();
        $theirs = $other->plan();
        $a = $this->scn->plan(['name' => 'A']);
        $b = $this->scn->plan(['name' => 'B']);
        $this->assertTrue((bool) $a->fresh()->is_active);

        $this->patch($this->url('activate', ['plan' => $b->id]))->assertRedirect()->assertSessionHas('success');
        $this->assertFalse((bool) $a->fresh()->is_active);
        $this->assertTrue((bool) $b->fresh()->is_active);
        $this->assertTrue((bool) $theirs->fresh()->is_active, 'the other company keeps its own active plan');

        $this->patch($this->url('activate', ['plan' => $theirs->id]))->assertNotFound();
        $this->assertTrue((bool) $b->fresh()->is_active);
    }

    // ── Modified plans ────────────────────────────────────────────

    private function masterWithActuals(): array
    {
        $master = $this->scn->plan(['name' => 'Master']);
        $s1     = $this->scn->serviceItem('Audit');
        $this->scn->forecast($master, $s1, array_fill(0, 12, 1000));
        $this->scn->actual($master, $s1, 1, 1200);
        $this->scn->actual($master, $s1, 2, 900);
        return [$master, $s1];
    }

    private function q(string $table, int $plan, int $month): float
    {
        return (float) DB::table($table)->where('plan_id', $plan)->value("month$month");
    }

    public function test_modified_q1_locks_the_first_three_months_to_actuals_and_keeps_the_rest(): void
    {
        [$master, $s1] = $this->masterWithActuals();
        $this->scn->collectionTerm($master, $s1, 'quarterly', null, 30);
        $res = $this->post($this->url('create-modified', ['plan' => $master->id]), ['name' => 'Forecast after Q1']);
        $res->assertRedirect($this->url('index'))->assertSessionHas('success');

        $q1 = FinancialAnnualPlan::where('parent_plan_id', $master->id)->firstOrFail();
        $this->assertSame('q1', $q1->modified_stage);
        $this->assertSame('Forecast after Q1', $q1->name);
        $this->assertSame($master->company_id, $q1->company_id);
        $this->assertSame('2026-01-01', $q1->start_date->format('Y-m-d'));
        $this->assertSame($this->scn->userId, (int) $q1->created_by);
        $this->assertSame(1, (int) $q1->has_sales_projection);
        $this->assertFalse((bool) $q1->is_active);

        $this->assertEqualsWithDelta(1200.0, $this->q('plan_q1_forecasts', $q1->id, 1), 0.01, 'January actual');
        $this->assertEqualsWithDelta(900.0, $this->q('plan_q1_forecasts', $q1->id, 2), 0.01, 'February actual');
        $this->assertEqualsWithDelta(1000.0, $this->q('plan_q1_forecasts', $q1->id, 3), 0.01, 'no March actual yet: the forecast stays');
        foreach (range(4, 12) as $m) {
            $this->assertEqualsWithDelta(1000.0, $this->q('plan_q1_forecasts', $q1->id, $m), 0.01, "month $m");
        }
        $this->assertEqualsWithDelta(1000.0, $this->q('plan_master_forecasts', $master->id, 1), 0.01, 'the master plan is not changed');

        $this->assertSame([$s1], $this->ids('plan_selected_service_items', ['plan_id' => $q1->id], 'service_item_id'));
        $term = DB::table('plan_collection_terms')->where('plan_id', $q1->id)->first();
        $this->assertSame('quarterly', $term->term_type);
        $this->assertEqualsWithDelta(30.0, (float) $term->advance_pct, 0.001);
    }

    public function test_the_chain_q1_then_q2_then_q3_locks_more_months_and_inherits_open_months_from_the_previous_stage(): void
    {
        [$master, $s1] = $this->masterWithActuals();
        $this->scn->actual($master, $s1, 3, 1100);
        $this->scn->actual($master, $s1, 4, 800);

        $this->post($this->url('create-modified', ['plan' => $master->id]), ['name' => 'Q1']);
        $q1 = FinancialAnnualPlan::where('parent_plan_id', $master->id)->where('modified_stage', 'q1')->firstOrFail();
        DB::table('plan_q1_forecasts')->where('plan_id', $q1->id)->update(['month9' => 1500]);   // the user revises September in Q1

        $this->post($this->url('create-modified', ['plan' => $master->id]), ['name' => 'Q2']);
        $q2 = FinancialAnnualPlan::where('parent_plan_id', $master->id)->where('modified_stage', 'q2')->firstOrFail();
        $this->assertSame([1200.0, 900.0, 1100.0, 800.0, 1000.0, 1000.0], array_map(fn ($m) => $this->q('plan_q2_forecasts', $q2->id, $m), range(1, 6)), 'six locked months: four actuals, two still forecast');
        $this->assertEqualsWithDelta(1500.0, $this->q('plan_q2_forecasts', $q2->id, 9), 0.01, 'open months come from Q1, not from the master');
        DB::table('plan_q2_forecasts')->where('plan_id', $q2->id)->update(['month12' => 2000]);

        $this->post($this->url('create-modified', ['plan' => $master->id]), ['name' => 'Q3']);
        $q3 = FinancialAnnualPlan::where('parent_plan_id', $master->id)->where('modified_stage', 'q3')->firstOrFail();
        $this->assertEqualsWithDelta(800.0, $this->q('plan_q3_forecasts', $q3->id, 4), 0.01);
        $this->assertEqualsWithDelta(1500.0, $this->q('plan_q3_forecasts', $q3->id, 9), 0.01, 'no September actual: the Q2 value stays');
        $this->assertEqualsWithDelta(2000.0, $this->q('plan_q3_forecasts', $q3->id, 12), 0.01, 'open months come from Q2');
    }

    public function test_at_most_three_modified_plans_and_only_from_the_master(): void
    {
        [$master] = $this->masterWithActuals();
        foreach (['Q1', 'Q2', 'Q3'] as $n) {
            $this->post($this->url('create-modified', ['plan' => $master->id]), ['name' => $n])->assertSessionHas('success');
        }
        $this->assertSame(3, FinancialAnnualPlan::where('parent_plan_id', $master->id)->count());

        $this->post($this->url('create-modified', ['plan' => $master->id]), ['name' => 'Q4'])->assertSessionHas('error');
        $this->assertSame(3, FinancialAnnualPlan::where('parent_plan_id', $master->id)->count());

        $child = FinancialAnnualPlan::where('parent_plan_id', $master->id)->first();
        $this->post($this->url('create-modified', ['plan' => $child->id]), ['name' => 'Nope'])->assertSessionHas('error');
        $this->assertSame(0, FinancialAnnualPlan::where('parent_plan_id', $child->id)->count());
    }

    public function test_a_modified_plan_needs_a_name_and_a_plan_of_your_own_company(): void
    {
        [$master] = $this->masterWithActuals();
        $this->postJson($this->url('create-modified', ['plan' => $master->id]), ['name' => ''])->assertStatus(422);
        $this->assertSame(0, FinancialAnnualPlan::where('parent_plan_id', $master->id)->count());

        $other = new PlanScenario();
        $theirs = $other->plan();
        $this->post($this->url('create-modified', ['plan' => $theirs->id]), ['name' => 'Steal'])->assertNotFound();
        $this->assertSame(0, FinancialAnnualPlan::where('parent_plan_id', $theirs->id)->count());
    }

    public function test_a_modified_plan_gets_its_own_copy_of_manpower_expenses_and_fixed_assets(): void
    {
        [$master] = $this->masterWithActuals();

        DB::table('plan_manpower_rows')->insert(['plan_id' => $master->id, 'company_id' => $this->scn->companyId, 'title_name' => 'Auditor', 'department_name' => 'Audit', 'net_salary' => 5000, 'monthly_count' => json_encode(array_fill(0, 12, 1)), 'row_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('plan_manpower_results')->insert(['plan_id' => $master->id, 'month_index' => 1, 'month_label' => 'Jan', 'gross_salary_cost' => 300, 'net_salary_cost' => 250, 'salary_taxes_expense' => 0, 'social_ins_expense' => 0, 'salary_taxes_payable' => 0, 'social_ins_payable' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $oldRow = DB::table('plan_expense_rows')->insertGetId(['plan_id' => $master->id, 'company_id' => $this->scn->companyId, 'tab_type' => 'fixed_recurring', 'amount' => 100, 'row_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('plan_expense_results')->insert(['plan_id' => $master->id, 'month_index' => 1, 'month_label' => 'Jan', 'total_percentage' => 0, 'total_fixed_recurring' => 100, 'total_one_time' => 0, 'total_per_employee' => 0, 'total_employee_bonus' => 0, 'total_opex' => 100, 'row_breakdown' => json_encode([['row_id' => $oldRow, 'amount' => 100]]), 'created_at' => now(), 'updated_at' => now()]);

        $oldAsset = DB::table('plan_fixed_asset_rows')->insertGetId(['plan_id' => $master->id, 'asset_type' => 'general', 'asset_name' => 'Laptop', 'unit_cost' => 600, 'total_cost' => 600, 'depreciation_years' => 1, 'start_date' => '2026-01', 'equity_pct' => 100, 'debt_pct' => 0, 'interest_pct' => 0, 'payment_term' => 'cash', 'installment_interval' => 'monthly', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('plan_fixed_asset_calculations')->insert(['plan_id' => $master->id, 'asset_row_id' => $oldAsset, 'total_depreciation' => 600, 'dep_m1' => 50, 'created_at' => now(), 'updated_at' => now()]);

        $this->post($this->url('create-modified', ['plan' => $master->id]), ['name' => 'Q1']);
        $q1 = FinancialAnnualPlan::where('parent_plan_id', $master->id)->firstOrFail();

        $this->assertSame('Auditor', DB::table('plan_manpower_rows')->where('plan_id', $q1->id)->value('title_name'));
        $this->assertEqualsWithDelta(300.0, (float) DB::table('plan_manpower_results')->where('plan_id', $q1->id)->value('gross_salary_cost'), 0.01);

        $newRow = (int) DB::table('plan_expense_rows')->where('plan_id', $q1->id)->value('id');
        $this->assertNotSame($oldRow, $newRow);
        $breakdown = json_decode(DB::table('plan_expense_results')->where('plan_id', $q1->id)->value('row_breakdown'), true);
        $this->assertSame($newRow, (int) $breakdown[0]['row_id'], 'the expense breakdown points at the copy, not at the master\'s row');

        $newAsset = (int) DB::table('plan_fixed_asset_rows')->where('plan_id', $q1->id)->value('id');
        $this->assertNotSame($oldAsset, $newAsset);
        $calc = DB::table('plan_fixed_asset_calculations')->where('plan_id', $q1->id)->first();
        $this->assertSame($newAsset, (int) $calc->asset_row_id, 'the depreciation schedule points at the copied asset');
        $this->assertEqualsWithDelta(50.0, (float) $calc->dep_m1, 0.001);

        $this->assertSame(1, DB::table('plan_expense_rows')->where('plan_id', $master->id)->count(), 'the master keeps its own rows');
    }

    // ── Permissions ───────────────────────────────────────────────

    public function test_another_companys_user_is_refused_and_a_viewer_cannot_change_plans(): void
    {
        $plan  = $this->scn->plan(['name' => 'Keep']);
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));
        $this->get($this->url('index'))->assertForbidden();
        $this->get($this->url('create'))->assertForbidden();
        $this->get($this->url('edit', ['plan' => $plan->id]))->assertForbidden();
        $this->delete($this->url('destroy', ['plan' => $plan->id]))->assertForbidden();
        $this->patch($this->url('activate', ['plan' => $plan->id]))->assertForbidden();

        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($viewer));
        $this->withoutVite()->get($this->url('index'))->assertOk();
        $this->delete($this->url('destroy', ['plan' => $plan->id]))->assertForbidden();
        $this->put($this->url('update', ['plan' => $plan->id]), $this->base(['name' => 'Changed']))->assertForbidden();
        $this->post($this->url('create-modified', ['plan' => $plan->id]), ['name' => 'Q1'])->assertForbidden();
        $this->assertSame('Keep', $plan->fresh()->name);

        $this->actingAs(User::find($this->scn->userId));
        DB::table('companies')->where('id', $this->scn->companyId)->update(['enabled_modules' => json_encode(['kpis'])]);
        $this->get($this->url('index'))->assertForbidden();
    }
}
