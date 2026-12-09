<?php

namespace Tests\Zavero\Plan;

// ══════════════════════════════════════════════════════════════════
//  ManpowerGrossActualsTest
//
//  Manpower actuals in a locked month of a Modified plan are entered on
//  the GROSS basis (the same basis the Enter Actuals screen shows), so the
//  P&L must show them as gross - and count each department ONCE
//  (Sales manpower used to be counted twice in locked months).
// ══════════════════════════════════════════════════════════════════

use App\Services\FinancialResults\ManpowerAggregator;
use Illuminate\Support\Facades\DB;
use Tests\Zavero\ZaveroTestCase;

class ManpowerGrossActualsTest extends ZaveroTestCase
{
    private function actualFor(int $planId, string $dept, int $month, float $value): void
    {
        DB::table('plan_actuals')->insert([
            'plan_id' => $planId, 'customer_id' => null, 'service_item_id' => null,
            'is_new_customer' => 0, 'new_customer_slot' => 10,
            'new_customer_name' => 'mp_'.md5($dept),
            'month' => $month, 'quantity' => 0, 'value' => $value,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_locked_month_actuals_are_gross_and_each_department_counts_once(): void
    {
        $this->scn->department('Audit Team', 'cost_of_service');
        $this->scn->department('Sales Team', 'sales_marketing');
        $this->scn->department('Finance', 'admin_general');

        $master = $this->scn->plan(['tax' => 0, 'name' => 'Master']);
        $q1     = $this->scn->plan(['tax' => 0, 'name' => 'Q1', 'parent' => $master->id, 'stage' => 'q1']);

        $this->actualFor($master->id, 'Audit Team', 1, 8000);
        $this->actualFor($master->id, 'Sales Team', 1, 5000);
        $this->actualFor($master->id, 'Finance',    1, 3000);

        $r = (new ManpowerAggregator($q1, [0, 1, 2], $master))->build();

        $this->assertMoney(16000, $r['gross_salary'][0], 'total gross in January');
        $this->assertMoney(8000,  $r['cos_gross'][0],    'cost of service gross');
        $this->assertMoney(5000,  $r['sales_gross'][0],  'sales gross - counted ONCE, not 10,000');
        $this->assertMoney(3000,  $r['admin_gross'][0],  'admin gross');
        $this->assertMoney(16000, $r['total_manpower_cost'][0], 'the P&L line is the gross cost');
        $this->assertMoney(0,     $r['gross_salary'][3],  'April is not locked and has no forecast');
    }
}
