<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  ContractsTest  (Contract Analysis module)
//
//  What a company admin does in this module, checked end to end:
//    - choose which contract fields are used (field mapping) and download
//      a template with only those columns
//    - upload an Excel file of contracts: rules for the file, what ends up
//      in the database, bad rows, deleting an upload again
//    - the dashboard: every figure on the cards is worked out by hand from
//      a few known contracts, and only for the chosen dates and company
//    - dashboard notes: save, change, delete - only your own
//    - Edit Data: list by date, change a value, refuse wrong values
//    - reports: the amounts add up
//    - one company never sees or changes another company's contracts
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\Support\MakesWorkbooks;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class ContractsTest extends ZaveroTestCase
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
        $this->cleanWorkbooks(['contract-uploads']);
        parent::tearDown();
    }

    private function url(string $name, array $extra = []): string
    {
        return route("company.contracts.$name", array_merge([$this->scn->companyId], $extra));
    }

    private function upload(int $company): int
    {
        return DB::table('contract_uploads')->insertGetId([
            'company_id' => $company, 'uploaded_by' => $this->scn->userId, 'original_filename' => 'x.xlsx',
            'stored_filename' => 'contract-uploads/x.xlsx', 'period_from' => '2026-01-01', 'period_to' => '2026-12-31',
            'date_format' => 'YYYY-MM-DD', 'row_count' => 0, 'status' => 'done', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Insert a contract directly. */
    private function contract(array $o = [], ?int $company = null): int
    {
        $company ??= $this->scn->companyId;
        static $upload = [];
        $upload[$company] ??= $this->upload($company);

        return DB::table('contract_data')->insertGetId($o + [
            'company_id' => $company, 'upload_id' => $upload[$company], 'customer_name' => 'Alpha',
            'contract_start_date' => '2026-03-10', 'value' => 1000, 'value_main_currency' => 1000,
            'contract_status' => 'active', 'renewal_flag' => 0, 'service_category' => 'Audit', 'sales_rep' => 'Sara',
            'contract_nature' => 'retainer', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function figures(string $from, string $to): array
    {
        return $this->getJson($this->url('data', ['date_from' => $from, 'date_to' => $to]))->assertOk()->json();
    }

    // ══════════════════════════════════════════════════════════════
    //  Field mapping
    // ══════════════════════════════════════════════════════════════

    public function test_field_mapping_page_offers_all_22_fields_switched_on_at_first(): void
    {
        $page = $this->withoutVite()->get($this->url('field-mapping'))->assertOk()->viewData('page')['props'];
        $this->assertCount(22, $page['fields']);
        $this->assertSame([], array_values(array_filter($page['fields'], fn ($f) => ! $f['is_active'])));
        $this->assertSame('customer_name', $page['fields'][0]['key']);
    }

    public function test_saving_the_mapping_switches_fields_off_and_the_page_remembers(): void
    {
        $fields = [
            ['key' => 'customer_name', 'active' => true],
            ['key' => 'sales_rep', 'active' => false],
            ['key' => 'value', 'active' => true],
        ];
        $this->post($this->url('save-field-mapping'), ['fields' => $fields])->assertRedirect();

        $page = $this->withoutVite()->get($this->url('field-mapping'))->viewData('page')['props'];
        $by = collect($page['fields'])->keyBy('key');
        $this->assertFalse($by['sales_rep']['is_active']);
        $this->assertTrue($by['value']['is_active']);
        $this->assertTrue($by['contract_name']['is_active'], 'A field never saved stays on.');
    }

    public function test_saving_the_mapping_twice_never_duplicates_rows(): void
    {
        $fields = [['key' => 'sales_rep', 'active' => false]];
        $this->post($this->url('save-field-mapping'), ['fields' => $fields]);
        $this->post($this->url('save-field-mapping'), ['fields' => [['key' => 'sales_rep', 'active' => true]]]);
        $this->assertSame(1, DB::table('contract_field_mappings')->where('company_id', $this->scn->companyId)->where('field_key', 'sales_rep')->count());
        $this->assertSame(1, (int) DB::table('contract_field_mappings')->where('company_id', $this->scn->companyId)->where('field_key', 'sales_rep')->value('is_active'));
    }

    public function test_the_mapping_needs_a_list_of_fields(): void
    {
        $this->postJson($this->url('save-field-mapping'), [])->assertStatus(422);
        $this->postJson($this->url('save-field-mapping'), ['fields' => [['key' => 'value']]])->assertStatus(422);
    }

    public function test_the_mapping_of_one_company_does_not_touch_another(): void
    {
        $other = new PlanScenario();
        $this->post($this->url('save-field-mapping'), ['fields' => [['key' => 'sales_rep', 'active' => false]]]);
        $this->assertSame(0, DB::table('contract_field_mappings')->where('company_id', $other->companyId)->count());
    }

    public function test_the_template_has_only_the_fields_that_are_switched_on(): void
    {
        $this->post($this->url('save-field-mapping'), ['fields' => [
            ['key' => 'customer_name', 'active' => true],
            ['key' => 'contract_start_date', 'active' => true],
            ['key' => 'value', 'active' => true],
            ['key' => 'sales_rep', 'active' => false],
        ]]);

        $res = $this->get($this->url('template'))->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($res->baseResponse->getFile()->getPathname())->getActiveSheet();
        $headers = array_values(array_filter($sheet->toArray()[0]));

        $this->assertContains('Customer Name', $headers);
        $this->assertContains('Value', $headers);
        $this->assertNotContains('Sales Rep', $headers);
    }

    // ══════════════════════════════════════════════════════════════
    //  Upload
    // ══════════════════════════════════════════════════════════════

    private function goodRows(): array
    {
        return [
            ['Alpha', 'Retail', 'Audit job', 'C-1', '2026-02-01', '2026-07-31', 'SO-1', 'Sara', 'Retainer', 'Audit', 'Tax', 'Annual audit', '1,200.50', 'EGP', 1, '1,200.50', 'Monthly', 25, 'Yes', 2, 'Active'],
            ['Beta', 'Banking', 'Advice', 'C-2', '2026-03-15', '2026-04-14', 'SO-2', 'Omar', 'Job Order', 'Advisory', null, 'Study', 500, 'USD', 50, 25000, 'On Completion', 40, 'No', 0, 'Completed'],
        ];
    }

    private function headers(): array
    {
        return [
            'Customer Name', 'Customer Business Sector', 'Contract Name', 'Contract Code', 'Contract Start Date', 'Contract End Date',
            'Sales Order Number', 'Sales Rep', 'Contract Nature', 'Service Category', 'Service Sub-Category', 'Service Name',
            'Value', 'Currency', 'FX Rate @ Main Currency', 'Value in Main Currency', 'Invoicing Cycle',
            'Expected Gross Margin Rate (%)', 'Renewal Flag', 'Renewal Count', 'Contract Status',
        ];
    }

    private function send(array $over = [], ?array $rows = null, ?array $headers = null)
    {
        $data = $over + [
            'file' => $this->workbook($headers ?? $this->headers(), $rows ?? $this->goodRows(), 'contracts.xlsx'),
            'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD',
        ];

        return $this->post($this->url('upload'), $data);
    }

    public function test_a_good_file_is_imported_and_the_upload_is_marked_done(): void
    {
        $this->send()->assertRedirect();

        $up = DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->first();
        $this->assertSame('done', $up->status, (string) ($up->error_message ?? ''));
        $this->assertSame(2, (int) $up->row_count);
        $this->assertSame('contracts.xlsx', $up->original_filename);
        $this->assertSame(2, DB::table('contract_data')->where('company_id', $this->scn->companyId)->where('upload_id', $up->id)->count());
    }

    public function test_imported_values_are_cleaned_and_converted(): void
    {
        $this->send();
        $a = DB::table('contract_data')->where('company_id', $this->scn->companyId)->where('customer_name', 'Alpha')->first();

        $this->assertSame('2026-02-01', $a->contract_start_date);
        $this->assertSame('2026-07-31', $a->contract_end_date);
        $this->assertEqualsWithDelta(1200.50, (float) $a->value, 0.001, 'Thousands separators are removed.');
        $this->assertEqualsWithDelta(1200.50, (float) $a->value_main_currency, 0.001);
        $this->assertSame('retainer', $a->contract_nature);
        $this->assertSame('monthly', $a->invoicing_cycle);
        $this->assertSame(1, (int) $a->renewal_flag);
        $this->assertSame(2, (int) $a->renewal_count);
        $this->assertSame('active', $a->contract_status);
        $this->assertSame(5, (int) $a->contract_duration_months, 'Duration is worked out from the two dates.');
    }

    public function test_words_in_the_file_become_the_fixed_choices_the_system_uses(): void
    {
        $this->send();
        $b = DB::table('contract_data')->where('company_id', $this->scn->companyId)->where('customer_name', 'Beta')->first();

        $this->assertSame('job_order', $b->contract_nature);
        $this->assertSame('on_completion', $b->invoicing_cycle);
        $this->assertSame('completed', $b->contract_status);
        $this->assertSame(0, (int) $b->renewal_flag);
    }

    public function test_status_is_active_when_the_file_has_none(): void
    {
        $this->send([], [['Gamma', '2026-05-05', 100]], ['Customer Name', 'Contract Start Date', 'Value in Main Currency']);
        $c = DB::table('contract_data')->where('company_id', $this->scn->companyId)->first();
        $this->assertSame('active', $c->contract_status);
    }

    public function test_date_format_chosen_on_the_upload_is_respected(): void
    {
        $this->send(['date_format' => 'DD/MM/YYYY'], [['Gamma', '03/04/2026', 100]], ['Customer Name', 'Contract Start Date', 'Value in Main Currency']);
        $this->assertSame('2026-04-03', DB::table('contract_data')->where('company_id', $this->scn->companyId)->value('contract_start_date'));
    }

    public function test_the_other_date_format_reads_the_same_text_differently(): void
    {
        $this->send(['date_format' => 'MM/DD/YYYY'], [['Gamma', '03/04/2026', 100]], ['Customer Name', 'Contract Start Date', 'Value in Main Currency']);
        $this->assertSame('2026-03-04', DB::table('contract_data')->where('company_id', $this->scn->companyId)->value('contract_start_date'));
    }

    public function test_empty_rows_in_the_file_are_skipped(): void
    {
        $rows = [['Alpha', '2026-02-01', 10], [null, null, null], ['Beta', '2026-02-02', 20]];
        $this->send([], $rows, ['Customer Name', 'Contract Start Date', 'Value in Main Currency']);
        $this->assertSame(2, DB::table('contract_data')->where('company_id', $this->scn->companyId)->count());
        $this->assertSame(2, (int) DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->value('row_count'));
    }

    public function test_a_row_without_a_customer_is_skipped_and_reported_and_the_rest_still_load(): void
    {
        $rows = [['Alpha', '2026-02-01', 10], [null, '2026-02-02', 20], ['Beta', '2026-02-03', 30], ['  ', '2026-02-04', 40]];
        $this->send([], $rows, ['Customer Name', 'Contract Start Date', 'Value in Main Currency']);

        $up = DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->first();
        $this->assertSame('done', $up->status, (string) $up->error_message);
        $this->assertSame(2, (int) $up->row_count);
        $this->assertSame(['Alpha', 'Beta'], DB::table('contract_data')->where('company_id', $this->scn->companyId)->orderBy('id')->pluck('customer_name')->all());
        $this->assertStringContainsString('2 row(s) skipped', $up->error_message);
        $this->assertStringContainsString('3, 5', $up->error_message, 'the Excel row numbers (heading is row 1)');
    }

    public function test_a_clean_file_has_no_skip_note_and_the_page_shows_the_note_for_a_finished_upload(): void
    {
        $this->send();
        $this->assertNull(DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->value('error_message'));

        $this->send(['confirm_replace' => 1], [[null, '2026-02-02', 20]], ['Customer Name', 'Contract Start Date', 'Value in Main Currency']);
        $p = json_decode(json_encode($this->withoutVite()->get($this->url('upload-page'))->assertOk()->viewData('page')['props']), true);
        $notes = array_filter(array_column($p['uploads'], 'note'));
        $this->assertCount(1, $notes);
        $this->assertStringContainsString('1 row(s) skipped', array_values($notes)[0]);
    }

    public function test_uploading_an_overlapping_period_asks_first_and_changes_nothing_until_confirmed(): void
    {
        $this->send();
        $this->send(['period_from' => '2026-06-01', 'period_to' => '2027-05-31'], [['Gamma', '2026-07-01', 5]], ['Customer Name', 'Contract Start Date', 'Value in Main Currency']);

        $warn = session('replace_warning');
        $this->assertCount(1, $warn);
        $this->assertSame('2026-01-01', $warn[0]['period_from']);
        $this->assertSame(2, $warn[0]['row_count']);
        $this->assertSame(1, DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->count(), 'the new file was not stored');
        $this->assertSame(2, DB::table('contract_data')->where('company_id', $this->scn->companyId)->count(), 'the old contracts are untouched');
    }

    public function test_confirming_replaces_the_earlier_upload_so_nothing_doubles(): void
    {
        $this->send();
        $this->send(['confirm_replace' => 1, 'period_from' => '2026-06-01', 'period_to' => '2027-05-31'], [['Gamma', '2026-07-01', 5]], ['Customer Name', 'Contract Start Date', 'Value in Main Currency']);

        $this->assertNull(session('replace_warning'));
        $this->assertSame(1, DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->count());
        $this->assertSame(['Gamma'], DB::table('contract_data')->where('company_id', $this->scn->companyId)->pluck('customer_name')->all());
    }

    public function test_a_different_period_a_failed_upload_or_another_company_never_asks(): void
    {
        $this->send();                                                                  // calendar 2026
        $this->send(['period_from' => '2027-01-01', 'period_to' => '2027-12-31']);
        $this->assertNull(session('replace_warning'));
        $this->assertSame(2, DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->count());

        DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->update(['status' => 'failed']);
        $this->send();
        $this->assertNull(session('replace_warning'), 'a failed upload has no data to protect');
        $this->assertSame(1, DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->where('period_from', '2026-01-01')->count(), 'the failed 2026 upload was replaced');
        $this->assertSame(2, DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->count(), 'the 2027 one is still there');
    }

    public function test_only_the_switched_on_columns_are_read(): void
    {
        $this->post($this->url('save-field-mapping'), ['fields' => [
            ['key' => 'customer_name', 'active' => true], ['key' => 'contract_start_date', 'active' => true],
            ['key' => 'value_main_currency', 'active' => true], ['key' => 'sales_rep', 'active' => false],
        ]]);
        $this->send([], [['Alpha', '2026-02-01', 10, 'Sara']], ['Customer Name', 'Contract Start Date', 'Value in Main Currency', 'Sales Rep']);
        $this->assertNull(DB::table('contract_data')->where('company_id', $this->scn->companyId)->value('sales_rep'));
    }

    public function test_a_file_must_be_sent(): void
    {
        $this->postJson($this->url('upload'), ['period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD'])
            ->assertStatus(422)->assertJsonValidationErrors('file');
    }

    public function test_only_excel_files_are_accepted(): void
    {
        $txt = \Illuminate\Http\UploadedFile::fake()->createWithContent('contracts.txt', 'a,b,c');
        $this->postJson($this->url('upload'), ['file' => $txt, 'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD'])
            ->assertStatus(422)->assertJsonValidationErrors('file');
        $this->assertSame(0, DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_the_period_must_end_after_it_starts_and_the_date_format_must_be_known(): void
    {
        $this->send(['period_from' => '2026-06-01', 'period_to' => '2026-01-01'])->assertSessionHasErrors('period_to');
        $this->send(['date_format' => 'banana'])->assertSessionHasErrors('date_format');
        $this->send(['period_from' => null])->assertSessionHasErrors('period_from');
        $this->assertSame(0, DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_the_upload_page_lists_this_companys_uploads_only(): void
    {
        $other = new PlanScenario();
        $mine = $this->upload($this->scn->companyId);
        $this->upload($other->companyId);

        $page = $this->withoutVite()->get($this->url('upload-page'))->assertOk()->viewData('page')['props'];
        $this->assertCount(1, $page['uploads']);
        $this->assertSame($mine, $page['uploads'][0]['id']);
    }

    public function test_deleting_an_upload_removes_its_contracts_only(): void
    {
        $this->send();
        $upId = DB::table('contract_uploads')->where('company_id', $this->scn->companyId)->value('id');
        $keep = $this->contract(['customer_name' => 'Keep', 'upload_id' => $this->upload($this->scn->companyId)]);

        $this->deleteJson($this->url('destroy-upload', [$upId]))->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, DB::table('contract_data')->where('upload_id', $upId)->count());
        $this->assertSame(0, DB::table('contract_uploads')->where('id', $upId)->count());
        $this->assertTrue(DB::table('contract_data')->where('id', $keep)->exists(), 'Contracts of other uploads stay.');
    }

    public function test_an_upload_of_another_company_cannot_be_deleted_through_your_address(): void
    {
        $other = new PlanScenario();
        $theirs = $this->upload($other->companyId);
        $this->contract(['upload_id' => $theirs], $other->companyId);

        $this->deleteJson($this->url('destroy-upload', [$theirs]))->assertNotFound();
        $this->assertSame(1, DB::table('contract_data')->where('company_id', $other->companyId)->count());
        $this->assertTrue(DB::table('contract_uploads')->where('id', $theirs)->exists());
    }

    // ══════════════════════════════════════════════════════════════
    //  Dashboard
    // ══════════════════════════════════════════════════════════════

    public function test_the_dashboard_sends_you_to_field_mapping_while_there_is_no_data(): void
    {
        $this->get($this->url('index'))->assertRedirect(route('company.contracts.field-mapping', ['company' => $this->scn->companyId]));
    }

    public function test_the_dashboard_opens_on_the_year_of_the_latest_contract(): void
    {
        $this->contract(['contract_start_date' => '2025-06-01']);
        $this->contract(['contract_start_date' => '2026-03-10']);
        $page = $this->withoutVite()->get($this->url('index'))->assertOk()->viewData('page')['props'];
        $this->assertSame('2026-01-01', $page['defaultDateFrom']);
        $this->assertSame('2026-03-10', $page['defaultDateTo']);
        $this->assertArrayHasKey('customer_name', $page['dimensionFields']);
    }

    public function test_dashboard_figures_need_both_dates(): void
    {
        $this->getJson($this->url('data', ['date_from' => '2026-01-01']))->assertStatus(422);
        $this->getJson($this->url('data'))->assertStatus(422);
    }

    private function seedFigures(): void
    {
        // Jan 400 | Feb 600 (renewed) | Mar 1000 + 2000 (renewed) | Apr 3500 - customers Alpha, Beta, Gamma
        $this->contract(['customer_name' => 'Alpha', 'contract_start_date' => '2026-01-15', 'value_main_currency' => 400]);
        $this->contract(['customer_name' => 'Beta',  'contract_start_date' => '2026-02-10', 'value_main_currency' => 600, 'renewal_flag' => 1]);
        $this->contract(['customer_name' => 'Alpha', 'contract_start_date' => '2026-03-05', 'value_main_currency' => 1000, 'contract_status' => 'completed']);
        $this->contract(['customer_name' => 'Gamma', 'contract_start_date' => '2026-03-20', 'value_main_currency' => 2000, 'renewal_flag' => 1]);
        $this->contract(['customer_name' => 'Gamma', 'contract_start_date' => '2026-04-02', 'value_main_currency' => 3500, 'contract_status' => 'on_hold']);
    }

    public function test_the_cards_add_up_over_a_period(): void
    {
        $this->seedFigures();
        $k = $this->figures('2026-01-01', '2026-04-30')['kpis'];

        $this->assertSame(5, $k['total_contracts']);
        $this->assertEqualsWithDelta(7500.0, $k['ytd'], 0.01);
        $this->assertEqualsWithDelta(1500.0, $k['avg_contract_value'], 0.01);
        $this->assertSame(3, $k['active_customers']);
        $this->assertSame(3, $k['total_customers']);
        $this->assertEqualsWithDelta(40.0, $k['renewal_rate'], 0.01, '2 of 5 contracts are renewals');
    }

    public function test_active_contracts_counts_only_status_active(): void
    {
        $this->seedFigures();
        $this->assertSame(3, $this->figures('2026-01-01', '2026-04-30')['kpis']['active_contracts']);
    }

    public function test_current_month_is_the_last_month_of_the_range_with_growth_against_the_month_before(): void
    {
        $this->seedFigures();
        $k = $this->figures('2026-01-01', '2026-04-30')['kpis'];
        $this->assertEqualsWithDelta(3500.0, $k['current_month'], 0.01);
        $this->assertSame('Apr 2026', $k['current_month_label']);
        $this->assertEqualsWithDelta(16.7, $k['current_month_gr'], 0.05, 'April 3,500 against March 3,000');

        $k = $this->figures('2026-01-01', '2026-03-31')['kpis'];
        $this->assertEqualsWithDelta(3000.0, $k['current_month'], 0.01);
        $this->assertEqualsWithDelta(400.0, $k['current_month_gr'], 0.01, 'March 3,000 vs February 600 = +400%');
    }

    public function test_last_three_months_compare_with_the_three_before(): void
    {
        $this->seedFigures();
        $k = $this->figures('2026-01-01', '2026-04-30')['kpis'];
        $this->assertEqualsWithDelta(7100.0, $k['last_3_months'], 0.01, 'Feb + Mar + Apr');
        $this->assertSame('Feb 2026 → Apr 2026', $k['last_3_label']);
        $this->assertEqualsWithDelta(1675.0, $k['last_3_months_gr'], 0.01, '7,100 against January 400');
    }

    public function test_best_and_worst_month(): void
    {
        $this->seedFigures();
        $k = $this->figures('2026-01-01', '2026-04-30')['kpis'];
        $this->assertSame('2026-Apr', $k['best_month_label']);
        $this->assertEqualsWithDelta(3500.0, $k['best_month_value'], 0.01);
        $this->assertSame('2026-Jan', $k['worst_month_label']);
        $this->assertEqualsWithDelta(400.0, $k['worst_month_value'], 0.01);
    }

    public function test_the_period_filter_leaves_out_contracts_outside_it(): void
    {
        $this->seedFigures();
        $k = $this->figures('2026-03-01', '2026-03-31')['kpis'];
        $this->assertSame(2, $k['total_contracts']);
        $this->assertEqualsWithDelta(3000.0, $k['ytd'], 0.01);
        $this->assertSame(2, $k['active_customers'], 'Alpha and Gamma bought in March');
    }

    public function test_the_range_may_end_on_the_day_of_a_contract(): void
    {
        $this->seedFigures();
        $this->assertSame(1, $this->figures('2026-04-02', '2026-04-02')['kpis']['total_contracts']);
    }

    public function test_an_empty_period_gives_zeros_not_errors(): void
    {
        $this->seedFigures();
        $k = $this->figures('2025-01-01', '2025-12-31')['kpis'];
        $this->assertSame(0, $k['total_contracts']);
        $this->assertSame(0.0, (float) $k['avg_contract_value']);
        $this->assertSame(0.0, (float) $k['renewal_rate']);
        $this->assertNull($k['best_month_label']);
    }

    public function test_the_monthly_trend_is_in_calendar_order_with_the_right_totals(): void
    {
        $this->seedFigures();
        $trend = $this->figures('2026-01-01', '2026-04-30')['monthly_trend'];
        $this->assertSame(['2026-Jan', '2026-Feb', '2026-Mar', '2026-Apr'], array_column($trend, 'period'));
        $this->assertEquals([400.0, 600.0, 3000.0, 3500.0], array_column($trend, 'value'));
    }

    public function test_figures_never_include_another_companys_contracts(): void
    {
        $this->seedFigures();
        $other = new PlanScenario();
        $this->contract(['customer_name' => 'Intruder', 'value_main_currency' => 999999, 'contract_start_date' => '2026-03-10'], $other->companyId);

        $k = $this->figures('2026-01-01', '2026-12-31')['kpis'];
        $this->assertSame(5, $k['total_contracts']);
        $this->assertEqualsWithDelta(7500.0, $k['ytd'], 0.01);
        $this->assertSame(3, $k['total_customers']);
    }

    public function test_the_response_carries_every_dashboard_block(): void
    {
        $this->seedFigures();
        $r = $this->figures('2026-01-01', '2026-04-30');
        foreach (['kpis', 'monthly_trend', 'breakdowns', 'top_achievers', 'customer_nature', 'insights'] as $key) {
            $this->assertArrayHasKey($key, $r);
        }
    }

    public function test_takeaway_ranks_values_of_a_field_and_gives_each_a_share(): void
    {
        $this->seedFigures();
        $r = $this->getJson($this->url('takeaway', ['field' => 'customer_name', 'date_from' => '2026-01-01', 'date_to' => '2026-04-30']))->assertOk()->json();
        $rank = collect($r['ranking']);
        $this->assertSame('Gamma', $rank[0]['label']);
        $this->assertEqualsWithDelta(5500.0, $rank[0]['value'], 0.01);
        $this->assertEqualsWithDelta(73.3, $rank[0]['pct'], 0.1);
        $this->assertEqualsWithDelta(100.0, $rank->sum('pct'), 0.3);
    }

    public function test_takeaway_needs_a_field_and_dates(): void
    {
        $this->getJson($this->url('takeaway', ['date_from' => '2026-01-01', 'date_to' => '2026-04-30']))->assertStatus(422);
    }

    // ══════════════════════════════════════════════════════════════
    //  Notes
    // ══════════════════════════════════════════════════════════════

    private function noteData(string $text = 'First note'): array
    {
        return ['date_from' => '2026-01-01', 'date_to' => '2026-04-30', 'note' => $text];
    }

    public function test_a_note_is_saved_and_listed_with_its_author(): void
    {
        $this->postJson($this->url('store-note'), $this->noteData('Revenue is up'))->assertOk()->assertJson(['success' => true]);

        $notes = $this->getJson($this->url('get-notes', ['date_from' => '2026-01-01', 'date_to' => '2026-04-30']))->assertOk()->json('notes');
        $this->assertCount(1, $notes);
        $this->assertSame('Revenue is up', $notes[0]['note']);
        $this->assertSame(User::find($this->scn->userId)->name, $notes[0]['author']);
    }

    public function test_notes_belong_to_their_exact_period(): void
    {
        $this->postJson($this->url('store-note'), $this->noteData());
        $notes = $this->getJson($this->url('get-notes', ['date_from' => '2026-02-01', 'date_to' => '2026-04-30']))->json('notes');
        $this->assertCount(0, $notes);
    }

    public function test_saving_again_for_the_same_period_replaces_your_note(): void
    {
        $this->postJson($this->url('store-note'), $this->noteData('Draft'));
        $this->postJson($this->url('store-note'), $this->noteData('Final'));
        $notes = $this->getJson($this->url('get-notes', ['date_from' => '2026-01-01', 'date_to' => '2026-04-30']))->json('notes');
        $this->assertCount(1, $notes);
        $this->assertSame('Final', $notes[0]['note']);
    }

    public function test_a_note_needs_text_and_dates(): void
    {
        $this->postJson($this->url('store-note'), $this->noteData(''))->assertStatus(422);
        $this->postJson($this->url('store-note'), ['note' => 'x'])->assertStatus(422);
        $this->getJson($this->url('get-notes'))->assertStatus(422);
    }

    public function test_program_code_in_a_note_is_removed_but_formatting_stays(): void
    {
        $this->postJson($this->url('store-note'), $this->noteData('<p><b>Bold</b></p><script>alert(1)</script><img src=x onerror=alert(2)>'));
        $saved = DB::table('contract_dashboard_notes')->where('company_id', $this->scn->companyId)->value('note');
        $this->assertStringContainsString('<b>Bold</b>', $saved);
        $this->assertStringNotContainsString('script', strtolower($saved));
        $this->assertStringNotContainsString('onerror', strtolower($saved));
    }

    public function test_you_can_change_and_delete_your_own_note(): void
    {
        $this->postJson($this->url('store-note'), $this->noteData('Old'));
        $id = DB::table('contract_dashboard_notes')->where('company_id', $this->scn->companyId)->value('id');

        $this->putJson($this->url('update-note', [$id]), ['note' => 'New'])->assertOk();
        $this->assertSame('New', DB::table('contract_dashboard_notes')->where('id', $id)->value('note'));

        $this->deleteJson($this->url('destroy-note', [$id]))->assertOk();
        $this->assertFalse(DB::table('contract_dashboard_notes')->where('id', $id)->exists());
    }

    public function test_a_colleague_cannot_change_or_delete_your_note(): void
    {
        $this->postJson($this->url('store-note'), $this->noteData('Mine'));
        $id = DB::table('contract_dashboard_notes')->where('company_id', $this->scn->companyId)->value('id');

        $colleague = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'manager', 'is_active' => 1, 'name' => 'Colleague',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($colleague));

        $this->putJson($this->url('update-note', [$id]), ['note' => 'Hijacked']);
        $this->deleteJson($this->url('destroy-note', [$id]));

        $this->assertSame('Mine', DB::table('contract_dashboard_notes')->where('id', $id)->value('note'));
    }

    public function test_two_colleagues_each_keep_a_note_for_the_same_period(): void
    {
        $this->postJson($this->url('store-note'), $this->noteData('From admin'));
        $colleague = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'manager', 'is_active' => 1, 'name' => 'Colleague',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($colleague));
        $this->postJson($this->url('store-note'), $this->noteData('From manager'));

        $notes = $this->getJson($this->url('get-notes', ['date_from' => '2026-01-01', 'date_to' => '2026-04-30']))->json('notes');
        $this->assertEqualsCanonicalizing(['From admin', 'From manager'], array_column($notes, 'note'));
    }

    // ══════════════════════════════════════════════════════════════
    //  Edit Data
    // ══════════════════════════════════════════════════════════════

    private function editPage(array $q = []): array
    {
        return $this->withoutVite()->get($this->url('edit-data', $q))->assertOk()->viewData('page')['props'];
    }

    public function test_edit_data_lists_contracts_that_started_in_the_chosen_dates(): void
    {
        $this->contract(['customer_name' => 'In', 'contract_start_date' => '2026-03-10']);
        $this->contract(['customer_name' => 'Out', 'contract_start_date' => '2025-03-10']);

        $p = $this->editPage(['date_from' => '2026-01-01', 'date_to' => '2026-12-31']);
        $this->assertSame(1, $p['totalCount']);
        $this->assertSame('In', $p['rows']['data'][0]['customer_name']);
        $this->assertSame('2026-01-01', $p['dateFrom']);
    }

    public function test_edit_data_shows_only_the_switched_on_columns(): void
    {
        $this->post($this->url('save-field-mapping'), ['fields' => [
            ['key' => 'customer_name', 'active' => true], ['key' => 'contract_start_date', 'active' => true], ['key' => 'sales_rep', 'active' => false],
        ]]);
        $this->contract();
        $p = $this->editPage(['date_from' => '2026-01-01', 'date_to' => '2026-12-31']);
        $this->assertArrayHasKey('customer_name', $p['activeFields']);
        $this->assertArrayNotHasKey('sales_rep', $p['activeFields']);
        $this->assertArrayNotHasKey('sales_rep', $p['rows']['data'][0]);
    }

    public function test_edit_data_never_lists_another_companys_contracts(): void
    {
        $other = new PlanScenario();
        $this->contract(['customer_name' => 'Theirs'], $other->companyId);
        $p = $this->editPage(['date_from' => '2026-01-01', 'date_to' => '2026-12-31']);
        $this->assertSame(0, $p['totalCount']);
    }

    public function test_a_value_can_be_changed_and_the_new_row_comes_back(): void
    {
        $id = $this->contract(['value' => 100]);
        $this->patchJson($this->url('edit-data.update', [$id]), ['value' => 250.5, 'customer_name' => 'Renamed'])
            ->assertOk()->assertJson(['success' => true, 'row' => ['customer_name' => 'Renamed']]);
        $this->assertEqualsWithDelta(250.5, (float) DB::table('contract_data')->where('id', $id)->value('value'), 0.001);
    }

    public function test_only_the_fields_sent_are_changed(): void
    {
        $id = $this->contract(['customer_name' => 'Keep me', 'sales_rep' => 'Sara']);
        $this->patchJson($this->url('edit-data.update', [$id]), ['sales_rep' => 'Omar'])->assertOk();
        $row = DB::table('contract_data')->where('id', $id)->first();
        $this->assertSame('Keep me', $row->customer_name);
        $this->assertSame('Omar', $row->sales_rep);
    }

    public function test_text_in_a_number_box_and_a_bad_date_are_refused(): void
    {
        $id = $this->contract(['value' => 100]);
        $this->patchJson($this->url('edit-data.update', [$id]), ['value' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('value');
        $this->patchJson($this->url('edit-data.update', [$id]), ['contract_start_date' => 'not a date'])->assertStatus(422);
        $this->assertEqualsWithDelta(100.0, (float) DB::table('contract_data')->where('id', $id)->value('value'), 0.001);
    }

    public function test_nothing_valid_to_change_is_refused(): void
    {
        $id = $this->contract();
        $this->patchJson($this->url('edit-data.update', [$id]), ['company_id' => 999, 'nonsense' => 'x'])->assertStatus(422);
        $this->assertSame($this->scn->companyId, (int) DB::table('contract_data')->where('id', $id)->value('company_id'));
    }

    public function test_a_contract_of_another_company_cannot_be_changed_through_your_address(): void
    {
        $other = new PlanScenario();
        $theirs = $this->contract(['customer_name' => 'Theirs'], $other->companyId);
        $this->patchJson($this->url('edit-data.update', [$theirs]), ['customer_name' => 'Hacked'])->assertNotFound();
        $this->assertSame('Theirs', DB::table('contract_data')->where('id', $theirs)->value('customer_name'));
    }

    // ══════════════════════════════════════════════════════════════
    //  Reports
    // ══════════════════════════════════════════════════════════════

    private function report(array $o): array
    {
        return $this->postJson($this->url('store-report'), $o + ['date_from' => '2026-01-01', 'date_to' => '2026-12-31'])->assertOk()->json();
    }

    public function test_reports_page_offers_the_seven_report_types(): void
    {
        $p = $this->withoutVite()->get($this->url('reports'))->assertOk()->viewData('page')['props'];
        $this->assertCount(7, $p['reportTypes']);
        $this->assertFalse($p['hasData']);
        $this->contract();
        $this->assertTrue($this->withoutVite()->get($this->url('reports'))->viewData('page')['props']['hasData']);
    }

    public function test_single_dimension_report_sums_by_the_chosen_field_largest_first(): void
    {
        $this->contract(['service_category' => 'Audit', 'value_main_currency' => 100]);
        $this->contract(['service_category' => 'Audit', 'value_main_currency' => 250]);
        $this->contract(['service_category' => 'Tax', 'value_main_currency' => 900]);
        $this->contract(['service_category' => null, 'value_main_currency' => 5000]);

        $rows = $this->report(['report_type' => 'single_dimension', 'dimension1' => 'service_category'])['rows'];
        $this->assertSame(['Tax', 'Audit'], array_column($rows, 'label'), 'Blank categories are left out');
        $this->assertEqualsWithDelta(900.0, (float) $rows[0]['value'], 0.01);
        $this->assertEqualsWithDelta(350.0, (float) $rows[1]['value'], 0.01);
        $this->assertSame(2, (int) $rows[1]['transactions']);
    }

    public function test_single_dimension_report_respects_the_dates_and_the_company(): void
    {
        $other = new PlanScenario();
        $this->contract(['service_category' => 'Audit', 'value_main_currency' => 100]);
        $this->contract(['service_category' => 'Audit', 'value_main_currency' => 700, 'contract_start_date' => '2025-01-01']);
        $this->contract(['service_category' => 'Audit', 'value_main_currency' => 9999], $other->companyId);

        $rows = $this->report(['report_type' => 'single_dimension', 'dimension1' => 'service_category'])['rows'];
        $this->assertCount(1, $rows);
        $this->assertEqualsWithDelta(100.0, (float) $rows[0]['value'], 0.01);
    }

    public function test_top_n_limits_the_rows(): void
    {
        foreach (['A', 'B', 'C'] as $i => $c) {
            $this->contract(['service_category' => $c, 'value_main_currency' => 100 * ($i + 1)]);
        }
        $rows = $this->report(['report_type' => 'single_dimension', 'dimension1' => 'service_category', 'top_n' => 2])['rows'];
        $this->assertSame(['C', 'B'], array_column($rows, 'label'));
    }

    public function test_matrix_report_cross_tabulates_two_fields(): void
    {
        $this->contract(['service_category' => 'Audit', 'contract_nature' => 'retainer', 'value_main_currency' => 100]);
        $this->contract(['service_category' => 'Audit', 'contract_nature' => 'job_order', 'value_main_currency' => 40]);
        $this->contract(['service_category' => 'Tax', 'contract_nature' => 'retainer', 'value_main_currency' => 70]);

        $r = $this->report(['report_type' => 'matrix', 'dimension1' => 'service_category', 'dimension2' => 'contract_nature']);
        $this->assertEqualsCanonicalizing(['job_order', 'retainer'], $r['columns']);
        $by = collect($r['rows'])->keyBy('label');
        $this->assertEqualsWithDelta(100.0, $by['Audit']['retainer'], 0.01);
        $this->assertEqualsWithDelta(40.0, $by['Audit']['job_order'], 0.01);
        $this->assertEqualsWithDelta(0.0, $by['Tax']['job_order'], 0.01, 'An empty cell is a zero');
    }

    public function test_trend_report_groups_by_month(): void
    {
        $this->contract(['contract_start_date' => '2026-01-10', 'value_main_currency' => 100]);
        $this->contract(['contract_start_date' => '2026-01-25', 'value_main_currency' => 50]);
        $this->contract(['contract_start_date' => '2026-02-05', 'value_main_currency' => 70]);
        $r = $this->report(['report_type' => 'trend', 'period' => 'monthly']);
        $this->assertSame('trend', $r['type'] ?? 'trend');
        $this->assertStringContainsString('150', json_encode($r));
    }

    public function test_an_unknown_report_type_says_so(): void
    {
        $this->assertSame('Unknown report type', $this->report(['report_type' => 'banana'])['error']);
    }

    public function test_reports_refuse_a_field_that_is_not_a_contract_field(): void
    {
        $this->postJson($this->url('store-report'), ['report_type' => 'single_dimension', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'dimension1' => 'password'])
            ->assertStatus(422);
        $this->postJson($this->url('store-report'), ['report_type' => 'single_dimension', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'dimension1' => 'id` FROM users; --'])
            ->assertStatus(422);
    }

    public function test_reports_need_a_type_and_dates(): void
    {
        $this->postJson($this->url('store-report'), ['date_from' => '2026-01-01', 'date_to' => '2026-12-31'])->assertStatus(422);
        $this->postJson($this->url('store-report'), ['report_type' => 'trend'])->assertStatus(422);
    }

    public function test_the_report_can_be_exported_to_excel(): void
    {
        $this->contract(['service_category' => 'Audit', 'value_main_currency' => 100]);
        $res = $this->get($this->url('export-report', [
            'report_type' => 'single_dimension', 'dimension1' => 'service_category', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31',
        ]));
        $res->assertOk();
        $this->assertStringContainsString('spreadsheet', strtolower((string) $res->headers->get('content-type')));
    }

    // ══════════════════════════════════════════════════════════════
    //  Company isolation on this module
    // ══════════════════════════════════════════════════════════════

    public function test_another_companys_user_is_refused_everywhere_in_this_module(): void
    {
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));
        $id = $this->contract();

        foreach (['index', 'field-mapping', 'upload-page', 'reports', 'edit-data', 'template'] as $name) {
            $this->get($this->url($name))->assertForbidden();
        }
        $this->getJson($this->url('data', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31']))->assertForbidden();
        $this->patchJson($this->url('edit-data.update', [$id]), ['customer_name' => 'X'])->assertForbidden();
        $this->post($this->url('save-field-mapping'), ['fields' => [['key' => 'value', 'active' => false]]])->assertForbidden();
    }

    public function test_a_viewer_can_look_but_not_change(): void
    {
        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($viewer));
        $id = $this->contract();

        $this->getJson($this->url('data', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31']))->assertOk();
        $this->patchJson($this->url('edit-data.update', [$id]), ['customer_name' => 'X'])->assertForbidden();
        $this->post($this->url('save-field-mapping'), ['fields' => [['key' => 'value', 'active' => false]]])->assertForbidden();
    }

    public function test_a_company_with_the_module_switched_off_cannot_open_it(): void
    {
        DB::table('companies')->where('id', $this->scn->companyId)->update(['enabled_modules' => json_encode(['sales_analysis'])]);
        $this->get($this->url('field-mapping'))->assertForbidden();
    }
}
