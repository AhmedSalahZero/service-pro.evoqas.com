<?php

namespace Tests\Zavero\Phase3;

// A Modified plan keeps the bonus payment months chosen on the Master.

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\ZaveroTestCase;

class ModifiedPlanBonusConfigTest extends ZaveroTestCase
{
    public function test_a_modified_plan_keeps_the_bonus_payment_months(): void
    {
        $si = $this->scn->serviceItem();
        $master = $this->scn->plan(['name' => 'Master']);
        $this->scn->forecast($master, $si, array_fill(0, 12, 50000), 14, 5);
        $this->actingAs(User::findOrFail($this->scn->userId));

        $this->postJson(route('company.plans.expenses.save', [$this->scn->companyId, $master->id]), [
            'rows' => [], 'bonus_payment' => ['fixed_months' => [6, 12], 'variable_months' => [12]],
        ])->assertOk();
        $this->assertNotNull(DB::table('financial_annual_plans')->where('id', $master->id)->value('bonus_payment_config'));

        $this->postJson(route('company.plans.create-modified', [$this->scn->companyId, $master->id]), ['name' => 'Q1'])
            ->assertSessionHasNoErrors();
        $q1 = FinancialAnnualPlan::where('parent_plan_id', $master->id)->firstOrFail();

        $this->assertEquals(
            json_decode(DB::table('financial_annual_plans')->where('id', $master->id)->value('bonus_payment_config'), true),
            json_decode((string) DB::table('financial_annual_plans')->where('id', $q1->id)->value('bonus_payment_config'), true),
            'the Modified plan lost the bonus payment months'
        );
    }
}
