<?php

namespace Tests\Zavero\Phase3;

// ══════════════════════════════════════════════════════════════════
//  The Expenses and both Fixed Assets pages of a Modified plan are told
//  which months are closed as actuals, so the screen can grey them out:
//  Master = none, Q1 = Jan-Mar, Q2 = Jan-Jun, Q3 = Jan-Sep.
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Tests\Zavero\ZaveroTestCase;

class LockedMonthsPagesTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $master;

    protected function setUp(): void
    {
        parent::setUp();
        $si = $this->scn->serviceItem();
        $this->master = $this->scn->plan(['name' => 'Master']);
        $this->scn->forecast($this->master, $si, array_fill(0, 12, 50000), 14, 5);
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    /** Modified plans are always created from the Master; the stage follows the order created. */
    private function make(string $stage): FinancialAnnualPlan
    {
        $this->postJson(route('company.plans.create-modified', [$this->scn->companyId, $this->master->id]), ['name' => strtoupper($stage)])
            ->assertSessionHasNoErrors();
        return FinancialAnnualPlan::where('parent_plan_id', $this->master->id)->where('modified_stage', $stage)->firstOrFail();
    }

    private function pages(FinancialAnnualPlan $p): array
    {
        $c = $this->scn->companyId;
        return [
            route('company.plans.expenses', [$c, $p->id]),
            route('company.plans.fixed-assets.general', [$c, $p->id]),
            route('company.plans.fixed-assets.per-employee', [$c, $p->id]),
        ];
    }

    private function assertLocked(FinancialAnnualPlan $p, array $expected): void
    {
        foreach ($this->pages($p) as $url) {
            $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->where('lockedMonths', $expected));
        }
    }

    public function test_master_plan_has_no_closed_months(): void
    {
        $this->assertLocked($this->master, []);
    }

    public function test_q1_q2_and_q3_close_three_six_and_nine_months(): void
    {
        $q1 = $this->make('q1');
        $this->assertLocked($q1, [0, 1, 2]);
        $q2 = $this->make('q2');
        $this->assertLocked($q2, [0, 1, 2, 3, 4, 5]);
        $q3 = $this->make('q3');
        $this->assertLocked($q3, [0, 1, 2, 3, 4, 5, 6, 7, 8]);
        // the master is unaffected
        $this->assertLocked($this->master, []);
    }
}
