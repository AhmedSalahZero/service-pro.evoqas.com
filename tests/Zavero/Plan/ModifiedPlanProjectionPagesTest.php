<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  ModifiedPlanProjectionPagesTest
//
//  The Expenses, Fixed Assets (General) and Fixed Assets (Per Employee)
//  pages must know which months are closed on a Modified plan, so they
//  can leave those months out and show only the remaining ones:
//    Modified Q1 -> Jan-Mar closed   (Apr-Dec shown)
//    Modified Q2 -> Jan-Jun closed   (Jul-Dec shown)
//    Modified Q3 -> Jan-Sep closed   (Oct-Dec shown)
//    Master      -> nothing closed   (all 12 months shown)
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Zavero\ZaveroTestCase;

class ModifiedPlanProjectionPagesTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $master;
    private int $si;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->si     = $this->scn->serviceItem('Audit');
        $this->master = $this->scn->plan(['tax' => 0, 'name' => 'Master']);
        $this->scn->forecast($this->master, $this->si, $this->flat(100000));
        $this->scn->openingBalance($this->master, ['cash' => 100000, 'equity' => 100000]);
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function modified(string $stage, string $table): FinancialAnnualPlan
    {
        $p = $this->scn->plan(['tax' => 0, 'parent' => $this->master->id, 'stage' => $stage, 'name' => "Modified $stage"]);
        $this->scn->forecast($p, $this->si, $this->flat(100000), 0, 0, null, $table);
        return $p;
    }

    private function pages(FinancialAnnualPlan $plan): array
    {
        $c = $this->scn->companyId;
        return [
            'expenses'     => route('company.plans.expenses', [$c, $plan->id]),
            'fa general'   => route('company.plans.fixed-assets.general', [$c, $plan->id]),
            'fa employee'  => route('company.plans.fixed-assets.per-employee', [$c, $plan->id]),
        ];
    }

    private function assertLocked(FinancialAnnualPlan $plan, array $expected): void
    {
        foreach ($this->pages($plan) as $url) {
            $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('lockedMonths', $expected));
        }
    }

    public function test_modified_q1_closes_january_to_march_on_all_three_pages(): void
    {
        $this->assertLocked($this->modified('q1', 'plan_q1_forecasts'), [0, 1, 2]);
    }

    public function test_modified_q2_closes_january_to_june_on_all_three_pages(): void
    {
        $this->assertLocked($this->modified('q2', 'plan_q2_forecasts'), [0, 1, 2, 3, 4, 5]);
    }

    public function test_modified_q3_closes_january_to_september_on_all_three_pages(): void
    {
        $this->assertLocked($this->modified('q3', 'plan_q3_forecasts'), [0, 1, 2, 3, 4, 5, 6, 7, 8]);
    }

    public function test_the_master_plan_has_no_closed_months(): void
    {
        $this->assertLocked($this->master, []);
    }
}
