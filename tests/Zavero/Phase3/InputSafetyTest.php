<?php

namespace Tests\Zavero\Phase3;

// ══════════════════════════════════════════════════════════════════
//  InputSafetyTest  (Phase 3 - what happens when someone types or uploads something hostile)
//    1. Notes that contain program code must be cleaned before they are stored
//       (the dashboards show notes as formatted text).
//    2. Report settings (which column to total) must not be able to run SQL.
//    3. Uploaded files must really be Excel/CSV, and private files must be stored privately.
//    4. A module switched off for a company must be closed, not just hidden from the menu.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Zavero\ZaveroTestCase;

class InputSafetyTest extends ZaveroTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function base(): string { return '/companies/' . $this->scn->companyId; }

    public static function noteScreens(): array
    {
        return [
            'contracts'     => ['contracts',     'contract_dashboard_notes'],
            'sales'         => ['sales',         'sales_dashboard_notes'],
            'expenses'      => ['expenses',      'expense_dashboard_notes'],
            'profitability' => ['profitability', 'profitability_dashboard_notes'],
        ];
    }

    /** @dataProvider noteScreens */
    public function test_notes_are_cleaned_of_program_code(string $screen, string $table): void
    {
        $evil = '<p>Hello <b>team</b></p><script>alert(1)</script><img src=x onerror="alert(2)"><a href="javascript:alert(3)">x</a>';
        $this->post($this->base() . "/$screen/notes", ['date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'note' => $evil]);

        $stored = (string) DB::table($table)->where('company_id', $this->scn->companyId)->value('note');
        $this->assertNotSame('', $stored, 'the note was not saved at all');
        $this->assertStringNotContainsStringIgnoringCase('<script', $stored);
        $this->assertStringNotContainsStringIgnoringCase('onerror', $stored);
        $this->assertStringNotContainsStringIgnoringCase('javascript:', $stored);
        $this->assertStringContainsString('<b>team</b>', $stored, 'normal formatting must survive');
    }

    public function test_editing_a_note_is_cleaned_too(): void
    {
        $this->post($this->base() . '/contracts/notes', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'note' => '<p>ok</p>']);
        $id = DB::table('contract_dashboard_notes')->where('company_id', $this->scn->companyId)->value('id');
        $this->put($this->base() . "/contracts/notes/$id", ['note' => '<p>x</p><script>alert(1)</script>']);
        $this->assertStringNotContainsStringIgnoringCase('<script', (string) DB::table('contract_dashboard_notes')->where('id', $id)->value('note'));
    }

    public function test_a_sales_report_cannot_run_sql_through_the_metric(): void
    {
        $up = DB::table('sales_uploads')->insertGetId([
            'company_id' => $this->scn->companyId, 'file_path' => 'x', 'original_filename' => 'x.xlsx', 'stored_filename' => 'x',
            'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'Y-m-d', 'status' => 'done', 'row_count' => 1,
            'uploaded_by' => $this->scn->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('sales_data')->insert(['company_id' => $this->scn->companyId, 'upload_id' => $up, 'date' => '2026-03-01',
            'branch' => 'Cairo', 'net_sales_value' => 100, 'created_at' => now(), 'updated_at' => now()]);

        $payload = fn (array $o) => array_merge(['report_type' => 'single_dimension', 'date_from' => '2026-01-01', 'date_to' => '2026-12-31',
            'dimension1' => 'branch', 'metric' => 'net_sales_value'], $o);

        // Sanity: the honest request works.
        $ok = $this->postJson($this->base() . '/sales/reports', $payload([]));
        $this->assertContains($ok->getStatusCode(), [200, 302], 'honest report request failed: ' . $ok->getStatusCode());

        // The hostile one smuggles a sub-query that counts the users table into the total.
        $evil = $this->postJson($this->base() . '/sales/reports', $payload([
            'metric' => 'net_sales_value`) + (SELECT COUNT(*) FROM users) + SUM(`net_sales_value',
        ]));
        $this->assertSame(422, $evil->getStatusCode(), 'The report accepted SQL typed into the metric field.');

        $evil2 = $this->postJson($this->base() . '/sales/reports', $payload(['dimension1' => 'branch` as label, (SELECT 1) as x, `branch']));
        $this->assertSame(422, $evil2->getStatusCode(), 'The report accepted SQL typed into the dimension field.');
    }

    public function test_only_real_excel_files_are_accepted_by_the_uploads(): void
    {
        $fake = fn (string $name) => UploadedFile::fake()->createWithContent($name, '<?php echo "pwned"; ?>');
        foreach (['sales', 'contracts'] as $screen) {
            foreach (['shell.php', 'shell.xlsx'] as $name) {
                $r = $this->postJson($this->base() . "/$screen/upload", ['file' => $fake($name), 'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'Y-m-d']);
                $this->assertContains($r->getStatusCode(), [422, 302, 400, 500], "$screen accepted $name");
                $this->assertNotSame(200, $r->getStatusCode(), "$screen accepted a PHP file named $name");
            }
        }
        $r = $this->postJson($this->base() . '/expenses/upload', ['file' => $fake('shell.php')]);
        $this->assertSame(422, $r->getStatusCode(), 'expenses accepted a PHP file');
    }

    public function test_expense_files_are_not_stored_where_the_public_can_download_them(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $csv = UploadedFile::fake()->createWithContent('exp.csv', "date,category,amount\n2026-01-01,Rent,100\n");
        \Illuminate\Support\Facades\Bus::fake();
        $r = $this->post($this->base() . '/expenses/upload', ['file' => $csv, 'period_from' => '2026-01-01', 'period_to' => '2026-12-31', 'date_format' => 'YYYY-MM-DD']);
        $this->assertSame(302, $r->getStatusCode(), 'the upload itself must work');
        $this->assertCount(1, Storage::disk('local')->allFiles(), 'the file must be stored on the private disk');
        $this->assertSame([], Storage::disk('public')->allFiles(), 'Expense files were placed in the PUBLIC folder (downloadable without login).');
    }

    public function test_a_module_switched_off_is_closed_not_just_hidden(): void
    {
        DB::table('companies')->where('id', $this->scn->companyId)->update(['enabled_modules' => json_encode(['financial_studies'])]);
        foreach (['/contracts', '/sales', '/expenses', '/profitability', '/projects', '/statistica', '/tools/customer-credit'] as $path) {
            $this->assertSame(403, $this->get($this->base() . $path)->getStatusCode(), "$path opens although its module is switched off");
        }
        // the module that IS on still works
        $this->assertSame(200, $this->get($this->base() . '/plans')->getStatusCode());
    }

    public function test_the_loan_calculator_is_closed_when_its_module_is_off(): void
    {
        DB::table('companies')->where('id', $this->scn->companyId)->update(['enabled_modules' => json_encode(['financial_studies'])]);
        $this->assertSame(403, $this->get('/loan-engine')->getStatusCode());
    }
}
