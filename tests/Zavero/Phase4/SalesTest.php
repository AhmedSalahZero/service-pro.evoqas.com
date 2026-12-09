<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  SalesTest  (Sales Analysis module)
//
//  Same shape as the Contracts tests, for sales lines:
//    - field mapping and the template
//    - uploading an Excel file (what is stored, bad input, and the rule that
//      a new upload for an overlapping period REPLACES the old one so totals
//      are never counted twice)
//    - dashboard figures worked out by hand from known sales
//    - notes, Edit Data and reports
//    - one company never sees or changes another company's sales
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\MakesWorkbooks;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class SalesTest extends ZaveroTestCase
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
        $this->cleanWorkbooks(['sales-uploads']);
        parent::tearDown();
    }

    private function url(string $name, array $extra = []): string
    {
        return route("company.sales.$name", array_merge([$this->scn->companyId], $extra));
    }

    private function upload(int $company, string $from = '2026-01-01', string $to = '2026-12-31'): int
    {
        return DB::table('sales_uploads')->insertGetId([
            'company_id' => $company, 'file_path' => 'sales-uploads/x.xlsx', 'stored_filename' => 'sales-uploads/x.xlsx',
            'original_filename' => 'x.xlsx', 'period_from' => $from, 'period_to' => $to, 'date_format' => 'YYYY-MM-DD',
            'status' => 'completed', 'row_count' => 0, 'uploaded_by' => $this->scn->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function sale(array $o = [], ?int $company = null): int
    {
        $company ??= $this->scn->companyId;
        static $upload = [];
        $upload[$company] ??= $this->upload($company);

        return DB::table('sales_data')->insertGetId($o + [
            'company_id' => $company, 'upload_id' => $upload[$company], 'date' => '2026-03-10', 'document_number' => 'INV-' . uniqid(),
            'customer_name' => 'Alpha', 'branch' => 'Cairo', 'service_category' => 'Audit', 'net_sales_value' => 1000,
            'sales_value' => 1000, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function figures(string $from, string $to): array
    {
        return $this->getJson($this->url('data', ['date_from' => $from, 'date_to' => $to]))->assertOk()->json();
    }

    // ── Field mapping ─────────────────────────────────────────────

    public function test_field_mapping_offers_all_24_fields_switched_on_at_first(): void
    {
        $page = $this->withoutVite()->get($this->url('field-mapping'))->assertOk()->viewData('page')['props'];
        $this->assertCount(24, $page['fields']);
        $this->assertSame([], array_values(array_filter($page['fields'], fn ($f) => ! $f['is_active'])));
    }

    public function test_the_mapping_is_saved_remembered_and_never_duplicated(): void
    {
        $this->post($this->url('save-field-mapping'), ['fields' => [['key' => 'brand', 'active' => false]]])->assertRedirect();
        $this->post($this->url('save-field-mapping'), ['fields' => [['key' => 'brand', 'active' => false], ['key' => 'zone', 'active' => false]]]);

        $by = collect($this->withoutVite()->get($this->url('field-mapping'))->viewData('page')['props']['fields'])->keyBy('key');
        $this->assertFalse($by['brand']['is_active']);
        $this->assertFalse($by['zone']['is_active']);
        $this->assertTrue($by['branch']['is_active']);
        $this->assertSame(1, DB::table('sales_field_mappings')->where('company_id', $this->scn->companyId)->where('field_key', 'brand')->count());
    }

    public function test_the_mapping_needs_a_list_and_stays_inside_the_company(): void
    {
        $this->postJson($this->url('save-field-mapping'), [])->assertStatus(422);
        $other = new PlanScenario();
        $this->post($this->url('save-field-mapping'), ['fields' => [['key' => 'brand', 'active' => false]]]);
        $this->assertSame(0, DB::table('sales_field_mappings')->where('company_id', $other->companyId)->count());
    }

    public function test_the_template_has_only_the_switched_on_columns(): void
    {
        $this->post($this->url('save-field-mapping'), ['fields' => [
            ['key' => 'date', 'active' => true], ['key' => 'customer_name', 'active' => true], ['key' => 'net_sales_value', 'active' => true], ['key' => 'brand', 'active' => false],
        ]]);
        $res = $this->get($this->url('template'))->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($res->baseResponse->getFile()->getPathname())->getActiveSheet();
        $headers = array_values(array_filter($sheet->toArray()[0]));
        $this->assertContains('Net Sales Value', $headers);
        $this->assertNotContains('Brand', $headers);
    }

    // ── Upload ────────────────────────────────────────────────────

    private function headers(): array
    {
        return ['Date', 'Document Number', 'Customer Name', 'Branch', 'Service Category', 'Quantity', 'Price Per Unit', 'Sales Value', 'Cash Discount', 'Net Sales Value'];
    }

    private function rows(): array
    {
        return [
            ['2026-02-01', 'INV-1', 'Alpha', 'Cairo', 'Audit', 2, 500, '1,000', 50, '950'],
            ['2026-02-15', 'INV-2', 'Beta', 'Giza', 'Tax', 1, 300, 300, null, 300],
        ];
    }

    private function send(array $over = [], ?array $rows = null, ?array $headers = null)
    {
        return $this->post($this->url('upload'), $over + [
            'file' => $this->workbook($headers ?? $this->headers(), $rows ?? $this->rows(), 'sales.xlsx'),
            'period_from' => '2026-02-01', 'period_to' => '2026-02-28', 'date_format' => 'YYYY-MM-DD',
        ]);
    }

    public function test_a_good_file_is_imported_and_marked_completed(): void
    {
        $this->send()->assertRedirect();
        $up = DB::table('sales_uploads')->where('company_id', $this->scn->companyId)->first();
        $this->assertSame('completed', $up->status, (string) $up->error_message);
        $this->assertSame(2, (int) $up->row_count);
        $this->assertSame(2, DB::table('sales_data')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_imported_amounts_and_dates_are_converted(): void
    {
        $this->send();
        $a = DB::table('sales_data')->where('company_id', $this->scn->companyId)->where('document_number', 'INV-1')->first();
        $this->assertSame('2026-02-01', $a->date);
        $this->assertEqualsWithDelta(1000.0, (float) $a->sales_value, 0.001, 'Thousands separators are removed.');
        $this->assertEqualsWithDelta(950.0, (float) $a->net_sales_value, 0.001);
        $this->assertEqualsWithDelta(2.0, (float) $a->quantity, 0.001);
        $this->assertSame('Alpha', $a->customer_name);
        $b = DB::table('sales_data')->where('company_id', $this->scn->companyId)->where('document_number', 'INV-2')->first();
        $this->assertNull($b->cash_discount, 'A blank cell stays empty.');
    }

    public function test_the_chosen_date_format_is_used(): void
    {
        $this->send(['date_format' => 'DD/MM/YYYY'], [['03/04/2026', 'INV-9', 'Zed', 'Cairo', 'Audit', 1, 10, 10, 0, 10]]);
        $this->assertSame('2026-04-03', DB::table('sales_data')->where('company_id', $this->scn->companyId)->value('date'));
    }

    public function test_blank_rows_are_skipped(): void
    {
        $this->send([], [['2026-02-01', 'INV-1', 'Alpha', 'Cairo', 'Audit', 1, 1, 1, 0, 1], [null, null, null, null, null, null, null, null, null, null]]);
        $this->assertSame(1, DB::table('sales_data')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_a_new_upload_for_an_overlapping_period_replaces_the_old_one(): void
    {
        $this->send(['period_from' => '2026-02-01', 'period_to' => '2026-02-28']);
        $this->assertSame(2, DB::table('sales_data')->where('company_id', $this->scn->companyId)->count());

        // the same February sent again after a correction: totals must not double
        $this->send(['period_from' => '2026-02-15', 'period_to' => '2026-03-15', 'confirm_replace' => 1], [['2026-02-20', 'INV-7', 'Gamma', 'Cairo', 'Audit', 1, 400, 400, 0, 400]]);

        $rows = DB::table('sales_data')->where('company_id', $this->scn->companyId)->get();
        $this->assertCount(1, $rows);
        $this->assertSame('INV-7', $rows[0]->document_number);
        $this->assertSame(1, DB::table('sales_uploads')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_replacing_an_earlier_upload_asks_first_and_changes_nothing_until_confirmed(): void
    {
        $this->send();
        $res = $this->send(['period_from' => '2026-02-15', 'period_to' => '2026-03-15'], [['2026-02-20', 'INV-7', 'Gamma', 'Cairo', 'Audit', 1, 400, 400, 0, 400]]);
        $res->assertRedirect();
        $warn = session('replace_warning');
        $this->assertCount(1, $warn);
        $this->assertSame('2026-02-01', $warn[0]['period_from']);
        $this->assertSame(2, $warn[0]['row_count']);
        $this->assertSame(1, DB::table('sales_uploads')->where('company_id', $this->scn->companyId)->count(), 'the new file was not stored');
        $this->assertSame(2, DB::table('sales_data')->where('company_id', $this->scn->companyId)->count(), 'the old rows are still there');
        $this->withoutVite()->get($this->url('upload-page'))->assertOk();
    }

    public function test_a_failed_earlier_upload_is_replaced_without_asking(): void
    {
        $this->send();
        DB::table('sales_uploads')->where('company_id', $this->scn->companyId)->update(['status' => 'failed']);
        $this->send();
        $this->assertNull(session('replace_warning'));
        $this->assertSame(1, DB::table('sales_uploads')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_a_different_period_needs_no_confirmation(): void
    {
        $this->send();
        $this->send(['period_from' => '2026-04-01', 'period_to' => '2026-04-30']);
        $this->assertNull(session('replace_warning'));
        $this->assertSame(2, DB::table('sales_uploads')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_an_upload_for_a_different_period_keeps_the_old_one(): void
    {
        $this->send(['period_from' => '2026-02-01', 'period_to' => '2026-02-28']);
        $this->send(['period_from' => '2026-03-01', 'period_to' => '2026-03-31'], [['2026-03-05', 'INV-8', 'Gamma', 'Cairo', 'Audit', 1, 10, 10, 0, 10]]);
        $this->assertSame(3, DB::table('sales_data')->where('company_id', $this->scn->companyId)->count());
        $this->assertSame(2, DB::table('sales_uploads')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_an_upload_never_wipes_another_companys_sales(): void
    {
        $other = new PlanScenario();
        $this->sale(['customer_name' => 'Theirs'], $other->companyId);
        $this->send();
        $this->assertSame(1, DB::table('sales_data')->where('company_id', $other->companyId)->count());
    }

    public function test_upload_rules_file_dates_and_format(): void
    {
        $this->postJson($this->url('upload'), ['period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD'])->assertStatus(422)->assertJsonValidationErrors('file');
        $txt = \Illuminate\Http\UploadedFile::fake()->createWithContent('sales.txt', 'a,b');
        $this->postJson($this->url('upload'), ['file' => $txt, 'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD'])->assertStatus(422);
        $this->send(['period_from' => '2026-06-01', 'period_to' => '2026-01-01'])->assertSessionHasErrors('period_to');
        $this->send(['date_format' => 'banana'])->assertSessionHasErrors('date_format');
        $this->assertSame(0, DB::table('sales_uploads')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_the_upload_page_lists_only_this_companys_uploads(): void
    {
        $other = new PlanScenario();
        $mine = $this->upload($this->scn->companyId);
        $this->upload($other->companyId);
        $page = $this->withoutVite()->get($this->url('upload-page'))->assertOk()->viewData('page')['props'];
        $this->assertSame([$mine], array_column(json_decode(json_encode($page['uploads']), true), 'id'));
    }

    public function test_deleting_an_upload_removes_its_sales_only(): void
    {
        $up = $this->upload($this->scn->companyId);
        DB::table('sales_data')->insert(['company_id' => $this->scn->companyId, 'upload_id' => $up, 'net_sales_value' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $keep = $this->sale();
        $this->deleteJson($this->url('destroy-upload', [$up]))->assertOk()->assertJson(['success' => true]);
        $this->assertSame(0, DB::table('sales_data')->where('upload_id', $up)->count());
        $this->assertTrue(DB::table('sales_data')->where('id', $keep)->exists());
    }

    public function test_another_companys_upload_cannot_be_deleted_through_your_address(): void
    {
        $other = new PlanScenario();
        $theirs = $this->upload($other->companyId);
        $this->sale(['upload_id' => $theirs], $other->companyId);
        $this->deleteJson($this->url('destroy-upload', [$theirs]))->assertNotFound();
        $this->assertSame(1, DB::table('sales_data')->where('company_id', $other->companyId)->count());
    }

    // ── Dashboard ─────────────────────────────────────────────────

    public function test_the_dashboard_sends_you_to_field_mapping_while_there_is_no_data(): void
    {
        $this->get($this->url('index'))->assertRedirect();
    }

    public function test_the_dashboard_opens_on_the_year_of_the_latest_sale(): void
    {
        $this->sale(['date' => '2025-06-01']);
        $this->sale(['date' => '2026-03-10']);
        $p = $this->withoutVite()->get($this->url('index'))->assertOk()->viewData('page')['props'];
        $this->assertSame('2026-01-01', $p['defaultDateFrom']);
        $this->assertSame('2026-03-10', $p['defaultDateTo']);
    }

    private function seedFigures(): void
    {
        // Jan 400 | Feb 600 | Mar 1000 + 2000 | Apr 3500.  Invoices: one per line except INV-M1 used twice in March.
        $this->sale(['customer_name' => 'Alpha', 'date' => '2026-01-15', 'net_sales_value' => 400,  'document_number' => 'INV-J1']);
        $this->sale(['customer_name' => 'Beta',  'date' => '2026-02-10', 'net_sales_value' => 600,  'document_number' => 'INV-F1']);
        $this->sale(['customer_name' => 'Alpha', 'date' => '2026-03-05', 'net_sales_value' => 1000, 'document_number' => 'INV-M1']);
        $this->sale(['customer_name' => 'Gamma', 'date' => '2026-03-20', 'net_sales_value' => 2000, 'document_number' => 'INV-M1']);
        $this->sale(['customer_name' => 'Gamma', 'date' => '2026-04-02', 'net_sales_value' => 3500, 'document_number' => 'INV-A1']);
    }

    public function test_the_cards_add_up(): void
    {
        $this->seedFigures();
        $k = $this->figures('2026-01-01', '2026-04-30')['kpis'];
        $this->assertEqualsWithDelta(7500.0, $k['ytd'], 0.01);
        $this->assertSame(4, $k['total_invoices'], 'a document number used on two lines is one invoice');
        $this->assertEqualsWithDelta(1875.0, $k['avg_transaction'], 0.01, '7,500 over 4 invoices');
        $this->assertSame(3, $k['active_customers']);
        $this->assertSame(3, $k['total_customers']);
        $this->assertEqualsWithDelta(7500.0 / 4, $k['avg_monthly'], 0.01, '7,500 over 4 months');
    }

    public function test_current_month_and_its_growth(): void
    {
        $this->seedFigures();
        $k = $this->figures('2026-01-01', '2026-04-30')['kpis'];
        $this->assertEqualsWithDelta(3500.0, $k['current_month'], 0.01);
        $this->assertSame('Apr 2026', $k['current_month_label']);
        $this->assertEqualsWithDelta(16.7, $k['current_month_gr'], 0.05);

        $k = $this->figures('2026-01-01', '2026-03-31')['kpis'];
        $this->assertEqualsWithDelta(400.0, $k['current_month_gr'], 0.01, 'March 3,000 vs February 600');
    }

    public function test_last_three_months_are_the_right_three_even_when_the_range_ends_on_the_30th(): void
    {
        $this->seedFigures();
        $k = $this->figures('2026-01-01', '2026-04-30')['kpis'];
        $this->assertSame('Feb 2026 → Apr 2026', $k['last_3_label']);
        $this->assertEqualsWithDelta(7100.0, $k['last_3_months'], 0.01);
        $this->assertEqualsWithDelta(1675.0, $k['last_3_months_gr'], 0.01);
    }

    public function test_best_and_worst_month(): void
    {
        $this->seedFigures();
        $k = $this->figures('2026-01-01', '2026-04-30')['kpis'];
        $this->assertSame('2026-04', $k['best_month_label']);
        $this->assertEqualsWithDelta(3500.0, $k['best_month_value'], 0.01);
        $this->assertSame('2026-01', $k['worst_month_label']);
        $this->assertEqualsWithDelta(400.0, $k['worst_month_value'], 0.01);
    }

    public function test_the_period_filter_and_the_empty_period(): void
    {
        $this->seedFigures();
        $k = $this->figures('2026-03-01', '2026-03-31')['kpis'];
        $this->assertEqualsWithDelta(3000.0, $k['ytd'], 0.01);
        $this->assertSame(2, $k['active_customers']);

        $k = $this->figures('2025-01-01', '2025-12-31')['kpis'];
        $this->assertEquals(0, $k['ytd']);
        $this->assertEquals(0, $k['avg_transaction']);
    }

    public function test_the_monthly_trend_is_in_calendar_order(): void
    {
        $this->seedFigures();
        $trend = $this->figures('2026-01-01', '2026-04-30')['monthly_trend'];
        $this->assertSame(['2026-01', '2026-02', '2026-03', '2026-04'], array_column($trend, 'period'));
        $this->assertEquals([400.0, 600.0, 3000.0, 3500.0], array_column($trend, 'value'));
    }

    public function test_figures_never_include_another_companys_sales(): void
    {
        $this->seedFigures();
        $other = new PlanScenario();
        $this->sale(['customer_name' => 'Intruder', 'net_sales_value' => 999999, 'date' => '2026-03-10'], $other->companyId);
        $k = $this->figures('2026-01-01', '2026-12-31')['kpis'];
        $this->assertEqualsWithDelta(7500.0, $k['ytd'], 0.01);
        $this->assertSame(3, $k['total_customers']);
    }

    public function test_dashboard_needs_both_dates_and_carries_every_block(): void
    {
        $this->getJson($this->url('data', ['date_from' => '2026-01-01']))->assertStatus(422);
        $this->seedFigures();
        $r = $this->figures('2026-01-01', '2026-04-30');
        foreach (['kpis', 'monthly_trend', 'breakdowns', 'top_achievers', 'customer_nature', 'insights'] as $k) {
            $this->assertArrayHasKey($k, $r);
        }
    }

    // ── Notes ─────────────────────────────────────────────────────

    private function noteData(string $t = 'A note'): array
    {
        return ['date_from' => '2026-01-01', 'date_to' => '2026-04-30', 'note' => $t];
    }

    public function test_a_note_is_saved_listed_replaced_and_cleaned(): void
    {
        $this->postJson($this->url('store-note'), $this->noteData('Draft'))->assertOk();
        $this->postJson($this->url('store-note'), $this->noteData('<b>Final</b><script>alert(1)</script>'))->assertOk();
        $notes = $this->getJson($this->url('get-notes', ['date_from' => '2026-01-01', 'date_to' => '2026-04-30']))->json('notes');
        $this->assertCount(1, $notes);
        $this->assertStringContainsString('<b>Final</b>', $notes[0]['note']);
        $this->assertStringNotContainsString('script', strtolower($notes[0]['note']));
        $this->assertSame(User::find($this->scn->userId)->name, $notes[0]['author']);
    }

    public function test_notes_are_for_their_exact_period_and_need_text(): void
    {
        $this->postJson($this->url('store-note'), $this->noteData());
        $this->assertCount(0, $this->getJson($this->url('get-notes', ['date_from' => '2026-02-01', 'date_to' => '2026-04-30']))->json('notes'));
        $this->postJson($this->url('store-note'), $this->noteData(''))->assertStatus(422);
        $this->getJson($this->url('get-notes'))->assertStatus(422);
    }

    public function test_only_the_author_can_change_or_delete_a_note(): void
    {
        $this->postJson($this->url('store-note'), $this->noteData('Mine'));
        $id = DB::table('sales_dashboard_notes')->where('company_id', $this->scn->companyId)->value('id');

        $this->putJson($this->url('update-note', [$id]), ['note' => 'Edited'])->assertOk();
        $this->assertSame('Edited', DB::table('sales_dashboard_notes')->where('id', $id)->value('note'));

        $colleague = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'manager', 'is_active' => 1, 'name' => 'Colleague',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($colleague));
        $this->putJson($this->url('update-note', [$id]), ['note' => 'Hijacked']);
        $this->deleteJson($this->url('destroy-note', [$id]));
        $this->assertSame('Edited', DB::table('sales_dashboard_notes')->where('id', $id)->value('note'));

        $this->actingAs(User::find($this->scn->userId));
        $this->deleteJson($this->url('destroy-note', [$id]))->assertOk();
        $this->assertFalse(DB::table('sales_dashboard_notes')->where('id', $id)->exists());
    }

    // ── Edit data ─────────────────────────────────────────────────

    private function editPage(array $q = []): array
    {
        return $this->withoutVite()->get($this->url('edit-data', $q))->assertOk()->viewData('page')['props'];
    }

    public function test_edit_data_lists_sales_in_the_chosen_dates_for_this_company_only(): void
    {
        $other = new PlanScenario();
        $this->sale(['customer_name' => 'In', 'date' => '2026-03-10']);
        $this->sale(['customer_name' => 'Old', 'date' => '2025-03-10']);
        $this->sale(['customer_name' => 'Theirs', 'date' => '2026-03-10'], $other->companyId);
        $p = $this->editPage(['date_from' => '2026-01-01', 'date_to' => '2026-12-31']);
        $this->assertSame(1, $p['totalCount']);
        $this->assertSame('In', $p['rows']['data'][0]['customer_name']);
    }

    public function test_a_sale_can_be_changed_but_wrong_values_are_refused(): void
    {
        $id = $this->sale(['net_sales_value' => 100]);
        $this->patchJson($this->url('edit-data.update', [$id]), ['net_sales_value' => 250.5, 'branch' => 'Alex'])->assertOk()->assertJson(['success' => true]);
        $row = DB::table('sales_data')->where('id', $id)->first();
        $this->assertEqualsWithDelta(250.5, (float) $row->net_sales_value, 0.001);
        $this->assertSame('Alex', $row->branch);

        $this->patchJson($this->url('edit-data.update', [$id]), ['net_sales_value' => 'abc'])->assertStatus(422);
        $this->patchJson($this->url('edit-data.update', [$id]), ['date' => 'tomorrow-ish'])->assertStatus(422);
        $this->patchJson($this->url('edit-data.update', [$id]), ['company_id' => 99, 'nothing' => 1])->assertStatus(422);
        $this->assertEqualsWithDelta(250.5, (float) DB::table('sales_data')->where('id', $id)->value('net_sales_value'), 0.001);
    }

    public function test_another_companys_sale_cannot_be_changed_through_your_address(): void
    {
        $other = new PlanScenario();
        $theirs = $this->sale(['customer_name' => 'Theirs'], $other->companyId);
        $this->patchJson($this->url('edit-data.update', [$theirs]), ['customer_name' => 'Hacked'])->assertNotFound();
        $this->assertSame('Theirs', DB::table('sales_data')->where('id', $theirs)->value('customer_name'));
    }

    // ── Reports ───────────────────────────────────────────────────

    private function report(array $o): array
    {
        return $this->postJson($this->url('store-report'), $o + ['date_from' => '2026-01-01', 'date_to' => '2026-12-31'])->assertOk()->json();
    }

    public function test_single_dimension_report_sums_largest_first_and_respects_dates_and_company(): void
    {
        $other = new PlanScenario();
        $this->sale(['branch' => 'Cairo', 'net_sales_value' => 100]);
        $this->sale(['branch' => 'Cairo', 'net_sales_value' => 250]);
        $this->sale(['branch' => 'Giza', 'net_sales_value' => 900]);
        $this->sale(['branch' => null, 'net_sales_value' => 5000]);
        $this->sale(['branch' => 'Cairo', 'net_sales_value' => 700, 'date' => '2025-01-01']);
        $this->sale(['branch' => 'Cairo', 'net_sales_value' => 9999], $other->companyId);

        $rows = $this->report(['report_type' => 'single_dimension', 'dimension1' => 'branch'])['rows'];
        $this->assertSame(['Giza', 'Cairo'], array_column($rows, 'label'));
        $this->assertEqualsWithDelta(350.0, (float) $rows[1]['value'], 0.01);
        $this->assertSame(2, (int) $rows[1]['transactions']);
    }

    public function test_matrix_report_cross_tabulates(): void
    {
        $this->sale(['branch' => 'Cairo', 'service_category' => 'Audit', 'net_sales_value' => 100]);
        $this->sale(['branch' => 'Cairo', 'service_category' => 'Tax', 'net_sales_value' => 40]);
        $this->sale(['branch' => 'Giza', 'service_category' => 'Audit', 'net_sales_value' => 70]);
        $r = $this->report(['report_type' => 'matrix', 'dimension1' => 'branch', 'dimension2' => 'service_category']);
        $by = collect($r['rows'])->keyBy('label');
        $this->assertEqualsWithDelta(100.0, $by['Cairo']['Audit'], 0.01);
        $this->assertEqualsWithDelta(0.0, $by['Giza']['Tax'], 0.01);
    }

    public function test_reports_refuse_a_field_that_is_not_a_sales_field_and_an_unknown_type_says_so(): void
    {
        $this->postJson($this->url('store-report'), ['report_type' => 'single_dimension', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'dimension1' => 'password'])->assertStatus(422);
        $this->postJson($this->url('store-report'), ['report_type' => 'single_dimension', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'metric' => '1) UNION SELECT'])->assertStatus(422);
        $this->assertSame('Unknown report type', $this->report(['report_type' => 'banana'])['error']);
        $this->postJson($this->url('store-report'), ['date_from' => '2026-01-01', 'date_to' => '2026-12-31'])->assertStatus(422);
    }

    public function test_reports_page_and_export(): void
    {
        $p = $this->withoutVite()->get($this->url('reports'))->assertOk()->viewData('page')['props'];
        $this->assertFalse($p['hasData']);
        $this->assertCount(7, $p['reportTypes']);
        $this->sale(['branch' => 'Cairo']);
        $res = $this->get($this->url('export-report', ['report_type' => 'single_dimension', 'dimension1' => 'branch', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31']))->assertOk();
        $this->assertStringContainsString('spreadsheet', strtolower((string) $res->headers->get('content-type')));
    }

    // ── Isolation and permissions ─────────────────────────────────

    public function test_another_companys_user_is_refused_everywhere_in_this_module(): void
    {
        $id = $this->sale();
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));
        foreach (['index', 'field-mapping', 'upload-page', 'reports', 'edit-data', 'template'] as $name) {
            $this->get($this->url($name))->assertForbidden();
        }
        $this->getJson($this->url('data', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31']))->assertForbidden();
        $this->patchJson($this->url('edit-data.update', [$id]), ['branch' => 'X'])->assertForbidden();
    }

    public function test_a_viewer_can_look_but_not_change_and_a_switched_off_module_is_closed(): void
    {
        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = $this->sale();
        $this->actingAs(User::find($viewer));
        $this->getJson($this->url('data', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31']))->assertOk();
        $this->patchJson($this->url('edit-data.update', [$id]), ['branch' => 'X'])->assertForbidden();

        $this->actingAs(User::find($this->scn->userId));
        DB::table('companies')->where('id', $this->scn->companyId)->update(['enabled_modules' => json_encode(['kpis'])]);
        $this->get($this->url('field-mapping'))->assertForbidden();
    }
}
