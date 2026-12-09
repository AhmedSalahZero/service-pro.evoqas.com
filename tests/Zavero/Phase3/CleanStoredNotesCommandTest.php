<?php

namespace Tests\Zavero\Phase3;

// ══════════════════════════════════════════════════════════════════
//  CleanStoredNotesCommandTest
//
//  Notes saved before cleaning-on-save existed may still hold program code.
//  The one-time command `php artisan zavero:clean-notes` removes it from the
//  four dashboards' notes. Proves it cleans old notes, keeps formatting, keeps
//  already-clean notes untouched, and reports how many it changed.
// ══════════════════════════════════════════════════════════════════

use Illuminate\Support\Facades\DB;
use Tests\Zavero\ZaveroTestCase;

class CleanStoredNotesCommandTest extends ZaveroTestCase
{
    private const TABLES = ['contract_dashboard_notes', 'sales_dashboard_notes', 'expense_dashboard_notes', 'profitability_dashboard_notes'];

    private function note(string $table, string $text): int
    {
        return DB::table($table)->insertGetId([
            'company_id' => $this->scn->companyId, 'date_from' => '2026-01-01', 'date_to' => '2026-12-31',
            'note' => $text, 'created_by' => $this->scn->userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_old_notes_are_cleaned_in_all_four_dashboards_and_formatting_stays(): void
    {
        $dirty = '<p><b>Good</b> note</p><script>alert(1)</script><img src=x onerror="alert(2)">';
        $ids = [];
        foreach (self::TABLES as $t) {
            $ids[$t] = $this->note($t, $dirty);
        }

        $this->artisan('zavero:clean-notes')->expectsOutputToContain('4 note(s) were cleaned')->assertExitCode(0);

        foreach (self::TABLES as $t) {
            $saved = DB::table($t)->where('id', $ids[$t])->value('note');
            $this->assertStringNotContainsString('<script', $saved, "$t still holds a script");
            $this->assertStringNotContainsString('onerror', $saved, "$t still holds an event handler");
            $this->assertStringContainsString('<b>Good</b>', $saved, "$t lost its formatting");
        }
    }

    public function test_a_clean_note_is_left_alone_and_counted_as_zero(): void
    {
        $id = $this->note('sales_dashboard_notes', \App\Support\HtmlSanitizer::clean('<p>Plain <i>text</i></p>'));   // already in its cleaned form
        $before = DB::table('sales_dashboard_notes')->where('id', $id)->value('note');

        $this->artisan('zavero:clean-notes')->expectsOutputToContain('0 note(s) were cleaned')->assertExitCode(0);

        $this->assertSame($before, DB::table('sales_dashboard_notes')->where('id', $id)->value('note'));
    }
}
