<?php

namespace Tests\Zavero\Phase2;

// ══════════════════════════════════════════════════════════════════
//  LoanCalculatorTest   (LoanEngine service + the Loan Calculator screen)
//
//  The calculator builds a repayment schedule. Interest is "actual days over
//  a 360-day year": a month's interest = balance x annual rate x days in
//  that month / 360. With payment at the END the first installment falls one
//  month after disbursement and pays the interest of the disbursement month.
//
//  Rules checked (by hand and against an independent re-calculation):
//    - first-month interest, the annuity installment, the last installment
//      closing the loan to exactly 0.00
//    - every schedule type obeys the same book-keeping: balance carries from
//      row to row, installment = principal + interest, and the cash paid
//      equals the amount borrowed plus the interest charged
//    - monthly / quarterly / semi-annual, end / begin, grace with and without
//      capitalising, step-up / step-down, variable with CBE corridor changes
//    - the screen's calls: percentages in, validation, Excel export
//
//  Findings (ZSP-030, 032, 033, 034, 035 FIXED; ZSP-031 still pinned)
//    ZSP-030  A grace period as long as (or longer than) the whole term is
//             accepted and the loan is never repaid (full balance left).
//    ZSP-031  A term that is not a multiple of the installment interval is
//             silently rounded UP (10 months quarterly becomes 12 months).
//    ZSP-032  The summary's "periods" counts the disbursement row, so a
//             12-month loan reports 13 periods.
//    ZSP-033  The Excel export is titled "FINVERO" - the other product's name.
//    ZSP-034  Quarterly / semi-annual loans with capitalised grace: the row that
//             capitalises shows a closing balance that leaves out the earlier
//             months' interest (253,875 instead of 261,250).
//    ZSP-035  Same loans: the summary's "total interest" leaves out the interest
//             that was capitalised during grace (73,289 reported, 96,426 charged).
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use App\Services\LoanEngine;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class LoanCalculatorTest extends ZaveroTestCase
{
    /** 120,000 at 12% for 12 months, disbursed 1 Jan 2026, paid at month end, monthly. */
    private function base(array $o = []): array
    {
        return $o + ['principal' => 120000, 'annual_rate' => 0.12, 'term_months' => 12, 'disbursement_date' => '2026-01-01',
            'payment_timing' => 'end', 'installment_interval' => 'monthly', 'schedule_type' => 'normal', 'grace_months' => 0];
    }

    private function gen(array $o = []): array
    {
        return LoanEngine::generate($this->base($o));
    }

    /** Payment rows only (drops the disbursement row and the in-between accrual rows). */
    private function payments(array $r): array
    {
        return array_values(array_filter($r['schedule'], fn ($x) => $x['row_type'] === 'payment'));
    }

    // ── Hand-calculated figures ──────────────────────────────────────

    public function test_the_first_row_is_the_disbursement_and_the_loan_starts_at_the_amount_borrowed(): void
    {
        $r = $this->gen();
        $d = $r['schedule'][0];

        $this->assertSame('disbursement', $d['row_type']);
        $this->assertEquals(120000, $d['closing_balance']);
        $this->assertSame('Jan 2026 (Disbursement)', $d['period_label']);
    }

    public function test_first_months_interest_is_balance_times_rate_times_actual_days_over_360(): void
    {
        $p = $this->payments($this->gen());

        // January has 31 days: 120,000 x 12% x 31 / 360 = 1,240.00. First payment is in February.
        $this->assertSame('Feb 2026', $p[0]['period_label']);
        $this->assertSame(31, $p[0]['days_in_period']);
        $this->assertEqualsWithDelta(1240.00, $p[0]['interest'], 0.005);

        // February has 28 days: opening x 12% x 28 / 360.
        $this->assertSame(28, $p[1]['days_in_period']);
        $this->assertEqualsWithDelta($p[1]['opening_balance'] * 0.12 * 28 / 360, $p[1]['interest'], 0.01);
    }

    public function test_a_leap_february_counts_29_days(): void
    {
        $p = $this->payments($this->gen(['disbursement_date' => '2028-01-10']));

        // The March 2028 payment pays February 2028's interest: 29 days.
        $march = collect($p)->firstWhere('period_label', 'Mar 2028');
        $this->assertSame(29, $march['days_in_period']);
        $this->assertEqualsWithDelta($march['opening_balance'] * 0.12 * 29 / 360, $march['interest'], 0.01);
    }

    public function test_the_annuity_installment_matches_an_independent_calculation(): void
    {
        $r = $this->gen();
        $p = $this->payments($r);

        // Independent: the level installment X that repays 120,000 when each month's rate is 12% x days / 360.
        $days = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];   // Jan..Dec 2026 (the accrual months)
        $factor = 0.0; $disc = 1.0;
        foreach ($days as $d) {
            $disc /= (1 + 0.12 * $d / 360);
            $factor += $disc;
        }
        $expected = 120000 / $factor;

        $this->assertEqualsWithDelta($expected, $r['params']['pmt_base'], 0.01);
        $this->assertEqualsWithDelta($expected, $p[0]['installment'], 0.01);
        $this->assertEqualsWithDelta(10668.39, $p[0]['installment'], 0.01, 'the figure a person would see');
    }

    public function test_the_last_installment_clears_the_loan_to_exactly_zero(): void
    {
        $p = $this->payments($this->gen());
        $last = end($p);

        $this->assertTrue($last['is_last']);
        $this->assertSame(0.0, (float) $last['closing_balance']);
        $this->assertCount(1, array_filter($p, fn ($x) => $x['is_last']), 'only one row is the last');
        // The adjustment is only a few cents.
        $this->assertEqualsWithDelta($p[0]['installment'], $last['installment'], 0.10);
    }

    public function test_totals_add_up(): void
    {
        $r = $this->gen();
        $s = $r['summary'];

        $this->assertEquals(120000, $s['original_principal']);
        $this->assertEqualsWithDelta(120000, $s['total_principal_paid'], 0.005);
        $this->assertEqualsWithDelta(8020.72, $s['total_interest'], 0.01);
        $this->assertEqualsWithDelta($s['original_principal'] + $s['total_interest'], $s['total_installments'], 0.01, 'cash paid = borrowed + interest');
    }

    public function test_a_zero_percent_loan_has_no_interest_and_equal_installments(): void
    {
        $r = $this->gen(['annual_rate' => 0]);
        $p = $this->payments($r);

        $this->assertSame(0.0, (float) $r['summary']['total_interest']);
        foreach ($p as $row) {
            $this->assertEqualsWithDelta(10000, $row['installment'], 0.02);
        }
    }

    public function test_a_one_month_loan_is_repaid_in_one_installment(): void
    {
        $p = $this->payments($this->gen(['term_months' => 1]));

        $this->assertCount(1, $p);
        $this->assertEqualsWithDelta(121240, $p[0]['installment'], 0.01);
        $this->assertSame(0.0, (float) $p[0]['closing_balance']);
    }

    // ── Variable (fixed principal) ───────────────────────────────────

    public function test_variable_schedule_repays_the_same_principal_every_month_with_interest_on_the_balance(): void
    {
        $p = $this->payments($this->gen(['schedule_type' => 'variable']));

        foreach (array_slice($p, 0, -1) as $row) {
            $this->assertEqualsWithDelta(10000, $row['principal'], 0.005);
        }
        $this->assertEqualsWithDelta(1240.00, $p[0]['interest'], 0.005);
        $this->assertEqualsWithDelta(11240.00, $p[0]['installment'], 0.005);
        // Second month: balance 110,000 x 12% x 28 / 360 = 1,026.67.
        $this->assertEqualsWithDelta(1026.67, $p[1]['interest'], 0.005);
        $this->assertEqualsWithDelta(11026.67, $p[1]['installment'], 0.005);
    }

    public function test_a_corridor_rate_change_changes_only_the_interest_from_the_following_payment(): void
    {
        $p = $this->payments($this->gen(['schedule_type' => 'variable', 'corridor_changes' => [
            ['date' => '2026-06-01', 'corridor_rate' => 0.10, 'margin' => 0.05],   // 15% from June
        ]]));

        $byLabel = collect($p)->keyBy('period_label');
        $this->assertSame('12%', $byLabel['Jun 2026']['annual_rate'], 'June payment still pays May at 12%');
        $this->assertSame('15%', $byLabel['Jul 2026']['annual_rate']);
        // July: opening 70,000, accrual month June (30 days) at 15%: 70,000 x 15% x 30 / 360 = 875.00.
        $this->assertEqualsWithDelta(875.00, $byLabel['Jul 2026']['interest'], 0.005);
        // Principal is untouched by the rate change.
        $this->assertEqualsWithDelta(10000, $byLabel['Jul 2026']['principal'], 0.005);
    }

    // ── Grace ────────────────────────────────────────────────────────

    public function test_grace_without_capitalising_pays_only_interest_and_leaves_the_balance_untouched(): void
    {
        $p = $this->payments($this->gen(['schedule_type' => 'grace_no_cap', 'grace_months' => 3]));

        foreach (array_slice($p, 0, 3) as $row) {
            $this->assertTrue($row['is_grace']);
            $this->assertEqualsWithDelta(0, $row['principal'], 0.005);
            $this->assertEqualsWithDelta($row['interest'], $row['installment'], 0.005, 'interest only');
            $this->assertEqualsWithDelta(120000, $row['closing_balance'], 0.005);
        }
        $this->assertFalse($p[3]['is_grace']);
        $this->assertGreaterThan(0, $p[3]['principal']);
        $this->assertSame(0.0, (float) end($p)['closing_balance']);
    }

    public function test_grace_with_capitalising_adds_the_interest_to_the_balance_and_pays_nothing(): void
    {
        $p = $this->payments($this->gen(['schedule_type' => 'grace_cap', 'grace_months' => 3]));

        $this->assertEqualsWithDelta(0, $p[0]['installment'], 0.005);
        $this->assertEqualsWithDelta(121240.00, $p[0]['closing_balance'], 0.005, '120,000 + 1,240');
        $this->assertEqualsWithDelta($p[0]['closing_balance'] + $p[1]['interest'], $p[1]['closing_balance'], 0.01);
        $this->assertGreaterThan(120000, $p[2]['closing_balance']);
        // Repayment then starts on the bigger balance and still ends at zero.
        $this->assertGreaterThan(0, $p[3]['installment']);
        $this->assertSame(0.0, (float) end($p)['closing_balance']);
    }

    public function test_ZSP030_FIXED_a_grace_period_must_be_shorter_than_the_term(): void
    {
        $this->actingAs(User::findOrFail($this->scn->userId));
        foreach ([12, 20] as $grace) {
            $this->postJson(route('loan-engine.calculate'), ['principal' => 120000, 'annual_rate' => 12, 'term_months' => 12, 'disbursement_date' => '2026-01-01',
                'payment_timing' => 'end', 'installment_interval' => 'monthly', 'schedule_type' => 'grace_no_cap', 'grace_months' => $grace])
                ->assertStatus(422)->assertJsonValidationErrors('grace_months');
        }
        // One month shorter than the term is still allowed.
        $this->postJson(route('loan-engine.calculate'), ['principal' => 120000, 'annual_rate' => 12, 'term_months' => 12, 'disbursement_date' => '2026-01-01',
            'payment_timing' => 'end', 'installment_interval' => 'monthly', 'schedule_type' => 'grace_no_cap', 'grace_months' => 11])->assertOk();
    }

    // ── Timing and interval ──────────────────────────────────────────

    public function test_paying_at_the_beginning_makes_the_first_payment_in_the_disbursement_month(): void
    {
        $r = $this->gen(['payment_timing' => 'begin']);
        $p = $this->payments($r);

        $this->assertSame('Jan 2026', $p[0]['period_label']);
        $this->assertSame(0.0, (float) end($p)['closing_balance']);
        // Paying in advance costs less interest than paying in arrears.
        $this->assertLessThan($this->gen()['summary']['total_interest'], $r['summary']['total_interest']);
    }

    public function test_quarterly_payments_accrue_monthly_and_pay_every_third_month(): void
    {
        $r = $this->gen(['installment_interval' => 'quarterly', 'term_months' => 24]);
        $rows = array_values(array_filter($r['schedule'], fn ($x) => $x['row_type'] !== 'disbursement'));

        $this->assertCount(24, $rows, 'one row per calendar month');
        $this->assertCount(8, array_filter($rows, fn ($x) => $x['row_type'] === 'payment'), 'eight quarterly payments');
        foreach ($rows as $i => $row) {
            $isPay = ($i + 1) % 3 === 0;
            $this->assertSame($isPay ? 'payment' : 'accrual', $row['row_type'], 'row '.($i + 1));
            if (! $isPay) {
                $this->assertEqualsWithDelta(0, $row['installment'], 0.005);
            }
        }
        // First payment (April) pays Jan + Feb + Mar interest on the untouched 120,000: 1,240 + 1,120 + 1,240.
        $this->assertEqualsWithDelta(3600.00, $rows[2]['interest_payment'], 0.005);
        $this->assertEqualsWithDelta($rows[0]['monthly_interest'] + $rows[1]['monthly_interest'] + $rows[2]['monthly_interest'], $rows[2]['interest_payment'], 0.01);
    }

    public function test_semi_annual_payments_come_every_sixth_month(): void
    {
        $r = $this->gen(['installment_interval' => 'semi_annual', 'term_months' => 24]);
        $this->assertCount(4, array_filter($r['schedule'], fn ($x) => $x['row_type'] === 'payment'));
        $this->assertSame(0.0, (float) end($r['schedule'])['closing_balance']);
    }

    // ── Steps ────────────────────────────────────────────────────────

    public function test_step_up_raises_the_installment_by_the_percentage_each_interval(): void
    {
        $p = $this->payments($this->gen(['schedule_type' => 'step_up', 'step_pct' => 0.10, 'step_interval' => 'annual', 'term_months' => 24]));

        $this->assertEqualsWithDelta($p[0]['installment'], $p[11]['installment'], 0.005, 'flat inside the first year');
        $this->assertEqualsWithDelta($p[0]['installment'] * 1.10, $p[12]['installment'], 0.01, '+10% in the second year');
        $this->assertSame(0.0, (float) end($p)['closing_balance']);
    }

    public function test_step_down_lowers_the_installment_by_the_percentage_each_interval(): void
    {
        $p = $this->payments($this->gen(['schedule_type' => 'step_down', 'step_pct' => 0.10, 'step_interval' => 'semi_annual', 'term_months' => 24]));

        $this->assertEqualsWithDelta($p[0]['installment'] * 0.90, $p[6]['installment'], 0.01, 'first step after six months');
        $this->assertEqualsWithDelta($p[0]['installment'] * 0.81, $p[12]['installment'], 0.02, 'second step compounds');
        $this->assertSame(0.0, (float) end($p)['closing_balance']);
    }

    // ── Findings ─────────────────────────────────────────────────────

    public function test_ZSP031_today_a_term_that_is_not_a_multiple_of_the_interval_is_rounded_up(): void
    {
        // PINS CURRENT BEHAVIOUR: 10 months, paid quarterly -> 4 quarters = 12 months.
        $r = $this->gen(['installment_interval' => 'quarterly', 'term_months' => 10]);

        $this->assertSame(4, $r['params']['total_periods']);
        $this->assertCount(12, array_filter($r['schedule'], fn ($x) => $x['row_type'] !== 'disbursement'), 'twelve monthly rows for a ten month loan');
    }

    public function test_ZSP032_FIXED_the_number_of_periods_is_the_number_of_installments(): void
    {
        $this->assertSame(12, $this->gen()['summary']['periods']);
        $this->assertSame(1, $this->gen(['term_months' => 1])['summary']['periods']);
        $this->assertSame(4, $this->gen(['installment_interval' => 'quarterly', 'term_months' => 12])['summary']['periods']);
    }

    private function capitalisedQuarterly(): array
    {
        return LoanEngine::generate($this->base([
            'principal' => 250000, 'annual_rate' => 0.18, 'term_months' => 36, 'installment_interval' => 'quarterly',
            'schedule_type' => 'grace_cap', 'grace_months' => 6,
        ]))['schedule'];
    }

    public function test_ZSP034_FIXED_a_capitalising_grace_row_shows_the_balance_after_capitalising(): void
    {
        // 250,000 at 18%, quarterly, 6 months' capitalised grace: Jan-Mar interest 11,250 is added at the April row.
        $rows = $this->capitalisedQuarterly();
        $this->assertStringContainsString('capitalised', $rows[3]['note']);
        $this->assertEqualsWithDelta(261250.00, $rows[3]['closing_balance'], 0.005);
        $this->assertEqualsWithDelta($rows[4]['opening_balance'], $rows[3]['closing_balance'], 0.005);
    }

    public function test_ZSP035_FIXED_total_interest_is_everything_charged_including_capitalised_interest(): void
    {
        $s = LoanEngine::generate($this->base([
            'principal' => 250000, 'annual_rate' => 0.18, 'term_months' => 36, 'installment_interval' => 'quarterly',
            'schedule_type' => 'grace_cap', 'grace_months' => 6,
        ]))['summary'];
        $this->assertEqualsWithDelta(346425.84, $s['total_installments'], 0.01);
        $this->assertEqualsWithDelta(96425.84, $s['total_interest'], 0.05);
        $this->assertEqualsWithDelta($s['total_installments'] - $s['original_principal'], $s['total_interest'], 0.05);
    }

    // ── Rules every schedule must obey ───────────────────────────────

    public static function everyKindOfLoan(): array
    {
        $cases = [];
        foreach (['normal', 'variable', 'grace_no_cap', 'grace_cap', 'step_up', 'step_down', 'step_up_grace', 'step_down_grace'] as $type) {
            foreach (['monthly', 'quarterly', 'semi_annual'] as $interval) {
                foreach (['end', 'begin'] as $timing) {
                    $cases["$type / $interval / $timing"] = [$type, $interval, $timing];
                }
            }
        }

        return $cases;
    }

    #[DataProvider('everyKindOfLoan')]
    public function test_every_kind_of_loan_keeps_the_books_straight(string $type, string $interval, string $timing): void
    {
        $r = $this->gen([
            'schedule_type' => $type, 'installment_interval' => $interval, 'payment_timing' => $timing,
            'term_months' => 36, 'grace_months' => str_contains($type, 'grace') ? 6 : 0,
            'step_pct' => 0.10, 'step_interval' => 'annual', 'principal' => 250000, 'annual_rate' => 0.18,
        ]);
        $rows = $r['schedule'];
        $label = "$type/$interval/$timing";

        // 1. It ends at exactly zero, and never goes below zero or charges negative amounts.
        $this->assertEqualsWithDelta(0, end($rows)['closing_balance'], 0.005, "$label ends at 0");
        foreach ($rows as $i => $row) {
            $this->assertGreaterThanOrEqual(-0.005, $row['closing_balance'], "$label balance row $i");
            $this->assertGreaterThanOrEqual(-0.005, $row['principal'], "$label principal row $i");
            $this->assertGreaterThanOrEqual(-0.005, $row['installment'], "$label installment row $i");
        }

        // 2. The balance carries from row to row.
        for ($i = 1; $i < count($rows); $i++) {
            $this->assertEqualsWithDelta($rows[$i - 1]['closing_balance'], $rows[$i]['opening_balance'], 0.02, "$label balance carries into row $i");
        }

        // 3. Cash paid = amount borrowed + interest charged (capitalised interest included).
        $s = $r['summary'];
        $this->assertEqualsWithDelta($s['original_principal'] + $s['total_interest'], $s['total_installments'], 0.05, "$label cash identity");

        // 4. Each payment is its principal plus its interest (grace rows that capitalise pay nothing).
        foreach ($rows as $i => $row) {
            if ($row['row_type'] !== 'payment') {
                continue;
            }
            $interest = $row['interest_payment'] > 0 ? $row['interest_payment'] : $row['interest'];
            if (($row['note'] ?? '') !== '' && str_contains($row['note'], 'capitalised')) {
                $this->assertEqualsWithDelta(0, $row['installment'], 0.005, "$label capitalised row $i pays nothing");
                continue;
            }
            $this->assertEqualsWithDelta($row['principal'] + $interest, $row['installment'], 0.02, "$label row $i: installment = principal + interest");
        }
    }

    public function test_the_largest_allowed_loan_of_360_months_still_closes_to_zero(): void
    {
        $r = $this->gen(['term_months' => 360]);
        $this->assertCount(361, $r['schedule']);
        $this->assertSame(0.0, (float) end($r['schedule'])['closing_balance']);
    }

    public function test_a_very_small_loan_never_goes_negative(): void
    {
        $r = $this->gen(['principal' => 1, 'term_months' => 360]);
        foreach ($r['schedule'] as $row) {
            $this->assertGreaterThanOrEqual(-0.005, $row['closing_balance']);
        }
        $this->assertSame(0.0, (float) end($r['schedule'])['closing_balance']);
    }

    // ══════════════════════════════════════════════════════════════
    //  The screen: calculate and export
    // ══════════════════════════════════════════════════════════════

    private function body(array $o = []): array
    {
        return $o + ['principal' => 120000, 'annual_rate' => 12, 'term_months' => 12, 'disbursement_date' => '2026-01-01',
            'payment_timing' => 'end', 'installment_interval' => 'monthly', 'schedule_type' => 'normal', 'grace_months' => 0];
    }

    private function asUser(): void
    {
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    public function test_the_page_opens_for_a_signed_in_user_and_not_for_a_visitor(): void
    {
        $this->get(route('loan-engine.index'))->assertRedirect(route('login'));

        $this->asUser();
        $this->withoutVite()->get(route('loan-engine.index'))->assertOk()->assertInertia(fn ($p) => $p->component('LoanEngine/Index'));
    }

    public function test_calculate_takes_the_rate_as_a_percentage_and_returns_the_schedule(): void
    {
        $this->asUser();
        $r = $this->postJson(route('loan-engine.calculate'), $this->body())->assertOk()->assertJsonPath('success', true);

        $this->assertEqualsWithDelta(0.12, $r->json('data.params.annual_rate'), 0.000001, '12 typed = 12%');
        $this->assertEqualsWithDelta(8020.72, $r->json('data.summary.total_interest'), 0.01);
        $this->assertCount(13, $r->json('data.schedule'));
    }

    public function test_calculate_takes_step_and_corridor_percentages_too(): void
    {
        $this->asUser();
        $r = $this->postJson(route('loan-engine.calculate'), $this->body([
            'schedule_type' => 'step_up', 'term_months' => 24, 'step_pct' => 10, 'step_interval' => 'annual',
        ]))->assertOk();
        $this->assertEqualsWithDelta(0.10, $r->json('data.params.step_pct'), 0.000001);

        $r = $this->postJson(route('loan-engine.calculate'), $this->body([
            'schedule_type' => 'variable', 'corridor_changes' => [['date' => '2026-06-01', 'corridor_rate' => 10, 'margin' => 5]],
        ]))->assertOk();
        $this->assertEqualsWithDelta(0.10, $r->json('data.params.corridor_changes.0.corridor_rate'), 0.000001);
        $this->assertEqualsWithDelta(0.05, $r->json('data.params.corridor_changes.0.margin'), 0.000001);
    }

    /** @return array<string, array{0: array, 1: string}> */
    public static function badInputs(): array
    {
        return [
            'principal zero'       => [['principal' => 0], 'principal'],
            'principal missing'    => [['principal' => null], 'principal'],
            'negative rate'        => [['annual_rate' => -1], 'annual_rate'],
            'term zero'            => [['term_months' => 0], 'term_months'],
            'term above 360'       => [['term_months' => 361], 'term_months'],
            'term not a whole no.' => [['term_months' => 12.5], 'term_months'],
            'no date'              => [['disbursement_date' => null], 'disbursement_date'],
            'not a date'           => [['disbursement_date' => 'next week'], 'disbursement_date'],
            'bad timing'           => [['payment_timing' => 'middle'], 'payment_timing'],
            'bad interval'         => [['installment_interval' => 'weekly'], 'installment_interval'],
            'bad schedule type'    => [['schedule_type' => 'balloon'], 'schedule_type'],
            'negative grace'       => [['grace_months' => -1], 'grace_months'],
            'step above 100'       => [['step_pct' => 101], 'step_pct'],
            'bad step interval'    => [['step_interval' => 'monthly'], 'step_interval'],
            'corridor no margin'   => [['corridor_changes' => [['date' => '2026-06-01', 'corridor_rate' => 10]]], 'corridor_changes.0.margin'],
        ];
    }

    #[DataProvider('badInputs')]
    public function test_bad_input_is_refused_with_the_field_named(array $change, string $field): void
    {
        $this->asUser();
        $this->postJson(route('loan-engine.calculate'), $this->body($change))->assertStatus(422)->assertJsonValidationErrors($field);
    }

    public function test_calculate_needs_a_signed_in_user(): void
    {
        $this->postJson(route('loan-engine.calculate'), $this->body())->assertUnauthorized();
    }

    // ── Export ───────────────────────────────────────────────────────

    private function export(array $o = []): array
    {
        $this->asUser();
        $resp = $this->post(route('loan-engine.export'), $this->body($o))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'zsp').'.xlsx';
        file_put_contents($path, $resp->streamedContent());

        return [$resp, IOFactory::load($path)->getActiveSheet(), $path];
    }

    public function test_export_is_an_excel_file_named_after_the_date_and_interval(): void
    {
        [$resp, $sheet, $path] = $this->export();

        $this->assertStringContainsString('spreadsheetml.sheet', $resp->headers->get('Content-Type'));
        $this->assertStringContainsString('LoanSchedule_2026-01-01_Monthly.xlsx', $resp->headers->get('Content-Disposition'));
        $this->assertSame('Amortisation Schedule', $sheet->getTitle());
        unlink($path);
    }

    public function test_the_export_shows_the_loan_terms_the_schedule_and_matching_totals(): void
    {
        [, $sheet, $path] = $this->export();
        $engine = $this->gen();

        $this->assertSame('120,000.00', $sheet->getCell('B3')->getValue());
        $this->assertSame('12%', $sheet->getCell('B4')->getValue());
        $this->assertSame('12 months', $sheet->getCell('B5')->getValue());

        // Header row 15, disbursement row 16, then one row per installment, then TOTALS.
        $this->assertSame('Opening Balance', $sheet->getCell('F15')->getValue());
        $this->assertSame('Feb 2026', $sheet->getCell('B17')->getValue());
        $this->assertEqualsWithDelta(1240.00, $sheet->getCell('G17')->getValue(), 0.005);

        $totals = 16 + count($engine['schedule']);
        $this->assertSame('TOTALS', $sheet->getCell("A{$totals}")->getValue());
        $this->assertEqualsWithDelta($engine['summary']['total_interest'], $sheet->getCell("G{$totals}")->getValue(), 0.005);
        $this->assertEqualsWithDelta($engine['summary']['total_installments'], $sheet->getCell("I{$totals}")->getValue(), 0.005);
        unlink($path);
    }

    public function test_a_quarterly_export_has_the_wider_layout_with_monthly_interest_and_a_note_column(): void
    {
        [$resp, $sheet, $path] = $this->export(['installment_interval' => 'quarterly', 'term_months' => 24]);

        $this->assertSame('Monthly Interest', $sheet->getCell('G15')->getValue());
        $this->assertSame('Interest Payment', $sheet->getCell('H15')->getValue());
        $this->assertSame('Note', $sheet->getCell('L15')->getValue());
        $this->assertStringContainsString('Quarterly', $resp->headers->get('Content-Disposition'));
        unlink($path);
    }

    public function test_export_refuses_bad_input(): void
    {
        $this->asUser();
        $this->postJson(route('loan-engine.export'), $this->body(['principal' => 0]))->assertStatus(422);
    }

    public function test_ZSP033_FIXED_the_export_is_titled_with_this_products_name(): void
    {
        [, $sheet, $path] = $this->export();
        $this->assertSame('ZAVERO — LOAN AMORTISATION SCHEDULE', $sheet->getCell('A1')->getValue());
        $this->assertStringNotContainsString('FINVERO', (string) $sheet->getCell('A1')->getValue());
        unlink($path);
    }
}
