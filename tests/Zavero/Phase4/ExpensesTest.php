<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  ExpensesTest  (Expenses Analysis module)
//
//  Covers: uploading an Excel file, the dashboard figures (worked out by
//  hand), reports, the break-even calculation, notes, Edit Data, the
//  automatic insights, and company isolation / permissions.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\MakesWorkbooks;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class ExpensesTest extends ZaveroTestCase
{
    use MakesWorkbooks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startUploadWatch();
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    protected function tearDown(): void
    {
        $this->cleanWorkbooks(['expense-uploads']);
        parent::tearDown();
    }

    private function url(string $name, array $extra = []): string
    {
        return route("company.expenses.$name", array_merge([$this->scn->companyId], $extra));
    }

    private function upload(int $company): int
    {
        return DB::table('expense_uploads')->insertGetId([
            'company_id' => $company, 'uploaded_by' => $this->scn->userId, 'file_path' => 'expense-uploads/x.xlsx',
            'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD',
            'row_count' => 0, 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function expense(string $date, string $cat, string $name, float $amount, ?string $sub = null, ?int $company = null): int
    {
        $company ??= $this->scn->companyId;
        static $uploads = [];
        $uploads[$company] ??= $this->upload($company);

        return DB::table('expense_data')->insertGetId([
            'company_id' => $company, 'upload_id' => $uploads[$company], 'date' => $date, 'expense_category' => $cat,
            'expense_sub_category' => $sub, 'expense_name' => $name, 'expense_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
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

    /**
     * Staff / Salaries  2000, 2000, 3500   (Jan, Feb, Mar)
     * Premises / Rent    500,  500,  500
     * Revenue           1000, 2000, 3000
     * → expenses 9,000 (Staff 7,500 + Premises 1,500), revenue 6,000
     */
    private function seedBooks(): void
    {
        foreach (['2026-01-10' => 2000, '2026-02-10' => 2000, '2026-03-10' => 3500] as $d => $v) {
            $this->expense($d, 'Staff', 'Salaries', $v, 'Payroll');
        }
        foreach (['2026-01-05', '2026-02-05', '2026-03-05'] as $d) {
            $this->expense($d, 'Premises', 'Rent', 500, 'Office');
        }
        $this->revenue('2026-01-20', 1000);
        $this->revenue('2026-02-20', 2000);
        $this->revenue('2026-03-20', 3000);
    }

    private function figures(string $from = '2026-01-01', string $to = '2026-03-31'): array
    {
        return $this->getJson($this->url('dashboard-data', ['date_from' => $from, 'date_to' => $to]))->assertOk()->json();
    }

    // ── Template and upload ───────────────────────────────────────

    public function test_the_template_can_be_downloaded(): void
    {
        $this->get($this->url('template'))->assertOk();
    }

    private function headers(): array
    {
        return ['Date', 'Expense Category', 'Expense Sub Category', 'Expense Name', 'Expense Amount'];
    }

    private function send(array $over = [], ?array $rows = null)
    {
        return $this->post($this->url('upload'), $over + [
            'file' => $this->workbook($this->headers(), $rows ?? [
                ['2026-02-01', 'Staff', 'Payroll', 'Salaries', '12,500.50'],
                ['2026-02-05', 'Premises', 'Office', 'Rent', 3000],
            ], 'expenses.xlsx'),
            'period_from' => '2026-02-01', 'period_to' => '2026-02-28', 'date_format' => 'YYYY-MM-DD',
        ]);
    }

    public function test_a_good_file_is_imported_and_marked_completed(): void
    {
        $this->send()->assertRedirect();
        $up = DB::table('expense_uploads')->where('company_id', $this->scn->companyId)->first();
        $this->assertSame('completed', $up->status, (string) $up->error_message);
        $this->assertSame(2, (int) $up->row_count);

        $row = DB::table('expense_data')->where('company_id', $this->scn->companyId)->where('expense_name', 'Salaries')->first();
        $this->assertSame('2026-02-01', $row->date);
        $this->assertSame('Staff', $row->expense_category);
        $this->assertSame('Payroll', $row->expense_sub_category);
        $this->assertEqualsWithDelta(12500.50, (float) $row->expense_amount, 0.001, 'Thousands separators are removed.');
    }

    public function test_the_chosen_date_format_is_used(): void
    {
        $this->send(['date_format' => 'DD/MM/YYYY'], [['03/04/2026', 'Staff', null, 'Salaries', 10]]);
        $this->assertSame('2026-04-03', DB::table('expense_data')->where('company_id', $this->scn->companyId)->value('date'));
    }

    public function test_blank_rows_are_skipped_and_an_unreadable_amount_is_left_empty(): void
    {
        $this->send([], [
            ['2026-02-01', 'Staff', null, 'Salaries', 'abc'],
            [null, null, null, null, null],
        ]);
        $this->assertSame(1, DB::table('expense_data')->where('company_id', $this->scn->companyId)->count());
        $this->assertNull(DB::table('expense_data')->where('company_id', $this->scn->companyId)->value('expense_amount'));
    }

    public function test_uploading_the_same_period_again_replaces_it_instead_of_doubling(): void
    {
        $this->send();
        $this->send(['period_from' => '2026-02-01', 'period_to' => '2026-02-28', 'confirm_replace' => 1], [['2026-02-03', 'Staff', 'Payroll', 'Salaries', 100]]);
        $this->assertSame(1, DB::table('expense_uploads')->where('company_id', $this->scn->companyId)->count());
        $this->assertSame(1, DB::table('expense_data')->where('company_id', $this->scn->companyId)->count(), 'only the newest file remains');
        $this->assertEqualsWithDelta(100.0, (float) DB::table('expense_data')->where('company_id', $this->scn->companyId)->value('expense_amount'), 0.01);
    }

    public function test_replacing_an_earlier_upload_asks_first_and_changes_nothing_until_confirmed(): void
    {
        $this->send();
        $this->send(['period_from' => '2026-02-15', 'period_to' => '2026-03-15'], [['2026-02-20', 'Staff', 'Payroll', 'Salaries', 70]]);
        $warn = session('replace_warning');
        $this->assertCount(1, $warn);
        $this->assertSame('2026-02-01', $warn[0]['period_from']);
        $this->assertSame(1, DB::table('expense_uploads')->where('company_id', $this->scn->companyId)->count(), 'nothing new was stored');
        $this->assertSame(2, DB::table('expense_data')->where('company_id', $this->scn->companyId)->count(), 'the old rows are still there');
    }

    public function test_a_failed_earlier_upload_is_replaced_without_asking(): void
    {
        $this->send();
        DB::table('expense_uploads')->where('company_id', $this->scn->companyId)->update(['status' => 'failed']);
        $this->send();
        $this->assertNull(session('replace_warning'));
        $this->assertSame(1, DB::table('expense_uploads')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_an_upload_for_a_different_period_or_company_is_left_alone(): void
    {
        $this->send();                                                                     // February
        $this->send(['period_from' => '2026-03-01', 'period_to' => '2026-03-31'], [['2026-03-02', 'Staff', 'Payroll', 'Salaries', 50]]);
        $this->assertSame(2, DB::table('expense_uploads')->where('company_id', $this->scn->companyId)->count());
        $this->assertSame(3, DB::table('expense_data')->where('company_id', $this->scn->companyId)->count());

        $other = new PlanScenario();
        $this->expense('2026-02-10', 'X', 'Y', 9, null, $other->companyId);
        $this->send([], null);
        $this->assertSame(1, DB::table('expense_data')->where('company_id', $other->companyId)->count(), 'another company is never touched');
    }

    public function test_a_partly_overlapping_upload_replaces_the_earlier_one(): void
    {
        $this->send();                                                                     // 1-28 Feb
        $this->send(['period_from' => '2026-02-15', 'period_to' => '2026-03-15', 'confirm_replace' => 1], [['2026-02-20', 'Staff', 'Payroll', 'Salaries', 70]]);
        $this->assertSame(1, DB::table('expense_uploads')->where('company_id', $this->scn->companyId)->count());
        $this->assertSame(1, DB::table('expense_data')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_a_report_can_be_downloaded_as_an_excel_file(): void
    {
        $this->seedBooks();
        $res = $this->get($this->url('export-report', ['report_type' => 'category_breakdown', 'date_from' => '2026-01-01', 'date_to' => '2026-03-31']));
        $res->assertOk();
        $this->assertStringContainsString('.xlsx', $res->headers->get('content-disposition'));
        $this->assertStringContainsString('spreadsheetml', $res->headers->get('content-type'));
        $this->get($this->url('export-report', ['report_type' => 'trend']))->assertSessionHasErrors('date_from');
    }

    public function test_the_export_is_closed_to_other_companies(): void
    {
        $other = new PlanScenario();
        $this->actingAs(\App\Models\User::findOrFail($other->userId));
        $this->get($this->url('export-report', ['report_type' => 'trend', 'date_from' => '2026-01-01', 'date_to' => '2026-03-31']))->assertForbidden();
    }

    public function test_upload_rules_file_dates_and_format(): void
    {
        $this->postJson($this->url('upload'), ['period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD'])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->send(['period_from' => '2026-06-01', 'period_to' => '2026-01-01'])->assertSessionHasErrors('period_to');
        $this->send(['date_format' => 'banana'])->assertSessionHasErrors('date_format');
        $this->assertSame(0, DB::table('expense_uploads')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_the_upload_page_lists_only_this_companys_uploads(): void
    {
        $other = new PlanScenario();
        $mine  = $this->upload($this->scn->companyId);
        $this->upload($other->companyId);
        $page = $this->withoutVite()->get($this->url('index'))->assertOk()->viewData('page')['props'];
        $this->assertSame([$mine], array_column(json_decode(json_encode($page['uploads']), true), 'id'));
    }

    public function test_deleting_an_upload_removes_its_rows_only_and_not_across_companies(): void
    {
        $other  = new PlanScenario();
        $up     = $this->upload($this->scn->companyId);
        DB::table('expense_data')->insert(['company_id' => $this->scn->companyId, 'upload_id' => $up, 'expense_amount' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $keep   = $this->expense('2026-01-01', 'Staff', 'Salaries', 1);
        $theirs = $this->upload($other->companyId);
        $this->expense('2026-01-01', 'Staff', 'Salaries', 9, null, $other->companyId);

        $this->deleteJson($this->url('destroy-upload', [$up]))->assertOk()->assertJson(['success' => true]);
        $this->assertSame(0, DB::table('expense_data')->where('upload_id', $up)->count());
        $this->assertTrue(DB::table('expense_data')->where('id', $keep)->exists());

        $this->deleteJson($this->url('destroy-upload', [$theirs]))->assertNotFound();
        $this->assertSame(1, DB::table('expense_data')->where('company_id', $other->companyId)->count());
    }

    // ── Pages that need data ──────────────────────────────────────

    public function test_pages_send_you_to_the_upload_page_while_there_is_no_data(): void
    {
        foreach (['dashboard', 'reports', 'breakeven'] as $name) {
            $this->get($this->url($name))->assertRedirect($this->url('index'));
        }
    }

    public function test_the_dashboard_and_breakeven_pages_open_on_the_year_of_the_latest_expense(): void
    {
        $this->expense('2025-06-01', 'Staff', 'Salaries', 1);
        $this->expense('2026-03-10', 'Staff', 'Salaries', 1);
        $p = $this->withoutVite()->get($this->url('dashboard'))->assertOk()->viewData('page')['props'];
        $this->assertSame('2026-01-01', $p['defaultFrom']);
        $this->assertSame('2026-03-10', $p['defaultTo']);
        $this->assertSame('2025-06-01', $p['minDate']);

        $b = $this->withoutVite()->get($this->url('breakeven'))->assertOk()->viewData('page')['props'];
        $this->assertFalse($b['hasSales']);
        $this->revenue('2026-03-10', 5);
        $this->assertTrue($this->withoutVite()->get($this->url('breakeven'))->viewData('page')['props']['hasSales']);
    }

    public function test_the_reports_page_lists_categories_sorted(): void
    {
        $this->seedBooks();
        $p = $this->withoutVite()->get($this->url('reports'))->assertOk()->viewData('page')['props'];
        $this->assertSame(['Premises', 'Staff'], json_decode(json_encode($p['categories']), true));
    }

    // ── Dashboard figures ─────────────────────────────────────────

    public function test_the_cards_add_up(): void
    {
        $this->seedBooks();
        $k = $this->figures()['kpis'];
        $this->assertEqualsWithDelta(9000.0, $k['total_expense'], 0.01);
        $this->assertEqualsWithDelta(6000.0, $k['total_revenue'], 0.01);
        $this->assertEqualsWithDelta(150.0, $k['expense_to_rev'], 0.05, '9,000 spent for 6,000 of revenue');
        $this->assertSame(2, $k['category_count']);
        $this->assertSame(2, $k['item_count']);
        $this->assertEqualsWithDelta(3000.0, $k['avg_monthly'], 0.01, 'Jan 2,500 + Feb 2,500 + Mar 4,000 over 3 months');
    }

    public function test_category_breakdown_is_largest_first_with_percentages(): void
    {
        $this->seedBooks();
        $rows = $this->figures()['category_breakdown'];
        $this->assertSame(['Staff', 'Premises'], array_column($rows, 'category'));
        $this->assertEqualsWithDelta(7500.0, $rows[0]['total'], 0.01);
        $this->assertEqualsWithDelta(83.3, $rows[0]['pct'], 0.05);
        $this->assertEqualsWithDelta(16.7, $rows[1]['pct'], 0.05);
    }

    public function test_the_monthly_trend_has_growth_and_share_of_revenue(): void
    {
        $this->seedBooks();
        $t = $this->figures()['monthly_trend'];
        $this->assertSame(['2026-01', '2026-02', '2026-03'], array_column($t, 'period'));
        $this->assertEquals([2500.0, 2500.0, 4000.0], array_column($t, 'value'));
        $this->assertNull($t[0]['growth_rate']);
        $this->assertEqualsWithDelta(0.0, $t[1]['growth_rate'], 0.01);
        $this->assertEqualsWithDelta(60.0, $t[2]['growth_rate'], 0.01);
        $this->assertEqualsWithDelta(250.0, $t[0]['revenue_pct'], 0.05, 'January: 2,500 spent on 1,000 of revenue');
        $this->assertEqualsWithDelta(133.3, $t[2]['revenue_pct'], 0.05);
    }

    public function test_top_items_and_statistics_per_category(): void
    {
        $this->seedBooks();
        $r = $this->figures();
        $this->assertSame(['Salaries', 'Rent'], array_column($r['top_items'], 'item'));
        $this->assertEqualsWithDelta(7500.0, $r['top_items'][0]['total'], 0.01);

        $staff = $r['stats_per_category'][0];
        $this->assertSame('Staff', $staff['category']);
        $this->assertEqualsWithDelta(2000.0, $staff['min'], 0.01);
        $this->assertEqualsWithDelta(2500.0, $staff['avg'], 0.01);
        $this->assertEqualsWithDelta(3500.0, $staff['max'], 0.01);
        $this->assertEqualsWithDelta(7500.0, $staff['total'], 0.01);
    }

    public function test_a_shorter_period_and_an_empty_period(): void
    {
        $this->seedBooks();
        $k = $this->figures('2026-03-01', '2026-03-31')['kpis'];
        $this->assertEqualsWithDelta(4000.0, $k['total_expense'], 0.01);

        $k = $this->figures('2025-01-01', '2025-12-31')['kpis'];
        $this->assertEquals(0, $k['total_expense']);
        $this->assertEquals(0, $k['expense_to_rev']);
        $this->assertSame([], $this->figures('2025-01-01', '2025-12-31')['category_breakdown']);
    }

    public function test_figures_never_include_another_companys_expenses_or_sales(): void
    {
        $this->seedBooks();
        $other = new PlanScenario();
        $this->expense('2026-03-10', 'Intruder', 'Secret', 999999, null, $other->companyId);
        $this->revenue('2026-03-10', 999999, $other->companyId);
        $r = $this->figures();
        $this->assertEqualsWithDelta(9000.0, $r['kpis']['total_expense'], 0.01);
        $this->assertEqualsWithDelta(6000.0, $r['kpis']['total_revenue'], 0.01);
        $this->assertNotContains('Intruder', array_column($r['category_breakdown'], 'category'));
    }

    // ── Insights ──────────────────────────────────────────────────

    public function test_insights_flag_the_spike_the_ratio_and_the_concentration(): void
    {
        $this->seedBooks();
        $titles = array_column($this->getJson($this->url('insights', ['date_from' => '2026-01-01', 'date_to' => '2026-03-31']))->assertOk()->json('insights'), 'title');
        $this->assertContains('Sharp Expense Spike', $titles, 'March is 60% above February');
        $this->assertContains('Critical Expense Ratio', $titles);
        $this->assertContains('Expense Concentration Risk', $titles, 'Staff is 83% of spend');
        $this->assertContains('Operating Losses Detected', $titles);
        $this->assertContains('Fastest Growing Expense', $titles);
        $this->assertContains('Above-Average Recent Spending', $titles);
    }

    public function test_insights_are_calm_when_spending_is_steady_and_low(): void
    {
        foreach (['2026-01-10', '2026-02-10', '2026-03-10'] as $d) {
            $this->expense($d, 'Staff', 'Salaries', 50);
            $this->expense($d, 'Premises', 'Rent', 50);
            $this->expense($d, 'Misc', 'Tea', 50);
            $this->expense($d, 'Travel', 'Taxi', 50);
            $this->revenue($d, 1000);
        }
        $titles = array_column($this->getJson($this->url('insights', ['date_from' => '2026-01-01', 'date_to' => '2026-03-31']))->json('insights'), 'title');
        $this->assertSame(['Healthy Expense Ratio'], $titles, '600 spent for 3,000 of revenue is 20%, four equal categories (25% each)');
    }

    // ── Reports ───────────────────────────────────────────────────

    private function report(array $o): array
    {
        return $this->postJson($this->url('reports.run'), $o + ['date_from' => '2026-01-01', 'date_to' => '2026-03-31'])->assertOk()->json();
    }

    public function test_category_breakdown_report_shares_of_expense_and_revenue(): void
    {
        $this->seedBooks();
        $r = $this->report(['report_type' => 'category_breakdown']);
        $this->assertEqualsWithDelta(9000.0, $r['total_expense'], 0.01);
        $this->assertEqualsWithDelta(6000.0, $r['total_revenue'], 0.01);
        $staff = $r['result'][0];
        $this->assertSame('Staff', $staff['category']);
        $this->assertEqualsWithDelta(83.33, $staff['pct_of_expense'], 0.01);
        $this->assertEqualsWithDelta(125.0, $staff['pct_of_revenue'], 0.01);
    }

    public function test_subcategory_and_item_reports_and_the_category_filter(): void
    {
        $this->seedBooks();
        $sub = $this->report(['report_type' => 'subcategory_breakdown'])['result'];
        $this->assertSame(['Office', 'Payroll'], array_column($sub, 'sub_category'), 'ordered by category: Premises then Staff');

        $items = $this->report(['report_type' => 'item_breakdown'])['result'];
        $this->assertSame(['Rent', 'Salaries'], array_column($items, 'item'));
        $only = $this->report(['report_type' => 'item_breakdown', 'category' => 'Staff'])['result'];
        $this->assertSame(['Salaries'], array_column($only, 'item'));
    }

    public function test_trend_report_columns_totals_and_growth(): void
    {
        $this->seedBooks();
        $t = $this->report(['report_type' => 'trend'])['result'];
        $this->assertSame(['2026-Jan', '2026-Feb', '2026-Mar'], $t['periods']);
        $by = collect($t['rows'])->keyBy('label');
        $this->assertEqualsWithDelta(7500.0, $by['Staff']['total'], 0.01);
        $this->assertEqualsWithDelta(0.0, $by['Staff']['cells']['2026-Feb']['gr'], 0.01);
        $this->assertEqualsWithDelta(75.0, $by['Staff']['cells']['2026-Mar']['gr'], 0.01);
        $this->assertSame('Salaries', $by['Staff']['children'][0]['label']);

        $q = $this->report(['report_type' => 'trend', 'period' => 'quarterly'])['result'];
        $this->assertSame(['2026-Q1'], $q['periods']);
    }

    public function test_min_avg_max_report_and_outlier_detection(): void
    {
        $this->seedBooks();
        $row = collect($this->report(['report_type' => 'min_avg_max'])['result'])->firstWhere('item', 'Salaries');
        $this->assertSame(3, $row['months_count']);
        $this->assertEqualsWithDelta(2000.0, $row['min'], 0.01);
        $this->assertEqualsWithDelta(2500.0, $row['avg'], 0.01);
        $this->assertEqualsWithDelta(3500.0, $row['max'], 0.01);
        $this->assertEqualsWithDelta(866.03, $row['std_dev'], 0.01);
        $this->assertSame(0, $row['outlier_count']);

        foreach (range(1, 7) as $m) {
            $this->expense(sprintf('2025-%02d-10', $m), 'Misc', 'Tea', 100);
        }
        $this->expense('2025-08-10', 'Misc', 'Tea', 1000);
        $tea = collect($this->report(['report_type' => 'min_avg_max', 'date_from' => '2025-01-01', 'date_to' => '2025-12-31'])['result'])->firstWhere('item', 'Tea');
        $this->assertSame(1, $tea['outlier_count']);
        $this->assertSame('2025-08', $tea['outlier_months'][0]['month']);
    }

    public function test_period_comparison_report(): void
    {
        $this->seedBooks();
        $r = $this->report(['report_type' => 'period_comparison', 'dimension' => 'category',
            'date_from' => '2026-01-01', 'date_to' => '2026-02-28', 'compare_from' => '2026-03-01', 'compare_to' => '2026-03-31'])['result'];
        $by = collect($r['rows'])->keyBy('label');
        $this->assertEqualsWithDelta(4000.0, $by['Staff']['period1'], 0.01);
        $this->assertEqualsWithDelta(3500.0, $by['Staff']['period2'], 0.01);
        $this->assertEqualsWithDelta(-12.5, $by['Staff']['change'], 0.01);
        $this->assertEqualsWithDelta(-50.0, $by['Premises']['change'], 0.01);
        $this->assertSame(['Staff', 'Premises'], array_column($r['rows'], 'label'));
    }

    public function test_reports_refuse_an_unknown_type_and_missing_dates(): void
    {
        $this->postJson($this->url('reports.run'), ['report_type' => 'banana', 'date_from' => '2026-01-01', 'date_to' => '2026-03-31'])->assertStatus(422);
        $this->postJson($this->url('reports.run'), ['report_type' => 'trend'])->assertStatus(422);
    }

    public function test_reports_never_include_another_companys_expenses(): void
    {
        $this->seedBooks();
        $other = new PlanScenario();
        $this->expense('2026-03-10', 'Intruder', 'Secret', 999999, null, $other->companyId);
        $cats = array_column($this->report(['report_type' => 'category_breakdown'])['result'], 'category');
        $this->assertNotContains('Intruder', $cats);
    }

    // ── Break-even ────────────────────────────────────────────────

    private function breakeven(string $from = '2026-01-01', string $to = '2026-03-31'): array
    {
        return $this->postJson($this->url('breakeven.calculate'), ['date_from' => $from, 'date_to' => $to])->assertOk()->json();
    }

    public function test_breakeven_splits_fixed_from_variable_by_correlation_and_works_out_the_numbers(): void
    {
        // Commission follows revenue (100, 200, 300 against 1,000, 2,000, 3,000) → variable.
        // Rent never moves → fixed.
        foreach ([['2026-01-10', 100, 1000], ['2026-02-10', 200, 2000], ['2026-03-10', 300, 3000]] as [$d, $com, $rev]) {
            $this->expense($d, 'Sales', 'Commission', $com);
            $this->expense($d, 'Premises', 'Rent', 500);
            $this->revenue($d, $rev);
        }
        $r  = $this->breakeven();
        $by = collect($r['items'])->keyBy('item');
        $this->assertSame('variable', $by['Commission']['nature']);
        $this->assertEqualsWithDelta(1.0, $by['Commission']['correlation'], 0.001);
        $this->assertSame('fixed', $by['Rent']['nature']);
        $this->assertNull($by['Rent']['correlation']);

        $this->assertEqualsWithDelta(1500.0, $r['fixed_total'], 0.01);
        $this->assertEqualsWithDelta(600.0, $r['variable_total'], 0.01);
        $this->assertEqualsWithDelta(6000.0, $r['total_revenue'], 0.01);
        $this->assertEqualsWithDelta(90.0, $r['cm_ratio'], 0.01, '(6,000 - 600) / 6,000');
        $this->assertEqualsWithDelta(1666.67, $r['breakeven_revenue'], 0.01, '1,500 / 0.9');
        $this->assertEqualsWithDelta(27.8, $r['breakeven_pct'], 0.05);
        $this->assertEqualsWithDelta(4333.33, $r['safety_margin'], 0.01);
        $this->assertEqualsWithDelta(72.2, $r['safety_margin_pct'], 0.05);
    }

    public function test_breakeven_with_no_sales_has_no_ratios_and_everything_is_fixed(): void
    {
        $this->expense('2026-01-10', 'Staff', 'Salaries', 100);
        $r = $this->breakeven();
        $this->assertNull($r['cm_ratio']);
        $this->assertNull($r['breakeven_revenue']);
        $this->assertNull($r['safety_margin']);
        $this->assertEqualsWithDelta(100.0, $r['fixed_total'], 0.01);
    }

    public function test_breakeven_needs_dates(): void
    {
        $this->postJson($this->url('breakeven.calculate'), [])->assertStatus(422);
    }

    // ── Notes ─────────────────────────────────────────────────────

    private function note(string $t = 'A note'): array
    {
        return ['date_from' => '2026-01-01', 'date_to' => '2026-03-31', 'note' => $t];
    }

    public function test_notes_are_saved_listed_cleaned_and_kept_per_period(): void
    {
        $this->postJson($this->url('store-note'), $this->note('<b>One</b><script>alert(1)</script>'))->assertOk();
        $this->postJson($this->url('store-note'), $this->note('Two'))->assertOk();
        $notes = $this->getJson($this->url('get-notes', ['date_from' => '2026-01-01', 'date_to' => '2026-03-31']))->json('notes');
        $this->assertCount(2, $notes, 'each note is kept (they are not replaced)');
        $this->assertStringNotContainsString('script', strtolower(json_encode($notes)));
        $this->assertSame(User::find($this->scn->userId)->name, $notes[0]['author']);

        $this->assertCount(0, $this->getJson($this->url('get-notes', ['date_from' => '2026-02-01', 'date_to' => '2026-03-31']))->json('notes'));
        $this->postJson($this->url('store-note'), $this->note(''))->assertStatus(422);
    }

    public function test_only_the_author_can_change_or_delete_a_note(): void
    {
        $this->postJson($this->url('store-note'), $this->note('Mine'));
        $id = DB::table('expense_dashboard_notes')->where('company_id', $this->scn->companyId)->value('id');
        $this->putJson($this->url('update-note', [$id]), ['note' => 'Edited'])->assertOk();
        $this->assertSame('Edited', DB::table('expense_dashboard_notes')->where('id', $id)->value('note'));

        $colleague = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'manager', 'is_active' => 1, 'name' => 'Colleague',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($colleague));
        $this->putJson($this->url('update-note', [$id]), ['note' => 'Hijacked']);
        $this->deleteJson($this->url('destroy-note', [$id]));
        $this->assertSame('Edited', DB::table('expense_dashboard_notes')->where('id', $id)->value('note'));

        $this->actingAs(User::find($this->scn->userId));
        $this->deleteJson($this->url('destroy-note', [$id]))->assertOk();
        $this->assertFalse(DB::table('expense_dashboard_notes')->where('id', $id)->exists());
    }

    // ── Edit data ─────────────────────────────────────────────────

    public function test_edit_data_lists_expenses_in_the_chosen_dates_for_this_company_only(): void
    {
        $other = new PlanScenario();
        $this->expense('2026-03-10', 'Staff', 'In', 1);
        $this->expense('2025-03-10', 'Staff', 'Old', 1);
        $this->expense('2026-03-10', 'Staff', 'Theirs', 1, null, $other->companyId);
        $p = $this->withoutVite()->get($this->url('edit-data', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31']))->assertOk()->viewData('page')['props'];
        $this->assertSame(1, $p['totalCount']);
        $this->assertSame('In', $p['rows']['data'][0]['expense_name']);
    }

    public function test_an_expense_can_be_changed_but_wrong_values_are_refused(): void
    {
        $id = $this->expense('2026-03-10', 'Staff', 'Salaries', 100);
        $this->patchJson($this->url('edit-data.update', [$id]), ['expense_amount' => 250.5, 'expense_name' => 'Wages'])->assertOk()->assertJson(['success' => true]);
        $row = DB::table('expense_data')->where('id', $id)->first();
        $this->assertEqualsWithDelta(250.5, (float) $row->expense_amount, 0.001);
        $this->assertSame('Wages', $row->expense_name);

        $this->patchJson($this->url('edit-data.update', [$id]), ['expense_amount' => 'abc'])->assertStatus(422);
        $this->patchJson($this->url('edit-data.update', [$id]), ['date' => 'not-a-date'])->assertStatus(422);
        $this->patchJson($this->url('edit-data.update', [$id]), ['company_id' => 99])->assertStatus(422);
        $this->assertEqualsWithDelta(250.5, (float) DB::table('expense_data')->where('id', $id)->value('expense_amount'), 0.001);
    }

    public function test_another_companys_expense_cannot_be_changed_through_your_address(): void
    {
        $other  = new PlanScenario();
        $theirs = $this->expense('2026-03-10', 'Staff', 'Theirs', 5, null, $other->companyId);
        $this->patchJson($this->url('edit-data.update', [$theirs]), ['expense_name' => 'Hacked'])->assertNotFound();
        $this->assertSame('Theirs', DB::table('expense_data')->where('id', $theirs)->value('expense_name'));
    }

    // ── Isolation and permissions ─────────────────────────────────

    public function test_another_companys_user_is_refused_everywhere_in_this_module(): void
    {
        $id    = $this->expense('2026-03-10', 'Staff', 'Salaries', 1);
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));
        foreach (['index', 'dashboard', 'reports', 'breakeven', 'edit-data', 'template'] as $name) {
            $this->get($this->url($name))->assertForbidden();
        }
        $this->getJson($this->url('dashboard-data'))->assertForbidden();
        $this->postJson($this->url('breakeven.calculate'), ['date_from' => '2026-01-01', 'date_to' => '2026-12-31'])->assertForbidden();
        $this->patchJson($this->url('edit-data.update', [$id]), ['expense_name' => 'X'])->assertForbidden();
    }

    public function test_a_viewer_can_look_but_not_change_and_a_switched_off_module_is_closed(): void
    {
        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = $this->expense('2026-03-10', 'Staff', 'Salaries', 1);
        $this->actingAs(User::find($viewer));
        $this->getJson($this->url('dashboard-data', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31']))->assertOk();
        $this->patchJson($this->url('edit-data.update', [$id]), ['expense_name' => 'X'])->assertForbidden();

        $this->actingAs(User::find($this->scn->userId));
        DB::table('companies')->where('id', $this->scn->companyId)->update(['enabled_modules' => json_encode(['kpis'])]);
        $this->get($this->url('index'))->assertForbidden();
    }
}
