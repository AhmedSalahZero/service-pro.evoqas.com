<?php

namespace Tests\Zavero\Phase5;

// ══════════════════════════════════════════════════════════════════
//  ContractReportTypesTest  (the seven report types of the Contracts module)
//
//  A small hand-checkable set of contracts in 2026:
////    Alpha Audit Sara retainer 2026-01-10  100
//    Beta  Audit Omar project  2026-02-10  300
//    Alpha Tax   Omar retainer 2026-02-20  200
//    Beta  Tax   Sara project  2026-04-05  400
//  plus earlier years, and two small 2026 rows (Zed 50, Eve 25 in April,
//  no category or rep) that only the trend and customer-nature reports see.
//
//  Checked: ranking, customer nature, period comparison, trend (month,
//  quarter, half-year, year), two-factors trend, the Excel export, the
//  export refusing an unknown report type or another company, and the
//  takeaway pop-up refusing a field name that is not a real column.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class ContractReportTypesTest extends ZaveroTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail($this->scn->userId));
        $this->seedData();
    }

    private function url(string $name, array $extra = []): string
    {
        return route("company.contracts.$name", array_merge([$this->scn->companyId], $extra));
    }

    private function add(array $o, ?int $company = null): void
    {
        static $upload = [];
        $company ??= $this->scn->companyId;
        $upload[$company] ??= DB::table('contract_uploads')->insertGetId([
            'company_id' => $company, 'uploaded_by' => $this->scn->userId, 'original_filename' => 'x.xlsx', 'stored_filename' => 'contract-uploads/x.xlsx',
            'period_from' => '2020-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD', 'row_count' => 0, 'status' => 'done',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('contract_data')->insert($o + [
            'company_id' => $company, 'upload_id' => $upload[$company], 'customer_name' => 'Alpha', 'contract_start_date' => '2026-03-10',
            'value' => 1, 'value_main_currency' => 1, 'contract_status' => 'active', 'renewal_flag' => 0, 'service_category' => 'Audit',
            'sales_rep' => 'Sara', 'contract_nature' => 'retainer', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function seedData(): void
    {
        $this->add(['customer_name' => 'Alpha', 'service_category' => 'Audit', 'sales_rep' => 'Sara', 'contract_nature' => 'retainer', 'contract_start_date' => '2026-01-10', 'value_main_currency' => 100, 'value' => 100]);
        $this->add(['customer_name' => 'Beta', 'service_category' => 'Audit', 'sales_rep' => 'Omar', 'contract_nature' => 'job_order', 'contract_start_date' => '2026-02-10', 'value_main_currency' => 300, 'value' => 300]);
        $this->add(['customer_name' => 'Alpha', 'service_category' => 'Tax', 'sales_rep' => 'Omar', 'contract_nature' => 'retainer', 'contract_start_date' => '2026-02-20', 'value_main_currency' => 200, 'value' => 200]);
        $this->add(['customer_name' => 'Beta', 'service_category' => 'Tax', 'sales_rep' => 'Sara', 'contract_nature' => 'job_order', 'contract_start_date' => '2026-04-05', 'value_main_currency' => 400, 'value' => 400]);

        // earlier years (and Zed/Eve inside 2026), for the customer-nature report
        $this->add(['customer_name' => 'Alpha', 'sales_rep' => null, 'service_category' => null, 'contract_nature' => null, 'contract_start_date' => '2025-06-01', 'value_main_currency' => 10, 'value' => 10]);
        $this->add(['customer_name' => 'Gamma', 'sales_rep' => null, 'service_category' => null, 'contract_nature' => null, 'contract_start_date' => '2025-06-01', 'value_main_currency' => 10, 'value' => 10]);
        $this->add(['customer_name' => 'Delta', 'sales_rep' => null, 'service_category' => null, 'contract_nature' => null, 'contract_start_date' => '2024-06-01', 'value_main_currency' => 10, 'value' => 10]);
        $this->add(['customer_name' => 'Zed', 'sales_rep' => null, 'service_category' => null, 'contract_nature' => null, 'contract_start_date' => '2024-06-01', 'value_main_currency' => 10, 'value' => 10]);
        $this->add(['customer_name' => 'Zed', 'sales_rep' => null, 'service_category' => null, 'contract_nature' => null, 'contract_start_date' => '2025-06-01', 'value_main_currency' => 10, 'value' => 10]);
        $this->add(['customer_name' => 'Zed', 'sales_rep' => null, 'service_category' => null, 'contract_nature' => null, 'contract_start_date' => '2026-04-20', 'value_main_currency' => 50, 'value' => 50]);
        $this->add(['customer_name' => 'Eve', 'sales_rep' => null, 'service_category' => null, 'contract_nature' => null, 'contract_start_date' => '2024-06-01', 'value_main_currency' => 10, 'value' => 10]);
        $this->add(['customer_name' => 'Eve', 'sales_rep' => null, 'service_category' => null, 'contract_nature' => null, 'contract_start_date' => '2026-04-20', 'value_main_currency' => 25, 'value' => 25]);
    }

    private function report(array $o): array
    {
        return $this->postJson($this->url('store-report'), $o + ['date_from' => '2026-01-01', 'date_to' => '2026-12-31'])->assertOk()->json();
    }

    private function row(array $rows, string $label): array
    {
        $hit = collect($rows)->firstWhere('label', $label);
        $this->assertNotNull($hit, "row $label is missing");

        return $hit;
    }

    // ── Ranking ──────────────────────────────────────────────────────

    public function test_ranking_orders_each_sales_rep_within_every_service_category(): void
    {
        $r = $this->report(['report_type' => 'ranking', 'metric' => 'value_main_currency']);

        $this->assertSame('ranking', $r['type']);
        $this->assertSame(2, $r['num_ranks']);

        $omar = collect($r['rows'])->firstWhere('branch', 'Omar');
        $sara = collect($r['rows'])->firstWhere('branch', 'Sara');

        // Audit: Omar 300 beats Sara 100.  Tax: Sara 400 beats Omar 200.
        $this->assertSame(1, $omar['ranks'][1]['count']);
        $this->assertSame('Audit', $omar['ranks'][1]['products'][0]['product']);
        $this->assertEqualsWithDelta(300.0, $omar['ranks'][1]['total'], 0.01);
        $this->assertSame('Tax', $omar['ranks'][2]['products'][0]['product']);
        $this->assertEqualsWithDelta(200.0, $omar['ranks'][2]['total'], 0.01);
        $this->assertSame('Tax', $sara['ranks'][1]['products'][0]['product']);
        $this->assertEqualsWithDelta(400.0, $sara['ranks'][1]['total'], 0.01);
        $this->assertSame('Audit', $sara['ranks'][2]['products'][0]['product']);
        $this->assertEqualsWithDelta(100.0, $sara['ranks'][2]['total'], 0.01);
    }

    public function test_ranking_ignores_other_companies_and_dates_outside_the_range(): void
    {
        $other = new PlanScenario();
        $this->add(['sales_rep' => 'Intruder', 'contract_start_date' => '2026-03-01', 'value_main_currency' => 99999], $other->companyId);
        $this->add(['sales_rep' => 'LateOne', 'contract_start_date' => '2027-03-01', 'value_main_currency' => 99999]);

        $r = $this->report(['report_type' => 'ranking', 'metric' => 'value_main_currency']);

        $this->assertSame(2, $r['num_ranks']);
        $this->assertNull(collect($r['rows'])->firstWhere('branch', 'Intruder'));
        $this->assertNull(collect($r['rows'])->firstWhere('branch', 'LateOne'));
    }

    // ── Customer nature ──────────────────────────────────────────────

    public function test_customer_nature_sorts_customers_into_buckets_by_their_history(): void
    {
        $r = $this->report(['report_type' => 'customer_nature', 'metric' => 'value_main_currency']);

        $this->assertSame('customer_nature', $r['type']);
        $this->assertSame(2026, (int) $r['year']);
        $this->assertEqualsWithDelta(1075.0, $r['grand_total'], 0.01);

        $cat = fn (string $k) => collect($r['categories'])->firstWhere('label', $k);

        // Beta  only 2026                         -> new
        // Alpha 2025 and 2026                     -> repeating
        // Zed   2024, 2025 and 2026               -> active
        // Gamma 2025 only                         -> stop
        // Delta 2024 only                         -> dead
        // Eve   2024 and 2026, nothing in 2025    -> stop reactivated
        $this->assertSame(['Beta'], collect($cat('new')['customers'])->pluck('name')->all());
        $this->assertSame(['Alpha'], collect($cat('repeating')['customers'])->pluck('name')->all());
        $this->assertSame(['Zed'], collect($cat('active')['customers'])->pluck('name')->all());
        $this->assertSame(['Gamma'], collect($cat('stop')['customers'])->pluck('name')->all());
        $this->assertSame(['Delta'], collect($cat('dead')['customers'])->pluck('name')->all());
        $this->assertSame(['Eve'], collect($cat('stop_reactivated')['customers'])->pluck('name')->all());

        // values count only inside the chosen range
        $this->assertEqualsWithDelta(700.0, $cat('new')['total_sales'], 0.01);
        $this->assertEqualsWithDelta(300.0, $cat('repeating')['total_sales'], 0.01);
        $this->assertEqualsWithDelta(50.0, $cat('active')['total_sales'], 0.01);
        $this->assertEqualsWithDelta(0.0, $cat('stop')['total_sales'], 0.01);
        $this->assertEqualsWithDelta(25.0, $cat('stop_reactivated')['total_sales'], 0.01);
        $this->assertEqualsWithDelta(65.12, $cat('new')['customers'][0]['percentage'], 0.01);
    }

    public function test_customer_nature_judges_by_the_year_of_the_end_date(): void
    {
        // looking from 2025: Alpha and Gamma first appear in 2025 and Zed is
        // in 2024 too, so Alpha and Gamma are new
        $r = $this->report(['report_type' => 'customer_nature', 'metric' => 'value_main_currency', 'date_from' => '2025-01-01', 'date_to' => '2025-12-31']);

        $this->assertSame(2025, (int) $r['year']);
        $new = collect(collect($r['categories'])->firstWhere('label', 'new')['customers'])->pluck('name')->sort()->values()->all();
        $this->assertSame(['Alpha', 'Gamma'], $new);
    }

    // ── Period comparison ────────────────────────────────────────────

    public function test_period_comparison_puts_two_ranges_side_by_side_with_the_change(): void
    {
        $r = $this->report([
            'report_type' => 'period_comparison', 'dimension1' => 'service_category', 'metric' => 'value_main_currency',
            'date_from' => '2026-01-01', 'date_to' => '2026-03-31', 'compare_from' => '2026-04-01', 'compare_to' => '2026-06-30',
        ]);

        $this->assertSame('period_comparison', $r['type']);
        $a = $this->row($r['rows'], 'Audit');
        $b = $this->row($r['rows'], 'Tax');

        $this->assertEqualsWithDelta(400.0, $a['period1'], 0.01);
        $this->assertEqualsWithDelta(0.0, $a['period2'], 0.01);
        $this->assertEqualsWithDelta(-100.0, $a['change'], 0.01);
        $this->assertEqualsWithDelta(200.0, $b['period1'], 0.01);
        $this->assertEqualsWithDelta(400.0, $b['period2'], 0.01);
        $this->assertEqualsWithDelta(100.0, $b['change'], 0.01);
    }

    public function test_period_comparison_with_an_empty_first_period_has_no_percentage(): void
    {
        $r = $this->report([
            'report_type' => 'period_comparison', 'dimension1' => 'service_category', 'metric' => 'value_main_currency',
            'date_from' => '2026-05-01', 'date_to' => '2026-06-30', 'compare_from' => '2026-01-01', 'compare_to' => '2026-03-31',
        ]);

        foreach ($r['rows'] as $row) {
            $this->assertEqualsWithDelta(0.0, $row['period1'], 0.01);
            $this->assertNull($row['change'], 'cannot divide by an empty first period');
        }
    }

    // ── Trend ────────────────────────────────────────────────────────

    public function test_trend_by_month_quarter_half_year_and_year(): void
    {
        $m = $this->report(['report_type' => 'trend', 'metric' => 'value_main_currency', 'period' => 'monthly']);
        $this->assertSame(['2026-Jan', '2026-Feb', '2026-Apr'], collect($m['rows'])->pluck('period')->all());
        $this->assertEqualsWithDelta(100.0, $m['rows'][0]['value'], 0.01);
        $this->assertEqualsWithDelta(500.0, $m['rows'][1]['value'], 0.01);
        $this->assertEqualsWithDelta(475.0, $m['rows'][2]['value'], 0.01); // 400 + Zed 50 + Eve 25

        $q = $this->report(['report_type' => 'trend', 'metric' => 'value_main_currency', 'period' => 'quarterly']);
        $this->assertSame(['2026-Q1', '2026-Q2'], collect($q['rows'])->pluck('period')->all());
        $this->assertEqualsWithDelta(600.0, $q['rows'][0]['value'], 0.01);
        $this->assertEqualsWithDelta(475.0, $q['rows'][1]['value'], 0.01);

        $h = $this->report(['report_type' => 'trend', 'metric' => 'value_main_currency', 'period' => 'semi_annually']);
        $this->assertSame(['2026-H1'], collect($h['rows'])->pluck('period')->all());
        $this->assertEqualsWithDelta(1075.0, $h['rows'][0]['value'], 0.01);

        $y = $this->report(['report_type' => 'trend', 'metric' => 'value_main_currency', 'period' => 'annually']);
        $this->assertSame(['2026'], collect($y['rows'])->pluck('period')->map(fn ($p) => (string) $p)->all());
        $this->assertEqualsWithDelta(1075.0, $y['rows'][0]['value'], 0.01);
    }

    public function test_trend_with_no_data_in_the_range_is_an_empty_list(): void
    {
        $r = $this->report(['report_type' => 'trend', 'metric' => 'value_main_currency', 'date_from' => '2030-01-01', 'date_to' => '2030-12-31']);

        $this->assertSame([], $r['rows']);
    }

    public function test_a_bad_period_is_refused(): void
    {
        $this->postJson($this->url('store-report'), [
            'report_type' => 'trend', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'period' => 'weekly',
        ])->assertStatus(422);
    }

    // ── Two-factors trend ────────────────────────────────────────────

    public function test_two_factors_trend_gives_parent_and_child_rows_per_period(): void
    {
        $r = $this->report(['report_type' => 'two_factors_trend', 'dimension1' => 'service_category', 'dimension2' => 'contract_nature', 'metric' => 'value_main_currency', 'period' => 'monthly']);

        $this->assertSame('two_factors_trend', $r['type']);
        $this->assertSame(['2026-Jan', '2026-Feb', '2026-Apr'], collect($r['periods'])->values()->all());

        $p = $this->row($r['rows'], 'Audit');
        $this->assertEqualsWithDelta(400, $p['total'], 0.01);
        $this->assertEqualsWithDelta(100, $p['cells']['2026-Jan']['value'], 0.01);
        $this->assertEqualsWithDelta(300, $p['cells']['2026-Feb']['value'], 0.01);
        $this->assertEqualsWithDelta(0, $p['cells']['2026-Apr']['value'], 0.01);

        $child = $this->row($p['children'], 'job_order');
        $this->assertEqualsWithDelta(300, $child['total'], 0.01);
        $this->assertEqualsWithDelta(300, $child['cells']['2026-Feb']['value'], 0.01);
        // the children add up to their parent
        $this->assertEqualsWithDelta($p['total'], collect($p['children'])->sum('total'), 0.01);
    }

    // ── Excel export ─────────────────────────────────────────────────

    private function workbook(array $q)
    {
        $res = $this->get($this->url('export-report', $q + ['date_from' => '2026-01-01', 'date_to' => '2026-12-31']));
        $res->assertOk();
        $this->assertStringContainsString('spreadsheet', strtolower((string) $res->headers->get('content-type')));
        $this->assertStringContainsString('attachment', (string) $res->headers->get('content-disposition'));

        $path = tempnam(sys_get_temp_dir(), 'zrep') . '.xlsx';
        file_put_contents($path, $res->streamedContent());
        try {
            return IOFactory::load($path);
        } finally {
            @unlink($path);
        }
    }

    public function test_the_trend_export_holds_the_same_numbers_as_the_report(): void
    {
        $sheet = $this->workbook(['report_type' => 'trend', 'metric' => 'value_main_currency', 'period' => 'monthly'])->getActiveSheet();
        $name  = DB::table('companies')->where('id', $this->scn->companyId)->value('name');

        $this->assertStringContainsString($name, (string) $sheet->getCell('A1')->getValue());
        $this->assertStringContainsString('2026-01-01 to 2026-12-31', (string) $sheet->getCell('A2')->getValue());
        $this->assertSame('Period', $sheet->getCell('A4')->getValue());
        $this->assertSame('2026-Jan', $sheet->getCell('A5')->getValue());
        $this->assertEqualsWithDelta(100.0, (float) $sheet->getCell('B5')->getValue(), 0.01);
        $this->assertEqualsWithDelta(500.0, (float) $sheet->getCell('B6')->getValue(), 0.01);
        $this->assertSame('Total', $sheet->getCell('A8')->getValue());
        $this->assertEqualsWithDelta(1075.0, (float) $sheet->getCell('B8')->getValue(), 0.01);
    }

    public function test_the_period_comparison_export_shows_both_periods_and_the_change(): void
    {
        $sheet = $this->workbook([
            'report_type' => 'period_comparison', 'dimension1' => 'service_category', 'metric' => 'value_main_currency',
            'date_from' => '2026-01-01', 'date_to' => '2026-03-31', 'compare_from' => '2026-04-01', 'compare_to' => '2026-06-30',
        ])->getActiveSheet();

        $this->assertSame('Label', $sheet->getCell('A4')->getValue());
        $this->assertStringContainsString('2026-04-01', (string) $sheet->getCell('C4')->getValue());
        $labels = [$sheet->getCell('A5')->getValue(), $sheet->getCell('A6')->getValue()];
        $this->assertEqualsCanonicalizing(['Audit', 'Tax'], $labels);
        $this->assertEqualsCanonicalizing(['-100%', '100%'], [$sheet->getCell('D5')->getValue(), $sheet->getCell('D6')->getValue()]);
    }

    public function test_the_customer_nature_export_has_a_summary_and_one_sheet_per_filled_bucket(): void
    {
        $book = $this->workbook(['report_type' => 'customer_nature', 'metric' => 'value_main_currency']);

        $summary = $book->getSheet(0);
        $this->assertSame('Customer Category', $summary->getCell('A4')->getValue());
        $this->assertSame('New Customers', $summary->getCell('A5')->getValue());
        $this->assertEquals(1, $summary->getCell('B5')->getValue());
        $this->assertEqualsWithDelta(700.0, (float) $summary->getCell('C5')->getValue(), 0.01);

        foreach (['New Customers', 'Repeating', 'Stop', 'Dead'] as $t) {
            $this->assertContains($t, $book->getSheetNames());
        }
        $new = $book->getSheetByName('New Customers');
        $this->assertSame('Beta', $new->getCell('A2')->getValue());
        $this->assertEqualsWithDelta(700.0, (float) $new->getCell('B2')->getValue(), 0.01);
    }

    public function test_the_ranking_and_two_factor_exports_open_and_contain_data(): void
    {
        $rank = $this->workbook(['report_type' => 'ranking', 'metric' => 'value_main_currency'])->getActiveSheet();
        $this->assertSame('Rank 1', $rank->getCell('B5')->getValue());

        $two = $this->workbook(['report_type' => 'two_factors_trend', 'dimension1' => 'service_category', 'dimension2' => 'contract_nature', 'metric' => 'value_main_currency', 'period' => 'monthly'])->getActiveSheet();
        $this->assertSame('Total', $two->getCell('E4')->getValue());
        $this->assertSame('Audit', $two->getCell('A5')->getValue());
    }

    public function test_the_export_refuses_an_unknown_report_type(): void
    {
        $this->getJson($this->url('export-report', ['report_type' => 'banana', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31']))
            ->assertStatus(422)->assertJsonValidationErrors('report_type');
    }

    public function test_another_companys_user_cannot_export_or_run_reports_here(): void
    {
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->get($this->url('export-report', ['report_type' => 'trend', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31']))->assertForbidden();
        $this->postJson($this->url('store-report'), ['report_type' => 'trend', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31'])->assertForbidden();
    }

    // ── Takeaway pop-up (the field name goes into the database query) ─

    public function test_takeaway_refuses_a_field_that_is_not_a_known_column(): void
    {
        foreach (['password', 'id` FROM users; --', 'nonsense'] as $bad) {
            $this->getJson($this->url('takeaway', ['field' => $bad, 'date_from' => '2026-01-01', 'date_to' => '2026-12-31']))
                ->assertStatus(422)->assertJsonValidationErrors('field');
        }
    }

    public function test_takeaway_ranks_a_real_field_and_drills_into_one_value(): void
    {
        $r = $this->getJson($this->url('takeaway', ['field' => 'customer_name', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31']))
            ->assertOk()->json();

        // Beta 700, Alpha 300, Zed 50, Eve 25 (of 1,075)
        $this->assertSame('Beta', $r['ranking'][0]['label']);
        $this->assertEqualsWithDelta(700.0, $r['ranking'][0]['value'], 0.01);
        $this->assertEqualsWithDelta(65.1, $r['ranking'][0]['pct'], 0.1);

        $drill = $this->getJson($this->url('takeaway', ['field' => 'customer_name', 'selected_value' => 'Alpha', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31']))
            ->assertOk()->json();
        $this->assertSame('300', (string) collect($drill['stats'])->firstWhere('label', 'Total Contract Value')['value']);
    }
}
