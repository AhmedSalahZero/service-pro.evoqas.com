<?php

namespace Tests\Zavero\Phase5;

// ══════════════════════════════════════════════════════════════════
//  BusinessUnitReconciliationTest
//
//  The Business Unit P&L must reconcile to the company P&L:
//    Sum of Business Units = Company, line by line (difference 0).
//
//  Known company:
//    Advisory BU  Audit service   100,000 a month   (BU: Advisory)
//    Training BU  Course service   50,000 a month   (BU: Training)
//    Shared       Tax-Help service 10,000 a month   (NO business unit)
//    Existing server depreciation 3,000 a month
//    LT investment dividend 6,000 in March (income below EBIT)
//    Corporate tax 20%
//    Allocation base saved by the user: Advisory 60 / Training 40
//
//  Rules:
//    - A service with no BU is shared by the allocation base.
//    - Dividends follow the allocation base.
//    - Tax follows each unit's share of profit, so the units add up to the company tax.
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Zavero\ZaveroTestCase;

class BusinessUnitReconciliationTest extends ZaveroTestCase
{
    private FinancialAnnualPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $audit  = $this->scn->serviceItem('Audit');
        $course = $this->scn->serviceItem('Course');
        $shared = $this->scn->serviceItem('Tax Help');
        DB::table('service_items')->where('id', $audit)->update(['business_unit_name' => 'Advisory']);
        DB::table('service_items')->where('id', $course)->update(['business_unit_name' => 'Training']);

        foreach ([['Audit Dept', 'Advisory'], ['Course Dept', 'Training']] as [$name, $bu]) {
            DB::table('manpower_departments')->insert([
                'company_id' => $this->scn->companyId, 'department_name' => $name, 'cost_center' => 'cost_of_service',
                'business_unit_name' => $bu, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->plan = $this->scn->plan(['tax' => 20]);
        foreach ([[$audit, 100000], [$course, 50000], [$shared, 10000]] as [$si, $amt]) {
            $this->scn->forecast($this->plan, $si, $this->flat($amt));
            $this->scn->collectionTerm($this->plan, $si, 'cash');
        }
        $this->scn->openingBalance($this->plan, [
            'cash' => 200000, 'equity' => 520000, 'net_fa' => 120000,
            'fixed_assets' => [['name' => 'Servers', 'gross_amount' => 120000, 'accum_dep' => 0,
                                'monthly_dep_amount' => 3000, 'dep_months_remaining' => 12]],
            'lt_investments' => [['label' => 'Shares', 'amount' => 200000,
                                  'dividend_schedule' => $this->scn->sched([2 => 6000])]],
            // ROU amortisation 10,000 a month and lease interest 500 a month
            'rou_assets' => [['label' => 'Office', 'amount' => 120000,
                              'amortization_schedule' => $this->scn->schedRange(0, 11, 10000)]],
            'lease' => [['label' => 'Office', 'amount' => 120000,
                         'rent_schedule' => $this->scn->schedRange(0, 11, 10000),
                         'interest_schedule' => $this->scn->schedRange(0, 11, 500)]],
        ]);

        $this->actingAs(User::findOrFail($this->scn->userId));

        $this->post(route('company.plans.bu-pl.allocation', [$this->scn->companyId, $this->plan->id]),
            ['allocation' => ['Advisory' => 60, 'Training' => 40]])->assertSessionHasNoErrors();
    }

    private function props(): array
    {
        return $this->get(route('company.plans.bu-pl', [$this->scn->companyId, $this->plan->id]))
            ->assertOk()->viewData('page')['props'];
    }

    public function test_every_reconciliation_line_shows_a_difference_of_zero(): void
    {
        $rec = $this->props()['reconciliation'];
        $this->assertNotEmpty($rec, 'the page must send the reconciliation table');

        foreach ($rec as $row) {
            $this->assertEqualsWithDelta(0.0, (float) $row['difference'], 0.05,
                "Business Units do not add up to the company: {$row['label']} (company {$row['company']}, units {$row['business_units']})");
        }
    }

    public function test_a_service_with_no_business_unit_is_shared_by_the_allocation_base(): void
    {
        $bu = $this->props()['buData'];

        // Advisory: own 1,200,000 + 60% of shared 120,000 = 1,272,000. Training: 600,000 + 40% = 648,000.
        $this->assertEqualsWithDelta(1272000, $bu['Advisory']['annual']['revenue'], 0.05);
        $this->assertEqualsWithDelta(648000,  $bu['Training']['annual']['revenue'], 0.05);
    }

    public function test_dividends_follow_the_allocation_base_and_sit_below_ebit(): void
    {
        $bu = $this->props()['buData'];

        $this->assertEqualsWithDelta(3600, $bu['Advisory']['annual']['lt_dividends'], 0.05);
        $this->assertEqualsWithDelta(2400, $bu['Training']['annual']['lt_dividends'], 0.05);
        // EBT = EBIT + dividends - finance costs (the lease interest: 60% of 6,000 = 3,600)
        $a = $bu['Advisory']['annual'];
        $this->assertEqualsWithDelta($a['ebit'] + 3600 - $a['finance_costs'], $a['ebt'], 0.05);
    }

    public function test_rou_amortisation_and_lease_interest_are_shared_by_the_allocation_base(): void
    {
        // Found on the live demo: ROU amortisation (600,000 a year there) was missing from the units.
        $bu = $this->props()['buData'];

        $this->assertEqualsWithDelta(72000, $bu['Advisory']['annual']['rou_amortization'], 0.05, '60% of 120,000');
        $this->assertEqualsWithDelta(48000, $bu['Training']['annual']['rou_amortization'], 0.05, '40% of 120,000');
        $this->assertEqualsWithDelta(3600, $bu['Advisory']['annual']['finance_costs'], 0.05, '60% of lease interest 6,000');
    }

    public function test_unit_taxes_add_up_to_the_company_tax(): void
    {
        $bu      = $this->props()['buData'];
        $company = $this->scn->results($this->plan)['pl']['annual']['income_tax'];

        $this->assertEqualsWithDelta((float) $company,
            $bu['Advisory']['annual']['income_tax'] + $bu['Training']['annual']['income_tax'], 0.05);
    }
}
