<?php

namespace Tests\Zavero\Phase3;

// ══════════════════════════════════════════════════════════════════
//  ThemeAndUploadLimitTest  (findings F3 and F5)
//
//  F5: the theme switch accepts only "dark" or "light" - any other text is
//      refused and the saved theme does not change.
//  F3: the Expenses upload refuses a file bigger than 50 MB, like Sales and
//      Contracts do.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\ZaveroTestCase;

class ThemeAndUploadLimitTest extends ZaveroTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    // ── F5 theme ─────────────────────────────────────────────────────

    public function test_theme_can_be_switched_to_light_and_back_to_dark(): void
    {
        $this->post('/theme', ['theme' => 'light'])->assertOk()->assertJson(['theme' => 'light']);
        $this->assertSame('light', DB::table('users')->where('id', $this->scn->userId)->value('theme'));

        $this->post('/theme', ['theme' => 'dark'])->assertOk()->assertJson(['theme' => 'dark']);
        $this->assertSame('dark', DB::table('users')->where('id', $this->scn->userId)->value('theme'));
    }

    public function test_theme_refuses_any_other_text_and_keeps_the_saved_theme(): void
    {
        DB::table('users')->where('id', $this->scn->userId)->update(['theme' => 'light']);

        foreach (['purple', '<script>alert(1)</script>', str_repeat('x', 5000)] as $bad) {
            $status = $this->post('/theme', ['theme' => $bad])->getStatusCode();
            $this->assertSame(422, $status, 'A theme value that is not dark/light was accepted.');
        }

        $this->assertSame('light', DB::table('users')->where('id', $this->scn->userId)->value('theme'));
    }

    // ── F3 expenses upload size ──────────────────────────────────────

    public function test_expenses_upload_refuses_a_file_over_50_megabytes(): void
    {
        $big = UploadedFile::fake()->create('expenses.xlsx', 51201);   // 1 KB over the limit

        $r = $this->post("/companies/{$this->scn->companyId}/expenses/upload", [
            'file'        => $big,
            'period_from' => '2026-01-01',
            'period_to'   => '2026-12-31',
            'date_format' => 'YYYY-MM-DD',
        ]);

        $errors = session('errors')?->get('file') ?? [];
        $this->assertTrue(
            collect($errors)->contains(fn ($m) => str_contains($m, '51200')),
            'The size limit was not applied. Errors seen: ' . json_encode($errors) . ' (status ' . $r->getStatusCode() . ')'
        );
    }
}
