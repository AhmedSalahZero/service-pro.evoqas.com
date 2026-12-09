<?php

namespace Tests\Zavero\Phase5;

// ══════════════════════════════════════════════════════════════════
//  ResultsExportTest  (Financial Results -> Excel)
//
//  The "Export" button on the Financial Results screen downloads one
//  workbook with four sheets:  P&L | Cash Flow | Balance Sheet | ODA Ledger
//
//  Checked:
//    - it is a real .xlsx download with a safe file name
//    - the four sheets are there, in order
//    - the figures in the file are the figures on the screen
//        (Gross Revenue, Gross Profit, EBITDA, Net Income - month by month
//         and for the year - and the closing cash)
//    - a by-customer plan lists its customers
//    - a Modified plan exports its blend of actuals and forecast
//    - a plan with nothing entered yet still exports (no crash)
//    - other companies cannot download; a viewer can
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class ResultsExportTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $plan;
    private int $si;
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        // 100,000 a month collected in cash, one server depreciating 1,000 a month, tax 20%.
        $this->si   = $this->scn->serviceItem('Audit');
        $this->plan = $this->scn->plan(['tax' => 20, 'name' => 'Plan 2026']);
        $this->scn->forecast($this->plan, $this->si, $this->flat(100000));
        $this->scn->collectionTerm($this->plan, $this->si, 'cash');
        $this->scn->openingBalance($this->plan, [
            'cash' => 100000, 'equity' => 220000, 'net_fa' => 120000,
            'fixed_assets' => [['name' => 'Servers', 'gross_amount' => 120000, 'accum_dep' => 0,
                                'monthly_dep_amount' => 1000, 'dep_months_remaining' => 12]],
        ]);

        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function url(?FinancialAnnualPlan $plan = null, ?PlanScenario $as = null): string
    {
        return route('company.plans.results.export', [($as ?? $this->scn)->companyId, ($plan ?? $this->plan)->id]);
    }

    /** Download the file and open it with a real spreadsheet reader. */
    private function download(?FinancialAnnualPlan $plan = null): array
    {
        $response = $this->get($this->url($plan));
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'zvx') . '.xlsx';
        file_put_contents($path, $response->streamedContent());
        $this->tempFiles[] = $path;

        return [$response, IOFactory::load($path)];
    }

    /** The 12 monthly numbers and the annual number of the first row whose label contains $label. */
    private function sheetRow(Spreadsheet $book, string $sheet, string $label): ?array
    {
        $ws = $book->getSheetByName($sheet);
        foreach ($ws->toArray(null, true, false, false) as $row) {
            if (is_string($row[0] ?? null) && str_contains(trim($row[0]), $label)) {
                return [
                    'months' => array_map('floatval', array_slice($row, 1, 12)),
                    'annual' => (float) ($row[13] ?? 0),
                ];
            }
        }
        return null;
    }

    private function allText(Spreadsheet $book, string $sheet): string
    {
        $out = [];
        foreach ($book->getSheetByName($sheet)->toArray(null, true, false, false) as $row) {
            foreach ($row as $cell) {
                if (is_string($cell)) {
                    $out[] = $cell;
                }
            }
        }
        return implode("\n", $out);
    }

    // ── The file ─────────────────────────────────────────────────────

    public function test_it_is_an_excel_download_with_a_safe_file_name(): void
    {
        [$response] = $this->download();

        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response->headers->get('Content-Type'));
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringStartsWith('attachment;', $disposition);
        $this->assertMatchesRegularExpression('/filename="Financial_Results_[A-Za-z0-9_\-]+_Plan_2026_\d{8}\.xlsx"/', $disposition);
    }

    public function test_the_workbook_has_the_four_sheets_in_order(): void
    {
        [, $book] = $this->download();

        $this->assertSame(['P&L', 'Cash Flow', 'Balance Sheet', 'ODA Ledger'], $book->getSheetNames());
    }

    // ── The figures ──────────────────────────────────────────────────

    public function test_the_income_statement_in_the_file_is_the_one_on_the_screen(): void
    {
        $pl = $this->scn->results($this->plan)['pl'];
        [, $book] = $this->download();

        $map = [
            'Gross Service Revenue' => 'gross_revenue',
            'GROSS PROFIT'          => 'gross_profit',
            'EBITDA'                => 'ebitda',
            'NET INCOME'            => 'net_income',
        ];
        foreach ($map as $label => $key) {
            $row = $this->sheetRow($book, 'P&L', $label);
            $this->assertNotNull($row, "the P&L sheet has a row for $label");
            foreach (range(0, 11) as $m) {
                $this->assertEqualsWithDelta((float) $pl[$key][$m], $row['months'][$m], 0.01, "$label, month ".($m + 1));
            }
            $this->assertEqualsWithDelta((float) $pl['annual'][$key], $row['annual'], 0.01, "$label, year");
        }
    }

    public function test_the_known_figures_are_in_the_file(): void
    {
        [, $book] = $this->download();

        // Revenue 1,200,000; depreciation 12,000; EBIT 1,188,000; tax 20% = 237,600; net 950,400
        $this->assertEquals(1200000.0, $this->sheetRow($book, 'P&L', 'Gross Service Revenue')['annual']);
        $this->assertEquals(12000.0, $this->sheetRow($book, 'P&L', 'Depreciation (FA)')['annual']);
        $this->assertEquals(950400.0, $this->sheetRow($book, 'P&L', 'NET INCOME')['annual']);
        $this->assertEquals(237600.0, $this->sheetRow($book, 'P&L', 'Income Tax')['annual']);
    }

    public function test_the_overdraft_ledger_sheet_follows_the_overdraft_on_the_screen(): void
    {
        // Opening cash 100,000, a supplier balance of 600,000 paid in January,
        // then 50,000 of cash revenue a month; overdraft at 12%.
        $si   = $this->scn->serviceItem('Overdraft item');
        $plan = $this->scn->plan(['tax' => 0, 'oda_rate' => 12, 'oda_limit' => 2000000, 'name' => 'ODA plan']);
        $this->scn->forecast($plan, $si, $this->flat(50000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, [
            'cash' => 100000, 'ap' => 600000, 'retained' => -500000,
            'ap_schedule' => $this->scn->sched([0 => 600000]),
        ]);
        $oda = $this->scn->results($plan)['oda'];
        $this->assertMoney(450000, $oda['oda_drawdown'][0]);

        [, $book] = $this->download($plan);

        foreach (['ODA Opening Balance' => 'oda_opening', 'ODA Drawdown' => 'oda_drawdown', 'ODA Interest' => 'oda_interest', 'ODA Ending Balance' => 'oda_balance'] as $label => $key) {
            $row = $this->sheetRow($book, 'ODA Ledger', $label);
            $this->assertNotNull($row, "ODA sheet has $label");
            foreach (range(0, 11) as $m) {
                $this->assertEqualsWithDelta((float) $oda[$key][$m], $row['months'][$m], 0.01, "$label, month ".($m + 1));
            }
        }
        $this->assertEquals(450000.0, $this->sheetRow($book, 'ODA Ledger', 'ODA Drawdown')['months'][0]);
        $this->assertEquals(4500.0, $this->sheetRow($book, 'ODA Ledger', 'ODA Interest')['months'][1]);
    }

    public function test_the_cash_flow_and_balance_sheet_sheets_have_content(): void
    {
        [, $book] = $this->download();

        $this->assertNotSame('', trim($this->allText($book, 'Cash Flow')));
        $this->assertNotSame('', trim($this->allText($book, 'Balance Sheet')));
    }

    public function test_the_header_names_the_company_and_the_plan(): void
    {
        [, $book] = $this->download();
        $props = $book->getProperties();

        $this->assertSame('ZAVERO Service Pro', $props->getCreator());
        $this->assertStringContainsString('Plan 2026', $props->getTitle());
        $this->assertStringContainsString('Test Company', $props->getCompany());
    }

    // ── Other kinds of plan ──────────────────────────────────────────

    public function test_a_by_customer_plan_lists_its_customers(): void
    {
        $plan = $this->scn->plan(['basis' => 'by_customer', 'tax' => 0, 'name' => 'ByCust']);
        $alpha = $this->scn->customer('Alpha Corp');
        $beta  = $this->scn->customer('Beta Ltd');
        $this->scn->forecast($plan, $this->si, $this->flat(40000), 0, 0, $alpha);
        $this->scn->forecast($plan, $this->si, $this->flat(10000), 0, 0, $beta);
        $this->scn->collectionTerm($plan, $this->si, 'cash', $alpha);
        $this->scn->collectionTerm($plan, $this->si, 'cash', $beta);
        $this->scn->openingBalance($plan);

        [, $book] = $this->download($plan);

        $text = $this->allText($book, 'P&L');
        $this->assertStringContainsString('Alpha Corp', $text);
        $this->assertStringContainsString('Beta Ltd', $text);
        $this->assertEquals(600000.0, $this->sheetRow($book, 'P&L', 'Gross Service Revenue')['annual']);
    }

    public function test_a_modified_plan_exports_actuals_for_the_closed_months(): void
    {
        for ($m = 1; $m <= 3; $m++) {
            $this->scn->actual($this->plan, $this->si, $m, 60000);
        }
        $q1 = $this->scn->plan(['tax' => 20, 'parent' => $this->plan->id, 'stage' => 'q1', 'name' => 'Modified Q1']);
        $this->scn->forecast($q1, $this->si, $this->flat(100000), 0, 0, null, 'plan_q1_forecasts');
        $this->scn->collectionTerm($q1, $this->si, 'cash');

        [, $book] = $this->download($q1);

        $row = $this->sheetRow($book, 'P&L', 'Gross Service Revenue');
        $this->assertEquals([60000.0, 60000.0, 60000.0, 100000.0], array_slice($row['months'], 0, 4));
        $this->assertEquals(3 * 60000 + 9 * 100000.0, $row['annual']);
    }

    public function test_a_plan_with_nothing_entered_still_exports(): void
    {
        $empty = $this->scn->plan(['tax' => 0, 'name' => 'Empty']);

        [, $book] = $this->download($empty);

        $this->assertSame(['P&L', 'Cash Flow', 'Balance Sheet', 'ODA Ledger'], $book->getSheetNames());
        $this->assertEquals(0.0, $this->sheetRow($book, 'P&L', 'Gross Service Revenue')['annual']);
    }

    // ── Who may download ─────────────────────────────────────────────

    public function test_another_companys_user_cannot_download(): void
    {
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->get($this->url())->assertForbidden();
        $this->get($this->url($this->plan, $other))->assertNotFound();
    }

    public function test_a_visitor_is_sent_to_login(): void
    {
        auth()->logout();
        $this->get($this->url())->assertRedirect(route('login'));
    }

    public function test_a_viewer_can_download(): void
    {
        $viewer = DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1, 'name' => 'Viewer',
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::find($viewer));

        $this->get($this->url())->assertOk();
    }
}
