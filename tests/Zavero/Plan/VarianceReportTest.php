<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  VarianceReportTest
//
//  The Variance Report compares the PLAN with the ACTUALS the user
//  entered. These tests open the real page (GET) and use the real note
//  modal endpoint (POST) and check:
//
//    - Plan figures are exactly the Financial Results figures
//    - Actual figures are exactly what was entered in Enter Actuals
//    - Months with no actual entered show 0 (not blank / not the plan)
//    - A Modified plan reads the actuals stored on its MASTER plan
//    - Notes save, update in place (never duplicate) and come back on reload
//    - Bad note input is refused
//    - Another company's user can neither read the report nor save notes
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class VarianceReportTest extends ZaveroTestCase
{
    private int $si;
    private FinancialAnnualPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->si = $this->scn->serviceItem('Audit');
        $this->plan = $this->scn->plan(['tax' => 20]);
        $this->scn->forecast($this->plan, $this->si, $this->flat(100000), 14, 5);
        $this->scn->collectionTerm($this->plan, $this->si, 'cash');
        $this->scn->openingBalance($this->plan, ['cash' => 100000, 'equity' => 100000]);

        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function url(FinancialAnnualPlan $plan, ?PlanScenario $as = null): string
    {
        return route('company.plans.variance', [($as ?? $this->scn)->companyId, $plan->id]);
    }

    private function close(float $a, float $b): bool
    {
        return abs($a - $b) < 0.005;
    }

    public function test_the_page_opens_and_plan_figures_equal_financial_results(): void
    {
        $engine = $this->scn->results($this->plan);

        $this->get($this->url($this->plan))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('FinancialPlan/VarianceReport')
            ->where('plan.id', $this->plan->id)
            ->where('planData.rev_si_'.$this->si, fn ($v) => $this->close(100000, $v[0]) && $this->close(100000, $v[11]) && count($v) === 12)
            ->where('planData.net_income', fn ($v) => $this->close($engine['pl']['net_income'][0], $v[0]) && $this->close($engine['pl']['net_income'][11], $v[11]))
            ->where('planData.net_revenue', fn ($v) => $this->close(100000, $v[5]))
        );
    }

    public function test_actuals_show_as_entered_and_missing_months_are_zero(): void
    {
        $this->scn->actual($this->plan, $this->si, 1, 88000);
        $this->scn->actual($this->plan, $this->si, 2, 91500.5);

        $this->get($this->url($this->plan))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('actualData.rev_si_'.$this->si, fn ($v) => count($v) === 12
                && $this->close(88000, $v[0]) && $this->close(91500.5, $v[1])
                && $this->close(0, $v[2]) && $this->close(0, $v[11]))
            ->where('actualData.net_revenue', fn ($v) => $this->close(88000, $v[0]) && $this->close(0, $v[4]))
        );
    }

    public function test_by_customer_plan_matches_actuals_to_the_right_customer(): void
    {
        $svc = $this->scn->serviceItem('Advisory');
        $c1 = $this->scn->customer('Alpha');
        $c2 = $this->scn->customer('Beta');
        $plan = $this->scn->plan(['basis' => 'by_customer']);
        $this->scn->forecast($plan, $svc, $this->flat(40000), 0, 0, $c1);
        $this->scn->forecast($plan, $svc, $this->flat(10000), 0, 0, $c2);
        $this->scn->openingBalance($plan);
        $this->scn->actual($plan, $svc, 1, 41000, $c1);
        $this->scn->actual($plan, $svc, 1, 9000, $c2);

        $this->get($this->url($plan))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where("planData.rev_c_{$c1}_s_{$svc}", fn ($v) => $this->close(40000, $v[0]))
            ->where("planData.rev_c_{$c2}_s_{$svc}", fn ($v) => $this->close(10000, $v[0]))
            ->where("actualData.rev_c_{$c1}_s_{$svc}", fn ($v) => $this->close(41000, $v[0]) && $this->close(0, $v[1]))
            ->where("actualData.rev_c_{$c2}_s_{$svc}", fn ($v) => $this->close(9000, $v[0]))
            ->where('actualData.net_revenue', fn ($v) => $this->close(50000, $v[0]))
        );
    }

    public function test_a_modified_plan_shows_the_actuals_stored_on_its_master(): void
    {
        $this->scn->actual($this->plan, $this->si, 1, 77000);
        $q1 = $this->scn->plan(['tax' => 20, 'parent' => $this->plan->id, 'stage' => 'q1']);
        $this->scn->forecast($q1, $this->si, $this->flat(90000), 14, 5, null, 'plan_q1_forecasts');
        $this->scn->collectionTerm($q1, $this->si, 'cash');

        $this->get($this->url($q1))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('plan.master_plan_id', $this->plan->id)
            ->where('actualData.rev_si_'.$this->si, fn ($v) => $this->close(77000, $v[0]))
            // Plan side is the Q1 plan: Jan is locked to the same actual, Apr onwards is the Q1 forecast.
            ->where('planData.rev_si_'.$this->si, fn ($v) => $this->close(77000, $v[0]) && $this->close(0, $v[1]) && $this->close(90000, $v[3]))
        );
    }

    // ── Notes ────────────────────────────────────────────────────────

    private function saveNote(array $data, ?PlanScenario $as = null, ?FinancialAnnualPlan $plan = null)
    {
        return $this->postJson(
            route('company.plans.variance-note', [($as ?? $this->scn)->companyId, ($plan ?? $this->plan)->id]),
            $data
        );
    }

    public function test_a_note_saves_and_comes_back_when_the_page_reloads(): void
    {
        $this->saveNote(['row_key' => 'rev_si_'.$this->si, 'month' => 3, 'note' => 'Lost a client', 'action' => 'Replace by Q3'])
            ->assertOk()->assertJson(['success' => true]);
        $this->saveNote(['row_key' => 'net_income', 'month' => null, 'note' => 'Annual comment'])
            ->assertOk();

        $this->get($this->url($this->plan))->assertInertia(fn (Assert $page) => $page
            ->where('savedNotes.rev_si_'.$this->si.'_3.note', 'Lost a client')
            ->where('savedNotes.rev_si_'.$this->si.'_3.action', 'Replace by Q3')
            ->where('savedNotes.net_income_annual.note', 'Annual comment')
        );
    }

    public function test_saving_the_same_note_again_updates_it_and_never_duplicates(): void
    {
        $key = 'rev_si_'.$this->si;
        $this->saveNote(['row_key' => $key, 'month' => 2, 'note' => 'first'])->assertOk();
        $this->saveNote(['row_key' => $key, 'month' => 2, 'note' => 'second', 'action' => 'do this'])->assertOk();
        // Annual (no month) note is a separate row.
        $this->saveNote(['row_key' => $key, 'note' => 'annual'])->assertOk();
        $this->saveNote(['row_key' => $key, 'note' => 'annual v2'])->assertOk();

        $rows = DB::table('plan_variance_notes')->where('plan_id', $this->plan->id)->where('row_key', $key)->get();
        $this->assertCount(2, $rows, 'one monthly note + one annual note');
        $this->assertSame('second', $rows->firstWhere('month', 2)->note);
        $this->assertSame('do this', $rows->firstWhere('month', 2)->action);
        $this->assertSame('annual v2', $rows->firstWhere('month', null)->note);
        $this->assertSame($this->scn->userId, (int) $rows->firstWhere('month', 2)->updated_by);
    }

    public function test_bad_note_input_is_refused(): void
    {
        $this->saveNote(['note' => 'no row key'])->assertStatus(422)->assertJsonValidationErrors('row_key');
        $this->saveNote(['row_key' => 'x', 'month' => 13])->assertStatus(422)->assertJsonValidationErrors('month');
        $this->saveNote(['row_key' => 'x', 'month' => 0])->assertStatus(422)->assertJsonValidationErrors('month');
        $this->saveNote(['row_key' => 'x', 'note' => str_repeat('a', 2001)])->assertStatus(422)->assertJsonValidationErrors('note');
        $this->saveNote(['row_key' => str_repeat('k', 101)])->assertStatus(422)->assertJsonValidationErrors('row_key');

        $this->assertSame(0, DB::table('plan_variance_notes')->where('plan_id', $this->plan->id)->count());
    }

    // ── Company isolation ────────────────────────────────────────────

    public function test_another_companys_user_cannot_open_the_report_or_save_notes(): void
    {
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        // Using the owner company's id: the user belongs elsewhere -> forbidden.
        $this->get($this->url($this->plan))->assertForbidden();
        $this->saveNote(['row_key' => 'x', 'note' => 'sneaky'])->assertForbidden();

        // Using their OWN company id with the foreign plan id -> not found.
        $this->get($this->url($this->plan, $other))->assertNotFound();
        $this->saveNote(['row_key' => 'x', 'note' => 'sneaky'], $other)->assertNotFound();

        $this->assertSame(0, DB::table('plan_variance_notes')->where('plan_id', $this->plan->id)->count());
    }

    public function test_a_visitor_who_is_not_logged_in_is_sent_to_login(): void
    {
        auth()->logout();

        $this->get($this->url($this->plan))->assertRedirect(route('login'));
        $this->postJson(route('company.plans.variance-note', [$this->scn->companyId, $this->plan->id]), ['row_key' => 'x'])
            ->assertUnauthorized();
    }

    public function test_new_customers_get_one_total_per_slot_so_the_screen_can_show_a_parent_with_sub_rows(): void
    {
        $svc  = $this->scn->serviceItem('Advisory');
        $plan = $this->scn->plan(['basis' => 'by_customer']);
        foreach ([1 => 30000, 2 => 20000] as $slot => $amount) {
            $this->scn->forecast($plan, $svc, $this->flat($amount), 0, 0, null);
            DB::table('plan_master_forecasts')->where('plan_id', $plan->id)->where('month1', $amount)
                ->update(['is_new_customer' => 1, 'new_customer_slot' => $slot]);
            DB::table('plan_actuals')->insert([
                'plan_id' => $plan->id, 'service_item_id' => $svc, 'customer_id' => null,
                'is_new_customer' => 1, 'new_customer_slot' => $slot, 'new_customer_name' => "Real Client $slot",
                'month' => 1, 'quantity' => 0, 'value' => $amount + 1000, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->scn->openingBalance($plan);

        $this->get($this->url($plan))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('planData.rev_newc_1', fn ($v) => $this->close(30000, $v[0]))
            ->where('planData.rev_newc_2', fn ($v) => $this->close(20000, $v[0]))
            ->where('actualData.rev_newc_1', fn ($v) => $this->close(31000, $v[0]) && $this->close(0, $v[1]))
            ->where('actualData.rev_newc_2', fn ($v) => $this->close(21000, $v[0]))
        );
    }
}
