<?php

namespace Tests\Zavero\Phase5;

// ══════════════════════════════════════════════════════════════════
//  ModifiedPlanActualsRedirectTest
//
//  There is one Enter Actuals form per plan family and it belongs to the
//  master plan. If a link points at a Modified plan's actuals address
//  (e.g. the Dashboard when the active plan is a Modified one), the user
//  is sent to the master's form instead of seeing an empty form.
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Tests\Zavero\ZaveroTestCase;

class ModifiedPlanActualsRedirectTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $master;
    private FinancialAnnualPlan $q1;
    private int $si;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->si     = $this->scn->serviceItem('Audit');
        $this->master = $this->scn->plan(['tax' => 0, 'name' => 'Master']);
        $this->scn->forecast($this->master, $this->si, $this->flat(100000));
        $this->scn->openingBalance($this->master, ['cash' => 100000, 'equity' => 100000]);
        $this->q1 = $this->scn->plan(['tax' => 0, 'parent' => $this->master->id, 'stage' => 'q1', 'name' => 'Modified Q1']);
        $this->scn->forecast($this->q1, $this->si, $this->flat(100000), 0, 0, null, 'plan_q1_forecasts');
        $this->actingAs(User::findOrFail($this->scn->userId));
    }

    private function url(FinancialAnnualPlan $p): string
    {
        return route('company.plans.actuals', [$this->scn->companyId, $p->id]);
    }

    public function test_a_modified_plan_address_goes_to_the_masters_form(): void
    {
        $this->get($this->url($this->q1))->assertRedirect($this->url($this->master));
    }

    public function test_a_second_level_modified_plan_goes_to_the_root_master(): void
    {
        $q2 = $this->scn->plan(['tax' => 0, 'parent' => $this->q1->id, 'stage' => 'q2', 'name' => 'Modified Q2']);
        $this->scn->forecast($q2, $this->si, $this->flat(100000), 0, 0, null, 'plan_q2_forecasts');

        $this->get($this->url($q2))->assertRedirect($this->url($this->master));
    }

    public function test_the_master_plan_opens_normally(): void
    {
        $this->get($this->url($this->master))->assertOk();
    }

    public function test_another_companys_user_is_still_refused_on_the_modified_address(): void
    {
        $other = new \Tests\Zavero\Support\PlanScenario();
        $this->actingAs(User::findOrFail($other->userId));
        $this->get($this->url($this->q1))->assertForbidden();
    }
}
