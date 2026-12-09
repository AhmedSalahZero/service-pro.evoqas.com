<?php

namespace Tests\Zavero\Phase2;

// ══════════════════════════════════════════════════════════════════
//  FixedAssetsTest   (new assets bought during the plan year + loans)
//
//  Two screens feed this: "Fixed Assets - General" and "Fixed Assets -
//  Per Employee". Each asset row has a cost, a useful life, a start month,
//  how it is paid (cash / instalments / custom tranches) and an optional
//  bank loan (debt %, interest, tenor, grace).
//
//  Rules checked (all calculated by hand):
//    - depreciation = cost / (years x 12) a month, from the start month,
//      never more than the useful life; zero years = no depreciation (land)
//    - the equity share is paid in cash following the payment term;
//      the loan share is paid by the bank to the supplier in the start month
//    - the loan uses the SAME engine as the Loan Calculator, fixed to "grace,
//      interest paid / principal deferred", paid at the end of each month:
//      interest-only during the grace months, then equal installments;
//      interest = balance x annual rate x actual days / 360
//    - P&L: depreciation and loan interest. Cash flow: equity payment,
//      loan principal and interest. Balance sheet: net book value and the
//      loan balance - and the sheet always balances.
//
//  Findings (ZSP-011, 012, 013, 016, 017 FIXED; ZSP-014, 015 FIXED)
//    ZSP-011  No screen ever switches on the plan flag "has_fixed_assets",
//             so the plan's progress bar can never reach 100% and the
//             navigation dots on other pages never show Fixed Assets done.
//    ZSP-012  No interest is charged on the loan during the grace months.
//    ZSP-013  Instalments / tranches that fall after December are all
//             dumped into December instead of being left out of the year.
//    ZSP-014  An asset with a start month outside the plan year is accepted;
//             its payment lands in January and it never reaches gross FA,
//             so the net book value goes negative.
//    ZSP-015  Equity % + debt % not totalling 100 is accepted; the part
//             nobody pays leaves the balance sheet out of balance.
//    ZSP-016  FIXED. These pages now check the signed-in user belongs to the
//             company (a super admin may use any company).
//    ZSP-017  FIXED. Buying on instalments / tranches books the full asset on
//             day one and now records the unpaid part as a liability to the
//             supplier ("Other Creditors"), so the balance sheet balances.
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\ZaveroTestCase;

