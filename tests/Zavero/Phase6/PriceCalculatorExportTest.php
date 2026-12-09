<?php

namespace Tests\Zavero\Phase6;

// ══════════════════════════════════════════════════════════════════
//  PriceCalculatorExportTest  (Price Calculator - Excel file)
//
//  Two downloads: a SAVED calculator (by its id) and what is on the screen
//  right now (nothing saved). Both give the same workbook, and the figures in
//  it are the ones the server worked out.
//
//  Worked example (same as the other Price Calculator tests): price 18,461.54,
//  with VAT 21,046.15, net profit 3,692.31, fixed cost 12,000.
// ══════════════════════════════════════════════════════════════════

use App\Models\PricingCalculator;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class PriceCalculatorExportTest extends ZaveroTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionService::flush();
        $this->admin = User::findOrFail($this->scn->userId);
    }

    private function url(string $path = '', ?PlanScenario $c = null): string
    {
        $c ??= $this->scn;
        return "/companies/{$c->companyId}/tools/price-calculator" . $path;
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'name' => 'Audit', 'calc_date' => '2026-12-07', 'delivery_days' => 10,
            'corporate_tax_pct' => 20, 'net_profit_pct' => 20, 'vat_pct' => 14, 'price_sensitivity_pct' => 10,
            'lines' => [
                ['line_group' => 'manpower', 'label' => 'Consultant', 'quantity' => 10, 'unit_cost' => 1000],
                ['line_group' => 'other_direct', 'label' => 'Travel', 'quantity' => 1, 'unit_cost' => 2000, 'pct_of_price' => 0],
                ['line_group' => 'sales_marketing', 'label' => 'Commission', 'quantity' => 0, 'unit_cost' => 0, 'pct_of_price' => 10],
            ],
        ], $over);
    }

    /** Open the downloaded file and return the sheet. */
    private function sheet($response): array
    {
        $response->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'zpc') . '.xlsx';
        file_put_contents($path, $response->streamedContent());
        $ws = IOFactory::load($path)->getActiveSheet();
        unlink($path);
        return [$ws, $response];
    }

    /** Find the value next to a label in column A (column B), or null. */
    private function valueOf(Worksheet $ws, string $label, int $nth = 1)
    {
        $seen = 0;
        foreach ($ws->toArray(null, true, false, false) as $row) {
            if (($row[0] ?? null) === $label && ++$seen === $nth) {
                return $row[1] ?? null;
            }
        }
        return null;
    }

    private function column(Worksheet $ws, int $col = 0): array
    {
        return array_map(fn ($r) => $r[$col] ?? null, $ws->toArray(null, true, false, false));
    }

    public function test_a_saved_calculator_downloads_as_excel_with_a_safe_name(): void
    {
        $id = $this->actingAs($this->admin)->postJson($this->url(), $this->payload())->json('id');
        [$ws, $resp] = $this->sheet($this->actingAs($this->admin)->get($this->url("/{$id}/export")));

        $this->assertStringContainsString('spreadsheetml.sheet', $resp->headers->get('Content-Type'));
        $this->assertStringContainsString('PriceCalc Audit', $resp->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.xlsx', $resp->headers->get('Content-Disposition'));
        $this->assertSame('Price Calculation', $ws->getTitle());
    }

    public function test_the_file_has_the_server_figures(): void
    {
        $id = $this->actingAs($this->admin)->postJson($this->url(), $this->payload())->json('id');
        [$ws] = $this->sheet($this->actingAs($this->admin)->get($this->url("/{$id}/export")));

        $this->assertEqualsWithDelta(12000, $this->valueOf($ws, 'Total fixed cost'), 0.005);
        $this->assertEqualsWithDelta(18461.54, $this->valueOf($ws, 'Price without VAT'), 0.005);
        $this->assertEqualsWithDelta(21046.15, $this->valueOf($ws, 'Price with VAT'), 0.005);
        $this->assertEqualsWithDelta(3692.31, $this->valueOf($ws, 'Net profit'), 0.005);
        $this->assertEqualsWithDelta(1846.15, $this->valueOf($ws, 'Price per day (no VAT)'), 0.005);
        // second "Net profit" block is the sensitivity case (+10% price)
        $this->assertEqualsWithDelta(5021.54, $this->valueOf($ws, 'Net profit', 2), 0.005);
    }

    public function test_every_cost_type_gets_its_own_block_with_a_subtotal(): void
    {
        $id = $this->actingAs($this->admin)->postJson($this->url(), $this->payload())->json('id');
        [$ws] = $this->sheet($this->actingAs($this->admin)->get($this->url("/{$id}/export")));
        $a = $this->column($ws);

        foreach (['Direct Manpower', 'Other Direct Operating Costs', 'Sales & Marketing', 'Consultant', 'Travel', 'Commission'] as $text) {
            $this->assertContains($text, $a);
        }
        // groups with no lines are not printed
        $this->assertNotContains('Freelancers', $a);
        $this->assertNotContains('General & Administrative', $a);
        $this->assertSame(3, count(array_keys($a, 'Subtotal', true)));
    }

    public function test_details_and_company_are_in_the_header(): void
    {
        $si = $this->scn->serviceItem('Advisory');
        $id = $this->actingAs($this->admin)->postJson($this->url(), $this->payload(['service_item_id' => $si, 'service_nature' => 'retainer']))->json('id');
        [$ws] = $this->sheet($this->actingAs($this->admin)->get($this->url("/{$id}/export")));

        $this->assertSame('Audit', $this->valueOf($ws, 'Calculator'));
        $this->assertSame('Advisory', $this->valueOf($ws, 'Service item'));
        $this->assertSame('Consulting', $this->valueOf($ws, 'Service category'));
        $this->assertSame('Retainer', $this->valueOf($ws, 'Service nature'));
        $this->assertSame('EGP', $this->valueOf($ws, 'Currency'));
        $this->assertStringContainsString('Test Company', (string) $this->valueOf($ws, 'Company'));
        $this->assertEqualsWithDelta(10, $this->valueOf($ws, 'Delivery days'), 0.001);
    }

    public function test_another_currency_block_appears_only_when_chosen(): void
    {
        $plain = $this->actingAs($this->admin)->postJson($this->url(), $this->payload())->json('id');
        [$ws] = $this->sheet($this->actingAs($this->admin)->get($this->url("/{$plain}/export")));
        $this->assertEmpty(array_filter($this->column($ws), fn ($v) => is_string($v) && str_starts_with($v, 'In USD')));

        $usd = $this->actingAs($this->admin)->postJson($this->url(), $this->payload(['foreign_currency' => 'USD', 'exchange_rate' => 50]))->json('id');
        [$ws] = $this->sheet($this->actingAs($this->admin)->get($this->url("/{$usd}/export")));
        $block = array_values(array_filter($this->column($ws), fn ($v) => is_string($v) && str_starts_with($v, 'In USD')));
        $this->assertCount(1, $block);
        $this->assertEqualsWithDelta(369.23, $this->valueOf($ws, 'Price without VAT', 3), 0.005);
    }

    public function test_the_screen_can_be_downloaded_without_saving(): void
    {
        $before = PricingCalculator::count();
        [$ws, $resp] = $this->sheet($this->actingAs($this->admin)->post($this->url('/export'), $this->payload()));

        $this->assertSame($before, PricingCalculator::count());
        $this->assertEqualsWithDelta(18461.54, $this->valueOf($ws, 'Price without VAT'), 0.005);
        $this->assertStringContainsString('PriceCalc Audit', $resp->headers->get('Content-Disposition'));
    }

    public function test_the_screen_download_works_without_a_name_and_ignores_freelancers_when_off(): void
    {
        $lines = $this->payload()['lines'];
        $lines[] = ['line_group' => 'freelancer', 'label' => 'Freelancer', 'quantity' => 5, 'unit_cost' => 400];
        $body = $this->payload(['lines' => $lines]);
        unset($body['name'], $body['calc_date']);

        [$ws] = $this->sheet($this->actingAs($this->admin)->post($this->url('/export'), $body));
        $this->assertEqualsWithDelta(12000, $this->valueOf($ws, 'Total fixed cost'), 0.005);
        $this->assertNotContains('Freelancers', $this->column($ws));
    }

    public function test_a_label_that_looks_like_a_formula_stays_text(): void
    {
        $lines = $this->payload()['lines'];
        $lines[1]['label'] = '=1+1';
        [$ws] = $this->sheet($this->actingAs($this->admin)->post($this->url('/export'), $this->payload(['lines' => $lines])));
        $this->assertContains('=1+1', $this->column($ws));
    }

    public function test_bad_input_gives_a_plain_message_not_a_crash(): void
    {
        $this->actingAs($this->admin)->postJson($this->url('/export'), [])->assertStatus(422);
        $r = $this->actingAs($this->admin)->postJson($this->url('/export'), $this->payload(['net_profit_pct' => 95, 'corporate_tax_pct' => 0]));
        $r->assertStatus(422);
        $this->assertStringContainsString('100%', $r->json('message'));
    }

    public function test_unknown_ids_give_404(): void
    {
        $this->actingAs($this->admin)->get($this->url('/999999/export'))->assertNotFound();
    }

    public function test_another_company_cannot_download_or_use_the_screen_export(): void
    {
        $id = $this->actingAs($this->admin)->postJson($this->url(), $this->payload())->json('id');
        $other = new PlanScenario();
        $stranger = User::findOrFail($other->userId);

        $this->actingAs($stranger)->get($this->url("/{$id}/export"))->assertForbidden();
        $this->actingAs($stranger)->post($this->url('/export'), $this->payload())->assertForbidden();
        // own address, their calculator number: not found
        $this->actingAs($stranger)->get($this->url("/{$id}/export", $other))->assertNotFound();
    }

    public function test_a_viewer_can_download(): void
    {
        $id = $this->actingAs($this->admin)->postJson($this->url(), $this->payload())->json('id');
        $viewer = User::findOrFail(DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => 'viewer', 'is_active' => 1,
            'name' => 'Viewer', 'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'),
            'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]));

        $this->actingAs($viewer)->get($this->url("/{$id}/export"))->assertOk();
        $this->actingAs($viewer)->post($this->url('/export'), $this->payload())->assertOk();
    }
}
