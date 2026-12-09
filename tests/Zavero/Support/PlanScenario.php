<?php

namespace Tests\Zavero\Support;

// ══════════════════════════════════════════════════════════════════
//  PlanScenario
//
//  Builds a small, fully known company in the TEST database so a test
//  can state exactly what goes in and calculate by hand what must come
//  out. Everything is created with plain database inserts, then the
//  REAL calculation engine (FinancialResultsAggregator) is run - the
//  same one the Financial Results page uses.
//
//  Month numbers used by tests are 1..12 (Jan..Dec). Arrays handed
//  back by the engine are 0-based (index 0 = Jan ... index 11 = Dec).
// ══════════════════════════════════════════════════════════════════

use App\Models\FinancialAnnualPlan;
use App\Services\FinancialResults\FinancialResultsAggregator;
use Illuminate\Support\Facades\DB;

class PlanScenario
{
    private static int $counter = 0;

    public int $companyId;
    public int $userId;
    public int $categoryId;

    public function __construct()
    {
        $n = ++self::$counter;
        $stamp = uniqid();

        $this->companyId = DB::table('companies')->insertGetId([
            'name'       => "Test Company {$n} {$stamp}",
            'country'    => 'Egypt',
            'currency'   => 'EGP',
            'is_active'  => 1,
            'enabled_modules' => json_encode(array_keys(\App\Models\Company::MODULES)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->userId = DB::table('users')->insertGetId([
            'company_id'     => $this->companyId,
            'is_super_admin' => 0,
            'role'           => 'company_admin',
            'is_active'      => 1,
            'name'           => "Test User {$n}",
            'email'          => "test{$n}-{$stamp}@zavero-tests.invalid",
            'password'       => bcrypt('irrelevant'),
            'email_verified_at' => now(),
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        $this->categoryId = DB::table('service_categories')->insertGetId([
            'company_id'    => $this->companyId,
            'category_name' => 'Consulting',
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    // ── Master data ──────────────────────────────────────────────────

    public function serviceItem(string $name = 'Advisory'): int
    {
        return DB::table('service_items')->insertGetId([
            'company_id'          => $this->companyId,
            'service_category_id' => $this->categoryId,
            'item_name'           => $name,
            'is_active'           => 1,
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);
    }

    public function customer(string $name = 'Customer A'): int
    {
        return DB::table('customers')->insertGetId([
            'company_id'    => $this->companyId,
            'customer_name' => $name,
            'is_active'     => 1,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    /** A manpower department with its cost centre (cost_of_service | sales_marketing | admin_general | opex). */
    public function department(string $name, string $costCenter): int
    {
        return DB::table('manpower_departments')->insertGetId([
            'company_id'      => $this->companyId,
            'department_name' => $name,
            'cost_center'     => $costCenter,
            'sort_order'      => 0,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    }

    /** An expense category with its cost centre (cost_of_service | sales_marketing | admin_general). */
    public function expenseCategory(string $name, string $costCenter): int
    {
        return DB::table('expense_categories')->insertGetId([
            'company_id'    => $this->companyId,
            'category_name' => $name,
            'cost_center'   => $costCenter,
            'sort_order'    => 0,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
    }

    public function expenseItem(int $categoryId, string $name): int
    {
        return DB::table('expense_items')->insertGetId([
            'company_id'          => $this->companyId,
            'expense_category_id' => $categoryId,
            'item_name'           => $name,
            'is_active'           => 1,
            'sort_order'          => 0,
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);
    }

    // ── Plans ────────────────────────────────────────────────────────

    /**
     * A Master plan for calendar year 2026.
     * Options: basis, tax (corporate tax %), oda_rate, min_cash (12 values),
     *          extra_equity (12 values), year
     */
    public function plan(array $o = []): FinancialAnnualPlan
    {
        $year = $o['year'] ?? 2026;

        return FinancialAnnualPlan::create([
            'company_id'             => $this->companyId,
            'created_by'             => $this->userId,
            'name'                   => $o['name'] ?? 'Test Plan '.uniqid(),
            'study_currency'         => 'EGP',
            'start_date'             => "{$year}-01-01",
            'end_date'               => "{$year}-12-31",
            'plan_basis'             => $o['basis'] ?? 'by_service',
            'new_customer_count'     => 0,
            'corporate_tax_rate'     => $o['tax'] ?? 20,
            'salary_tax_rate'        => 10,
            'social_insurance_rate'  => 26,
            'has_sales_projection'   => true,
            'has_opening_balance'    => true,
            'is_active'              => true,
            'has_oda_facility'       => isset($o['oda_rate']),
            'oda_interest_rate'      => $o['oda_rate'] ?? 0,
            'oda_credit_limit'       => $o['oda_limit'] ?? 0,
            'min_cash_balance'       => $o['min_cash'] ?? null,
            'extra_equity_injection' => $o['extra_equity'] ?? null,
            'parent_plan_id'         => $o['parent'] ?? null,
            'modified_stage'         => $o['stage'] ?? null,
        ]);
    }

    /**
     * Revenue row for a service item (by_service) or a customer x service
     * item pair (by_customer). $monthly = 12 amounts (Jan..Dec).
     */
    public function forecast(
        FinancialAnnualPlan $plan,
        int $serviceItemId,
        array $monthly,
        float $vatPct = 0,
        float $whtPct = 0,
        ?int $customerId = null,
        string $table = 'plan_master_forecasts'
    ): void {
        $row = [
            'plan_id'         => $plan->id,
            'service_item_id' => $serviceItemId,
            'customer_id'     => $customerId,
            'is_new_customer' => 0,
            'contract_type'   => 'retainer',
            'vat_pct'         => $vatPct,
            'withholding_pct' => $whtPct,
            'created_at'      => now(),
            'updated_at'      => now(),
        ];
        for ($m = 1; $m <= 12; $m++) {
            $row["month{$m}"] = $monthly[$m - 1] ?? 0;
        }
        DB::table($table)->insert($row);

        $this->ensureSelected($plan, $serviceItemId, $customerId);
    }

    /**
     * The plan screens (Enter Actuals, Variance Report) list rows from the
     * plan's selected service items / customers - register them like the
     * Plan Create screen does.
     */
    private function ensureSelected(FinancialAnnualPlan $plan, int $serviceItemId, ?int $customerId): void
    {
        if ($customerId) {
            $exists = DB::table('plan_selected_customers')
                ->where(['plan_id' => $plan->id, 'customer_id' => $customerId, 'service_item_id' => $serviceItemId])->exists();
            if (! $exists) {
                DB::table('plan_selected_customers')->insert([
                    'plan_id' => $plan->id, 'customer_id' => $customerId, 'service_item_id' => $serviceItemId,
                    'is_new_customer' => 0, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        $exists = DB::table('plan_selected_service_items')
            ->where(['plan_id' => $plan->id, 'service_item_id' => $serviceItemId])->exists();
        if (! $exists) {
            DB::table('plan_selected_service_items')->insert([
                'plan_id' => $plan->id, 'service_item_id' => $serviceItemId, 'sort_order' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function collectionTerm(
        FinancialAnnualPlan $plan,
        int $serviceItemId,
        string $type = 'cash',
        ?int $customerId = null,
        float $advancePct = 0
    ): void {
        DB::table('plan_collection_terms')->insert([
            'plan_id'         => $plan->id,
            'service_item_id' => $serviceItemId,
            'customer_id'     => $customerId,
            'is_new_customer' => 0,
            'term_type'       => $type,
            'advance_pct'     => $advancePct,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    }

    /**
     * Opening balance for a MASTER plan. Pass only what a test needs.
     * Keys: cash, equity (paid_up_capital), retained, oda, ar, ar_schedule,
     *       lt_investments, rou_assets, lease, other_debtors, other_creditors,
     *       ap, ap_schedule, net_fa, other_lt_assets, other_lt_liabilities
     * Schedules are lists of ['month_index' => 0..11, 'amount' => x].
     */
    public function openingBalance(FinancialAnnualPlan $plan, array $o = []): void
    {
        $equity = [
            'paid_up_capital'   => $o['equity']   ?? 0,
            'retained_earnings' => $o['retained'] ?? 0,
        ];

        DB::table('plan_opening_balances')->insert([
            'plan_id'              => $plan->id,
            'company_id'           => $this->companyId,
            'as_of_date'           => '2025-12-31',
            'cash_bank'            => $o['cash'] ?? 0,
            'oda_amount'           => $o['oda'] ?? 0,
            'total_net_fa'         => $o['net_fa'] ?? 0,
            'fixed_assets'         => json_encode($o['fixed_assets'] ?? []),
            'equity_data'          => json_encode($equity),
            'accounts_receivable'  => json_encode(['amount' => $o['ar'] ?? 0, 'settlement_schedule' => $o['ar_schedule'] ?? []]),
            'accounts_payable'     => json_encode(['amount' => $o['ap'] ?? 0, 'settlement_schedule' => $o['ap_schedule'] ?? []]),
            'lt_investments'       => json_encode($o['lt_investments'] ?? []),
            'rou_assets'           => json_encode($o['rou_assets'] ?? []),
            'lease_rent_liabilities' => json_encode($o['lease'] ?? []),
            'other_debtors'        => json_encode($o['other_debtors'] ?? []),
            'other_creditors'      => json_encode($o['other_creditors'] ?? []),
            'other_lt_assets'      => json_encode($o['other_lt_assets'] ?? []),
            'other_lt_liabilities' => json_encode($o['other_lt_liabilities'] ?? []),
            'created_at'           => now(),
            'updated_at'           => now(),
        ]);
    }

    /** A revenue actual (what really happened) for the MASTER plan. */
    public function actual(FinancialAnnualPlan $master, int $serviceItemId, int $month, float $value, ?int $customerId = null): void
    {
        DB::table('plan_actuals')->insert([
            'plan_id'         => $master->id,
            'service_item_id' => $serviceItemId,
            'customer_id'     => $customerId,
            'is_new_customer' => 0,
            'month'           => $month,
            'quantity'        => 0,
            'value'           => $value,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    }

    /**
     * Schedule entries for opening-balance items, in the SAME format the
     * Opening Balances screen saves: {"month": "2026-03", "amount": 5000}.
     *
     * sched([1 => 50000, 5 => 20000]) -> Feb and Jun (0 = January ... 11 = December)
     */
    public function sched(array $byMonthIndex, int $year = 2026): array
    {
        $out = [];
        foreach ($byMonthIndex as $mi => $amount) {
            $out[] = ['month' => sprintf('%04d-%02d', $year, $mi + 1), 'amount' => $amount];
        }
        return $out;
    }

    /** Same, but in the alternative {"month_index": n} format the engine also accepts. */
    public function schedByIndex(array $byMonthIndex): array
    {
        $out = [];
        foreach ($byMonthIndex as $mi => $amount) {
            $out[] = ['month_index' => $mi, 'amount' => $amount];
        }
        return $out;
    }

    /** Same amount every month between two 0-based month indexes (inclusive). */
    public function schedRange(int $from, int $to, float $amount): array
    {
        $by = [];
        for ($i = $from; $i <= $to; $i++) {
            $by[$i] = $amount;
        }
        return $this->sched($by);
    }

    // ── Run the real engine ──────────────────────────────────────────

    public function results(FinancialAnnualPlan $plan): array
    {
        return (new FinancialResultsAggregator($plan->fresh()))->build();
    }
}
