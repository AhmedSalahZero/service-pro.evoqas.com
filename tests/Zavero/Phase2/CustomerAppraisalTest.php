<?php

namespace Tests\Zavero\Phase2;

// ══════════════════════════════════════════════════════════════════
//  CustomerAppraisalTest   (the back end of "Customer Appraisal")
//
//  A company scores a customer against 20 weighted criteria (weights add up
//  to 100). The score is worked out on screen as the user picks answers and
//  the finished appraisal is saved as a "session" with a rating:
//     80+ Excellent | 65+ Good | 50+ Acceptable | 35+ Marginal | below High Risk
//  (The on-screen behaviour is covered by the screen tests: npm test.)
//
//  Rules checked:
//    - the 20 default criteria exist, are unique, and weigh exactly 100
//    - the rating bands switch exactly at 80 / 65 / 50 / 35
//    - a saved session keeps one line per criterion; overall = sum of the
//      earned points, never above 100
//    - a company sees only its own customers, criteria and sessions
//    - sessions can be re-opened and deleted; deleting a customer keeps them
//
//  Findings pinned here
//    ZSP-024  FIXED. The server scores every answer from the company's own
//             criteria and ignores the points the browser claims.
//    ZSP-025  FIXED. Only this company's own customers can be chosen.
//    ZSP-026  FIXED. Opening the calculator no longer overwrites the
//             company's own weights, options or on/off switches.
//    ZSP-027  FIXED. The dead "calculate" route was removed.
// ══════════════════════════════════════════════════════════════════

