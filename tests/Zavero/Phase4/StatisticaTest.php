<?php

namespace Tests\Zavero\Phase4;

// ══════════════════════════════════════════════════════════════════
//  StatisticaTest  (Statistica — market data series)
//
//  Covers series and entries, importing CSV / Excel, the change figures,
//  the growth rates, the forecast (checked against a perfectly straight
//  line where the right answer is known), the date filter on the series
//  page, comparing series, and company isolation / permissions.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Zavero\Support\PlanScenario;
use Tests\Zavero\ZaveroTestCase;

class StatisticaTest extends ZaveroTestCase
{
    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function url(string $name, array $extra = [], ?int $company = null): string
    {
        return route("company.statistica.$name", array_merge([$company ?? $this->scn->companyId], $extra));
    }

    private function series(array $o = [], ?int $company = null): int
    {
        static $n = 0;
        return DB::table('statistica_series')->insertGetId($o + [
            'company_id' => $company ?? $this->scn->companyId, 'name' => 'Series ' . (++$n), 'category' => 'custom', 'unit' => 'EGP',
            'frequency' => 'daily', 'color' => '#3b82f6', 'is_active' => 1, 'sort_order' => $n, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function entry(int $series, string $date, float $value, ?string $notes = null): int
    {
        return DB::table('statistica_entries')->insertGetId([
            'series_id' => $series, 'entry_date' => $date, 'value' => $value, 'notes' => $notes,
            'created_by' => $this->scn->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function entries(int $series, array $byDate): void
    {
        foreach ($byDate as $d => $v) {
            $this->entry($series, $d, $v);
        }
    }

    private function show(int $series, array $q = []): array
    {
        return $this->withoutVite()->get($this->url('show', ['seriesId' => $series] + $q))->assertOk()->viewData('page')['props'];
    }

    private function arr($v)
    {
        return json_decode(json_encode($v), true);
    }

    private function validSeries(array $o = []): array
    {
        return $o + ['name' => 'USD / EGP', 'category' => 'fx_rates', 'frequency' => 'daily'];
    }

    private function user(string $role): int
    {
        return DB::table('users')->insertGetId([
            'company_id' => $this->scn->companyId, 'is_super_admin' => 0, 'role' => $role, 'is_active' => 1, 'name' => ucfirst($role),
            'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'), 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ── List ──────────────────────────────────────────────────────

    public function test_the_list_shows_this_companys_series_with_latest_value_and_change(): void
    {
        $other = new PlanScenario();
        $s     = $this->series(['name' => 'Gold']);
        $this->entries($s, ['2026-01-01' => 10, '2026-01-02' => 20, '2026-01-03' => 15]);
        $this->series(['name' => 'Theirs'], $other->companyId);

        $list = $this->arr($this->withoutVite()->get($this->url('index'))->assertOk()->viewData('page')['props']['series']);
        $this->assertCount(1, $list);
        $g = $list[0];
        $this->assertSame('Gold', $g['name']);
        $this->assertSame(3, $g['entry_count']);
        $this->assertEqualsWithDelta(15.0, $g['latest_value'], 0.001);
        $this->assertSame('2026-01-03', $g['latest_date']);
        $this->assertEqualsWithDelta(-5.0, $g['change'], 0.001);
        $this->assertEqualsWithDelta(-25.0, $g['change_pct'], 0.001);
        $this->assertCount(3, $g['sparkline']);
    }

    public function test_the_list_has_no_change_when_there_is_one_entry_or_the_previous_value_is_zero(): void
    {
        $one = $this->series(['name' => 'One']);
        $this->entry($one, '2026-01-01', 5);
        $zero = $this->series(['name' => 'Zero']);
        $this->entries($zero, ['2026-01-01' => 0, '2026-01-02' => 4]);
        $empty = $this->series(['name' => 'Empty']);

        $by = collect($this->arr($this->withoutVite()->get($this->url('index'))->viewData('page')['props']['series']))->keyBy('name');
        $this->assertNull($by['One']['change']);
        $this->assertNull($by['Zero']['change_pct'], 'no percentage from a zero base');
        $this->assertNull($by['Empty']['latest_value']);
        $this->assertSame(0, $by['Empty']['entry_count']);
    }

    public function test_the_sparkline_keeps_only_the_last_20_points_in_date_order(): void
    {
        $s = $this->series();
        foreach (range(1, 25) as $i) {
            $this->entry($s, Carbon::parse('2026-01-01')->addDays($i - 1)->format('Y-m-d'), $i);
        }
        $spark = $this->arr($this->withoutVite()->get($this->url('index'))->viewData('page')['props']['series'])[0]['sparkline'];
        $this->assertCount(20, $spark);
        $this->assertEqualsWithDelta(6.0, $spark[0]['value'], 0.001);
        $this->assertEqualsWithDelta(25.0, $spark[19]['value'], 0.001);
    }

    public function test_the_list_is_in_the_chosen_order(): void
    {
        $this->series(['name' => 'B', 'sort_order' => 2, 'category' => 'custom']);
        $this->series(['name' => 'A', 'sort_order' => 2, 'category' => 'custom']);
        $this->series(['name' => 'Z', 'sort_order' => 1, 'category' => 'custom']);
        $names = array_column($this->arr($this->withoutVite()->get($this->url('index'))->viewData('page')['props']['series']), 'name');
        $this->assertSame(['Z', 'A', 'B'], $names);
    }

    // ── Create / change / delete a series ─────────────────────────

    public function test_a_series_is_created_with_defaults_and_opens_its_page(): void
    {
        $res = $this->post($this->url('store'), $this->validSeries());
        $row = DB::table('statistica_series')->where('company_id', $this->scn->companyId)->first();
        $res->assertRedirect($this->url('show', ['seriesId' => $row->id]));
        $this->assertSame('#3b82f6', $row->color);
        $this->assertSame('', $row->unit);
        $this->assertSame(1, (int) $row->is_active);
        $this->assertSame(1, (int) $row->sort_order);

        $this->post($this->url('store'), $this->validSeries(['name' => 'Brent', 'category' => 'oil_energy', 'color' => '#111111', 'unit' => 'USD']));
        $this->assertSame(2, (int) DB::table('statistica_series')->where('name', 'Brent')->value('sort_order'));
    }

    public function test_series_rules(): void
    {
        $this->postJson($this->url('store'), $this->validSeries(['name' => '']))->assertStatus(422);
        $this->postJson($this->url('store'), $this->validSeries(['name' => str_repeat('x', 101)]))->assertStatus(422);
        $this->postJson($this->url('store'), $this->validSeries(['category' => 'crypto']))->assertStatus(422);
        $this->postJson($this->url('store'), $this->validSeries(['frequency' => 'hourly']))->assertStatus(422);
        $this->postJson($this->url('store'), $this->validSeries(['description' => str_repeat('x', 501)]))->assertStatus(422);
        $this->assertSame(0, DB::table('statistica_series')->where('company_id', $this->scn->companyId)->count());
    }

    public function test_a_series_can_be_changed_and_deleted_with_its_entries(): void
    {
        $s = $this->series(['name' => 'Old']);
        $e = $this->entry($s, '2026-01-01', 1);
        $this->put($this->url('update', ['seriesId' => $s]), $this->validSeries(['name' => 'New', 'frequency' => 'monthly']))->assertRedirect();
        $this->assertSame('New', DB::table('statistica_series')->where('id', $s)->value('name'));
        $this->assertSame('monthly', DB::table('statistica_series')->where('id', $s)->value('frequency'));
        $this->putJson($this->url('update', ['seriesId' => $s]), $this->validSeries(['frequency' => 'hourly']))->assertStatus(422);

        $this->delete($this->url('destroy', ['seriesId' => $s]))->assertRedirect($this->url('index'));
        $this->assertFalse(DB::table('statistica_series')->where('id', $s)->exists());
        $this->assertFalse(DB::table('statistica_entries')->where('id', $e)->exists());
    }

    // ── Entries ───────────────────────────────────────────────────

    public function test_an_entry_is_added_and_a_second_one_for_the_same_date_replaces_it(): void
    {
        $s = $this->series();
        $this->post($this->url('store-entry', ['seriesId' => $s]), ['entry_date' => '2026-01-05', 'value' => 30.55, 'notes' => 'first']);
        $this->post($this->url('store-entry', ['seriesId' => $s]), ['entry_date' => '2026-01-05', 'value' => 31.25]);
        $rows = DB::table('statistica_entries')->where('series_id', $s)->get();
        $this->assertCount(1, $rows);
        $this->assertEqualsWithDelta(31.25, (float) $rows[0]->value, 0.0001);
        $this->assertNull($rows[0]->notes, 'a re-save replaces the note too');
        $this->assertSame($this->scn->userId, (int) $rows[0]->created_by);
    }

    public function test_entry_rules(): void
    {
        $s = $this->series();
        $u = $this->url('store-entry', ['seriesId' => $s]);
        $this->postJson($u, ['entry_date' => 'soon', 'value' => 1])->assertStatus(422);
        $this->postJson($u, ['entry_date' => '2026-01-05', 'value' => 'abc'])->assertStatus(422);
        $this->postJson($u, ['entry_date' => '2026-01-05'])->assertStatus(422);
        $this->postJson($u, ['entry_date' => '2026-01-05', 'value' => 1, 'notes' => str_repeat('x', 501)])->assertStatus(422);
        $this->assertSame(0, DB::table('statistica_entries')->count());
    }

    public function test_an_entry_can_be_changed_but_not_moved_onto_a_date_that_already_has_a_value(): void
    {
        $s  = $this->series();
        $e1 = $this->entry($s, '2026-01-01', 1);
        $this->entry($s, '2026-01-02', 2);
        $u = $this->url('update-entry', ['seriesId' => $s, 'entryId' => $e1]);

        $this->putJson($u, ['entry_date' => '2026-01-01', 'value' => 9, 'notes' => 'edited'])->assertRedirect();
        $this->assertEqualsWithDelta(9.0, (float) DB::table('statistica_entries')->where('id', $e1)->value('value'), 0.001);
        $this->putJson($u, ['entry_date' => '2026-01-03', 'value' => 9])->assertRedirect();
        $this->assertSame('2026-01-03', DB::table('statistica_entries')->where('id', $e1)->value('entry_date'));

        $this->putJson($u, ['entry_date' => '2026-01-02', 'value' => 9])->assertStatus(422)->assertJsonValidationErrors('entry_date');
        $this->assertSame('2026-01-03', DB::table('statistica_entries')->where('id', $e1)->value('entry_date'));
    }

    public function test_an_entry_can_be_deleted_only_from_its_own_series(): void
    {
        $a  = $this->series();
        $b  = $this->series();
        $ea = $this->entry($a, '2026-01-01', 1);
        $eb = $this->entry($b, '2026-01-01', 2);
        $this->delete($this->url('destroy-entry', ['seriesId' => $a, 'entryId' => $eb]))->assertRedirect();
        $this->assertTrue(DB::table('statistica_entries')->where('id', $eb)->exists(), 'series B untouched');
        $this->delete($this->url('destroy-entry', ['seriesId' => $a, 'entryId' => $ea]))->assertRedirect();
        $this->assertFalse(DB::table('statistica_entries')->where('id', $ea)->exists());
    }

    public function test_bulk_delete_removes_only_the_chosen_entries_of_this_series(): void
    {
        $a  = $this->series();
        $b  = $this->series();
        $a1 = $this->entry($a, '2026-01-01', 1);
        $a2 = $this->entry($a, '2026-01-02', 2);
        $a3 = $this->entry($a, '2026-01-03', 3);
        $b1 = $this->entry($b, '2026-01-01', 4);

        $this->post($this->url('bulk-delete-entries', ['seriesId' => $a]), ['ids' => [$a1, $a2, $b1]])
            ->assertSessionHas('flash.success', '2 entries deleted.');
        $this->assertSame([$a3], DB::table('statistica_entries')->where('series_id', $a)->pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertTrue(DB::table('statistica_entries')->where('id', $b1)->exists());

        $this->post($this->url('bulk-delete-entries', ['seriesId' => $a]), ['ids' => [$a3]])->assertSessionHas('flash.success', '1 entry deleted.');
        $this->postJson($this->url('bulk-delete-entries', ['seriesId' => $a]), ['ids' => []])->assertStatus(422);
        $this->postJson($this->url('bulk-delete-entries', ['seriesId' => $a]), [])->assertStatus(422);
    }

    // ── Import ────────────────────────────────────────────────────

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('data.csv', $content);
    }

    public function test_a_csv_is_imported_skipping_bad_rows_and_replacing_existing_dates(): void
    {
        $s = $this->series();
        $this->entry($s, '2026-01-01', 99, 'keep me');
        $content = "\xEF\xBB\xBFDate,Value,Notes\n2026-01-01,10,x\n2026-01-02,abc,\n2026-01-03,12.5,\nnotadate,5,\n,7,\n";
        $this->post($this->url('import', ['seriesId' => $s]), ['file' => $this->csv($content)])
            ->assertSessionHas('flash.success', '2 entries imported, 2 skipped.');

        $rows = DB::table('statistica_entries')->where('series_id', $s)->orderBy('entry_date')->get();
        $this->assertSame(['2026-01-01', '2026-01-03'], $rows->pluck('entry_date')->all());
        $this->assertEqualsWithDelta(10.0, (float) $rows[0]->value, 0.001, 'the existing date is updated, not duplicated');
        $this->assertSame('keep me', $rows[0]->notes);
        $this->assertEqualsWithDelta(12.5, (float) $rows[1]->value, 0.001);
        $this->assertSame($this->scn->userId, (int) $rows[1]->created_by);

        $this->post($this->url('import', ['seriesId' => $s]), ['file' => $this->csv($content)]);
        $this->assertSame(2, DB::table('statistica_entries')->where('series_id', $s)->count(), 'importing the same file twice adds nothing');
    }

    public function test_the_template_is_a_csv_the_importer_can_read_back(): void
    {
        $res = $this->get($this->url('template'))->assertOk();
        $this->assertStringContainsString('csv', $res->headers->get('content-type'));
        $s = $this->series();
        $this->post($this->url('import', ['seriesId' => $s]), ['file' => $this->csv($res->getContent())])->assertSessionHas('flash.success', '3 entries imported, 0 skipped.');
    }

    public function test_an_excel_file_is_imported_with_real_dates_and_text_dates(): void
    {
        $s    = $this->series();
        $book = new Spreadsheet();
        $ws   = $book->getActiveSheet();
        $ws->fromArray([['Date', 'Value']], null, 'A1');
        $ws->setCellValue('A2', XlDate::PHPToExcel(Carbon::parse('2026-02-01')));
        $ws->getStyle('A2')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_YYYYMMDD);
        $ws->setCellValue('B2', 41.5);
        $ws->setCellValueExplicit('A3', '2026-02-02', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $ws->setCellValue('B3', 42);
        $path = sys_get_temp_dir() . '/stat_' . uniqid() . '.xlsx';
        (new Xlsx($book))->save($path);
        $this->tmp[] = $path;

        $this->post($this->url('import', ['seriesId' => $s]), ['file' => new UploadedFile($path, 'rates.xlsx', null, null, true)])
            ->assertSessionHas('flash.success', '2 entries imported, 0 skipped.');
        $this->assertEqualsWithDelta(41.5, (float) DB::table('statistica_entries')->where('series_id', $s)->where('entry_date', '2026-02-01')->value('value'), 0.001);
        $this->assertEqualsWithDelta(42.0, (float) DB::table('statistica_entries')->where('series_id', $s)->where('entry_date', '2026-02-02')->value('value'), 0.001);
    }

    public function test_import_refuses_other_file_types_and_a_missing_file(): void
    {
        $s = $this->series();
        $this->post($this->url('import', ['seriesId' => $s]), ['file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])->assertSessionHasErrors('file');
        $this->postJson($this->url('import', ['seriesId' => $s]), [])->assertStatus(422)->assertJsonValidationErrors('file');
        $this->assertSame(0, DB::table('statistica_entries')->count());
    }

    // ── Series page: filter, forecast, growth ─────────────────────

    public function test_the_page_defaults_to_the_last_year_but_forecast_and_growth_use_everything(): void
    {
        $s = $this->series();
        $this->entry($s, Carbon::now()->subYears(2)->format('Y-m-d'), 1);
        $this->entry($s, Carbon::now()->subDays(20)->format('Y-m-d'), 2);
        $this->entry($s, Carbon::now()->subDays(10)->format('Y-m-d'), 3);
        $this->entry($s, Carbon::now()->subDays(5)->format('Y-m-d'), 4);

        $p = $this->show($s);
        $this->assertSame('range', $p['filters']['mode']);
        $this->assertCount(3, $p['entries'], 'the two-year-old value is outside the default year');
        $this->assertNotEmpty($p['forecast'], '4 values in total are enough for a forecast');
        $this->assertCount(3, $this->arr($p['growth'])['pop'], 'growth is worked out from all 4 values');
    }

    public function test_an_explicit_date_range_filters_the_entries(): void
    {
        $s = $this->series();
        $this->entries($s, ['2026-01-01' => 1, '2026-02-01' => 2, '2026-03-01' => 3]);
        $p = $this->show($s, ['start_date' => '2026-01-15', 'end_date' => '2026-02-15']);
        $this->assertEquals([2.0], array_column($this->arr($p["entries"]), "value"));
        $this->assertSame('2026-01-15', $p['filters']['start_date']);
    }

    public function test_the_all_button_shows_every_entry(): void
    {
        $s = $this->series();
        $this->entries($s, ['2015-01-01' => 1, '2026-02-01' => 2]);
        $res = $this->withoutVite()->get($this->url('show', ['seriesId' => $s]) . '?start_date=&end_date=')->assertOk()->viewData('page')['props'];
        $this->assertSame('all', $res['filters']['mode']);
        $this->assertCount(2, $res['entries']);
    }

    public function test_entries_on_the_page_carry_who_added_them(): void
    {
        $s = $this->series();
        $this->entry($s, '2026-02-01', 2, 'a note');
        $e = $this->arr($this->show($s, ['start_date' => '2026-01-01', 'end_date' => '2026-12-31'])['entries'])[0];
        $this->assertSame(User::find($this->scn->userId)->name, $e['created_by_name']);
        $this->assertSame('a note', $e['notes']);
    }

    public function test_the_forecast_continues_a_straight_line_exactly(): void
    {
        $s = $this->series(['frequency' => 'daily']);
        $this->entries($s, ['2026-01-01' => 10, '2026-01-02' => 20, '2026-01-03' => 30, '2026-01-04' => 40, '2026-01-05' => 50]);
        $f = $this->arr($this->show($s, ['start_date' => '2026-01-01', 'end_date' => '2026-12-31'])['forecast']);

        $this->assertCount(30, $f);
        $this->assertSame('2026-01-06', $f[0]['date']);
        $this->assertEqualsWithDelta(60.0, $f[0]['value'], 0.001);
        $this->assertEqualsWithDelta(70.0, $f[1]['value'], 0.001);
        $this->assertEqualsWithDelta(350.0, $f[29]['value'], 0.001);

        // band = std dev (sqrt 200) x 1.96 x sqrt(h/5 x 2 + 0.1);  h = 1 → 19.6
        $this->assertEqualsWithDelta(79.6, $f[0]['upper'], 0.001);
        $this->assertEqualsWithDelta(40.4, $f[0]['lower'], 0.001);
        $this->assertGreaterThan($f[0]['upper'] - $f[0]['value'], $f[5]['upper'] - $f[5]['value'], 'the band widens further out');
    }

    public function test_the_forecast_horizon_and_step_depend_on_the_frequency(): void
    {
        foreach (['weekly' => [12, 7], 'monthly' => [6, 30], 'quarterly' => [4, 91]] as $freq => [$steps, $days]) {
            $s = $this->series(['frequency' => $freq]);
            $this->entries($s, ['2026-01-01' => 1, '2026-01-08' => 2, '2026-01-15' => 3, '2026-01-22' => 4]);
            $f = $this->arr($this->show($s, ['start_date' => '2026-01-01', 'end_date' => '2026-12-31'])['forecast']);
            $this->assertCount($steps, $f, $freq);
            $this->assertSame(Carbon::parse('2026-01-22')->addDays($days)->format('Y-m-d'), $f[0]['date'], $freq);
        }
    }

    public function test_the_lower_band_never_goes_below_zero_and_three_values_give_no_forecast(): void
    {
        $s = $this->series();
        $this->entries($s, ['2026-01-01' => 1, '2026-01-02' => 100, '2026-01-03' => 1, '2026-01-04' => 100]);
        $f = $this->arr($this->show($s, ['start_date' => '2026-01-01', 'end_date' => '2026-12-31'])['forecast']);
        foreach ($f as $point) {
            $this->assertGreaterThanOrEqual(0, $point['lower']);
        }

        $short = $this->series();
        $this->entries($short, ['2026-01-01' => 1, '2026-01-02' => 2, '2026-01-03' => 3]);
        $this->assertSame([], $this->arr($this->show($short, ['start_date' => '2026-01-01', 'end_date' => '2026-12-31'])['forecast']));
    }

    public function test_growth_rates_period_on_period_and_year_on_year(): void
    {
        $s = $this->series();
        $this->entries($s, ['2025-03-10' => 100, '2025-04-10' => 0, '2026-03-10' => 110, '2026-04-10' => 55]);
        $g = $this->arr($this->show($s, ['start_date' => '2025-01-01', 'end_date' => '2026-12-31'])['growth']);

        // 100 → 0 (-100%), then 0 → 110 is skipped (zero base), then 110 → 55 (-50%)
        $this->assertSame(['2025-04-10', '2026-04-10'], array_column($g['pop'], 'date'));
        $this->assertEqualsWithDelta(-100.0, $g['pop'][0]['pct'], 0.001);
        $this->assertEqualsWithDelta(-50.0, $g['pop'][1]['pct'], 0.001);
        $this->assertEqualsWithDelta(-55.0, $g['pop'][1]['change'], 0.001);

        // 2026-03-10 vs 2025-03-10 = +10%; 2026-04-10 vs 2025-04-10 has a zero base → skipped
        $this->assertSame(['2026-03-10'], array_column($g['yoy'], 'date'));
        $this->assertEqualsWithDelta(10.0, $g['yoy'][0]['pct'], 0.001);
    }

    public function test_one_entry_has_no_growth_figures(): void
    {
        $s = $this->series();
        $this->entry($s, '2026-01-01', 5);
        $this->assertSame([], $this->arr($this->show($s, ['start_date' => '2026-01-01', 'end_date' => '2026-12-31'])['growth']));
    }

    // ── Compare ───────────────────────────────────────────────────

    public function test_compare_lists_active_series_and_loads_the_chosen_ones(): void
    {
        $other = new PlanScenario();
        $a     = $this->series(['name' => 'Alpha']);
        $b     = $this->series(['name' => 'Beta']);
        $this->series(['name' => 'Retired', 'is_active' => 0]);
        $theirs = $this->series(['name' => 'Theirs'], $other->companyId);
        $this->entries($a, ['2026-01-01' => 1.5, '2026-01-02' => 2.5]);
        $this->entry($theirs, '2026-01-01', 999);

        $p = $this->withoutVite()->get($this->url('compare') . "?series=$a,$b,$theirs")->assertOk()->viewData('page')['props'];
        $this->assertSame(['Alpha', 'Beta'], array_column($this->arr($p['allSeries']), 'name'));
        $data = $this->arr($p['seriesData']);
        $this->assertSame(['Alpha', 'Beta'], array_column($data, 'name'), "the other company's series is ignored");
        $this->assertEqualsWithDelta(2.5, $data[0]['entries']['2026-01-02'], 0.001);
        $this->assertSame([$a, $b, $theirs], array_values($this->arr($p['selected'])));
    }

    public function test_compare_with_nothing_chosen_is_empty(): void
    {
        $this->series();
        $p = $this->withoutVite()->get($this->url('compare'))->assertOk()->viewData('page')['props'];
        $this->assertSame([], $this->arr($p['seriesData']));
    }

    // ── Isolation and permissions ─────────────────────────────────

    public function test_your_address_with_their_series_number_finds_nothing(): void
    {
        $other  = new PlanScenario();
        $theirs = $this->series(['name' => 'Theirs'], $other->companyId);
        $e      = $this->entry($theirs, '2026-01-01', 5);

        $this->get($this->url('show', ['seriesId' => $theirs]))->assertNotFound();
        $this->put($this->url('update', ['seriesId' => $theirs]), $this->validSeries(['name' => 'Hijacked']))->assertNotFound();
        $this->delete($this->url('destroy', ['seriesId' => $theirs]))->assertNotFound();
        $this->post($this->url('store-entry', ['seriesId' => $theirs]), ['entry_date' => '2026-01-02', 'value' => 1])->assertNotFound();
        $this->put($this->url('update-entry', ['seriesId' => $theirs, 'entryId' => $e]), ['entry_date' => '2026-01-01', 'value' => 1])->assertNotFound();
        $this->delete($this->url('destroy-entry', ['seriesId' => $theirs, 'entryId' => $e]))->assertNotFound();
        $this->post($this->url('bulk-delete-entries', ['seriesId' => $theirs]), ['ids' => [$e]])->assertNotFound();
        $this->post($this->url('import', ['seriesId' => $theirs]), ['file' => $this->csv("Date,Value\n2026-01-09,1\n")])->assertNotFound();

        $this->assertSame('Theirs', DB::table('statistica_series')->where('id', $theirs)->value('name'));
        $this->assertSame(1, DB::table('statistica_entries')->where('series_id', $theirs)->count());
    }

    public function test_another_companys_user_is_refused_everywhere_in_this_module(): void
    {
        $s = $this->series();
        $this->entry($s, '2026-01-01', 1);
        $other = new PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));
        foreach (['index', 'compare', 'template'] as $name) {
            $this->get($this->url($name))->assertForbidden();
        }
        $this->get($this->url('show', ['seriesId' => $s]))->assertForbidden();
        $this->post($this->url('store'), $this->validSeries())->assertForbidden();
        $this->delete($this->url('destroy', ['seriesId' => $s]))->assertForbidden();
        $this->assertTrue(DB::table('statistica_series')->where('id', $s)->exists());
    }

    public function test_a_viewer_can_look_but_not_change_and_a_switched_off_module_is_closed(): void
    {
        $s = $this->series(['name' => 'Keep']);
        $this->actingAs(User::find($this->user('viewer')));
        $this->withoutVite()->get($this->url('show', ['seriesId' => $s]))->assertOk();
        $this->post($this->url('store'), $this->validSeries())->assertForbidden();
        $this->put($this->url('update', ['seriesId' => $s]), $this->validSeries(['name' => 'Changed']))->assertForbidden();
        $this->post($this->url('store-entry', ['seriesId' => $s]), ['entry_date' => '2026-01-01', 'value' => 1])->assertForbidden();
        $this->delete($this->url('destroy', ['seriesId' => $s]))->assertForbidden();
        $this->assertSame('Keep', DB::table('statistica_series')->where('id', $s)->value('name'));

        $this->actingAs(User::find($this->scn->userId));
        DB::table('companies')->where('id', $this->scn->companyId)->update(['enabled_modules' => json_encode(['kpis'])]);
        $this->get($this->url('index'))->assertForbidden();
    }
}
