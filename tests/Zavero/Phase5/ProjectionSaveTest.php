<?php

namespace Tests\Zavero\Phase5;

// ══════════════════════════════════════════════════════════════════
//  ProjectionSaveTest  (revenue projection screens - the SAVE side)
//
//  The three screens where every revenue forecast is entered:
//    - Service Item projection   (by-service plans: delivery or contract base)
//    - Customer projection       (by-customer plans)
//    - New Customer projection   (numbered slots for customers not yet won)
//
//  What is checked:
//    - Delivery base: revenue = quantity x unit price, worked out by the
//      SERVER (the figure the browser sends is ignored)
//    - Contract base (finding F6, now fixed): revenue = contracts signed x
//      value x execution rate, worked out by the SERVER
//        e.g. 2 contracts of 50,000 over 3 months at 50% / 30% / 20%
//             -> Jan 50,000 / Feb 30,000 / Mar 20,000
//    - Slices that fall after December are dropped, never carried
//    - Switching mode clears the other mode's fields
//    - Closed (locked) months of a Modified plan never change
//    - Saving twice updates, never duplicates; terms and VAT / WHT kept
//    - The progress flag only turns on when every item is planned
//    - Nobody can save into another company's plan; a viewer cannot save
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class ProjectionSaveTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $plan;
    private int $si;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->si   = $this->scn->serviceItem('Audit');
        $this->plan = $this->scn->plan(['basis' => 'by_service']);
        $this->plan->update(['has_sales_projection' => false]);
        $this->select($this->plan, $this->si);

        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    // ── helpers ──────────────────────────────────────────────────────

    private function select(FinancialAnnualPlan $plan, int $si): void
    {
        DB::table('plan_selected_service_items')->insert([
            'plan_id' => $plan->id, 'service_item_id' => $si, 'sort_order' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function siUrl(?FinancialAnnualPlan $plan = null, ?int $si = null, ?PlanScenario $as = null): string
    {
        return route('company.plans.projection.service-item.save', [($as ?? $this->scn)->companyId, ($plan ?? $this->plan)->id, $si ?? $this->si]);
    }

    private function row(string $table = 'plan_master_forecasts', ?FinancialAnnualPlan $plan = null, ?int $si = null): ?object
    {
        return DB::table($table)->where('plan_id', ($plan ?? $this->plan)->id)
            ->where('service_item_id', $si ?? $this->si)->whereNull('customer_id')->first();
    }

    private function months(object $row): array
    {
        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            $out[] = (float) $row->{"month{$m}"};
        }
        return $out;
    }

    private function zeros(): array
    {
        return array_fill(0, 12, 0);
    }

    /** 12 values with the given month indexes (0 = Jan) filled in. */
    private function at(array $byIndex): array
    {
        $a = $this->zeros();
        foreach ($byIndex as $i => $v) {
            $a[$i] = $v;
        }
        return $a;
    }

    private function contract(array $o = []): array
    {
        return array_merge([
            'projection_mode'             => 'contract',
            'vat_pct'                     => 0,
            'withholding_pct'             => 0,
            'collection_terms'            => ['preset' => 'cash', 'advance_pct' => 0, 'tranches' => []],
            'contract_execution_duration' => 3,
            'contract_counts'             => $this->zeros(),
            'contract_values'             => $this->zeros(),
            'contract_execution_rates'    => [],
        ], $o);
    }

    private function delivery(array $o = []): array
    {
        return array_merge([
            'projection_mode'   => 'delivery',
            'vat_pct'           => 0,
            'withholding_pct'   => 0,
            'collection_terms'  => ['preset' => 'cash', 'advance_pct' => 0, 'tranches' => []],
            'unit_price_values' => $this->zeros(),
            'quantity_values'   => $this->zeros(),
        ], $o);
    }

    // ── Delivery base ────────────────────────────────────────────────

    public function test_delivery_revenue_is_quantity_times_price_worked_out_by_the_server(): void
    {
        $this->postJson($this->siUrl(), $this->delivery([
            'quantity_values'   => $this->at([0 => 10, 1 => 20, 11 => 5]),
            'unit_price_values' => $this->at([0 => 100, 1 => 150, 11 => 1000]),
            'monthly_revenue'   => array_fill(0, 12, 9999999),   // ignored
        ]))->assertOk()->assertJson(['success' => true]);

        $row = $this->row();
        $this->assertSame('delivery', $row->projection_mode);
        $this->assertEquals([1000.0, 3000.0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 5000.0], $this->months($row));
        $this->assertSame([10, 20], array_slice(array_map('intval', json_decode($row->quantity_values, true)), 0, 2));
    }

    public function test_vat_withholding_and_collection_terms_are_saved(): void
    {
        $this->postJson($this->siUrl(), $this->delivery([
            'vat_pct' => 14, 'withholding_pct' => 5,
            'quantity_values' => $this->at([0 => 1]), 'unit_price_values' => $this->at([0 => 1000]),
            'collection_terms' => [
                'preset' => 'custom', 'advance_pct' => 20,
                'tranches' => [['pct' => 50, 'days' => 30], ['pct' => 30, 'days' => 60]],
            ],
        ]))->assertOk();

        $row = $this->row();
        $this->assertEqualsWithDelta(14.0, (float) $row->vat_pct, 0.001);
        $this->assertEqualsWithDelta(5.0, (float) $row->withholding_pct, 0.001);

        $term = DB::table('plan_collection_terms')->where('plan_id', $this->plan->id)->where('service_item_id', $this->si)->first();
        $this->assertSame('custom', $term->term_type);
        $this->assertEqualsWithDelta(20.0, (float) $term->advance_pct, 0.001);
        $this->assertSame(30, (int) json_decode($term->custom_splits, true)[0]['days']);
    }

    public function test_saving_again_updates_the_same_rows_and_never_duplicates(): void
    {
        foreach ([100, 200, 300] as $price) {
            $this->postJson($this->siUrl(), $this->delivery([
                'quantity_values' => $this->at([0 => 1]), 'unit_price_values' => $this->at([0 => $price]),
            ]))->assertOk();
        }

        $this->assertSame(1, DB::table('plan_master_forecasts')->where('plan_id', $this->plan->id)->count());
        $this->assertSame(1, DB::table('plan_collection_terms')->where('plan_id', $this->plan->id)->count());
        $this->assertEquals(300.0, $this->months($this->row())[0]);
    }

    public function test_the_page_shows_back_what_was_saved(): void
    {
        $this->postJson($this->siUrl(), $this->delivery([
            'vat_pct' => 14,
            'quantity_values' => $this->at([2 => 4]), 'unit_price_values' => $this->at([2 => 250]),
        ]))->assertOk();

        $this->get(route('company.plans.projection.service-item', [$this->scn->companyId, $this->plan->id, $this->si]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('FinancialPlan/ServiceItemProjection')
                ->where('savedData.projection_mode', 'delivery')
                ->where('savedData.vat_pct', fn ($v) => abs($v - 14) < 0.001)
                ->where('savedData.monthly_revenue.2', fn ($v) => abs($v - 1000) < 0.001)
                ->where('savedData.quantity_values.2', fn ($v) => abs($v - 4) < 0.001)
                ->where('savedData.unit_price_values.2', fn ($v) => abs($v - 250) < 0.001)
            );
    }

    public function test_the_progress_flag_turns_on_only_when_every_service_item_is_planned(): void
    {
        $second = $this->scn->serviceItem('Tax');
        $this->select($this->plan, $second);

        $this->postJson($this->siUrl(), $this->delivery(['quantity_values' => $this->at([0 => 1]), 'unit_price_values' => $this->at([0 => 10])]))->assertOk();
        $this->assertFalse((bool) $this->plan->fresh()->has_sales_projection, 'one of two planned');

        $this->postJson($this->siUrl(null, $second), $this->delivery(['quantity_values' => $this->at([0 => 1]), 'unit_price_values' => $this->at([0 => 10])]))->assertOk();
        $this->assertTrue((bool) $this->plan->fresh()->has_sales_projection, 'both planned');
    }

    // ── Contract base (F6) ───────────────────────────────────────────

    public function test_contract_revenue_follows_the_execution_rates(): void
    {
        // 2 contracts of 50,000 signed in January = 100,000, executed 50% / 30% / 20%.
        $this->postJson($this->siUrl(), $this->contract([
            'contract_counts' => $this->at([0 => 2]),
            'contract_values' => $this->at([0 => 50000]),
            'contract_execution_rates' => ['0' => [50, 30, 20]],
        ]))->assertOk();

        $row = $this->row();
        $this->assertSame('contract', $row->projection_mode);
        $this->assertEquals([50000.0, 30000.0, 20000.0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $this->months($row));
        $this->assertSame(3, (int) $row->contract_execution_duration);
    }

    public function test_the_server_ignores_the_revenue_figure_the_browser_sends(): void
    {
        // F6: a screen bug or an edited request used to change revenue silently.
        $this->postJson($this->siUrl(), $this->contract([
            'contract_counts' => $this->at([0 => 1]),
            'contract_values' => $this->at([0 => 100000]),
            'contract_execution_rates' => ['0' => [50, 30, 20]],
            'monthly_revenue' => array_fill(0, 12, 9999999),
        ]))->assertOk();

        $this->assertEquals([50000.0, 30000.0, 20000.0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $this->months($this->row()));
    }

    public function test_contracts_signed_in_different_months_add_up_where_they_overlap(): void
    {
        // Jan: 1 x 100,000 at 50/30/20.   Feb: 1 x 60,000 at 100/0/0.
        $this->postJson($this->siUrl(), $this->contract([
            'contract_counts' => $this->at([0 => 1, 1 => 1]),
            'contract_values' => $this->at([0 => 100000, 1 => 60000]),
            'contract_execution_rates' => ['0' => [50, 30, 20], '1' => [100, 0, 0]],
        ]))->assertOk();

        // Jan 50,000 | Feb 30,000 + 60,000 = 90,000 | Mar 20,000
        $this->assertEquals([50000.0, 90000.0, 20000.0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $this->months($this->row()));
    }

    public function test_slices_after_december_are_dropped_not_carried_forward(): void
    {
        // Signed in November, 3 months at 40/30/30 -> only Nov and Dec fall inside the plan.
        $this->postJson($this->siUrl(), $this->contract([
            'contract_counts' => $this->at([10 => 1]),
            'contract_values' => $this->at([10 => 100000]),
            'contract_execution_rates' => ['10' => [40, 30, 30]],
        ]))->assertOk();

        $months = $this->months($this->row());
        $this->assertEquals(40000.0, $months[10]);
        $this->assertEquals(30000.0, $months[11]);
        $this->assertEquals(70000.0, array_sum($months), 'the third slice is dropped, not squeezed in');
    }

    public function test_a_month_with_no_contracts_adds_nothing_even_if_a_value_is_typed(): void
    {
        $this->postJson($this->siUrl(), $this->contract([
            'contract_counts' => $this->zeros(),
            'contract_values' => $this->at([0 => 80000]),
            'contract_execution_rates' => ['0' => [100, 0, 0]],
        ]))->assertOk();

        $this->assertEquals(0.0, array_sum($this->months($this->row())));
    }

    public function test_rates_that_do_not_total_100_are_saved_as_typed_so_drafts_can_be_kept(): void
    {
        // The screen shows "must = 100%" but lets the user save a draft.
        $this->postJson($this->siUrl(), $this->contract([
            'contract_counts' => $this->at([0 => 1]),
            'contract_values' => $this->at([0 => 100000]),
            'contract_execution_rates' => ['0' => [50, 30, 0]],
        ]))->assertOk();

        $this->assertEquals(80000.0, array_sum($this->months($this->row())));
    }

    public function test_contract_amounts_round_to_two_decimals(): void
    {
        // 1 x 100,000 at 33.333% / 33.333% / 33.334%
        $this->postJson($this->siUrl(), $this->contract([
            'contract_counts' => $this->at([0 => 1]),
            'contract_values' => $this->at([0 => 100000]),
            'contract_execution_rates' => ['0' => [33.333, 33.333, 33.334]],
        ]))->assertOk();

        $m = $this->months($this->row());
        $this->assertEqualsWithDelta(33333.0, $m[0], 0.005);
        $this->assertEqualsWithDelta(33334.0, $m[2], 0.005);
    }

    public function test_the_contract_page_shows_back_what_was_saved(): void
    {
        $this->postJson($this->siUrl(), $this->contract([
            'contract_counts' => $this->at([0 => 2]),
            'contract_values' => $this->at([0 => 50000]),
            'contract_execution_rates' => ['0' => [50, 30, 20]],
        ]))->assertOk();

        $this->get(route('company.plans.projection.service-item', [$this->scn->companyId, $this->plan->id, $this->si]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('savedData.projection_mode', 'contract')
                ->where('savedData.contract_execution_duration', fn ($v) => (int) $v === 3)
                ->where('savedData.contract_counts.0', fn ($v) => abs($v - 2) < 0.001)
                ->where('savedData.contract_values.0', fn ($v) => abs($v - 50000) < 0.001)
                ->where('savedData.monthly_revenue.0', fn ($v) => abs($v - 50000) < 0.001)
                ->where('savedData.monthly_revenue.2', fn ($v) => abs($v - 20000) < 0.001)
                ->has('savedData.contract_execution_rates.0', 3)
            );
    }

    public function test_switching_mode_clears_the_other_modes_fields(): void
    {
        $this->postJson($this->siUrl(), $this->contract([
            'contract_counts' => $this->at([0 => 1]), 'contract_values' => $this->at([0 => 1000]),
            'contract_execution_rates' => ['0' => [100, 0, 0]],
        ]))->assertOk();
        $this->assertNotNull($this->row()->contract_counts);

        $this->postJson($this->siUrl(), $this->delivery(['quantity_values' => $this->at([0 => 2]), 'unit_price_values' => $this->at([0 => 10])]))->assertOk();
        $row = $this->row();
        $this->assertSame('delivery', $row->projection_mode);
        $this->assertNull($row->contract_counts);
        $this->assertNull($row->contract_values);
        $this->assertNull($row->contract_execution_rates);
        $this->assertEquals(20.0, $this->months($row)[0]);

        $this->postJson($this->siUrl(), $this->contract([
            'contract_counts' => $this->at([1 => 1]), 'contract_values' => $this->at([1 => 500]),
            'contract_execution_rates' => ['1' => [100, 0, 0]],
        ]))->assertOk();
        $row = $this->row();
        $this->assertSame('contract', $row->projection_mode);
        $this->assertNull($row->quantity_values);
        $this->assertNull($row->unit_price_values);
    }

    public function test_an_unknown_mode_and_bad_contract_numbers_are_refused_and_nothing_is_saved(): void
    {
        $this->postJson($this->siUrl(), $this->contract(['projection_mode' => 'magic']))->assertStatus(422);
        $this->postJson($this->siUrl(), $this->contract(['contract_counts' => $this->at([0 => -1])]))->assertStatus(422);
        $this->postJson($this->siUrl(), $this->contract(['contract_values' => $this->at([0 => 'abc'])]))->assertStatus(422);
        $this->postJson($this->siUrl(), $this->contract(['contract_execution_duration' => 13]))->assertStatus(422);
        $this->postJson($this->siUrl(), $this->contract(['contract_execution_duration' => 0]))->assertStatus(422);

        $this->assertNull($this->row());
    }

    // ── Closed months of a Modified plan ─────────────────────────────

    private function modifiedQ1(): FinancialAnnualPlan
    {
        $q1 = $this->scn->plan(['parent' => $this->plan->id, 'stage' => 'q1', 'name' => 'Modified Q1']);
        $this->select($q1, $this->si);
        return $q1;
    }

    public function test_closed_months_of_a_modified_plan_keep_their_delivery_figures(): void
    {
        $q1 = $this->modifiedQ1();
        $this->scn->forecast($q1, $this->si, [1000, 2000, 3000, 0, 0, 0, 0, 0, 0, 0, 0, 0], 0, 0, null, 'plan_q1_forecasts');
        DB::table('plan_q1_forecasts')->where('plan_id', $q1->id)->update([
            'quantity_values'   => json_encode($this->at([0 => 10, 1 => 20, 2 => 30])),
            'unit_price_values' => json_encode($this->at([0 => 100, 1 => 100, 2 => 100])),
        ]);

        $this->postJson($this->siUrl($q1), $this->delivery([
            'quantity_values'   => array_fill(0, 12, 1),
            'unit_price_values' => array_fill(0, 12, 777),
        ]))->assertOk();

        $row = $this->row('plan_q1_forecasts', $q1);
        $m = $this->months($row);
        $this->assertEquals([1000.0, 2000.0, 3000.0], array_slice($m, 0, 3), 'Jan-Mar are closed');
        $this->assertEquals(777.0, $m[3]);
        $this->assertEquals(777.0, $m[11]);
        $this->assertEquals(10, (int) json_decode($row->quantity_values, true)[0]);
        $this->assertEquals(100, (int) json_decode($row->unit_price_values, true)[2]);
    }

    public function test_closed_contract_months_cannot_be_changed_and_their_execution_still_lands(): void
    {
        $q1 = $this->modifiedQ1();

        // Signed in March (closed): 1 x 90,000 at 40/30/30 -> Mar 36,000 | Apr 27,000 | May 27,000
        $this->scn->forecast($q1, $this->si, [0, 0, 36000, 27000, 27000, 0, 0, 0, 0, 0, 0, 0], 0, 0, null, 'plan_q1_forecasts');
        DB::table('plan_q1_forecasts')->where('plan_id', $q1->id)->update([
            'projection_mode'             => 'contract',
            'contract_counts'             => json_encode($this->at([2 => 1])),
            'contract_values'             => json_encode($this->at([2 => 90000])),
            'contract_execution_duration' => 3,
            'contract_execution_rates'    => json_encode(['2' => [40, 30, 30]]),
        ]);

        // The request tries to wipe the closed March contract and add a new June one.
        $this->postJson($this->siUrl($q1), $this->contract([
            'contract_counts' => $this->at([2 => 0, 5 => 1]),
            'contract_values' => $this->at([2 => 0, 5 => 40000]),
            'contract_execution_rates' => ['2' => [100, 0, 0], '5' => [100, 0, 0]],
        ]))->assertOk();

        $row = $this->row('plan_q1_forecasts', $q1);
        $m   = $this->months($row);
        $this->assertEquals(36000.0, $m[2], 'March stays');
        $this->assertEquals(27000.0, $m[3], 'April still carries the closed contract');
        $this->assertEquals(27000.0, $m[4], 'May still carries the closed contract');
        $this->assertEquals(40000.0, $m[5], 'the new June contract');
        $this->assertEquals(1, (int) json_decode($row->contract_counts, true)[2]);
        $this->assertEquals([40, 30, 30], array_map('intval', json_decode($row->contract_execution_rates, true)['2']));
    }

    // ── By-customer plans ────────────────────────────────────────────

    private function byCustomer(): array
    {
        $plan = $this->scn->plan(['basis' => 'by_customer', 'name' => 'ByCust']);
        $plan->update(['has_sales_projection' => false, 'new_customer_count' => 2]);
        $cust = $this->scn->customer('Alpha');
        DB::table('plan_selected_customers')->insert([
            'plan_id' => $plan->id, 'customer_id' => $cust, 'service_item_id' => $this->si,
            'is_new_customer' => 0, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$plan, $cust];
    }

    private function custUrl(FinancialAnnualPlan $plan, int $cust, ?PlanScenario $as = null): string
    {
        return route('company.plans.projection.customer.save', [($as ?? $this->scn)->companyId, $plan->id, $cust]);
    }

    private function retainer(array $monthly, array $o = []): array
    {
        return array_merge([
            'contract_type'    => 'retainer',
            'retainer'         => ['monthly_values' => $monthly, 'vat_pct' => 14, 'withholding_pct' => 5,
                                   'start_date' => '2026-01-01', 'end_date' => '2026-12-31'],
            'collection_terms' => ['preset' => 'cash', 'advance_pct' => 0, 'tranches' => []],
        ], $o);
    }

    public function test_a_customer_projection_is_saved_and_the_calculation_comes_back(): void
    {
        [$plan, $cust] = $this->byCustomer();

        $res = $this->postJson($this->custUrl($plan, $cust), [
            'services' => [$this->si => $this->retainer($this->at([0 => 10000, 1 => 20000]))],
            'direct_expenses' => [],
        ])->assertOk()->assertJson(['success' => true]);

        $row = DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->where('customer_id', $cust)->first();
        $this->assertEquals([10000.0, 20000.0], array_slice($this->months($row), 0, 2));
        $this->assertEqualsWithDelta(14.0, (float) $row->vat_pct, 0.001);
        $this->assertSame('retainer', $row->contract_type);

        $calc = $res->json('calculationResult');
        $this->assertEquals(30000.0, $calc['annual']['revenue']);
        $this->assertEqualsWithDelta(4200.0, $calc['annual']['vat'], 0.005);          // 14%
        $this->assertEqualsWithDelta(1500.0, $calc['annual']['wht'], 0.005);          // 5%
        $this->assertEqualsWithDelta(32700.0, $calc['annual']['net_dues'], 0.005);    // revenue + VAT - WHT
    }

    public function test_an_upon_completion_contract_uses_its_own_figures_and_clears_the_retainer_fields(): void
    {
        [$plan, $cust] = $this->byCustomer();

        $this->postJson($this->custUrl($plan, $cust), [
            'services' => [$this->si => [
                'contract_type'   => 'upon_completion',
                'upon_completion' => ['monthly_values' => $this->at([5 => 80000]), 'vat_pct' => 0, 'withholding_pct' => 0,
                                      'start_date' => '2026-03-01', 'contract_amount' => 80000],
                'collection_terms' => ['preset' => 'cash'],
            ]],
        ])->assertOk();

        $row = DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->where('customer_id', $cust)->first();
        $this->assertSame('upon_completion', $row->contract_type);
        $this->assertEquals(80000.0, $this->months($row)[5]);
        $this->assertEqualsWithDelta(80000.0, (float) $row->uc_contract_amount, 0.005);
        $this->assertNull($row->retainer_start_date);
        $this->assertNull($row->renewal_duration_months);
    }

    public function test_direct_expenses_reduce_gross_profit_and_are_replaced_on_every_save(): void
    {
        [$plan, $cust] = $this->byCustomer();
        $payload = [
            'services' => [$this->si => $this->retainer($this->at([0 => 10000]), ['retainer' => ['monthly_values' => $this->at([0 => 10000]), 'vat_pct' => 0, 'withholding_pct' => 0]])],
            'direct_expenses' => [
                ['expense_type' => 'fixed', 'expense_name' => 'Travel', 'monthly_values' => $this->at([0 => 1500])],
                ['expense_type' => 'percentage', 'expense_name' => 'Commission', 'rate_pct' => 10, 'applied_service_ids' => [$this->si]],
            ],
        ];

        $calc = $this->postJson($this->custUrl($plan, $cust), $payload)->assertOk()->json('calculationResult');
        $this->assertEqualsWithDelta(2500.0, $calc['annual']['expenses'], 0.005);       // 1,500 + 10% of 10,000
        $this->assertEqualsWithDelta(7500.0, $calc['annual']['gross_profit'], 0.005);
        $this->assertSame(2, DB::table('plan_customer_direct_expenses')->where('plan_id', $plan->id)->where('customer_id', $cust)->count());

        $payload['direct_expenses'] = [$payload['direct_expenses'][0]];
        $this->postJson($this->custUrl($plan, $cust), $payload)->assertOk();
        $this->assertSame(1, DB::table('plan_customer_direct_expenses')->where('plan_id', $plan->id)->where('customer_id', $cust)->count());
    }

    public function test_saving_a_customer_twice_never_duplicates(): void
    {
        [$plan, $cust] = $this->byCustomer();
        foreach ([1000, 2000] as $v) {
            $this->postJson($this->custUrl($plan, $cust), ['services' => [$this->si => $this->retainer($this->at([0 => $v]))]])->assertOk();
        }
        $this->assertSame(1, DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->count());
        $this->assertSame(1, DB::table('plan_collection_terms')->where('plan_id', $plan->id)->count());
        $this->assertEquals(2000.0, $this->months(DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->first())[0]);
    }

    public function test_the_progress_flag_turns_on_when_every_customer_service_pair_is_planned(): void
    {
        [$plan, $cust] = $this->byCustomer();
        $this->assertFalse((bool) $plan->fresh()->has_sales_projection);

        $this->postJson($this->custUrl($plan, $cust), ['services' => [$this->si => $this->retainer($this->at([0 => 1]))]])->assertOk();
        $this->assertTrue((bool) $plan->fresh()->has_sales_projection);
    }

    public function test_closed_months_of_a_modified_customer_plan_keep_their_figures(): void
    {
        [$master, $cust] = $this->byCustomer();
        $q1 = $this->scn->plan(['basis' => 'by_customer', 'parent' => $master->id, 'stage' => 'q1', 'name' => 'Q1']);
        DB::table('plan_selected_customers')->insert([
            'plan_id' => $q1->id, 'customer_id' => $cust, 'service_item_id' => $this->si,
            'is_new_customer' => 0, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->scn->forecast($q1, $this->si, [500, 600, 700, 0, 0, 0, 0, 0, 0, 0, 0, 0], 0, 0, $cust, 'plan_q1_forecasts');

        $this->postJson($this->custUrl($q1, $cust), [
            'services' => [$this->si => $this->retainer(array_fill(0, 12, 9000), ['retainer' => ['monthly_values' => array_fill(0, 12, 9000), 'vat_pct' => 0, 'withholding_pct' => 0]])],
        ])->assertOk();

        $m = $this->months(DB::table('plan_q1_forecasts')->where('plan_id', $q1->id)->where('customer_id', $cust)->first());
        $this->assertEquals([500.0, 600.0, 700.0], array_slice($m, 0, 3));
        $this->assertEquals(9000.0, $m[3]);
    }

    public function test_a_customer_that_is_not_in_the_plan_is_not_found(): void
    {
        [$plan] = $this->byCustomer();
        $stranger = $this->scn->customer('Not chosen');

        $this->postJson($this->custUrl($plan, $stranger), ['services' => []])->assertNotFound();
        $this->assertSame(0, DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->count());
    }

    // ── New customer slots ───────────────────────────────────────────

    private function slotUrl(FinancialAnnualPlan $plan, int $slot, ?PlanScenario $as = null): string
    {
        return route('company.plans.projection.new-customer.save', [($as ?? $this->scn)->companyId, $plan->id, $slot]);
    }

    public function test_a_new_customer_slot_is_saved_on_its_own_and_other_slots_are_untouched(): void
    {
        [$plan] = $this->byCustomer();     // two new customer slots

        $this->postJson($this->slotUrl($plan, 1), [
            'services' => [$this->si => $this->retainer($this->at([3 => 12000]))],
            'direct_expenses' => [['expense_type' => 'fixed', 'expense_name' => 'Setup', 'monthly_values' => $this->at([3 => 500])]],
        ])->assertOk()->assertJson(['success' => true]);

        $this->postJson($this->slotUrl($plan, 2), [
            'services' => [$this->si => $this->retainer($this->at([4 => 7000]))],
        ])->assertOk();

        $one = DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->where('new_customer_slot', 1)->first();
        $two = DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->where('new_customer_slot', 2)->first();
        $this->assertTrue((bool) $one->is_new_customer);
        $this->assertNull($one->customer_id);
        $this->assertEquals(12000.0, $this->months($one)[3]);
        $this->assertEquals(7000.0, $this->months($two)[4]);

        $this->assertSame(1, DB::table('plan_customer_direct_expenses')->where('plan_id', $plan->id)->where('new_customer_slot', 1)->count());
        $this->assertSame(0, DB::table('plan_customer_direct_expenses')->where('plan_id', $plan->id)->where('new_customer_slot', 2)->count());

        // saving slot 1 again keeps slot 2 as it was
        $this->postJson($this->slotUrl($plan, 1), ['services' => [$this->si => $this->retainer($this->at([3 => 13000]))], 'direct_expenses' => []])->assertOk();
        $this->assertEquals(7000.0, $this->months(DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->where('new_customer_slot', 2)->first())[4]);
        $this->assertSame(0, DB::table('plan_customer_direct_expenses')->where('plan_id', $plan->id)->where('new_customer_slot', 1)->count());
    }

    public function test_a_slot_outside_the_declared_count_is_not_found(): void
    {
        [$plan] = $this->byCustomer();      // 2 slots

        $this->postJson($this->slotUrl($plan, 3), ['services' => []])->assertNotFound();
        $this->postJson($this->slotUrl($plan, 0), ['services' => []])->assertNotFound();
    }

    // ── Who may save ─────────────────────────────────────────────────

    public function test_another_companys_user_cannot_save_any_projection_into_this_plan(): void
    {
        [$custPlan, $cust] = $this->byCustomer();
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->postJson($this->siUrl(), $this->delivery(['quantity_values' => $this->at([0 => 1]), 'unit_price_values' => $this->at([0 => 5])]))->assertForbidden();
        $this->postJson($this->custUrl($custPlan, $cust), ['services' => [$this->si => $this->retainer($this->at([0 => 1]))]])->assertForbidden();
        $this->postJson($this->slotUrl($custPlan, 1), ['services' => [$this->si => $this->retainer($this->at([0 => 1]))]])->assertForbidden();

        // and through the attacker's OWN company address, the plan is simply not found
        $this->postJson($this->siUrl($this->plan, $this->si, $other), $this->delivery())->assertNotFound();

        $this->assertSame(0, DB::table('plan_master_forecasts')->whereIn('plan_id', [$this->plan->id, $custPlan->id])->count());
    }

    public function test_a_viewer_cannot_save_a_projection(): void
    {
        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($viewer));

        $this->postJson($this->siUrl(), $this->delivery(['quantity_values' => $this->at([0 => 1]), 'unit_price_values' => $this->at([0 => 5])]))->assertForbidden();
        $this->assertNull($this->row());
    }

    public function test_a_service_item_that_is_not_in_the_plan_is_not_found(): void
    {
        $stranger = $this->scn->serviceItem('Not chosen');
        $this->postJson($this->siUrl(null, $stranger), $this->delivery())->assertNotFound();
    }
}