use App\Models\CustomerCreditCriteriaSetting;
use App\Models\CustomerCreditSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class CustomerAppraisalTest extends ZaveroTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function url(string $name, ...$extra): string
    {
        return route("company.customer-credit.$name", array_merge([$this->scn->companyId], $extra));
    }

    private function props(): array
    {
        return $this->withoutVite()->get($this->url('index'))->assertOk()->viewData('page')['props'];
    }

    /** One answer line the way the screen sends it. */
    private function answer(string $key, float $earned, float $score = 100, ?string $label = 'Yes'): array
    {
        return ['criterion_key' => $key, 'selected_option_label' => $label, 'score' => $score, 'earned' => $earned];
    }

    private function save(array $answers, array $more = [])
    {
        // A real user always opens the page first, which sets up the company's criteria.
        CustomerCreditCriteriaSetting::seedDefaults($this->scn->companyId);

        return $this->post($this->url('save'), $more + ['session_name' => 'Test appraisal', 'answers' => $answers]);
    }

    // ── The 20 default criteria ──────────────────────────────────────

    public function test_there_are_20_default_criteria_with_unique_keys_and_weights_adding_to_exactly_100(): void
    {
        $defs = CustomerCreditCriteriaSetting::DEFAULTS;

        $this->assertCount(20, $defs);
        $this->assertSame(20, count(array_unique(array_column($defs, 'criterion_key'))), 'keys are unique');
        $this->assertEqualsWithDelta(100.0, array_sum(array_column($defs, 'weight')), 0.0001, 'weights add up to 100');
        $this->assertSame(range(1, 20), array_column($defs, 'sort_order'), 'order is 1..20');
    }

    public function test_every_default_option_scores_between_0_and_100_and_every_question_can_score_full_marks(): void
    {
        foreach (CustomerCreditCriteriaSetting::DEFAULTS as $def) {
            if ($def['criterion_type'] === 'quantitative') {
                $this->assertContains($def['threshold_operator'], ['gte', 'lte'], $def['criterion_key']);
                $this->assertNotNull($def['threshold_value'] ?? null, $def['criterion_key']);
                continue;
            }
            $scores = array_column($def['options'], 'score');
            $this->assertGreaterThanOrEqual(2, count($scores), $def['criterion_key'].' has choices');
            $this->assertSame(100, max($scores), $def['criterion_key'].' can reach 100');
            $this->assertGreaterThanOrEqual(0, min($scores), $def['criterion_key']);
            $this->assertLessThanOrEqual(100, max($scores), $def['criterion_key']);
        }
    }

    public function test_choosing_the_best_answer_everywhere_gives_exactly_100(): void
    {
        $total = 0;
        foreach (CustomerCreditCriteriaSetting::DEFAULTS as $def) {
            $total += $def['weight'];   // best answer earns the full weight
        }
        $this->assertEqualsWithDelta(100.0, $total, 0.0001);
    }

    // ── Rating bands ─────────────────────────────────────────────────

    #[DataProvider('ratingBands')]
    public function test_the_rating_switches_exactly_at_the_band_edges(float $score, string $rating): void
    {
        $this->assertSame($rating, CustomerCreditSession::resolveRating($score));
    }

    public static function ratingBands(): array
    {
        return [
            'top'            => [100, 'Excellent'],
            '80 exactly'     => [80, 'Excellent'],
            'just under 80'  => [79.99, 'Good'],
            '65 exactly'     => [65, 'Good'],
            'just under 65'  => [64.99, 'Acceptable'],
            '50 exactly'     => [50, 'Acceptable'],
            'just under 50'  => [49.99, 'Marginal'],
            '35 exactly'     => [35, 'Marginal'],
            'just under 35'  => [34.99, 'High Risk'],
            'zero'           => [0, 'High Risk'],
        ];
    }

    // ── The page ─────────────────────────────────────────────────────

    public function test_opening_the_page_for_a_new_company_sets_up_all_20_criteria(): void
    {
        $p = $this->props();

        $this->assertCount(20, $p['criteria']);
        $this->assertSame(20, CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->count());
        $this->assertSame('sector_player', $p['criteria'][0]['criterion_key']);
    }

    public function test_opening_the_page_twice_never_duplicates_the_criteria(): void
    {
        $this->props();
        $this->props();
        $this->assertSame(20, CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->count());
    }

    public function test_switched_off_criteria_are_not_offered(): void
    {
        $this->props();
        CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->where('criterion_key', 'trouble_maker')->update(['is_active' => false]);

        $keys = array_column($this->props()['criteria'], 'criterion_key');
        $this->assertCount(19, $keys);
        $this->assertNotContains('trouble_maker', $keys);
    }

    public function test_the_customer_list_has_only_this_companys_active_customers_alphabetically(): void
    {
        $this->scn->customer('Zeta');
        $this->scn->customer('Alpha');
        $gone = $this->scn->customer('Dormant');
        DB::table('customers')->where('id', $gone)->update(['is_active' => 0]);
        $other = new PlanScenario();
        $other->customer('Foreign Co');

        $names = array_column($this->props()['customers'], 'customer_name');
        $this->assertSame(['Alpha', 'Zeta'], $names);
    }

    public function test_history_shows_only_this_companys_sessions_newest_first(): void
    {
        $this->save([$this->answer('sector_player', 7)], ['session_name' => 'First']);
        $this->travel(5)->minutes();
        $this->save([$this->answer('sector_player', 7)], ['session_name' => 'Second']);
        $this->travelBack();

        $other = new PlanScenario();
        $foreign = CustomerCreditSession::create(['company_id' => $other->companyId, 'user_id' => $other->userId, 'session_name' => 'Foreign', 'overall_score' => 10, 'overall_rating' => 'High Risk']);

        $names = array_column($this->props()['sessions'], 'session_name');
        $this->assertSame(['Second', 'First'], $names);
        $this->assertNotContains('Foreign', $names);
    }

    // ── Saving ───────────────────────────────────────────────────────

    public function test_saving_stores_the_session_with_one_line_per_criterion(): void
    {
        $customer = $this->scn->customer('Alpha');
        $this->save([
            $this->answer('sector_player', 7, 100, 'Yes'),
            $this->answer('payment_behavior', 7, 70, 'Minor Delays'),
            $this->answer('years_in_market', 2.5, 50, '5 – 10 years'),
        ], ['customer_id' => $customer, 'session_name' => 'Alpha Q4'])->assertRedirect($this->url('index'));

        $s = CustomerCreditSession::where('company_id', $this->scn->companyId)->firstOrFail();
        $this->assertSame('Alpha Q4', $s->session_name);
        $this->assertSame($customer, $s->customer_id);
        $this->assertSame($this->scn->userId, $s->user_id);
        $this->assertEqualsWithDelta(16.5, $s->overall_score, 0.001);
        $this->assertSame('High Risk', $s->overall_rating);

        $lines = $s->criterionScores->keyBy('criterion_key');
        $this->assertCount(3, $lines);
        $this->assertSame('Minor Delays', $lines['payment_behavior']->selected_option_label);
        $this->assertEqualsWithDelta(70, $lines['payment_behavior']->score, 0.001);
        $this->assertEqualsWithDelta(7, $lines['payment_behavior']->earned, 0.001);
    }

    public function test_the_overall_score_is_the_sum_of_the_points_earned_and_picks_the_right_band(): void
    {
        // Make all 20 criteria worth 5 points each = 100. Best answers on 20 -> Excellent; on 13 = 65 -> Good; on 12 = 60 -> Acceptable.
        $this->props();
        CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->update(['weight' => 5]);
        $criteria = CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->orderBy('sort_order')->get();
        $this->assertCount(20, $criteria);

        $best = function ($c) {
            if ($c->criterion_type === 'quantitative') {
                $label = ($c->threshold_operator === 'gte' ? $c->threshold_value + 1 : max(0, $c->threshold_value - 1)).' '.$c->unit;
            } else {
                $label = collect($c->options)->sortByDesc('score')->first()['label'];
            }
            return $this->answer($c->criterion_key, 0, 0, $label);
        };
        $mk = fn (int $n) => $criteria->take($n)->map($best)->values()->all();

        $this->save($mk(20), ['session_name' => 'A']);
        $this->save($mk(13), ['session_name' => 'B']);
        $this->save($mk(12), ['session_name' => 'C']);

        $by = CustomerCreditSession::where('company_id', $this->scn->companyId)->get()->keyBy('session_name');
        $this->assertSame([100.0, 'Excellent'], [(float) $by['A']->overall_score, $by['A']->overall_rating]);
        $this->assertSame([65.0, 'Good'], [(float) $by['B']->overall_score, $by['B']->overall_rating]);
        $this->assertSame([60.0, 'Acceptable'], [(float) $by['C']->overall_score, $by['C']->overall_rating]);
    }

    public function test_the_overall_score_never_goes_above_100(): void
    {
        // If a company's weights add up to more than 100, the best possible answers still cap at 100.
        $this->props();
        CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->whereIn('criterion_key', ['sector_player', 'payment_behavior'])->update(['weight' => 60]);

        $this->save([$this->answer('sector_player', 60, 100, 'Yes'), $this->answer('payment_behavior', 60, 100, 'Fully Compliant')]);

        $s = CustomerCreditSession::where('company_id', $this->scn->companyId)->firstOrFail();
        $this->assertSame(100.0, $s->overall_score);
        $this->assertSame('Excellent', $s->overall_rating);
    }

    public function test_the_session_is_shown_back_straight_after_saving(): void
    {
        $this->save([$this->answer('sector_player', 7)], ['session_name' => 'Shown back'])->assertSessionHas('newSession', fn ($n) => $n['session_name'] === 'Shown back'
            && $n['overall_score'] == 7.0 && $n['overall_rating'] === 'High Risk' && count($n['answers']) === 1 && $n['customer_name'] === '—');
    }

    public function test_an_answer_with_no_chosen_option_is_allowed(): void
    {
        $this->save([['criterion_key' => 'sales_contribution', 'selected_option_label' => null, 'score' => 0, 'earned' => 0]])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('customer_credit_criterion_scores')->first()->selected_option_label);
    }

    // ── Refusing bad input ───────────────────────────────────────────

    public function test_a_session_needs_a_name_and_at_least_the_answers_field(): void
    {
        $this->postJson($this->url('save'), ['answers' => [$this->answer('sector_player', 7)]])->assertStatus(422)->assertJsonValidationErrors('session_name');
        $this->postJson($this->url('save'), ['session_name' => 'x'])->assertStatus(422)->assertJsonValidationErrors('answers');
        $this->assertSame(0, CustomerCreditSession::count());
    }

    public function test_points_outside_the_allowed_range_are_refused(): void
    {
        $this->postJson($this->url('save'), ['session_name' => 'x', 'answers' => [$this->answer('sector_player', 5, 101)]])->assertStatus(422);
        $this->postJson($this->url('save'), ['session_name' => 'x', 'answers' => [$this->answer('sector_player', 5, -1)]])->assertStatus(422);
        $this->postJson($this->url('save'), ['session_name' => 'x', 'answers' => [$this->answer('sector_player', -5)]])->assertStatus(422);
        $this->postJson($this->url('save'), ['session_name' => 'x', 'answers' => [['criterion_key' => 'sector_player', 'score' => 'abc', 'earned' => 1]]])->assertStatus(422);
        $this->assertSame(0, CustomerCreditSession::count());
    }

    public function test_a_customer_that_does_not_exist_is_refused(): void
    {
        $this->postJson($this->url('save'), ['session_name' => 'x', 'customer_id' => 99999999, 'answers' => [$this->answer('sector_player', 7)]])->assertStatus(422);
    }

    public function test_an_overlong_session_name_is_refused(): void
    {
        $this->postJson($this->url('save'), ['session_name' => str_repeat('x', 256), 'answers' => [$this->answer('sector_player', 7)]])->assertStatus(422);
    }

    // ── Findings ─────────────────────────────────────────────────────

    public function test_the_server_scores_from_the_companys_criteria_not_from_the_browser(): void
    {
        // ZSP-024 (fixed): the browser claims 100 points for the WORST answer. The server ignores that.
        $this->props();
        $this->save([$this->answer('sector_player', 100, 100, 'No')], ['session_name' => 'Cheat'])->assertSessionHasNoErrors();

        $s = CustomerCreditSession::where('company_id', $this->scn->companyId)->firstOrFail();
        $this->assertEquals(0, $s->overall_score);
        $this->assertSame('High Risk', $s->overall_rating);
        $line = DB::table('customer_credit_criterion_scores')->where('session_id', $s->id)->first();
        $this->assertEquals(0, $line->score);
        $this->assertEquals(0, $line->earned);
    }

    public function test_an_answer_that_is_not_one_of_the_criterions_options_is_refused(): void
    {
        $this->props();
        $this->postJson($this->url('save'), ['session_name' => 'Cheat', 'answers' => [$this->answer('sector_player', 100, 100, 'A made-up answer')]])
            ->assertStatus(422)->assertJsonValidationErrors('answers.0.selected_option_label');
        $this->assertSame(0, CustomerCreditSession::count());
    }

    public function test_an_unknown_or_switched_off_criterion_is_refused(): void
    {
        $this->props();
        $this->postJson($this->url('save'), ['session_name' => 'x', 'answers' => [$this->answer('made_up_key', 7)]])->assertStatus(422)->assertJsonValidationErrors('answers.0.criterion_key');

        CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->where('criterion_key', 'sector_player')->update(['is_active' => 0]);
        $this->postJson($this->url('save'), ['session_name' => 'x', 'answers' => [$this->answer('sector_player', 7)]])->assertStatus(422);
    }

    public function test_the_same_criterion_cannot_be_counted_twice(): void
    {
        $this->props();
        $this->postJson($this->url('save'), ['session_name' => 'x', 'answers' => [$this->answer('sector_player', 7), $this->answer('sector_player', 7)]])
            ->assertStatus(422)->assertJsonValidationErrors('answers.1.criterion_key');
    }

    public function test_the_points_come_from_the_option_and_the_weight(): void
    {
        $this->props();
        $this->save([$this->answer('payment_behavior', 0, 0, 'Minor Delays')]);   // browser says 0 points

        $line = DB::table('customer_credit_criterion_scores')->first();
        $weight = (float) CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->where('criterion_key', 'payment_behavior')->value('weight');
        $this->assertEquals(70, $line->score, 'Minor Delays is worth 70 of 100');
        $this->assertEquals(round($weight * 0.7, 4), (float) $line->earned);
    }

    public function test_a_quantitative_answer_passes_or_fails_the_threshold(): void
    {
        // Sales contribution: at least 10 % earns the full weight.
        $this->props();
        $weight = (float) CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->where('criterion_key', 'sales_contribution')->value('weight');

        $this->save([$this->answer('sales_contribution', 0, 0, '12.5 %')], ['session_name' => 'passes']);
        $this->save([$this->answer('sales_contribution', 99, 100, '4 %')], ['session_name' => 'fails']);

        $by = CustomerCreditSession::where('company_id', $this->scn->companyId)->get()->keyBy('session_name');
        $this->assertEquals($weight, (float) $by['passes']->overall_score);
        $this->assertEquals(0, (float) $by['fails']->overall_score);
        $this->postJson($this->url('save'), ['session_name' => 'x', 'answers' => [$this->answer('sales_contribution', 5, 100, 'lots')]])->assertStatus(422);
    }

    public function test_a_customer_of_another_company_cannot_be_chosen(): void
    {
        // ZSP-025 (fixed)
        $other = new PlanScenario();
        $foreignCustomer = $other->customer('Another Company Customer');

        $this->postJson($this->url('save'), ['session_name' => 'x', 'customer_id' => $foreignCustomer, 'answers' => [$this->answer('sector_player', 7)]])
            ->assertStatus(422)->assertJsonValidationErrors('customer_id');
        $this->assertSame(0, CustomerCreditSession::count());
    }

    public function test_the_companys_own_customer_can_still_be_chosen(): void
    {
        $customer = $this->scn->customer('My Customer');
        $this->save([$this->answer('sector_player', 7)], ['customer_id' => $customer])->assertSessionHasNoErrors();

        $this->assertSame('My Customer', $this->props()['sessions'][0]['customer_name']);
    }

    public function test_the_companys_own_weights_and_options_survive_opening_the_calculator(): void
    {
        // ZSP-026 (fixed): the company saves its own weight in Settings and it stays when the calculator opens.
        $this->props();   // first visit creates the defaults
        $this->postJson(route('company.settings.customer-credit.criteria', $this->scn->companyId), ['criteria' => [[
            'criterion_key' => 'sector_player', 'criterion_label' => 'Main Player in Sector', 'criterion_type' => 'qualitative',
            'weight' => 25, 'is_active' => true, 'options' => [['label' => 'Yes', 'score' => 100], ['label' => 'No', 'score' => 0]],
        ]]])->assertSessionHasNoErrors();

        $this->props();   // open the calculator again
        $this->props();   // and again

        $row = CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->where('criterion_key', 'sector_player')->first();
        $this->assertEquals(25, $row->weight, 'saved weight is kept');
        $this->assertCount(2, $row->options, 'saved options are kept');
    }

    public function test_a_criterion_switched_off_in_settings_stays_off(): void
    {
        $this->props();
        CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->where('criterion_key', 'sector_player')->update(['is_active' => 0]);

        $keys = collect($this->props()['criteria'] ?? [])->pluck('criterion_key')->all();

        $this->assertNotContains('sector_player', $keys);
        $this->assertSame(0, (int) CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->where('criterion_key', 'sector_player')->value('is_active'));
    }

    public function test_a_company_missing_some_criteria_gets_only_the_missing_ones(): void
    {
        // An older company that has only some criteria receives the rest, and keeps its own values.
        $this->props();
        CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->where('criterion_key', 'sector_player')->update(['weight' => 25]);
        $missing = CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->orderByDesc('id')->limit(3)->pluck('criterion_key')->all();
        CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->whereIn('criterion_key', $missing)->delete();
        $this->assertSame(17, CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->count());

        $this->props();

        $this->assertSame(20, CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->count(), 'the 3 missing ones come back');
        $this->assertEquals(25, CustomerCreditCriteriaSetting::where('company_id', $this->scn->companyId)->where('criterion_key', 'sector_player')->value('weight'), 'the existing one is untouched');
    }

    public function test_every_route_has_a_method_behind_it(): void
    {
        // ZSP-027 (fixed): the dead "calculate" route is gone.
        $names = [];
        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            if (! str_starts_with($name, 'company.customer-credit.')) {
                continue;
            }
            $names[] = $name;
            $this->assertTrue(method_exists($route->getController(), $route->getActionMethod()), $name);
        }
        $this->assertNotContains('company.customer-credit.calculate', $names);
        $this->assertCount(5, $names, 'index, save, load, destroy, export');
    }

    // ── Re-opening, deleting, exporting ──────────────────────────────

    public function test_a_session_can_be_reopened_with_all_its_answers(): void
    {
        $this->save([$this->answer('sector_player', 7), $this->answer('payment_behavior', 7, 70, 'Minor Delays')], ['session_name' => 'Reopen me']);
        $id = CustomerCreditSession::firstOrFail()->id;

        $this->getJson($this->url('load', $id))->assertOk()
            ->assertJsonPath('session_name', 'Reopen me')
            ->assertJsonPath('answers.1.selected_option_label', 'Minor Delays')
            ->assertJsonCount(2, 'answers');
    }

    public function test_deleting_a_session_removes_it_and_its_answers(): void
    {
        $this->save([$this->answer('sector_player', 7)]);
        $id = CustomerCreditSession::firstOrFail()->id;

        $this->deleteJson($this->url('destroy', $id))->assertOk()->assertJson(['success' => true]);
        $this->assertSame(0, CustomerCreditSession::count());
        $this->assertSame(0, DB::table('customer_credit_criterion_scores')->count());
    }

    public function test_deleting_a_customer_keeps_the_appraisal_history(): void
    {
        $customer = $this->scn->customer('Leaving Ltd');
        $this->save([$this->answer('sector_player', 7)], ['customer_id' => $customer]);

        DB::table('customers')->where('id', $customer)->delete();

        $s = $this->props()['sessions'][0];
        $this->assertNull($s['customer_id']);
        $this->assertSame('—', $s['customer_name']);
    }

    public function test_export_is_not_built_yet_and_says_so(): void
    {
        $this->save([$this->answer('sector_player', 7)]);
        $this->getJson($this->url('export', CustomerCreditSession::firstOrFail()->id))->assertStatus(501);
    }

    // ── Who may do this ──────────────────────────────────────────────

    public function test_another_companys_user_cannot_use_any_part_of_it(): void
    {
        $this->save([$this->answer('sector_player', 7)]);
        $id = CustomerCreditSession::firstOrFail()->id;

        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->get($this->url('index'))->assertForbidden();
        $this->postJson($this->url('save'), ['session_name' => 'x', 'answers' => [$this->answer('sector_player', 7)]])->assertForbidden();
        $this->getJson($this->url('load', $id))->assertForbidden();
        $this->deleteJson($this->url('destroy', $id))->assertForbidden();
        $this->getJson($this->url('export', $id))->assertForbidden();
        $this->assertSame(1, CustomerCreditSession::count());
    }

    public function test_a_session_id_from_another_company_is_not_found_even_in_your_own_address(): void
    {
        $other = new PlanScenario();
        $theirs = CustomerCreditSession::create(['company_id' => $other->companyId, 'user_id' => $other->userId, 'session_name' => 'Theirs', 'overall_score' => 50, 'overall_rating' => 'Acceptable']);

        $this->getJson($this->url('load', $theirs->id))->assertNotFound();
        $this->deleteJson($this->url('destroy', $theirs->id))->assertNotFound();
        $this->assertSame(1, CustomerCreditSession::count(), 'their session is untouched');
    }

    public function test_a_super_admin_may_use_any_companys_calculator(): void
    {
        DB::table('users')->where('id', $this->scn->userId)->update(['is_super_admin' => 1, 'company_id' => null]);
        $this->actingAs(User::findOrFail($this->scn->userId));

        $this->get($this->url('index'))->assertOk();
    }

    // ── The scoring helper on the model (not used by the screen today) ──

    public function test_the_model_scores_answers_by_option_and_normalises_to_the_active_weights(): void
    {
        CustomerCreditCriteriaSetting::seedDefaults($this->scn->companyId);

        // Best answer on three questions (7 + 7 + 10 points), nothing else answered.
        $r = CustomerCreditCriteriaSetting::calculateScore($this->scn->companyId, [
            'sector_player' => 'Yes', 'strategic_value' => 'Yes', 'payment_behavior' => 'Fully Compliant',
        ]);

        $this->assertEqualsWithDelta(24.0, $r['score'], 0.001);
        $this->assertEqualsWithDelta(100.0, $r['max'], 0.001);
        $this->assertEqualsWithDelta(24.0, $r['percentage'], 0.001);
        $this->assertSame('High Risk', $r['rating']);
        $this->assertCount(20, $r['breakdown']);
    }

    public function test_the_model_quantitative_rule_is_at_least_or_at_most_the_threshold(): void
    {
        CustomerCreditCriteriaSetting::seedDefaults($this->scn->companyId);
        $score = fn (string $v) => collect(CustomerCreditCriteriaSetting::calculateScore($this->scn->companyId, ['sales_contribution' => $v])['breakdown'])->firstWhere('key', 'sales_contribution')['earned'];

        $this->assertEqualsWithDelta(5.0, $score('10'), 0.001, 'exactly the threshold passes (gte 10)');
        $this->assertEqualsWithDelta(5.0, $score('25'), 0.001);
        $this->assertEqualsWithDelta(0.0, $score('9.99'), 0.001);
    }
}