class FixedAssetsTest extends ZaveroTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function url(string $name, $plan): string
    {
        return route("company.plans.fixed-assets.$name", [$this->scn->companyId, $plan->id]);
    }

    private function plan(): FinancialAnnualPlan
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0]);
        $this->scn->forecast($plan, $si, $this->flat(100000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 5000000, 'equity' => 5000000]);

        return $plan;
    }

    /** Save general rows, calculate, return the engine results. */
    private function general(FinancialAnnualPlan $plan, array $rows): array
    {
        $this->postJson($this->url('general.save', $plan), ['rows' => $rows])->assertOk();
        $this->postJson($this->url('general.calculate', $plan))->assertOk();

        return $this->scn->results($plan);
    }

    private function asset(array $o = []): array
    {
        return $o + ['asset_name' => 'Server', 'total_cost' => 120000, 'depreciation_years' => 5, 'start_date' => '2026-03',
            'equity_pct' => 100, 'debt_pct' => 0, 'interest_pct' => 0, 'tenor_months' => 0, 'grace_months' => 0, 'payment_term' => 'cash'];
    }

    private function assertBalanced(array $r): void
    {
        foreach ($r['balance_sheet']['months'] as $i => $m) {
            $this->assertTrue($m['is_balanced'], 'balance sheet balanced in month '.($i + 1));
        }
    }

    // ── Depreciation ─────────────────────────────────────────────────

    public function test_depreciation_is_cost_over_useful_life_from_the_start_month(): void
    {
        $r = $this->general($this->plan(), [$this->asset()]);

        // 120,000 / 60 months = 2,000, from March.
        $this->assertMonths([0, 0, 2000, 2000, 2000, 2000, 2000, 2000, 2000, 2000, 2000, 2000], $r['depreciation']['depreciation'], 'depreciation');
        $this->assertMonths([0, 0, 2000, 2000, 2000, 2000, 2000, 2000, 2000, 2000, 2000, 2000], $r['pl']['depreciation'], 'P&L depreciation');
    }

    public function test_depreciation_stops_when_the_useful_life_is_used_up(): void
    {
        // 1-year life from October: October..December only 3 months of the year, all within life.
        // 1-year life from January: exactly 12 months.
        $r = $this->general($this->plan(), [
            $this->asset(['asset_name' => 'Laptop', 'total_cost' => 12000, 'depreciation_years' => 1, 'start_date' => '2026-01']),
        ]);
        $this->assertMonths($this->flat(1000), $r['depreciation']['depreciation'], 'a year of depreciation');
        $this->assertMoney(12000, array_sum($r['depreciation']['depreciation']));
        $this->assertMoney(0, $r['depreciation']['net_fa'][11], 'fully depreciated by December');
    }

    public function test_an_asset_with_zero_useful_life_is_not_depreciated(): void
    {
        $r = $this->general($this->plan(), [$this->asset(['asset_name' => 'Land', 'depreciation_years' => 0])]);

        $this->assertMonths($this->flat(0), $r['depreciation']['depreciation'], 'no depreciation');
        $this->assertMoney(120000, $r['depreciation']['net_fa'][11], 'land stays at cost');
    }

    public function test_an_asset_with_no_cost_is_ignored(): void
    {
        $r = $this->general($this->plan(), [$this->asset(['total_cost' => 0])]);
        $this->assertMonths($this->flat(0), $r['depreciation']['depreciation'], 'nothing');
        $this->assertMonths($this->flat(0), $r['depreciation']['capex_payments'], 'nothing paid');
    }

    public function test_several_assets_add_up(): void
    {
        $r = $this->general($this->plan(), [
            $this->asset(['start_date' => '2026-01']),
            $this->asset(['asset_name' => 'Vehicle', 'total_cost' => 60000, 'depreciation_years' => 5, 'start_date' => '2026-07']),
        ]);

        // 2,000 all year + 1,000 from July.
        $this->assertMonths([2000, 2000, 2000, 2000, 2000, 2000, 3000, 3000, 3000, 3000, 3000, 3000], $r['depreciation']['depreciation'], 'depreciation');
        $this->assertMoney(180000, $r['depreciation']['total_capex']);
    }

    // ── Paying cash ──────────────────────────────────────────────────

    public function test_a_cash_purchase_is_paid_in_full_in_the_start_month(): void
    {
        $r = $this->general($this->plan(), [$this->asset()]);

        $this->assertMonths([0, 0, 120000, 0, 0, 0, 0, 0, 0, 0, 0, 0], $r['depreciation']['capex_payments'], 'equity paid');
        $this->assertMonths([0, 0, 120000, 0, 0, 0, 0, 0, 0, 0, 0, 0], $r['cash_flow']['fa_supplier_payment'], 'supplier paid in cash flow');
    }

    public function test_a_purchase_is_an_asset_not_an_expense_and_the_sheet_balances(): void
    {
        $r = $this->general($this->plan(), [$this->asset()]);

        // Net book value: 120,000 in March less 2,000 a month.
        $this->assertMonths([0, 0, 118000, 116000, 114000, 112000, 110000, 108000, 106000, 104000, 102000, 100000], array_column($r['balance_sheet']['months'], 'net_fixed_assets'), 'net fixed assets');
        // The purchase itself never touches EBITDA.
        $this->assertMonths($this->flat(100000), $r['pl']['ebitda'], 'EBITDA untouched');
        $this->assertBalanced($r);
    }

    public function test_gross_cost_accumulated_depreciation_and_net_value_tell_one_story(): void
    {
        $r = $this->general($this->plan(), [$this->asset()])['depreciation'];

        $this->assertMonths([0, 0, 120000, 120000, 120000, 120000, 120000, 120000, 120000, 120000, 120000, 120000], $r['gross_fa'], 'gross');
        $this->assertMonths([0, 0, 2000, 4000, 6000, 8000, 10000, 12000, 14000, 16000, 18000, 20000], $r['accum_dep'], 'accumulated');
        for ($i = 0; $i < 12; $i++) {
            $this->assertMoney($r['gross_fa'][$i] - $r['accum_dep'][$i], $r['net_fa'][$i], 'net = gross - accumulated, month '.($i + 1));
        }
    }

    // ── Instalments and custom payment ───────────────────────────────

    public function test_instalments_follow_reservation_contract_and_monthly_parts(): void
    {
        $r = $this->general($this->plan(), [$this->asset([
            'total_cost' => 100000, 'start_date' => '2026-01', 'payment_term' => 'installment',
            'installment_config' => ['reservation_pct' => 10, 'contractual_pct' => 20, 'after_months' => 1, 'grace_period' => 0, 'count' => 7, 'interval' => 'monthly'],
        ])]);

        // 10% on signing (Jan), 20% one month later (Feb), 70% in 7 monthly parts of 10,000 from the month after.
        $this->assertMonths([10000, 20000, 10000, 10000, 10000, 10000, 10000, 10000, 10000, 0, 0, 0], $r['depreciation']['capex_payments'], 'payments');
        $this->assertMoney(100000, array_sum($r['depreciation']['capex_payments']));
    }

    private function instalmentAsset(): array
    {
        return $this->asset([
            'total_cost' => 100000, 'start_date' => '2026-01', 'payment_term' => 'installment',
            'installment_config' => ['reservation_pct' => 10, 'contractual_pct' => 20, 'after_months' => 1, 'grace_period' => 0, 'count' => 7, 'interval' => 'monthly'],
        ]);
    }

    /** Gap between assets and liabilities + equity for each month - must be zero. */
    private function gap(array $r): array
    {
        return array_map(fn ($m) => round($m['total_assets'] - $m['total_liabilities_equity'], 2), $r['balance_sheet']['months']);
    }

    public function test_buying_on_instalments_keeps_the_balance_sheet_balanced(): void
    {
        // ZSP-017 (fixed): the part of the asset not yet paid is a liability to the supplier.
        $r = $this->general($this->plan(), [$this->instalmentAsset()]);

        $this->assertMonths($this->flat(0), $this->gap($r), 'gap to the cent');
        $this->assertBalanced($r);
    }

    public function test_the_unpaid_part_is_shown_as_owed_to_the_supplier_and_runs_down(): void
    {
        $r = $this->general($this->plan(), [$this->instalmentAsset()]);

        // Unpaid after Jan 90,000; Feb 70,000; then 10,000 less each month until paid off in September.
        $owed = array_map(fn ($m) => $m['other_creditors_total'], $r['balance_sheet']['months']);
        $this->assertMonths([90000, 70000, 60000, 50000, 40000, 30000, 20000, 10000, 0, 0, 0, 0], $owed, 'owed to the supplier');

        $row = collect($r['balance_sheet']['months'][0]['other_creditors_rows'])->firstWhere('source', 'fa_supplier');
        $this->assertNotNull($row);
        $this->assertMoney(90000, $row['balance']);
        $this->assertStringContainsString('Fixed Asset Suppliers', $row['label']);
    }

    public function test_nothing_is_owed_once_every_instalment_is_paid(): void
    {
        $r = $this->general($this->plan(), [$this->instalmentAsset()]);

        foreach ([8, 9, 10, 11] as $i) {
            $this->assertEmpty(collect($r['balance_sheet']['months'][$i]['other_creditors_rows'])->where('source', 'fa_supplier')->all(), 'month '.($i + 1));
        }
    }

    public function test_a_cash_purchase_owes_the_supplier_nothing(): void
    {
        $r = $this->general($this->plan(), [$this->asset()]);

        foreach ($r['balance_sheet']['months'] as $m) {
            $this->assertMoney(0, $m['other_creditors_total']);
        }
    }

    public function test_instalments_with_a_bank_loan_balance_too(): void
    {
        // 50% bank loan, 50% equity paid over 4 monthly instalments.
        $r = $this->general($this->plan(), [$this->asset([
            'total_cost' => 80000, 'start_date' => '2026-02', 'payment_term' => 'installment',
            'equity_pct' => 50, 'debt_pct' => 50, 'interest_pct' => 12, 'tenor_months' => 8, 'grace_months' => 0,
            'installment_config' => ['reservation_pct' => 0, 'contractual_pct' => 0, 'after_months' => 0, 'grace_period' => 0, 'count' => 4, 'interval' => 'monthly'],
        ])]);

        $this->assertMonths($this->flat(0), $this->gap($r), 'gap to the cent');
        // Equity share 40,000 owed at purchase, paid 10,000 a month from March.
        $this->assertMoney(40000, $r['balance_sheet']['months'][1]['other_creditors_total'], 'Feb');
        $this->assertMoney(30000, $r['balance_sheet']['months'][2]['other_creditors_total'], 'Mar');
        $this->assertMoney(0, $r['balance_sheet']['months'][5]['other_creditors_total'], 'Jun');
    }

    public function test_quarterly_instalments_and_custom_tranches_balance(): void
    {
        $r = $this->general($this->plan(), [
            $this->asset(['asset_name' => 'A', 'total_cost' => 40000, 'start_date' => '2026-01', 'payment_term' => 'installment',
                'installment_config' => ['reservation_pct' => 0, 'contractual_pct' => 0, 'after_months' => 0, 'grace_period' => 0, 'count' => 4, 'interval' => 'quarterly']]),
            $this->asset(['asset_name' => 'B', 'total_cost' => 100000, 'start_date' => '2026-02', 'payment_term' => 'customize',
                'custom_payment' => ['tranches' => [['rate' => 50, 'days' => 0], ['rate' => 30, 'days' => 60], ['rate' => 20, 'days' => 90]]]]),
        ]);

        $this->assertMonths($this->flat(0), $this->gap($r), 'gap to the cent');
    }

    public function test_two_assets_owe_the_sum_of_what_each_still_owes(): void
    {
        $r = $this->general($this->plan(), [
            $this->instalmentAsset(),
            $this->asset(['asset_name' => 'Second', 'total_cost' => 24000, 'start_date' => '2026-03', 'payment_term' => 'installment',
                'installment_config' => ['reservation_pct' => 0, 'contractual_pct' => 0, 'after_months' => 0, 'grace_period' => 0, 'count' => 2, 'interval' => 'monthly']]),
        ]);

        $this->assertMonths($this->flat(0), $this->gap($r), 'gap to the cent');
        // March: first asset still owes 60,000; second (bought in March, first part due April) owes 24,000.
        $this->assertMoney(84000, $r['balance_sheet']['months'][2]['other_creditors_total']);
    }

    public function test_quarterly_instalments_are_three_months_apart(): void
    {
        $r = $this->general($this->plan(), [$this->asset([
            'total_cost' => 40000, 'start_date' => '2026-01', 'payment_term' => 'installment',
            'installment_config' => ['reservation_pct' => 0, 'contractual_pct' => 0, 'after_months' => 0, 'grace_period' => 0, 'count' => 4, 'interval' => 'quarterly'],
        ])]);

        // First part one interval after the start: Apr, Jul, Oct, then the 4th would be January next year.
        $p = $r['depreciation']['capex_payments'];
        $this->assertMoney(10000, $p[3], 'April');
        $this->assertMoney(10000, $p[6], 'July');
        $this->assertMoney(10000, $p[9], 'October');
    }

    public function test_custom_tranches_pay_a_share_after_the_given_days(): void
    {
        $r = $this->general($this->plan(), [$this->asset([
            'total_cost' => 100000, 'start_date' => '2026-02', 'payment_term' => 'customize',
            'custom_payment' => ['tranches' => [['rate' => 50, 'days' => 0], ['rate' => 30, 'days' => 60], ['rate' => 20, 'days' => 90]]],
        ])]);

        // Feb 50%, Apr 30%, May 20%.
        $this->assertMonths([0, 50000, 0, 30000, 20000, 0, 0, 0, 0, 0, 0, 0], $r['depreciation']['capex_payments'], 'tranches');
    }

    public function test_ZSP013_FIXED_instalments_beyond_december_are_not_paid_in_this_plan_year(): void
    {
        $r = $this->general($this->plan(), [$this->asset([
            'total_cost' => 60000, 'start_date' => '2026-11', 'payment_term' => 'installment',
            'installment_config' => ['reservation_pct' => 0, 'contractual_pct' => 0, 'after_months' => 0, 'grace_period' => 0, 'count' => 6, 'interval' => 'monthly'],
        ])]);

        // First part Dec (10,000); the other five fall in 2027.
        $this->assertMoney(10000, array_sum($r['depreciation']['capex_payments']));
        $this->assertMoney(10000, $r['depreciation']['capex_payments'][11]);
        // The five parts due next year stay owed to the supplier and the sheet still balances.
        $this->assertMoney(50000, $r['balance_sheet']['months'][11]['other_creditors_total'], 'still owed to the supplier');
        $this->assertBalanced($r);
    }

    public function test_ZSP013_FIXED_tranches_and_contract_parts_after_december_are_not_paid_this_year(): void
    {
        $r = $this->general($this->plan(), [$this->asset([
            'total_cost' => 100000, 'start_date' => '2026-11', 'payment_term' => 'customize',
            'custom_payment' => ['tranches' => [['rate' => 50, 'days' => 0], ['rate' => 50, 'days' => 120]]],
        ])]);
        $this->assertMoney(50000, array_sum($r['depreciation']['capex_payments']), 'only the first tranche is paid in the year');
        $this->assertMoney(50000, $r['depreciation']['capex_payments'][10], 'November');
        $this->assertBalanced($r);

        $r = $this->general($this->plan(), [$this->asset([
            'total_cost' => 100000, 'start_date' => '2026-11', 'payment_term' => 'installment',
            'installment_config' => ['reservation_pct' => 20, 'contractual_pct' => 30, 'after_months' => 3, 'grace_period' => 0, 'count' => 1, 'interval' => 'monthly'],
        ])]);
        $this->assertMoney(20000, array_sum($r['depreciation']['capex_payments']), 'only the reservation falls in the year');
        $this->assertBalanced($r);
    }

    // ── Bank loan ────────────────────────────────────────────────────

    private function loanAsset(array $o = []): array
    {
        // 120,000, half paid by the bank at 12% over 10 months after 2 grace months.
        return $this->asset($o + ['equity_pct' => 50, 'debt_pct' => 50, 'interest_pct' => 12, 'tenor_months' => 10, 'grace_months' => 2]);
    }

    public function test_the_bank_pays_the_loan_share_and_the_company_pays_the_equity_share(): void
    {
        $r = $this->general($this->plan(), [$this->loanAsset()]);

        $this->assertMonths([0, 0, 60000, 0, 0, 0, 0, 0, 0, 0, 0, 0], $r['depreciation']['capex_payments'], 'company pays 50%');
        $this->assertMonths([0, 0, 60000, 0, 0, 0, 0, 0, 0, 0, 0, 0], $r['depreciation']['fa_loan_drawn'], 'bank pays 50%');
        $this->assertMonths([0, 0, 120000, 0, 0, 0, 0, 0, 0, 0, 0, 0], $r['depreciation']['fa_supplier_payment'], 'supplier gets 100%');
        // The asset is recorded at full cost.
        $this->assertMoney(120000, $r['depreciation']['gross_fa'][2]);
    }

    // ── The loan uses the Loan Calculator engine ─────────────────────
    //  Fixed to: schedule type "grace_no_cap" (interest paid, principal deferred during grace),
    //  payment at END of period, monthly. Loan drawn on the 1st of the start month; the first
    //  payment row is the 1st of the next month (exactly as the calculator shows it).

    private function loanSchedule(float $amount, float $ratePct, string $startYm, int $grace, int $tenor): array
    {
        $r = \App\Services\LoanEngine::generate([
            'principal' => $amount, 'annual_rate' => $ratePct / 100, 'term_months' => $tenor + $grace,
            'disbursement_date' => $startYm.'-01', 'payment_timing' => 'end', 'installment_interval' => 'monthly',
            'schedule_type' => 'grace_no_cap', 'grace_months' => $grace,
        ]);
        $byMonth = array_fill(0, 12, ['principal' => 0.0, 'interest' => 0.0]);
        foreach ($r['schedule'] as $row) {
            if ($row['row_type'] !== 'payment') {
                continue;
            }
            $i = (int) substr($row['date'], 5, 2) - 1;
            if ((int) substr($row['date'], 0, 4) === 2026) {
                $byMonth[$i] = ['principal' => (float) $row['principal'], 'interest' => (float) $row['interest']];
            }
        }

        return $byMonth;
    }

    public function test_the_asset_loan_is_the_loan_calculators_own_schedule(): void
    {
        // 60,000 at 12%, drawn March 2026, 2 grace months, 10 months of repayment.
        $r = $this->general($this->plan(), [$this->loanAsset()]);
        $calc = $this->loanSchedule(60000, 12, '2026-03', 2, 10);

        $this->assertMonths(array_column($calc, 'principal'), $r['depreciation']['loan_principal'], 'principal = calculator');
        $this->assertMonths(array_column($calc, 'interest'), $r['depreciation']['loan_interest'], 'interest = calculator');
        $this->assertMonths(array_column($calc, 'principal'), $r['cash_flow']['fa_loan_principal'], 'cash flow principal');
        $this->assertMonths(array_column($calc, 'interest'), $r['pl']['fa_loan_interest'], 'P&L interest');
        $this->assertMonths(array_column($calc, 'interest'), $r['cash_flow']['fa_loan_interest'], 'cash interest');
    }

    public function test_the_asset_loan_pays_interest_only_in_grace_then_equal_installments(): void
    {
        $r = $this->general($this->plan(), [$this->loanAsset()]);
        $pr = $r['depreciation']['loan_principal'];
        $in = $r['depreciation']['loan_interest'];

        // Independent anchors: April = 60,000 x 12% x 31 / 360 = 620.00, May = x 30 / 360 = 600.00.
        $this->assertMoney(0, $in[2], 'no interest in the draw-down month: it is paid at the end of the period');
        $this->assertMoney(620.00, $in[3], 'April');
        $this->assertMoney(600.00, $in[4], 'May');
        $this->assertMoney(0, $pr[3], 'no principal in April (grace)');
        $this->assertMoney(0, $pr[4], 'no principal in May (grace)');

        // From June, equal installments (principal + interest) every month.
        $installment = $pr[5] + $in[5];
        for ($m = 6; $m <= 11; $m++) {
            $this->assertMoney($installment, $pr[$m] + $in[$m], 'installment month '.($m + 1));
        }
        $this->assertGreaterThan($pr[5], $pr[6], 'principal grows as interest falls');
    }

    public function test_every_months_interest_is_balance_times_rate_times_actual_days_over_360(): void
    {
        $r = $this->general($this->plan(), [$this->loanAsset()]);
        $pr = $r['depreciation']['loan_principal'];
        $in = $r['depreciation']['loan_interest'];

        $balance = 60000.0;
        for ($m = 3; $m <= 11; $m++) {       // April .. December
            $days = (int) date('t', strtotime('2026-'.sprintf('%02d', $m).'-01'));   // days in the previous month
            $expected = round($balance * 0.12 * $days / 360, 2);
            $this->assertEqualsWithDelta($expected, $in[$m], 0.011, 'interest month '.($m + 1));
            $balance -= $pr[$m];
        }
    }

    public function test_the_loan_balance_on_the_balance_sheet_runs_down_and_the_sheet_balances(): void
    {
        $r = $this->general($this->plan(), [$this->loanAsset()]);
        $pr = $r['depreciation']['loan_principal'];

        $balance = 0.0;
        foreach (array_column($r['balance_sheet']['months'], 'fa_loan_balance') as $i => $bs) {
            $balance += ($i === 2 ? 60000 : 0) - $pr[$i];
            $this->assertMoney($balance, $bs, 'loan balance month '.($i + 1));
        }
        $this->assertMoney(60000, $balance + array_sum($pr), 'the loan drawn is what is repaid plus what is still owed');
        $this->assertBalanced($r);
    }

    public function test_a_loan_longer_than_the_year_leaves_the_rest_outstanding(): void
    {
        $r = $this->general($this->plan(), [$this->asset([
            'total_cost' => 120000, 'start_date' => '2026-01', 'equity_pct' => 0, 'debt_pct' => 100,
            'interest_pct' => 0, 'tenor_months' => 24, 'grace_months' => 0,
        ])]);

        // No interest: 5,000 a month, first payment 1 Feb (end of the first period) - 11 payments in the year.
        $this->assertMoney(55000, array_sum($r['depreciation']['loan_principal']));
        $this->assertMoney(65000, $r['balance_sheet']['months'][11]['fa_loan_balance'], 'the rest is still owed in December');
        $this->assertBalanced($r);
    }

    public function test_ZSP012_FIXED_interest_runs_during_the_grace_months(): void
    {
        // 60,000 at 12%, drawn March, 2 grace months: interest only, principal deferred.
        $r = $this->general($this->plan(), [$this->loanAsset()]);
        $this->assertMoney(620, $r['depreciation']['loan_interest'][3], 'April');
        $this->assertMoney(600, $r['depreciation']['loan_interest'][4], 'May');
        $this->assertMoney(0, $r['depreciation']['loan_principal'][3], 'no principal in April');
        $this->assertMoney(0, $r['depreciation']['loan_principal'][4], 'no principal in May');
        $this->assertBalanced($r);
    }

    public function test_a_grace_period_running_past_december_repays_nothing_this_year_but_still_pays_interest(): void
    {
        $r = $this->general($this->plan(), [$this->loanAsset(['grace_months' => 12])]);
        $this->assertMoney(0, array_sum($r['depreciation']['loan_principal']), 'no principal in the plan year');
        $calc = $this->loanSchedule(60000, 12, '2026-03', 12, 10);
        $this->assertMonths(array_column($calc, 'interest'), $r['depreciation']['loan_interest'], 'interest April-December');
        $this->assertGreaterThan(0, array_sum($r['depreciation']['loan_interest']));
        $this->assertMoney(60000, $r['balance_sheet']['months'][11]['fa_loan_balance'], 'loan untouched');
        $this->assertBalanced($r);
    }

    public function test_a_loan_with_no_grace_starts_repaying_after_the_first_period(): void
    {
        $r = $this->general($this->plan(), [$this->loanAsset(['grace_months' => 0])]);
        $calc = $this->loanSchedule(60000, 12, '2026-03', 0, 10);
        $this->assertMonths(array_column($calc, 'principal'), $r['depreciation']['loan_principal'], 'principal');
        $this->assertGreaterThan(0, $r['depreciation']['loan_principal'][3], 'repayment starts in April');
        $this->assertBalanced($r);
    }

    // ── Installment interval: monthly / quarterly / semi-annual ───────

    private function intervalSchedule(float $amount, float $ratePct, string $startYm, int $grace, int $tenor, string $interval): array
    {
        $r = \App\Services\LoanEngine::generate([
            'principal' => $amount, 'annual_rate' => $ratePct / 100, 'term_months' => $tenor + $grace,
            'disbursement_date' => $startYm.'-01', 'payment_timing' => 'end', 'installment_interval' => $interval,
            'schedule_type' => 'grace_no_cap', 'grace_months' => $grace,
        ]);
        $out = ['principal' => array_fill(0, 12, 0.0), 'paid' => array_fill(0, 12, 0.0), 'accrued' => array_fill(0, 12, 0.0)];
        foreach ($r['schedule'] as $row) {
            if (! in_array($row['row_type'], ['payment', 'accrual'], true) || (int) substr($row['date'], 0, 4) !== 2026) {
                continue;
            }
            $i = (int) substr($row['date'], 5, 2) - 1;
            $out['principal'][$i] += (float) $row['principal'];
            $out['paid'][$i]      += (float) ($row['interest_payment'] > 0 ? $row['interest_payment'] : $row['interest']);
            $out['accrued'][$i]   += (float) $row['monthly_interest'];
        }

        return $out;
    }

    /** @return array{0:array,1:array} [results, schedule] for a 60,000 loan at 12% drawn in January. */
    private function intervalLoan(string $interval, int $grace, int $tenor): array
    {
        $r = $this->general($this->plan(), [$this->loanAsset([
            'start_date' => '2026-01', 'installment_interval' => $interval, 'grace_months' => $grace, 'tenor_months' => $tenor,
        ])]);

        return [$r, $this->intervalSchedule(60000, 12, '2026-01', $grace, $tenor, $interval)];
    }

    public function test_the_default_interval_is_monthly_and_is_stored(): void
    {
        $plan = $this->plan();
        $this->general($plan, [$this->asset()]);
        $this->assertSame('monthly', DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->value('installment_interval'));
    }

    public function test_a_quarterly_loan_pays_principal_and_interest_every_third_month(): void
    {
        [$r, $calc] = $this->intervalLoan('quarterly', 3, 9);

        $this->assertMonths($calc['principal'], $r['depreciation']['loan_principal'], 'principal = calculator');
        $this->assertMonths($calc['paid'], $r['cash_flow']['fa_loan_interest'], 'cash interest = calculator payments');
        // Cash is paid only at the end of each quarter: April (interest only - grace), July and October.
        foreach ([0, 1, 2, 4, 5, 7, 8, 10, 11] as $m) {
            $this->assertMoney(0, $r['cash_flow']['fa_loan_interest'][$m], 'no cash interest in month '.($m + 1));
        }
        $this->assertMoney(1800, $r['cash_flow']['fa_loan_interest'][3], 'April = Feb 620 + Mar 560 + Apr 620, in one payment');
        $this->assertMoney(0, $r['depreciation']['loan_principal'][3], 'no principal in the grace quarter');
        $this->assertGreaterThan(0, $r['depreciation']['loan_principal'][6], 'principal from July');
        $this->assertGreaterThan(0, $r['depreciation']['loan_principal'][9], 'and October');
    }

    public function test_a_quarterly_loan_expenses_interest_every_month_in_the_pl(): void
    {
        [$r, $calc] = $this->intervalLoan('quarterly', 3, 9);

        $this->assertMonths($calc['accrued'], $r['pl']['fa_loan_interest'], 'P&L interest = calculator monthly interest');
        // Feb..Dec each carry interest (month 1 = drawdown month has none).
        $this->assertMoney(0, $r['pl']['fa_loan_interest'][0], 'January');
        for ($m = 1; $m <= 11; $m++) {
            $this->assertGreaterThan(0, $r['pl']['fa_loan_interest'][$m], 'month '.($m + 1));
        }
        // Year totals: what was expensed is what was paid plus what is still owed in December.
        $owed = $r['balance_sheet']['months'][11]['other_creditors_total'];
        $this->assertEqualsWithDelta(array_sum($r['pl']['fa_loan_interest']) - array_sum($r['cash_flow']['fa_loan_interest']), $owed, 0.02);
    }

    public function test_unpaid_quarterly_interest_is_an_accrued_liability_and_the_sheet_balances(): void
    {
        [$r, $calc] = $this->intervalLoan('quarterly', 3, 9);

        $cum = 0.0;
        foreach ($r['balance_sheet']['months'] as $i => $m) {
            $cum += $calc['accrued'][$i] - $calc['paid'][$i];
            $row = collect($m['other_creditors_rows'])->firstWhere('source', 'fa_loan_interest');
            $this->assertEqualsWithDelta(max(0, $cum), (float) ($row['balance'] ?? 0), 0.02, 'accrued interest month '.($i + 1));
        }
        // Month 2 holds one month of interest not yet paid; the payment month clears it.
        $feb = collect($r['balance_sheet']['months'][1]['other_creditors_rows'])->firstWhere('source', 'fa_loan_interest');
        $this->assertNotNull($feb);
        $this->assertBalanced($r);
    }

    public function test_a_semi_annual_loan_pays_every_sixth_month(): void
    {
        [$r, $calc] = $this->intervalLoan('semi_annual', 6, 12);

        $this->assertMonths($calc['principal'], $r['depreciation']['loan_principal'], 'principal = calculator');
        $this->assertMonths($calc['paid'], $r['cash_flow']['fa_loan_interest'], 'cash interest = calculator');
        $this->assertMonths($calc['accrued'], $r['pl']['fa_loan_interest'], 'P&L interest = calculator');
        foreach ([0, 1, 2, 3, 4, 5, 7, 8, 9, 10, 11] as $m) {
            $this->assertMoney(0, $r['cash_flow']['fa_loan_interest'][$m], 'no cash interest in month '.($m + 1));
        }
        $this->assertMoney(3620, $r['cash_flow']['fa_loan_interest'][6], 'July: six months of interest in one payment');
        $this->assertBalanced($r);
    }

    public function test_the_interval_changes_when_interest_is_paid_but_not_how_much_the_loan_costs_in_the_year_for_grace_only(): void
    {
        // During a pure grace period (no principal) the interest charged is the same however often it is paid.
        $m = $this->general($this->plan(), [$this->loanAsset(['start_date' => '2026-01', 'installment_interval' => 'monthly', 'grace_months' => 12, 'tenor_months' => 12])]);
        $q = $this->general($this->plan(), [$this->loanAsset(['start_date' => '2026-01', 'installment_interval' => 'quarterly', 'grace_months' => 12, 'tenor_months' => 12])]);
        $this->assertEqualsWithDelta(array_sum($m['pl']['fa_loan_interest']), array_sum($q['pl']['fa_loan_interest']), 0.05, 'interest expense for the year');
    }

    public function test_tenor_and_grace_must_be_whole_periods_for_quarterly_and_semi_annual_loans(): void
    {
        $plan = $this->plan();
        $bad = [
            ['quarterly', 10, 2],   // tenor not a multiple of 3
            ['quarterly', 9, 2],    // grace not a multiple of 3
            ['semi_annual', 10, 6], // tenor not a multiple of 6
            ['semi_annual', 12, 3], // grace not a multiple of 6
        ];
        foreach ($bad as [$interval, $tenor, $grace]) {
            $this->postJson($this->url('general.save', $plan), ['rows' => [$this->loanAsset(['installment_interval' => $interval, 'tenor_months' => $tenor, 'grace_months' => $grace])]])
                ->assertStatus(422)->assertJsonValidationErrors('rows.0.installment_interval');
        }
        $this->postJson($this->url('general.save', $plan), ['rows' => [$this->loanAsset(['installment_interval' => 'weekly'])]])
            ->assertStatus(422)->assertJsonValidationErrors('rows.0.installment_interval');
        $this->assertSame(0, DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->count(), 'nothing saved');

        // Monthly accepts any whole number of months; quarterly accepts exact multiples.
        $this->postJson($this->url('general.save', $plan), ['rows' => [$this->loanAsset(['installment_interval' => 'monthly', 'tenor_months' => 10, 'grace_months' => 2])]])->assertOk();
        $this->postJson($this->url('general.save', $plan), ['rows' => [$this->loanAsset(['installment_interval' => 'quarterly', 'tenor_months' => 9, 'grace_months' => 3])]])->assertOk();
    }

    public function test_the_interval_page_data_comes_back_to_the_screen(): void
    {
        $plan = $this->plan();
        $this->general($plan, [$this->loanAsset(['installment_interval' => 'quarterly', 'tenor_months' => 9, 'grace_months' => 3])]);
        $this->withoutVite()->get($this->url('general', $plan))->assertOk()
            ->assertInertia(fn ($p) => $p->where('savedRows.0.installment_interval', 'quarterly'));
    }

    public function test_a_modified_plan_keeps_the_interval_and_the_interest_split(): void
    {
        $plan = $this->plan();
        $this->general($plan, [$this->loanAsset(['start_date' => '2026-01', 'installment_interval' => 'quarterly', 'tenor_months' => 9, 'grace_months' => 3])]);
        $this->postJson(route('company.plans.create-modified', [$this->scn->companyId, $plan->id]), ['name' => 'Q1'])->assertSessionHasNoErrors();
        $q1 = FinancialAnnualPlan::where('parent_plan_id', $plan->id)->first();

        $this->assertSame('quarterly', DB::table('plan_fixed_asset_rows')->where('plan_id', $q1->id)->value('installment_interval'));
        $m = $this->scn->results($plan);
        $q = $this->scn->results($q1);
        $this->assertMonths($m['pl']['fa_loan_interest'], $q['pl']['fa_loan_interest'], 'P&L interest');
        $this->assertMonths($m['cash_flow']['fa_loan_interest'], $q['cash_flow']['fa_loan_interest'], 'cash interest');
        $this->assertBalanced($q);
    }

    public function test_a_purely_equity_asset_creates_no_loan(): void
    {
        $r = $this->general($this->plan(), [$this->asset()]);
        $this->assertMonths($this->flat(0), array_column($r['balance_sheet']['months'], 'fa_loan_balance'), 'no loan');
        $this->assertMonths($this->flat(0), $r['depreciation']['loan_interest'], 'no interest');
    }

    public function test_ZSP015_FIXED_equity_and_loan_shares_must_total_100(): void
    {
        $plan = $this->plan();
        foreach ([[50, 30], [60, 60], [100, 10], [-10, 110]] as [$eq, $debt]) {
            $this->postJson($this->url('general.save', $plan), ['rows' => [$this->asset(['equity_pct' => $eq, 'debt_pct' => $debt, 'interest_pct' => 10, 'tenor_months' => 12])]])
                ->assertStatus(422)->assertJsonValidationErrors('rows.0.equity_pct');
        }
        $this->assertSame(0, DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->count(), 'nothing saved');

        // Exactly 100 is fine and the sheet balances.
        $r = $this->general($plan, [$this->asset(['equity_pct' => 70, 'debt_pct' => 30, 'interest_pct' => 10, 'tenor_months' => 12])]);
        $this->assertBalanced($r);
    }

    // ── Plan flag ────────────────────────────────────────────────────

    public function test_ZSP011_FIXED_saving_fixed_assets_marks_the_section_done(): void
    {
        $plan = $this->plan();
        $this->general($plan, [$this->asset()]);
        $this->assertTrue((bool) $plan->fresh()->has_fixed_assets);
    }

    // ── Start month outside the plan year ────────────────────────────

    public function test_ZSP014_FIXED_a_start_month_outside_the_plan_year_is_refused(): void
    {
        $plan = $this->plan();
        foreach (['2025-10', '2027-01', '2026-13', '2026', '', 'March 2026'] as $bad) {
            $this->postJson($this->url('general.save', $plan), ['rows' => [$this->asset(['start_date' => $bad])]])
                ->assertStatus(422)->assertJsonValidationErrors('rows.0.start_date');
        }
        $this->assertSame(0, DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->count(), 'nothing saved');

        // First and last month of the plan year are fine; an empty line (no cost) is ignored.
        foreach (['2026-01', '2026-12'] as $ok) {
            $this->postJson($this->url('general.save', $plan), ['rows' => [$this->asset(['start_date' => $ok]), $this->asset(['total_cost' => 0, 'start_date' => ''])]])->assertOk();
        }
    }

    public function test_ZSP014_FIXED_per_employee_assets_follow_the_same_start_month_rule(): void
    {
        $plan = $this->plan();
        $row = ['asset_name' => 'Laptop', 'unit_cost' => 1000, 'headcount' => 2, 'depreciation_years' => 3, 'start_date' => '2025-12'];
        $this->postJson($this->url('per-employee.save', $plan), ['rows' => [$row]])->assertStatus(422)->assertJsonValidationErrors('rows.0.start_date');
        $this->postJson($this->url('per-employee.save', $plan), ['rows' => [['start_date' => '2026-02'] + $row]])->assertOk();
    }

    // ── Per-employee assets ──────────────────────────────────────────

    private function perEmployee(FinancialAnnualPlan $plan, array $rows): array
    {
        $this->postJson($this->url('per-employee.save', $plan), ['rows' => $rows])->assertOk();
        $this->postJson($this->url('per-employee.calculate', $plan))->assertOk();

        return $this->scn->results($plan);
    }

    public function test_a_per_employee_asset_costs_unit_cost_times_headcount(): void
    {
        $plan = $this->plan();
        $dept = $this->scn->department('Delivery', 'cost_of_service');
        $r = $this->perEmployee($plan, [[
            'asset_name' => 'Laptop', 'manpower_department_id' => $dept, 'headcount' => 8, 'unit_cost' => 25000,
            'depreciation_years' => 4, 'start_date' => '2026-02',
        ]]);

        $row = DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->first();
        $this->assertMoney(200000, $row->total_cost);

        // 200,000 / 48 months = 4,166.67 from February; all paid in cash in February.
        $this->assertMoney(0, $r['depreciation']['depreciation'][0]);
        $this->assertMoney(4166.67, $r['depreciation']['depreciation'][1]);
        $this->assertMoney(200000, $r['depreciation']['capex_payments'][1]);
        $this->assertBalanced($r);
    }

    public function test_a_per_employee_asset_is_always_cash_and_never_borrowed(): void
    {
        $plan = $this->plan();
        $this->postJson($this->url('per-employee.save', $plan), ['rows' => [[
            'asset_name' => 'Laptop', 'headcount' => 2, 'unit_cost' => 1000, 'depreciation_years' => 3, 'start_date' => '2026-01',
            // The screen does not offer these, but a tampered request must not create a loan.
            'equity_pct' => 0, 'debt_pct' => 100, 'interest_pct' => 20, 'tenor_months' => 12, 'payment_term' => 'installment',
        ]]])->assertOk();

        $row = DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->first();
        $this->assertMoney(100, $row->equity_pct);
        $this->assertMoney(0, $row->debt_pct);
        $this->assertSame('cash', $row->payment_term);
    }

    // ── Save mechanics ───────────────────────────────────────────────

    public function test_general_and_per_employee_rows_are_kept_apart(): void
    {
        $plan = $this->plan();
        $this->general($plan, [$this->asset()]);
        $this->perEmployee($plan, [['asset_name' => 'Laptop', 'headcount' => 1, 'unit_cost' => 1000, 'depreciation_years' => 3, 'start_date' => '2026-01']]);

        // Saving per-employee must not touch the general asset, and the other way round.
        $this->assertSame(1, DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->where('asset_type', 'general')->count());
        $this->assertSame(1, DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->where('asset_type', 'per_employee')->count());

        $this->general($plan, []);
        $this->assertSame(0, DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->where('asset_type', 'general')->count());
        $this->assertSame(1, DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->where('asset_type', 'per_employee')->count());
    }

    public function test_saving_with_ids_updates_in_place_and_drops_rows_that_were_removed(): void
    {
        $plan = $this->plan();
        $this->postJson($this->url('general.save', $plan), ['rows' => [$this->asset(['asset_name' => 'A']), $this->asset(['asset_name' => 'B'])]])->assertOk();
        $ids = DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->orderBy('id')->pluck('id', 'asset_name');

        $this->postJson($this->url('general.save', $plan), ['rows' => [$this->asset(['id' => $ids['A'], 'asset_name' => 'A renamed', 'total_cost' => 5000])]])->assertOk();

        $rows = DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame($ids['A'], $rows[0]->id, 'same row, updated in place');
        $this->assertSame('A renamed', $rows[0]->asset_name);
        $this->assertMoney(5000, $rows[0]->total_cost);
    }

    public function test_a_row_id_belonging_to_another_plan_cannot_be_overwritten(): void
    {
        $mine  = $this->plan();
        $other = new \Tests\Zavero\Support\PlanScenario();
        $theirs = $other->plan();
        $foreignId = DB::table('plan_fixed_asset_rows')->insertGetId([
            'plan_id' => $theirs->id, 'asset_type' => 'general', 'asset_name' => 'Theirs', 'total_cost' => 1, 'start_date' => '2026-01',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->postJson($this->url('general.save', $mine), ['rows' => [$this->asset(['id' => $foreignId, 'asset_name' => 'HACKED'])]])->assertOk();

        $this->assertSame('Theirs', DB::table('plan_fixed_asset_rows')->where('id', $foreignId)->value('asset_name'));
    }

    public function test_recalculating_updates_the_same_result_row_and_never_duplicates(): void
    {
        $plan = $this->plan();
        $this->general($plan, [$this->asset()]);
        $this->postJson($this->url('general.calculate', $plan))->assertOk();
        $this->postJson($this->url('general.calculate', $plan))->assertOk();

        $this->assertSame(1, DB::table('plan_fixed_asset_calculations')->where('plan_id', $plan->id)->count());
    }

    public function test_calculate_returns_a_summary(): void
    {
        $plan = $this->plan();
        $this->postJson($this->url('general.save', $plan), ['rows' => [$this->asset()]])->assertOk();
        $s = $this->postJson($this->url('general.calculate', $plan))->assertOk()->json('summary');

        $this->assertSame(1, $s['rows_calculated']);
        $this->assertMoney(120000, $s['total_capex']);
        $this->assertMoney(20000, $s['total_depreciation']);
    }

    // ── Modified plans ───────────────────────────────────────────────

    public function test_a_modified_plan_gets_its_own_copy_of_assets_and_results(): void
    {
        $master = $this->plan();
        $this->general($master, [$this->loanAsset()]);

        $this->postJson(route('company.plans.create-modified', [$this->scn->companyId, $master->id]), ['name' => 'Q1'])->assertSessionHasNoErrors();
        $q1 = FinancialAnnualPlan::where('parent_plan_id', $master->id)->first();

        $this->assertSame(1, DB::table('plan_fixed_asset_rows')->where('plan_id', $q1->id)->count());
        $newRow = DB::table('plan_fixed_asset_rows')->where('plan_id', $q1->id)->value('id');
        $this->assertSame(1, DB::table('plan_fixed_asset_calculations')->where('plan_id', $q1->id)->where('asset_row_id', $newRow)->count(), 'results point at the copy, not the master row');

        // Same asset, same schedule: depreciation and loan figures equal the master's.
        $m = $this->scn->results($master);
        $q = $this->scn->results($q1);
        $this->assertMonths($m['depreciation']['depreciation'], $q['depreciation']['depreciation'], 'depreciation');
        $this->assertMonths($m['depreciation']['loan_interest'], $q['depreciation']['loan_interest'], 'loan interest');
    }

    // ── Who may do this ──────────────────────────────────────────────

    public function test_a_user_of_another_company_is_refused_everywhere(): void
    {
        // ZSP-016 (fixed): a signed-in user of ANOTHER company can no longer read or change this
        // company's fixed assets, even when they know both ids.
        $plan = $this->plan();
        $other = new \Tests\Zavero\Support\PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->postJson($this->url('general.save', $plan), ['rows' => [$this->asset(['asset_name' => 'Planted by a stranger'])]])->assertForbidden();
        $this->postJson($this->url('general.calculate', $plan))->assertForbidden();
        $this->postJson($this->url('per-employee.save', $plan), ['rows' => []])->assertForbidden();
        $this->postJson($this->url('per-employee.calculate', $plan))->assertForbidden();
        $this->get($this->url('general', $plan))->assertForbidden();
        $this->get($this->url('per-employee', $plan))->assertForbidden();
        $this->assertSame(0, DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->count());
    }

    public function test_a_stranger_cannot_wipe_the_companys_saved_assets(): void
    {
        $plan = $this->plan();
        $this->general($plan, [$this->asset(['asset_name' => 'Building'])]);
        $before = DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->count();

        $other = new \Tests\Zavero\Support\PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));
        $this->postJson($this->url('general.save', $plan), ['rows' => []])->assertForbidden();

        $this->assertSame($before, DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->count());
    }

    public function test_a_super_admin_may_still_work_on_any_company(): void
    {
        $plan = $this->plan();
        DB::table('users')->where('id', $this->scn->userId)->update(['is_super_admin' => 1, 'company_id' => null]);
        $this->actingAs(User::findOrFail($this->scn->userId));

        $this->postJson($this->url('general.save', $plan), ['rows' => [$this->asset()]])->assertOk();
        $this->withoutVite()->get($this->url('general', $plan))->assertOk();
    }

    public function test_a_plan_cannot_be_reached_through_another_companys_address(): void
    {
        $plan  = $this->plan();
        $other = new \Tests\Zavero\Support\PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        // Own company in the address, someone else's plan id: refused.
        $url = route('company.plans.fixed-assets.general.save', [$other->companyId, $plan->id]);
        $this->postJson($url, ['rows' => [$this->asset()]])->assertForbidden();
        $this->assertSame(0, DB::table('plan_fixed_asset_rows')->where('plan_id', $plan->id)->count());
    }

    // ── The pages ────────────────────────────────────────────────────

    public function test_each_page_offers_only_its_own_kind_of_asset_from_company_settings(): void
    {
        $plan = $this->plan();
        $now = now();
        DB::table('fixed_asset_settings')->insert([
            ['company_id' => $this->scn->companyId, 'asset_name' => 'Building',  'asset_type' => 'general',  'is_employee_asset' => 0, 'is_active' => 1, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['company_id' => $this->scn->companyId, 'asset_name' => 'Laptop',    'asset_type' => 'employee', 'is_employee_asset' => 1, 'is_active' => 1, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $this->general($plan, [$this->asset()]);

        $this->withoutVite()->get($this->url('general', $plan))->assertOk()
            ->assertInertia(fn ($p) => $p->component('FinancialPlan/FixedAssetsGeneral')
                ->has('assetSettings', 1)->where('assetSettings.0.asset_name', 'Building')
                ->has('savedRows', 1)->has('calcRows', 1));

        $this->withoutVite()->get($this->url('per-employee', $plan))->assertOk()
            ->assertInertia(fn ($p) => $p->component('FinancialPlan/FixedAssetsPerEmployee')
                ->has('assetSettings', 1)->where('assetSettings.0.asset_name', 'Laptop')
                ->has('savedRows', 0)->has('departments'));
    }
}
