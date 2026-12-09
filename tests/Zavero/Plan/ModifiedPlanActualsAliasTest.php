<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  ModifiedPlanActualsAliasTest
//
//  Actuals are saved under the MASTER plan's row ids. A Modified plan has
//  COPIES of the expense, bonus and other-revenue rows with new ids. Found
//  on the live demo (8 Dec 2026): reports on Modified Q2 showed ~0 actual
//  expenses and 0 bonus because they looked up the wrong ids.
//
//  ModifiedPlanActualsAlias makes each copied row find its master's actuals.
// ══════════════════════════════════════════════════════════════════

use App\Services\FinancialResults\ModifiedPlanActualsAlias;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\ZaveroTestCase;

class ModifiedPlanActualsAliasTest extends ZaveroTestCase
{
    private function expenseRow(int $planId, array $o): int
    {
        return DB::table('plan_expense_rows')->insertGetId(array_merge([
            'plan_id' => $planId, 'company_id' => $this->scn->companyId, 'tab_type' => 'fixed_recurring',
            'row_order' => 0, 'created_at' => now(), 'updated_at' => now(),
        ], $o));
    }

    public function test_copied_expense_and_bonus_rows_find_the_masters_actuals(): void
    {
        $cat  = $this->scn->expenseCategory('Rent', 'admin_general');
        $item = $this->scn->expenseItem($cat, 'Office rent');

        $master = $this->scn->plan(['name' => 'Master']);
        $q1     = $this->scn->plan(['name' => 'Q1', 'parent' => $master->id, 'stage' => 'q1']);

        $mExp   = $this->expenseRow($master->id, ['expense_category_id' => $cat, 'expense_item_id' => $item, 'row_order' => 1]);
        $qExp   = $this->expenseRow($q1->id,     ['expense_category_id' => $cat, 'expense_item_id' => $item, 'row_order' => 1]);
        $mBonus = $this->expenseRow($master->id, ['tab_type' => 'employee_bonus', 'department_name' => 'Audit', 'title_name' => 'Senior', 'row_order' => 2]);
        $qBonus = $this->expenseRow($q1->id,     ['tab_type' => 'employee_bonus', 'department_name' => 'Audit', 'title_name' => 'Senior', 'row_order' => 2]);
        $this->assertNotEquals($mExp, $qExp);

        $actuals = ["exp_$mExp" => [0 => 1000.0, 1 => 1100.0], "exp_$mBonus" => [0 => 500.0]];

        $out = ModifiedPlanActualsAlias::alias($q1, $master->id, $actuals);

        $this->assertSame([0 => 1000.0, 1 => 1100.0], $out["exp_$qExp"], 'copied expense row must see the master actuals');
        $this->assertSame([0 => 500.0], $out["exp_$qBonus"], 'copied bonus row must see the master actuals');
        $this->assertSame($actuals["exp_$mExp"], $out["exp_$mExp"], 'master keys are untouched');
    }

    public function test_a_different_bonus_title_does_not_get_the_wrong_actuals(): void
    {
        $master = $this->scn->plan(['name' => 'Master']);
        $q1     = $this->scn->plan(['name' => 'Q1', 'parent' => $master->id, 'stage' => 'q1']);

        $mA = $this->expenseRow($master->id, ['tab_type' => 'employee_bonus', 'department_name' => 'Audit', 'title_name' => 'Senior', 'row_order' => 1]);
        $mB = $this->expenseRow($master->id, ['tab_type' => 'employee_bonus', 'department_name' => 'Audit', 'title_name' => 'Junior', 'row_order' => 2]);
        $qA = $this->expenseRow($q1->id, ['tab_type' => 'employee_bonus', 'department_name' => 'Audit', 'title_name' => 'Senior', 'row_order' => 1]);
        $qB = $this->expenseRow($q1->id, ['tab_type' => 'employee_bonus', 'department_name' => 'Audit', 'title_name' => 'Junior', 'row_order' => 2]);

        $out = ModifiedPlanActualsAlias::alias($q1, $master->id, ["exp_$mA" => [0 => 111.0], "exp_$mB" => [0 => 222.0]]);

        $this->assertSame([0 => 111.0], $out["exp_$qA"]);
        $this->assertSame([0 => 222.0], $out["exp_$qB"]);
    }

    public function test_other_revenue_rows_are_matched_by_name_and_order(): void
    {
        $master = $this->scn->plan(['name' => 'Master']);
        $q1     = $this->scn->plan(['name' => 'Q1', 'parent' => $master->id, 'stage' => 'q1']);
        $ins = fn ($planId, $name, $order) => DB::table('plan_other_revenues')->insertGetId([
            'plan_id' => $planId, 'name' => $name, 'service_item_ids' => '[]', 'pct_values' => '[]',
            'sort_order' => $order, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $m1 = $ins($master->id, 'Success fee', 0);
        $m2 = $ins($master->id, 'Referral', 1);
        $q2 = $ins($q1->id, 'Referral', 1);
        $q1r = $ins($q1->id, 'Success fee', 0);

        $out = ModifiedPlanActualsAlias::alias($q1, $master->id, ["orev_$m1" => [0 => 70.0], "orev_$m2" => [0 => 80.0]]);

        $this->assertSame([0 => 70.0], $out["orev_$q1r"]);
        $this->assertSame([0 => 80.0], $out["orev_$q2"]);
    }

    public function test_a_master_plan_is_returned_unchanged(): void
    {
        $master = $this->scn->plan(['name' => 'Master']);
        $in = ['exp_1' => [0 => 5.0]];
        $this->assertSame($in, ModifiedPlanActualsAlias::alias($master, $master->id, $in));
    }
}
