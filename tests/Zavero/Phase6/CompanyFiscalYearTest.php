<?php

namespace Tests\Zavero\Phase6;

// ══════════════════════════════════════════════════════════════════
//  CompanyFiscalYearTest
//
//  The database keeps the fiscal year start as text '01'..'12'. The month list
//  on the company form sends 1..12. Both must be accepted and stored as '01'..'12',
//  and the edit page must hand the saved value back.
// ══════════════════════════════════════════════════════════════════

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\ZaveroTestCase;

class CompanyFiscalYearTest extends ZaveroTestCase
{
    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = User::findOrFail(DB::table('users')->insertGetId([
            'company_id' => null, 'is_super_admin' => 1, 'role' => 'company_admin', 'is_active' => 1,
            'name' => 'Super', 'email' => uniqid() . '@zavero-tests.invalid', 'password' => bcrypt('x'),
            'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    private function saved(): ?string
    {
        return DB::table('companies')->where('id', $this->scn->companyId)->value('fiscal_year_start');
    }

    private function update(array $over)
    {
        return $this->actingAs($this->super)->put('/companies/' . $this->scn->companyId, array_merge(['name' => 'Acme'], $over));
    }

    public function test_a_month_number_from_the_form_is_stored_as_two_digit_text(): void
    {
        $this->update(['fiscal_year_start' => 7])->assertSessionHasNoErrors();
        $this->assertSame('07', $this->saved());

        $this->update(['fiscal_year_start' => 12])->assertSessionHasNoErrors();
        $this->assertSame('12', $this->saved());
    }

    public function test_the_stored_text_form_is_still_accepted(): void
    {
        $this->update(['fiscal_year_start' => '04'])->assertSessionHasNoErrors();
        $this->assertSame('04', $this->saved());
    }

    public function test_a_month_that_does_not_exist_is_refused_and_nothing_changes(): void
    {
        $this->update(['fiscal_year_start' => 3]);
        $this->update(['fiscal_year_start' => 13])->assertSessionHasErrors('fiscal_year_start');
        $this->update(['fiscal_year_start' => 0])->assertSessionHasErrors('fiscal_year_start');
        $this->update(['fiscal_year_start' => 'abc'])->assertSessionHasErrors('fiscal_year_start');
        $this->assertSame('03', $this->saved());
    }

    public function test_the_edit_page_hands_back_the_saved_month(): void
    {
        DB::table('companies')->where('id', $this->scn->companyId)->update(['fiscal_year_start' => '09']);
        $this->actingAs($this->super)->get('/companies/' . $this->scn->companyId . '/edit')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('company.fiscal_year_start', '09'));
    }
}
