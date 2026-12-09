<?php

namespace Tests\Zavero\Phase2;

// ══════════════════════════════════════════════════════════════════
//  EnterActualsTest
//
//  "Enter Actuals" is where the real figures for months already lived are
//  typed on the MASTER plan (revenue by service or customer, salary cost by
//  department, expenses, other revenue and costs, cash lines, balance sheet).
//  They can be typed on the screen or loaded from an Excel template.
//  Modified plans (Q1/Q2/Q3) then use them for their locked months.
//
//  Rules checked:
//    - what is typed is stored once per row and month; saving again updates
//    - what the screen shows is what was saved (round trip)
//    - bad input is refused (wrong number of months, negative revenue ...)
//    - the Excel template round-trips (download -> fill -> import) and a bad
//      file changes nothing
//    - the figures typed on the SCREEN's own rows reach the Modified plan's
//      Financial Results (revenue, salary cost, expenses)
//    - only the company's own users can read or change them
//
//  Findings pinned here
//    ZSP-021  FIXED. The "planned" salary now uses the plan's own gross-up
//             (net / (1 - tax% - insurance%)) and adds every title of the department.
//    ZSP-022  FIXED. Importing keeps the quantities saved on the screen.
//    ZSP-023  FIXED. The template carries the saved actuals, so a partly filled
//             workbook no longer wipes the other months.
// ══════════════════════════════════════════════════════════════════

