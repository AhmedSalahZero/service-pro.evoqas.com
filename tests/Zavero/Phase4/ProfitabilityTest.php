<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  ProfitabilityTest  (Profitability module)
//
//  The P&L waterfall is worked out by hand from known sales and expenses:
//    Revenue - COGS = Gross Profit; - OpEx - Other = EBITDA; - D&A = EBIT;
//    - Interest = EBT; - Tax = Net Profit.
//  Also covers the mapping of expense categories to P&L lines, the manual
//  D&A / Interest / Tax inputs, the trend table, insights, notes and
//  company isolation / permissions.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class ProfitabilityTest extends ZaveroTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function url(string $name, array $extra = []): string
    {
        return route("company.profitability.$name", array_merge([$this->scn->companyId], $extra));
    }

    private function expense(string $date, string $cat, float $amount, ?int $company = null): void
    {
        $company ??= $this->scn->companyId;
        static $uploads = [];
        $uploads[$company] ??= DB::table('expense_uploads')->insertGetId([
            'company_id' => $company, 'uploaded_by' => $this->scn->userId, 'file_path' => 'x', 'period_from' => '2026-01-01',
            'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD', 'row_count' => 0, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('expense_data')->insert([
            'company_id' => $company, 'upload_id' => $uploads[$company], 'date' => $date, 'expense_category' => $cat,
            'expense_name' => $cat . ' item', 'expense_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function revenue(string $date, float $amount, ?int $company = null): void
    {
        $company ??= $this->scn->companyId;
        static $uploads = [];
        $uploads[$company] ??= DB::table('sales_uploads')->insertGetId([
            'company_id' => $company, 'file_path' => 'x', 'stored_filename' => 'x', 'original_filename' => 'x', 'period_from' => '2026-01-01',
            'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD', 'status' => 'completed', 'row_count' => 0,
            'uploaded_by' => $this->scn->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('sales_data')->insert([
            'company_id' => $company, 'upload_id' => $uploads[$company], 'date' => $date, 'document_number' => uniqid(),
            'customer_name' => 'C', 'net_sales_value' => $amount, 'sales_value' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function map(array $mappings): void
    {
        $this->postJson($this->url('save-mappings'), ['mappings' => $mappings])->assertOk();
    }

    /**
     * Revenue         Jan 10,000  Feb 10,000
     * Cost of Sales   Jan  3,000  Feb  3,000   → cogs
     * Staff           Jan  2,000  Feb  2,000   → opex
     * Depreciation    Jan    500               → da
     * Loans           Jan    100               → interest
     * Misc            Feb    700               → not mapped
     */
    private function seedBooks(bool $mapped = true): void
    {
        $this->revenue('2026-01-15', 10000);
        $this->revenue('2026-02-15', 10000);
        foreach (['2026-01-10', '2026-02-10'] as $d) {
            $this->expense($d, 'Cost of Sales', 3000);
            $this->expense($d, 'Staff', 2000);
        }
        $this->expense('2026-01-12', 'Depreciation', 500);
        $this->expense('2026-01-20', 'Loans', 100);
        $this->expense('2026-02-20', 'Misc', 700);
        if ($mapped) {
            $this->map(['Cost of Sales' => 'cogs', 'Staff' => 'opex', 'Depreciation' => 'da', 'Loans' => 'interest']);
        }
    }

    private function data(string $period = 'month', string $from = '2026-01-01', string $to = '2026-02-28'): array
    {
        return $this->getJson($this->url('data', ['date_from' => $from, 'date_to' => $to, 'period_type' => $period]))->assertOk()->json();
    }

    private function wf(array $r): array
    {
        return collect($r['waterfall'])->keyBy('label')->all();
    }

    // ── Mapping ───────────────────────────────────────────────────

    public function test_the_mapping_page_lists_the_companys_expense_categories_and_saved_choices(): void
    {
        $other = new PlanScenario();
        $this->expense('2026-01-01', 'Staff', 1);
        $this->expense('2026-01-01', 'Audit fees', 1);
        $this->expense('2026-01-01', 'Intruder', 1, $other->companyId);
        $this->map(['Staff' => 'opex']);

        $p = $this->withoutVite()->get($this->url('mapping'))->assertOk()->viewData('page')['props'];
        $this->assertSame(['Audit fees', 'Staff'], json_decode(json_encode($p['categories']), true));
        $this->assertSame('opex', json_decode(json_encode($p['mappings']), true)['Staff']);
        $this->assertCount(6, $p['plLines']);
    }

    public function test_mappings_are_saved_changed_and_never_duplicated(): void
    {
        $this->map(['Staff' => 'opex', 'Rent' => 'opex']);
        $this->map(['Staff' => 'cogs']);
        $rows = DB::table('profitability_pl_mappings')->where('company_id', $this->scn->companyId)->pluck('pl_line', 'expense_category')->all();
        ksort($rows);
        $this->assertSame(['Rent' => 'opex', 'Staff' => 'cogs'], $rows);
    }

    public function test_mappings_refuse_an_unknown_line_and_an_empty_list_and_stay_in_the_company(): void
    {
        $this->postJson($this->url('save-mappings'), ['mappings' => ['Staff' => 'banana']])->assertStatus(422);
        $this->postJson($this->url('save-mappings'), [])->assertStatus(422);
        $this->assertSame(0, DB::table('profitability_pl_mappings')->count());

        $other = new PlanScenario();
        $this->map(['Staff' => 'opex']);
        $this->assertSame(0, DB::table('profitability_pl_mappings')->where('company_id', $other->companyId)->count());
    }

    // ── Dashboard page ────────────────────────────────────────────

    public function test_the_dashboard_sends_you_to_the_sales_upload_while_there_is_no_data(): void
    {
        $this->get($this->url('index'))->assertRedirect(route('company.sales.index', $this->scn->companyId));
    }

    public function test_the_dashboard_opens_on_the_expense_year_and_spans_both_datasets(): void
    {
        $this->expense('2026-02-20', 'Staff', 1);
        $this->revenue('2026-03-05', 1);
        $this->revenue('2025-11-05', 1);
        $p = $this->withoutVite()->get($this->url('index'))->assertOk()->viewData('page')['props'];
        $this->assertSame('2026-01-01', $p['defaultFrom']);
        $this->assertSame('2026-02-20', $p['defaultTo']);
        $this->assertSame('2025-11-05', $p['minDate']);
        $this->assertSame('2026-03-05', $p['maxDate']);
        $this->assertFalse($p['hasMappings']);

        $this->map(['Staff' => 'opex']);
        $this->assertTrue($this->withoutVite()->get($this->url('index'))->viewData('page')['props']['hasMappings']);
    }

    public function test_with_sales_only_the_dashboard_opens_on_the_sales_year(): void
    {
        $this->revenue('2026-03-05', 1);
        $p = $this->withoutVite()->get($this->url('index'))->assertOk()->viewData('page')['props'];
        $this->assertSame(['2026-01-01', '2026-03-05'], [$p['defaultFrom'], $p['defaultTo']]);
    }

    // ── P&L waterfall ─────────────────────────────────────────────

    public function test_the_waterfall_is_worked_out_line_by_line(): void
    {
        $this->seedBooks();
        $w = $this->wf($this->data());
        $this->assertEqualsWithDelta(20000.0, $w['Revenue']['value'], 0.01);
        $this->assertEqualsWithDelta(6000.0, $w['COGS']['value'], 0.01);
        $this->assertEqualsWithDelta(14000.0, $w['Gross Profit']['value'], 0.01);
        $this->assertEqualsWithDelta(4000.0, $w['OpEx']['value'], 0.01);
        $this->assertEqualsWithDelta(10000.0, $w['EBITDA']['value'], 0.01);
        $this->assertEqualsWithDelta(500.0, $w['D&A']['value'], 0.01);
        $this->assertEqualsWithDelta(9500.0, $w['EBIT']['value'], 0.01);
        $this->assertEqualsWithDelta(100.0, $w['Interest']['value'], 0.01);
        $this->assertEqualsWithDelta(9400.0, $w['EBT']['value'], 0.01);
        $this->assertEqualsWithDelta(0.0, $w['Tax']['value'], 0.01);
        $this->assertEqualsWithDelta(9400.0, $w['Net Profit']['value'], 0.01);
    }

    public function test_margins_are_a_share_of_revenue(): void
    {
        $this->seedBooks();
        $w = $this->wf($this->data());
        $this->assertEqualsWithDelta(100.0, $w['Revenue']['margin'], 0.01);
        $this->assertEqualsWithDelta(70.0, $w['Gross Profit']['margin'], 0.01);
        $this->assertEqualsWithDelta(50.0, $w['EBITDA']['margin'], 0.01);
        $this->assertEqualsWithDelta(47.0, $w['Net Profit']['margin'], 0.01);
    }

    public function test_the_cards_match_the_waterfall_and_report_unmapped_spending(): void
    {
        $this->seedBooks();
        $k = $this->data()['kpis'];
        $this->assertEqualsWithDelta(20000.0, $k['revenue']['amount'], 0.01);
        $this->assertEqualsWithDelta(14000.0, $k['gross_profit']['amount'], 0.01);
        $this->assertEqualsWithDelta(10000.0, $k['ebitda']['amount'], 0.01);
        $this->assertEqualsWithDelta(9500.0, $k['ebit']['amount'], 0.01);
        $this->assertEqualsWithDelta(9400.0, $k['ebt']['amount'], 0.01);
        $this->assertEqualsWithDelta(9400.0, $k['net_profit']['amount'], 0.01);
        $this->assertEqualsWithDelta(700.0, $k['unmapped'], 0.01, 'Misc is not mapped, so it is shown as a warning figure');
    }

    public function test_a_shorter_period_and_an_empty_period(): void
    {
        $this->seedBooks();
        $w = $this->wf($this->data('month', '2026-02-01', '2026-02-28'));
        $this->assertEqualsWithDelta(10000.0, $w['Revenue']['value'], 0.01);
        $this->assertEqualsWithDelta(7000.0, $w['Gross Profit']['value'], 0.01);
        $this->assertEqualsWithDelta(5000.0, $w['EBITDA']['value'], 0.01);

        $r = $this->data('month', '2025-01-01', '2025-12-31');
        $this->assertEquals(0, $this->wf($r)['Revenue']['value']);
        $this->assertEquals(0, $this->wf($r)['Revenue']['margin'] - 100, 'margin of an empty period does not divide by zero');
        $this->assertEquals(0, $this->wf($r)['Net Profit']['margin']);
    }

    public function test_without_mappings_nothing_is_deducted_and_all_spending_is_reported_unmapped(): void
    {
        $this->seedBooks(false);
        $r = $this->data();
        $this->assertEqualsWithDelta(20000.0, $this->wf($r)['Net Profit']['value'], 0.01);
        $this->assertEqualsWithDelta(11300.0, $r['kpis']['unmapped'], 0.01, '6,000 + 4,000 + 500 + 100 + 700');
    }

    public function test_the_dashboard_needs_dates_and_a_valid_period_type(): void
    {
        $this->getJson($this->url('data', ['date_from' => '2026-01-01', 'date_to' => '2026-02-28']))->assertStatus(422);
        $this->getJson($this->url('data', ['date_from' => '2026-01-01', 'date_to' => '2026-02-28', 'period_type' => 'week']))->assertStatus(422);
        $this->getJson($this->url('data', ['period_type' => 'month']))->assertStatus(422);
    }

    public function test_figures_never_include_another_companys_books(): void
    {
        $this->seedBooks();
        $other = new PlanScenario();
        $this->revenue('2026-01-20', 999999, $other->companyId);
        $this->expense('2026-01-20', 'Cost of Sales', 888888, $other->companyId);
        DB::table('profitability_pl_mappings')->insert(['company_id' => $other->companyId, 'expense_category' => 'Cost of Sales', 'pl_line' => 'opex', 'created_at' => now(), 'updated_at' => now()]);
        $w = $this->wf($this->data());
        $this->assertEqualsWithDelta(20000.0, $w['Revenue']['value'], 0.01);
        $this->assertEqualsWithDelta(6000.0, $w['COGS']['value'], 0.01, 'our mapping is used, not the other company\'s');
    }

    // ── Manual D&A / Interest / Tax ───────────────────────────────

    private function manual(array $o)
    {
        return $this->postJson($this->url('manual-input'), $o + ['period_type' => 'month', 'period_label' => '2026-Jan']);
    }

    public function test_manual_inputs_can_be_saved_and_a_second_save_replaces_the_first(): void
    {
        $this->manual(['da_amount' => 200, 'interest_amount' => 50, 'tax_amount' => 1000, 'notes' => 'first'])->assertOk()->assertJson(['success' => true]);
        $this->manual(['da_amount' => 300])->assertOk();
        $rows = DB::table('profitability_manual_inputs')->where('company_id', $this->scn->companyId)->get();
        $this->assertCount(1, $rows);
        $this->assertEqualsWithDelta(300.0, (float) $rows[0]->da_amount, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $rows[0]->tax_amount, 0.001, 'amounts left blank are saved as zero');
        $this->assertSame($this->scn->userId, (int) $rows[0]->created_by);
    }

    public function test_manual_input_rules(): void
    {
        $this->manual(['period_type' => 'week'])->assertStatus(422);
        $this->manual(['period_label' => ''])->assertStatus(422);
        $this->manual(['da_amount' => -5])->assertStatus(422);
        $this->manual(['tax_amount' => 'lots'])->assertStatus(422);
        $this->manual(['notes' => str_repeat('x', 501)])->assertStatus(422);
        $this->assertSame(0, DB::table('profitability_manual_inputs')->count());
    }

    public function test_manual_amounts_flow_into_the_waterfall_and_the_cards(): void
    {
        $this->seedBooks();
        $this->manual(['da_amount' => 200, 'interest_amount' => 50, 'tax_amount' => 1000]);
        $r = $this->data();
        $w = $this->wf($r);
        $this->assertEqualsWithDelta(700.0, $w['D&A']['value'], 0.01, '500 from the books + 200 typed in');
        $this->assertEqualsWithDelta(9300.0, $w['EBIT']['value'], 0.01);
        $this->assertEqualsWithDelta(150.0, $w['Interest']['value'], 0.01);
        $this->assertEqualsWithDelta(9150.0, $w['EBT']['value'], 0.01);
        $this->assertEqualsWithDelta(1000.0, $w['Tax']['value'], 0.01);
        $this->assertEqualsWithDelta(8150.0, $w['Net Profit']['value'], 0.01);
        $this->assertEqualsWithDelta(8150.0, $r['kpis']['net_profit']['amount'], 0.01);
    }

    public function test_manual_amounts_count_only_when_their_period_is_inside_the_dates_and_type(): void
    {
        $this->seedBooks();
        $this->manual(['period_label' => '2026-Mar', 'tax_amount' => 999]);       // outside Jan–Feb
        $this->manual(['period_type' => 'quarter', 'period_label' => '2026-Q1', 'tax_amount' => 777]); // other type
        $this->assertEqualsWithDelta(0.0, $this->wf($this->data())['Tax']['value'], 0.01);

        $this->assertEqualsWithDelta(777.0, $this->wf($this->data('quarter'))['Tax']['value'], 0.01, 'the quarter dashboard sees the quarter input');
        $this->manual(['period_type' => 'year', 'period_label' => '2026', 'tax_amount' => 111]);
        $this->assertEqualsWithDelta(111.0, $this->wf($this->data('year'))['Tax']['value'], 0.01);
        $this->manual(['period_type' => 'semi', 'period_label' => '2026-H2', 'tax_amount' => 55]);
        $this->assertEqualsWithDelta(0.0, $this->wf($this->data('semi'))['Tax']['value'], 0.01, 'second half is outside Jan–Feb');
    }

    public function test_the_manual_list_has_every_period_with_zeros_or_saved_values(): void
    {
        $this->seedBooks();
        $this->manual(['da_amount' => 200, 'notes' => 'depn']);
        $list = collect($this->data()['manual_list'])->keyBy('period_label');
        $this->assertSame(['2026-Jan', '2026-Feb'], $list->keys()->values()->all());
        $this->assertEqualsWithDelta(200.0, $list['2026-Jan']['da_amount'], 0.01);
        $this->assertSame('depn', $list['2026-Jan']['notes']);
        $this->assertEqualsWithDelta(0.0, $list['2026-Feb']['da_amount'], 0.01);
        $this->assertNull($list['2026-Feb']['notes']);
    }

    public function test_manual_inputs_are_kept_per_company(): void
    {
        $this->seedBooks();
        $other = new PlanScenario();
        DB::table('profitability_manual_inputs')->insert(['company_id' => $other->companyId, 'period_type' => 'month', 'period_label' => '2026-Jan', 'tax_amount' => 5000, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertEqualsWithDelta(0.0, $this->wf($this->data())['Tax']['value'], 0.01);
    }

    // ── Trend table ───────────────────────────────────────────────

    public function test_the_trend_has_every_metric_per_period_with_growth(): void
    {
        $this->seedBooks();
        $t = $this->data()['trend'];
        $this->assertSame(['2026-Jan', '2026-Feb'], $t['periods']);
        $m = $t['metrics'];
        $this->assertEqualsWithDelta(7000.0, $m['gross_profit']['2026-Jan']['value'], 0.01);
        $this->assertEqualsWithDelta(70.0, $m['gross_profit']['2026-Jan']['margin'], 0.05);
        $this->assertEqualsWithDelta(5000.0, $m['ebitda']['2026-Jan']['value'], 0.01);
        $this->assertEqualsWithDelta(4500.0, $m['ebit']['2026-Jan']['value'], 0.01);
        $this->assertEqualsWithDelta(4400.0, $m['net_profit']['2026-Jan']['value'], 0.01);
        $this->assertNull($m['ebitda']['2026-Jan']['gr']);
        $this->assertEqualsWithDelta(0.0, $m['gross_profit']['2026-Feb']['gr'], 0.01);
        // February: the unmapped Misc 700 is treated as "other" in this table, so EBITDA = 7,000 - 2,000 - 700
        $this->assertEqualsWithDelta(4300.0, $m['ebitda']['2026-Feb']['value'], 0.01);
        $this->assertEqualsWithDelta(-14.0, $m['ebitda']['2026-Feb']['gr'], 0.01);
    }

    public function test_the_trend_uses_manual_inputs_for_their_period(): void
    {
        $this->seedBooks();
        $this->manual(['da_amount' => 200, 'interest_amount' => 50, 'tax_amount' => 1000]);
        $m = $this->data()['trend']['metrics'];
        $this->assertEqualsWithDelta(4300.0, $m['ebit']['2026-Jan']['value'], 0.01);
        $this->assertEqualsWithDelta(4150.0, $m['ebt']['2026-Jan']['value'], 0.01, '4,300 less 150 interest (100 from the books + 50 typed in)');
        $this->assertEqualsWithDelta(3150.0, $m['net_profit']['2026-Jan']['value'], 0.01);
    }

    public function test_the_trend_can_be_grouped_by_quarter_half_and_year(): void
    {
        $this->seedBooks();
        $this->assertSame(['2026-Q1'], $this->data('quarter')['trend']['periods']);
        $this->assertSame(['2026-H1'], $this->data('semi')['trend']['periods']);
        $this->assertEquals(['2026'], $this->data('year')['trend']['periods']);
        $this->assertEqualsWithDelta(14000.0, $this->data('year')['trend']['metrics']['gross_profit']['2026']['value'], 0.01);
    }

    // ── Insights ──────────────────────────────────────────────────

    private function insights(string $from = '2026-01-01', string $to = '2026-02-28'): array
    {
        return array_column($this->getJson($this->url('insights', ['date_from' => $from, 'date_to' => $to]))->assertOk()->json('insights'), 'title');
    }

    public function test_insights_celebrate_strong_margins(): void
    {
        $this->seedBooks();
        $t = $this->insights();
        $this->assertContains('Strong Gross Margin', $t);
        $this->assertContains('Strong Profitability', $t);
        $this->assertNotContains('Net Loss', $t);
        $this->assertNotContains('No COGS Mapped', $t);
    }

    public function test_insights_warn_about_losses_and_negative_margins(): void
    {
        $this->revenue('2026-01-10', 1000);
        $this->expense('2026-01-10', 'Cost of Sales', 1500);
        $this->map(['Cost of Sales' => 'cogs']);
        $t = $this->insights();
        $this->assertContains('Negative Gross Margin', $t);
        $this->assertContains('Net Loss', $t);
    }

    public function test_insights_flag_thin_margins_and_missing_cogs(): void
    {
        $this->revenue('2026-01-10', 1000);
        $this->expense('2026-01-10', 'Staff', 960);
        $this->map(['Staff' => 'opex']);
        $t = $this->insights();
        $this->assertContains('Thin Net Margins', $t, '40 profit on 1,000 is 4%');
        $this->assertContains('No COGS Mapped', $t);
        $this->assertContains('High OpEx Burden', $t, '960 of 1,000 gross profit');
    }

    public function test_insights_detect_margin_compression(): void
    {
        $this->revenue('2026-01-10', 1000);
        $this->revenue('2026-02-10', 1000);
        $this->expense('2026-01-10', 'Staff', 100);
        $this->expense('2026-02-10', 'Staff', 300);
        $this->map(['Staff' => 'opex']);
        $this->assertContains('Margin Compression', $this->insights(), 'net margin fell from 90% to 70%');
    }

    public function test_insights_say_so_when_there_is_no_revenue(): void
    {
        $this->assertSame(['No Revenue Data'], $this->insights());
    }

    // ── Notes ─────────────────────────────────────────────────────

    private function note(string $t = 'A note'): array
    {
        return ['date_from' => '2026-01-01', 'date_to' => '2026-02-28', 'note' => $t];
    }

    public function test_notes_are_saved_listed_cleaned_and_kept_per_period(): void
    {
        $this->postJson($this->url('store-note'), $this->note('<b>One</b><script>alert(1)</script>'))->assertOk();
        $this->postJson($this->url('store-note'), $this->note('Two'))->assertOk();
        $notes = $this->getJson($this->url('get-notes', ['date_from' => '2026-01-01', 'date_to' => '2026-02-28']))->json('notes');
        $this->assertCount(2, $notes);
        $this->assertStringNotContainsString('script', strtolower(json_encode($notes)));
        $this->assertSame(User::find($this->scn->userId)->name, $notes[0]['author']);

        $this->assertCount(0, $this->getJson($this->url('get-notes', ['date_from' => '2026-02-01', 'date_to' => '2026-02-28']))->json('notes'));
        $this->assertSame([], $this->getJson($this->url('get-notes'))->assertOk()->json('notes'), 'no dates just gives an empty list');
        $this->postJson($this->url('store-note'), $this->note(''))->assertStatus(422);
    }

    public function test_a_note_whose_author_was_removed_shows_deleted_user(): void
    {
        DB::table('profitability_dashboard_notes')->insert(['company_id' => $this->scn->companyId, 'date_from' => '2026-01-01', 'date_to' => '2026-02-28', 'note' => 'Orphan', 'created_by' => null, 'created_at' => now(), 'updated_at' => now()]);
        $notes = $this->getJson($this->url('get-notes', ['date_from' => '2026-01-01', 'date_to' => '2026-02-28']))->json('notes');
        $this->assertSame('Deleted User', $notes[0]['author']);
    }

    public function test_only_the_author_can_change_or_delete_a_note(): void
    {
        $this->postJson($this->url('store-note'), $this->note('Mine'));
        $id = DB::table('profitability_dashboard_notes')->where('company_id', $this->scn->companyId)->value('id');
        $this->putJson($this->url('update-note', [$id]), ['note' => 'Edited'])->assertOk();
        $this->assertSame('Edited', DB::table('profitability_dashboard_notes')->where('id', $id)->value('note'));

        $colleague = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'manager', 'is_active' => 1, 'name' => 'Colleague',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($colleague));
        $this->putJson($this->url('update-note', [$id]), ['note' => 'Hijacked']);
        $this->deleteJson($this->url('destroy-note', [$id]));
        $this->assertSame('Edited', DB::table('profitability_dashboard_notes')->where('id', $id)->value('note'));

        $this->actingAs(User::find($this->scn->userId));
        $this->deleteJson($this->url('destroy-note', [$id]))->assertOk();
        $this->assertFalse(DB::table('profitability_dashboard_notes')->where('id', $id)->exists());
    }

    // ── Isolation and permissions ─────────────────────────────────

    public function test_another_companys_user_is_refused_everywhere_in_this_module(): void
    {
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));
        foreach (['index', 'mapping'] as $name) {
            $this->get($this->url($name))->assertForbidden();
        }
        $this->getJson($this->url('data', ['date_from' => '2026-01-01', 'date_to' => '2026-02-28', 'period_type' => 'month']))->assertForbidden();
        $this->postJson($this->url('save-mappings'), ['mappings' => ['Staff' => 'opex']])->assertForbidden();
        $this->postJson($this->url('manual-input'), ['period_type' => 'month', 'period_label' => '2026-Jan'])->assertForbidden();
        $this->assertSame(0, DB::table('profitability_pl_mappings')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_a_viewer_can_look_but_not_change_and_a_switched_off_module_is_closed(): void
    {
        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->seedBooks();
        $this->actingAs(User::find($viewer));
        $this->getJson($this->url('data', ['date_from' => '2026-01-01', 'date_to' => '2026-02-28', 'period_type' => 'month']))->assertOk();
        $this->postJson($this->url('save-mappings'), ['mappings' => ['Staff' => 'cogs']])->assertForbidden();
        $this->postJson($this->url('manual-input'), ['period_type' => 'month', 'period_label' => '2026-Jan', 'tax_amount' => 5])->assertForbidden();
        $this->assertSame('opex', DB::table('profitability_pl_mappings')->where('company_id', $this->scn->companyId)->where('expense_category', 'Staff')->value('pl_line'));

        $this->actingAs(User::find($this->scn->userId));
        DB::table('companies')->where('id', $this->scn->companyId)->update(['enabled_modules' => json_encode(['kpis'])]);
        $this->get($this->url('mapping'))->assertForbidden();
    }
}