use App\Jobs\RecalculateAllocationsJob;
use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class EnterActualsTest extends ZaveroTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // These tests save figures for all 12 months of 2026. Since 8 Dec 2026 a month that has
        // not ended cannot receive actuals, so the clock is set to after the plan year. The new
        // rule itself is tested in Plan/EnterActualsMonthLockTest.
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::create(2027, 1, 15, 12, 0, 0));
        Queue::fake();
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    private function url(FinancialAnnualPlan $plan, string $name = 'actuals'): string
    {
        return route("company.plans.$name", [$this->scn->companyId, $plan->id]);
    }

    /** Plan by service: one item at 100,000 a month, cash. [plan, serviceItemId] */
    private function plan(array $o = []): array
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['tax' => 0] + $o);
        $this->scn->forecast($plan, $si, $this->flat(100000));
        $this->scn->collectionTerm($plan, $si, 'cash');
        $this->scn->openingBalance($plan, ['cash' => 5000000, 'equity' => 5000000]);

        return [$plan, $si];
    }

    private function props(FinancialAnnualPlan $plan): array
    {
        return $this->withoutVite()->get($this->url($plan))->assertOk()->viewData('page')['props'];
    }

    /** 12 {quantity, value} months. */
    private function revMonths(array $values, float $qty = 0): array
    {
        return array_map(fn ($v) => ['quantity' => $qty, 'value' => $v], $values);
    }

    private function revenueEntry(int $si, array $values, float $qty = 0, array $more = []): array
    {
        return $more + ['service_item_id' => $si, 'customer_id' => null, 'is_new_customer' => false,
            'new_customer_slot' => 0, 'new_customer_name' => null, 'months' => $this->revMonths($values, $qty)];
    }

    private function section(int $sectionId, string $key, array $values): array
    {
        return ['section_id' => $sectionId, 'entity_key' => $key, 'months' => $values];
    }

    private function actualRows(FinancialAnnualPlan $plan)
    {
        return DB::table('plan_actuals')->where('plan_id', $plan->id);
    }

    // ── Saving revenue ───────────────────────────────────────────────

    public function test_revenue_actuals_are_stored_once_per_month_and_the_plan_is_marked(): void
    {
        [$plan, $si] = $this->plan();

        $this->post($this->url($plan, 'actuals.save'), ['revenue' => [$this->revenueEntry($si, [90000, 95000, 110000, 0, 0, 0, 0, 0, 0, 0, 0, 0], 4)]])
            ->assertRedirect($this->url($plan))->assertSessionHas('success');

        $rows = $this->actualRows($plan)->where('service_item_id', $si)->orderBy('month')->get();
        $this->assertCount(12, $rows);
        $this->assertMoney(90000, $rows[0]->value);
        $this->assertMoney(110000, $rows[2]->value);
        $this->assertMoney(4, $rows[0]->quantity);
        $this->assertTrue((bool) $plan->fresh()->has_actuals);
    }

    public function test_saving_again_updates_the_same_rows_and_never_duplicates(): void
    {
        [$plan, $si] = $this->plan();
        $this->post($this->url($plan, 'actuals.save'), ['revenue' => [$this->revenueEntry($si, $this->flat(1000))]]);
        $this->post($this->url($plan, 'actuals.save'), ['revenue' => [$this->revenueEntry($si, $this->flat(2000))]]);

        $this->assertSame(12, $this->actualRows($plan)->count());
        $this->assertMoney(2000, $this->actualRows($plan)->where('service_item_id', $si)->where('month', 7)->value('value'));
    }

    public function test_the_screen_shows_back_what_was_saved(): void
    {
        [$plan, $si] = $this->plan();
        $this->post($this->url($plan, 'actuals.save'), ['revenue' => [$this->revenueEntry($si, [90000, 95000, 110000, 0, 0, 0, 0, 0, 0, 0, 0, 0], 4)]]);

        $p = $this->props($plan);
        $row = $p['revenueRows'][0];
        $this->assertSame('service_item', $row['type']);
        $this->assertEquals(90000, $row['months'][0]['value']);
        $this->assertEquals(4, $row['months'][0]['quantity']);
        $this->assertEquals(110000, $row['months'][2]['value']);
        $this->assertCount(12, $p['monthLabels']);
        $this->assertSame('Jan 26', $p['monthLabels'][0]);
    }

    public function test_by_customer_rows_are_kept_per_customer_and_service_item(): void
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['basis' => 'by_customer', 'tax' => 0]);
        $a = $this->scn->customer('Alpha');
        $b = $this->scn->customer('Beta');
        $this->scn->forecast($plan, $si, $this->flat(10000), 0, 0, $a);
        $this->scn->forecast($plan, $si, $this->flat(20000), 0, 0, $b);

        $this->post($this->url($plan, 'actuals.save'), ['revenue' => [
            $this->revenueEntry($si, $this->flat(111), 0, ['customer_id' => $a]),
            $this->revenueEntry($si, $this->flat(222), 0, ['customer_id' => $b]),
        ]]);

        $this->assertSame(24, $this->actualRows($plan)->count());
        $this->assertMoney(111, $this->actualRows($plan)->where('customer_id', $a)->where('month', 1)->value('value'));
        $this->assertMoney(222, $this->actualRows($plan)->where('customer_id', $b)->where('month', 1)->value('value'));

        $rows = collect($this->props($plan)['revenueRows'])->where('type', 'customer')->keyBy('customer_name');
        $this->assertEquals(111, $rows['Alpha']['months'][3]['value']);
        $this->assertEquals(222, $rows['Beta']['months'][3]['value']);
    }

    public function test_a_new_customer_slot_keeps_the_name_typed_for_it(): void
    {
        $si   = $this->scn->serviceItem();
        $plan = $this->scn->plan(['basis' => 'by_customer', 'tax' => 0]);
        DB::table('financial_annual_plans')->where('id', $plan->id)->update(['new_customer_count' => 1]);
        DB::table('plan_selected_customers')->insert([
            'plan_id' => $plan->id, 'customer_id' => null, 'service_item_id' => $si, 'is_new_customer' => 1,
            'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->post($this->url($plan, 'actuals.save'), ['revenue' => [
            $this->revenueEntry($si, $this->flat(5000), 0, ['is_new_customer' => true, 'new_customer_slot' => 1, 'new_customer_name' => 'Delta Ltd']),
        ]]);

        $rows = collect($this->props($plan)['revenueRows'])->where('type', 'customer');
        $this->assertSame('Delta Ltd', $rows->first()['customer_name']);
        $this->assertEquals(5000, $rows->first()['months'][0]['value']);
    }

    // ── Saving other lines ───────────────────────────────────────────

    public function test_other_lines_are_stored_by_section_and_key_with_no_customer_or_service_item(): void
    {
        [$plan] = $this->plan();
        $this->post($this->url($plan, 'actuals.save'), ['sections' => [
            $this->section(10, 'mp_abc', [100, 200, 300, 0, 0, 0, 0, 0, 0, 0, 0, 0]),
            $this->section(40, 'bs_cash', $this->flat(-50)),
        ]])->assertRedirect();

        $r = $this->actualRows($plan)->where('new_customer_slot', 10)->where('new_customer_name', 'mp_abc')->orderBy('month')->get();
        $this->assertCount(12, $r);
        $this->assertNull($r[0]->customer_id);
        $this->assertNull($r[0]->service_item_id);
        $this->assertMoney(300, $r[2]->value);
        // Lines other than revenue may be negative (an overdraft, a loss).
        $this->assertMoney(-50, $this->actualRows($plan)->where('new_customer_slot', 40)->where('month', 5)->value('value'));
    }

    public function test_the_same_key_in_two_sections_stays_apart(): void
    {
        [$plan] = $this->plan();
        $this->post($this->url($plan, 'actuals.save'), ['sections' => [
            $this->section(20, 'same_key', $this->flat(1)),
            $this->section(30, 'same_key', $this->flat(2)),
        ]]);

        $this->assertSame(24, $this->actualRows($plan)->count());
        $this->assertMoney(1, $this->actualRows($plan)->where('new_customer_slot', 20)->where('month', 1)->value('value'));
        $this->assertMoney(2, $this->actualRows($plan)->where('new_customer_slot', 30)->where('month', 1)->value('value'));
    }

    public function test_the_page_hands_back_manpower_expense_cash_and_balance_sheet_rows(): void
    {
        [$plan] = $this->plan();
        $p = $this->props($plan);

        foreach (['revenueRows', 'manpowerRows', 'expenseRows', 'bonusRows', 'otherRevRows', 'otherRevCostRows', 'cashRows', 'bsRows'] as $k) {
            $this->assertArrayHasKey($k, $p, $k);
        }
        // Corporate income tax is always offered as a typed line.
        $this->assertContains('income_tax', array_column($p['expenseRows'], 'entity_key'));
    }

    // ── Refusing bad input ───────────────────────────────────────────

    public function test_revenue_with_the_wrong_number_of_months_is_refused(): void
    {
        [$plan, $si] = $this->plan();
        $entry = $this->revenueEntry($si, $this->flat(1));
        $entry['months'] = array_slice($entry['months'], 0, 11);

        $this->postJson($this->url($plan, 'actuals.save'), ['revenue' => [$entry]])->assertStatus(422)->assertJsonValidationErrors('revenue.0.months');
        $this->assertSame(0, $this->actualRows($plan)->count());
    }

    public function test_negative_revenue_is_refused(): void
    {
        [$plan, $si] = $this->plan();
        $v = $this->flat(1); $v[3] = -5;
        $this->postJson($this->url($plan, 'actuals.save'), ['revenue' => [$this->revenueEntry($si, $v)]])->assertStatus(422);
        $this->assertSame(0, $this->actualRows($plan)->count());
    }

    public function test_a_service_item_that_does_not_exist_is_refused(): void
    {
        [$plan] = $this->plan();
        $this->postJson($this->url($plan, 'actuals.save'), ['revenue' => [$this->revenueEntry(99999999, $this->flat(1))]])->assertStatus(422);
    }

    public function test_a_section_line_with_text_instead_of_a_number_is_refused(): void
    {
        [$plan] = $this->plan();
        $v = $this->flat(1); $v[0] = 'abc';
        $this->postJson($this->url($plan, 'actuals.save'), ['sections' => [$this->section(20, 'x', $v)]])->assertStatus(422);
        $this->assertSame(0, $this->actualRows($plan)->count());
    }

    public function test_saving_nothing_still_marks_actuals_done_without_touching_data(): void
    {
        [$plan, $si] = $this->plan();
        $this->post($this->url($plan, 'actuals.save'), ['revenue' => [$this->revenueEntry($si, $this->flat(7))]]);
        $this->post($this->url($plan, 'actuals.save'), [])->assertRedirect();

        $this->assertSame(12, $this->actualRows($plan)->count());
    }

    public function test_saving_asks_for_allocations_to_be_recalculated(): void
    {
        [$plan, $si] = $this->plan();
        $this->post($this->url($plan, 'actuals.save'), ['revenue' => [$this->revenueEntry($si, $this->flat(1))]]);

        Queue::assertPushed(RecalculateAllocationsJob::class, 1);
    }

    // ── Reaching the Modified plan ───────────────────────────────────

    public function test_what_is_typed_on_the_screens_own_rows_reaches_the_modified_plans_locked_months(): void
    {
        [$master, $si] = $this->plan();
        $dept = $this->scn->department('Finance', 'admin_general');
        $cat  = $this->scn->expenseCategory('Premises', 'admin_general');
        $item = $this->scn->expenseItem($cat, 'Rent');

        // 1 head, net 6,400, tax 10% + insurance 26% -> gross 10,000 a month. Rent 5,000 a month.
        $this->postJson(route('company.plans.manpower.save', [$this->scn->companyId, $master->id]), ['rows' => [[
            'title_name' => 'Accountant', 'department_name' => 'Finance', 'manpower_dept_id' => $dept,
            'net_salary' => 6400, 'salary_taxes_pct' => 10, 'social_insurance_pct' => 26, 'monthly_count' => $this->flat(1),
        ]]])->assertOk();
        $this->postJson(route('company.plans.manpower.calculate', [$this->scn->companyId, $master->id]))->assertOk();
        $this->postJson(route('company.plans.expenses.save', [$this->scn->companyId, $master->id]), ['rows' => [[
            'tab_type' => 'fixed_recurring', 'expense_category_id' => $cat, 'expense_item_id' => $item, 'amount' => 5000,
            'frequency' => 'monthly', 'start_month' => '2026-01', 'payment_policy' => ['preset' => 'cash'],
        ]], 'bonus_payment' => ['fixed_months' => [], 'variable_months' => []]])->assertOk();
        $this->postJson(route('company.plans.expenses.calculate', [$this->scn->companyId, $master->id]))->assertOk();

        // The screen's own keys - exactly what the browser would send back.
        $p = $this->props($master);
        $mpKey  = $p['manpowerRows'][0]['entity_key'];
        $expKey = collect($p['expenseRows'])->firstWhere('label', 'Rent')['entity_key'];

        $this->postJson(route('company.plans.create-modified', [$this->scn->companyId, $master->id]), ['name' => 'Q1'])->assertSessionHasNoErrors();
        $q1 = FinancialAnnualPlan::where('parent_plan_id', $master->id)->firstOrFail();

        $this->post($this->url($master, 'actuals.save'), [
            'revenue'  => [$this->revenueEntry($si, [90000, 95000, 110000, 0, 0, 0, 0, 0, 0, 0, 0, 0])],
            'sections' => [
                $this->section(10, $mpKey,  [9000, 9500, 9800, 0, 0, 0, 0, 0, 0, 0, 0, 0]),
                $this->section(20, $expKey, [4000, 4500, 5500, 0, 0, 0, 0, 0, 0, 0, 0, 0]),
            ],
        ])->assertRedirect();

        $pl = $this->scn->results($q1)['pl'];

        // Jan-Mar: what really happened. Apr-Dec: the plan.
        $this->assertMonths([90000, 95000, 110000, 100000, 100000, 100000, 100000, 100000, 100000, 100000, 100000, 100000], $pl['gross_revenue'], 'revenue');
        $this->assertMonths([9000, 9500, 9800, 10000, 10000, 10000, 10000, 10000, 10000, 10000, 10000, 10000], $pl['admin_manpower'], 'salary cost');
        $this->assertMonths([4000, 4500, 5500, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000, 5000], $pl['admin_expenses'], 'rent');
    }

    public function test_the_planned_salary_shown_is_the_plans_own_cost(): void
    {
        // ZSP-021 (fixed): net 6,400 with 10% tax and 26% insurance grosses up to 6,400 / 0.64 = 10,000.
        [$plan] = $this->plan();
        $dept = $this->scn->department('Finance', 'admin_general');
        $this->postJson(route('company.plans.manpower.save', [$this->scn->companyId, $plan->id]), ['rows' => [[
            'title_name' => 'Accountant', 'department_name' => 'Finance', 'manpower_dept_id' => $dept,
            'net_salary' => 6400, 'salary_taxes_pct' => 10, 'social_insurance_pct' => 26, 'monthly_count' => $this->flat(1),
        ]]])->assertOk();
        $this->postJson(route('company.plans.manpower.calculate', [$this->scn->companyId, $plan->id]))->assertOk();

        $shown = $this->props($plan)['manpowerRows'][0]['planned'][0];
        $this->assertMoney(10000, $shown);
        $this->assertMoney($this->scn->results($plan)['pl']['admin_manpower'][0], $shown);
    }

    public function test_the_planned_salary_adds_every_title_of_the_department_and_follows_headcount(): void
    {
        [$plan] = $this->plan();
        $dept = $this->scn->department('Finance', 'admin_general');
        $this->postJson(route('company.plans.manpower.save', [$this->scn->companyId, $plan->id]), ['rows' => [
            ['title_name' => 'Accountant', 'department_name' => 'Finance', 'manpower_dept_id' => $dept,
                'net_salary' => 6400, 'salary_taxes_pct' => 10, 'social_insurance_pct' => 26, 'monthly_count' => $this->flat(1)],
            ['title_name' => 'Clerk', 'department_name' => 'Finance', 'manpower_dept_id' => $dept,
                'net_salary' => 3200, 'salary_taxes_pct' => 10, 'social_insurance_pct' => 26, 'monthly_count' => [0, 2, 2, 2, 2, 2, 2, 2, 2, 2, 2, 2]],
        ]])->assertOk();
        $this->postJson(route('company.plans.manpower.calculate', [$this->scn->companyId, $plan->id]))->assertOk();

        $planned = $this->props($plan)['manpowerRows'][0]['planned'];
        $this->assertMoney(10000, $planned[0], 'January: accountant only');
        $this->assertMoney(10000 + 2 * 5000, $planned[1], 'February: accountant + two clerks (3,200 / 0.64 = 5,000 each)');
        $this->assertMoney($this->scn->results($plan)['pl']['admin_manpower'][1], $planned[1]);
    }

    // ── Excel template ───────────────────────────────────────────────

    /** Download the template and return [path, Spreadsheet]. */
    private function template(FinancialAnnualPlan $plan): array
    {
        $resp = $this->get($this->url($plan, 'actuals.template.download'))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'zsp').'.xlsx';
        file_put_contents($path, $resp->streamedContent());

        return [$path, IOFactory::load($path), $resp];
    }

    private function upload(FinancialAnnualPlan $plan, string $path, string $name = 'actuals.xlsx')
    {
        $file = new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        return $this->post($this->url($plan, 'actuals.template.import'), ['file' => $file], ['Accept' => 'application/json']);
    }

    /** Find the template row (1-based) of the revenue line for a service item. */
    private function revenueRow($sheet, int $si): int
    {
        for ($r = 5; $r <= $sheet->getHighestDataRow(); $r++) {
            if ($sheet->getCell([14, $r])->getValue() === 'revenue' && (int) $sheet->getCell([18, $r])->getValue() === $si) {
                return $r;
            }
        }
        $this->fail('revenue row not found in template');
    }

    public function test_the_template_is_an_excel_file_with_a_row_per_line_and_a_column_per_month(): void
    {
        [$plan, $si] = $this->plan();
        [$path, $book, $resp] = $this->template($plan);

        $this->assertStringContainsString('spreadsheetml.sheet', $resp->headers->get('Content-Type'));
        $this->assertStringContainsString('.xlsx', $resp->headers->get('Content-Disposition'));

        $sheet = $book->getSheetByName('Actuals Template');
        $this->assertNotNull($sheet);
        $this->assertSame('Row Name', $sheet->getCell('A4')->getValue());
        $this->assertSame('Jan 2026', $sheet->getCell([2, 4])->getValue());
        $this->assertSame('Dec 2026', $sheet->getCell([13, 4])->getValue());
        $this->assertSame('row_type', $sheet->getCell([14, 4])->getValue());

        $r = $this->revenueRow($sheet, $si);
        $this->assertStringContainsString('Advisory', (string) $sheet->getCell([1, $r])->getValue());
        unlink($path);
    }

    public function test_the_template_lists_the_plans_manpower_expense_and_balance_sheet_lines_once_each(): void
    {
        [$plan] = $this->plan();
        $cat  = $this->scn->expenseCategory('Premises', 'admin_general');
        $item = $this->scn->expenseItem($cat, 'Rent');
        $this->postJson(route('company.plans.expenses.save', [$this->scn->companyId, $plan->id]), ['rows' => [[
            'tab_type' => 'fixed_recurring', 'expense_category_id' => $cat, 'expense_item_id' => $item, 'amount' => 5000,
            'frequency' => 'monthly', 'start_month' => '2026-01', 'payment_policy' => ['preset' => 'cash'],
        ]], 'bonus_payment' => ['fixed_months' => [], 'variable_months' => []]])->assertOk();

        [$path, $book] = $this->template($plan);
        $sheet = $book->getSheetByName('Actuals Template');
        $keys = [];
        for ($r = 5; $r <= $sheet->getHighestDataRow(); $r++) {
            if ($sheet->getCell([14, $r])->getValue() === 'section') {
                $keys[] = $sheet->getCell([15, $r])->getValue().':'.$sheet->getCell([16, $r])->getValue();
            }
        }
        $this->assertContains('20:income_tax', $keys);
        $this->assertSame(count($keys), count(array_unique($keys)), 'no line listed twice');
        $this->assertNotEmpty(array_filter($keys, fn ($k) => str_starts_with($k, '20:exp_')), 'the rent line is there');
        $this->assertNotEmpty(array_filter($keys, fn ($k) => str_starts_with($k, '40:')), 'balance sheet lines are there');
        unlink($path);
    }

    public function test_filling_in_the_template_and_importing_stores_the_values(): void
    {
        [$plan, $si] = $this->plan();
        [$path, $book] = $this->template($plan);
        $sheet = $book->getSheetByName('Actuals Template');
        $r = $this->revenueRow($sheet, $si);
        foreach ([2 => 90000, 3 => 95000, 4 => 110000] as $col => $v) {
            $sheet->setCellValue([$col, $r], $v);
        }
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        $this->upload($plan, $path)->assertOk()->assertJsonPath('message', 'Actuals imported successfully.');

        $rows = $this->actualRows($plan)->where('service_item_id', $si)->orderBy('month')->get();
        $this->assertCount(12, $rows);
        $this->assertMoney(90000, $rows[0]->value);
        $this->assertMoney(110000, $rows[2]->value);
        $this->assertMoney(0, $rows[3]->value);
        $this->assertTrue((bool) $plan->fresh()->has_actuals);
        Queue::assertPushed(RecalculateAllocationsJob::class);
        unlink($path);
    }

    public function test_an_imported_figure_shows_on_the_screen(): void
    {
        [$plan, $si] = $this->plan();
        [$path, $book] = $this->template($plan);
        $sheet = $book->getSheetByName('Actuals Template');
        $sheet->setCellValue([2, $this->revenueRow($sheet, $si)], 123456);
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        $this->upload($plan, $path)->assertOk();

        $this->assertEquals(123456, $this->props($plan)['revenueRows'][0]['months'][0]['value']);
        unlink($path);
    }

    public function test_a_blank_cell_imports_as_zero_and_other_lines_import_by_section_and_key(): void
    {
        [$plan, $si] = $this->plan();
        [$path, $book] = $this->template($plan);
        $sheet = $book->getSheetByName('Actuals Template');
        // Find the income_tax line and fill March; leave Feb blank.
        for ($r = 5; $r <= $sheet->getHighestDataRow(); $r++) {
            if ($sheet->getCell([16, $r])->getValue() === 'income_tax') {
                $sheet->setCellValue([4, $r], 777);
                $sheet->setCellValue([3, $r], null);
            }
        }
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        $this->upload($plan, $path)->assertOk();

        $rows = $this->actualRows($plan)->where('new_customer_slot', 20)->where('new_customer_name', 'income_tax')->orderBy('month')->get();
        $this->assertCount(12, $rows);
        $this->assertMoney(0, $rows[1]->value);
        $this->assertMoney(777, $rows[2]->value);
        unlink($path);
    }

    public function test_a_negative_number_in_the_template_stops_the_whole_import(): void
    {
        [$plan, $si] = $this->plan();
        [$path, $book] = $this->template($plan);
        $sheet = $book->getSheetByName('Actuals Template');
        $r = $this->revenueRow($sheet, $si);
        $sheet->setCellValue([2, $r], 500);
        $sheet->setCellValue([3, $r], -1);
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        $resp = $this->upload($plan, $path)->assertStatus(422);
        $this->assertNotEmpty($resp->json('errors'));
        $this->assertSame(0, $this->actualRows($plan)->count(), 'nothing was saved, not even the good cell');
        unlink($path);
    }

    public function test_text_in_a_number_cell_stops_the_whole_import(): void
    {
        [$plan, $si] = $this->plan();
        [$path, $book] = $this->template($plan);
        $sheet = $book->getSheetByName('Actuals Template');
        $sheet->setCellValue([2, $this->revenueRow($sheet, $si)], 'n/a');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        $this->upload($plan, $path)->assertStatus(422);
        $this->assertSame(0, $this->actualRows($plan)->count());
        unlink($path);
    }

    public function test_a_file_that_is_not_an_excel_workbook_is_refused(): void
    {
        [$plan] = $this->plan();
        $path = tempnam(sys_get_temp_dir(), 'zsp').'.csv';
        file_put_contents($path, "a,b\n1,2\n");
        $file = new UploadedFile($path, 'actuals.csv', 'text/csv', null, true);

        $this->post($this->url($plan, 'actuals.template.import'), ['file' => $file], ['Accept' => 'application/json'])->assertStatus(422);
        unlink($path);
    }

    public function test_importing_twice_gives_the_same_result(): void
    {
        [$plan, $si] = $this->plan();
        [$path, $book] = $this->template($plan);
        $sheet = $book->getSheetByName('Actuals Template');
        $sheet->setCellValue([2, $this->revenueRow($sheet, $si)], 500);
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        $this->upload($plan, $path)->assertOk();
        $count = $this->actualRows($plan)->count();
        $this->upload($plan, $path)->assertOk();

        $this->assertSame($count, $this->actualRows($plan)->count());
        unlink($path);
    }

    public function test_importing_keeps_the_saved_quantities(): void
    {
        // ZSP-022 (fixed): the workbook carries revenue only, so a quantity saved on the screen stays.
        [$plan, $si] = $this->plan();
        $this->post($this->url($plan, 'actuals.save'), ['revenue' => [$this->revenueEntry($si, $this->flat(1000), 4)]]);
        [$path, $book] = $this->template($plan);
        $sheet = $book->getSheetByName('Actuals Template');
        $sheet->setCellValue([2, $this->revenueRow($sheet, $si)], 1500);
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        $this->upload($plan, $path)->assertOk();

        $rows = $this->actualRows($plan)->where('service_item_id', $si)->orderBy('month')->get();
        $this->assertMoney(1500, $rows[0]->value, 'new revenue');
        $this->assertMoney(4, $rows[0]->quantity, 'quantity kept');
        $this->assertMoney(4, $rows[11]->quantity, 'quantity kept in every month');
        $this->assertSame(12, $rows->count(), 'no duplicate rows');
        unlink($path);
    }

    public function test_a_month_never_saved_before_starts_with_quantity_zero(): void
    {
        [$plan, $si] = $this->plan();
        [$path, $book] = $this->template($plan);
        $sheet = $book->getSheetByName('Actuals Template');
        $sheet->setCellValue([2, $this->revenueRow($sheet, $si)], 700);
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        $this->upload($plan, $path)->assertOk();

        $this->assertMoney(0, $this->actualRows($plan)->where('service_item_id', $si)->where('month', 1)->value('quantity'));
        unlink($path);
    }

    public function test_the_template_carries_the_saved_actuals(): void
    {
        // ZSP-023 (fixed)
        [$plan, $si] = $this->plan();
        $this->post($this->url($plan, 'actuals.save'), ['revenue' => [$this->revenueEntry($si, [90000, 95000, 110000, 0, 0, 0, 0, 0, 0, 0, 0, 0])]]);
        [$path, $book] = $this->template($plan);
        $sheet = $book->getSheetByName('Actuals Template');
        $r = $this->revenueRow($sheet, $si);
        $this->assertEquals(90000, $sheet->getCell([2, $r])->getValue());
        $this->assertEquals(95000, $sheet->getCell([3, $r])->getValue());
        $this->assertEquals(110000, $sheet->getCell([4, $r])->getValue());
        unlink($path);
    }

    public function test_importing_a_partly_filled_template_keeps_the_months_already_saved(): void
    {
        [$plan, $si] = $this->plan();
        $this->post($this->url($plan, 'actuals.save'), ['revenue' => [$this->revenueEntry($si, [90000, 95000, 110000, 0, 0, 0, 0, 0, 0, 0, 0, 0])]]);

        [$path, $book] = $this->template($plan);
        $sheet = $book->getSheetByName('Actuals Template');
        $sheet->setCellValue([5, $this->revenueRow($sheet, $si)], 120000);   // the user types only April
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        $this->upload($plan, $path)->assertOk();

        $rows = $this->actualRows($plan)->where('service_item_id', $si)->orderBy('month')->get();
        $this->assertMoney(90000, $rows[0]->value, 'January kept');
        $this->assertMoney(95000, $rows[1]->value, 'February kept');
        $this->assertMoney(110000, $rows[2]->value, 'March kept');
        $this->assertMoney(120000, $rows[3]->value, 'April added');
        unlink($path);
    }

    public function test_other_lines_in_the_template_also_carry_what_is_saved(): void
    {
        // A manpower line saved on the screen shows up in the template and survives a partial import.
        [$plan] = $this->plan();
        $dept = $this->scn->department('Finance', 'admin_general');
        $this->postJson(route('company.plans.manpower.save', [$this->scn->companyId, $plan->id]), ['rows' => [[
            'title_name' => 'Accountant', 'department_name' => 'Finance', 'manpower_dept_id' => $dept,
            'net_salary' => 6400, 'salary_taxes_pct' => 10, 'social_insurance_pct' => 26, 'monthly_count' => $this->flat(1),
        ]]])->assertOk();
        $key = 'mp_'.md5('Finance');
        $this->post($this->url($plan, 'actuals.save'), ['sections' => [$this->section(10, $key, [9000, 9100, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0])]]);

        [$path, $book] = $this->template($plan);
        $sheet = $book->getSheetByName('Actuals Template');
        $row = null;
        for ($r = 5; $r <= $sheet->getHighestDataRow(); $r++) {
            if ($sheet->getCell([16, $r])->getValue() === $key) { $row = $r; }
        }
        $this->assertNotNull($row, 'the Finance salary line is in the template');
        $this->assertEquals(9000, $sheet->getCell([2, $row])->getValue());
        $sheet->setCellValue([4, $row], 9200);
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        $this->upload($plan, $path)->assertOk();

        $saved = DB::table('plan_actuals')->where('plan_id', $plan->id)->where('new_customer_slot', 10)->where('new_customer_name', $key)->orderBy('month')->pluck('value')->map(fn ($v) => (float) $v)->all();
        $this->assertSame([9000.0, 9100.0, 9200.0], array_slice($saved, 0, 3));
        unlink($path);
    }

    // ── Who may do this ──────────────────────────────────────────────

    public function test_another_companys_user_cannot_read_change_download_or_import(): void
    {
        [$plan, $si] = $this->plan();
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $this->get($this->url($plan))->assertForbidden();
        $this->post($this->url($plan, 'actuals.save'), ['revenue' => [$this->revenueEntry($si, $this->flat(1))]])->assertForbidden();
        $this->get($this->url($plan, 'actuals.template.download'))->assertForbidden();
        $this->post($this->url($plan, 'actuals.template.import'), [], ['Accept' => 'application/json'])->assertForbidden();
        $this->assertSame(0, $this->actualRows($plan)->count());
    }

    public function test_a_plan_cannot_be_reached_through_the_users_own_company_address(): void
    {
        [$plan] = $this->plan();
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));

        $url = route('company.plans.actuals', [$other->companyId, $plan->id]);
        $this->get($url)->assertNotFound();
    }
}
