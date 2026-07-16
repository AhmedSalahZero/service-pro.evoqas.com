<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Models\Company;
use App\Models\FinancialAnnualPlan;
use App\Services\FixedAssetPlanService;

/**
 * FixedAssetsController
 *
 * Handles GET + POST for:
 *   - Fixed Assets General   (/plans/{plan}/fixed-assets/general)
 *   - Fixed Assets Per Employee (/plans/{plan}/fixed-assets/per-employee)
 *
 * Both sub-pages share the same two DB tables:
 *   plan_fixed_asset_rows        (asset_type = 'general' | 'per_employee')
 *   plan_fixed_asset_calculations (persisted 12-month schedule)
 */
class FixedAssetsController extends Controller
{
    // ─────────────────────────────────────────────────────────────────
    //  SHARED HELPER — build planNav props (mirrors other controllers)
    // ─────────────────────────────────────────────────────────────────
    private function buildPlanNav(Company $company, FinancialAnnualPlan $plan, string $currentPage): array
    {
        return [
            'companyId'   => $company->id,
            'planId'      => $plan->id,
            'masterPlanId' => $this->resolveMasterPlanId($plan),
            'planBasis'   => $plan->plan_basis,
            'currentPage' => $currentPage,
            'salesItems'  => [],   // not needed on this page
            'statuses'    => $this->buildStatuses($plan->id),
        ];
    }

    private function buildStatuses(int $planId): array
    {
        $rows = DB::table('plan_fixed_asset_rows')
            ->where('plan_id', $planId)
            ->selectRaw('asset_type, COUNT(*) as cnt')
            ->groupBy('asset_type')
            ->get()
            ->keyBy('asset_type');

        $calcRows = DB::table('plan_fixed_asset_calculations')
            ->whereIn('asset_row_id', function ($q) use ($planId) {
                $q->select('id')->from('plan_fixed_asset_rows')->where('plan_id', $planId);
            })
            ->selectRaw('
                (SELECT asset_type FROM plan_fixed_asset_rows WHERE id = plan_fixed_asset_calculations.asset_row_id) as asset_type,
                COUNT(*) as cnt
            ')
            ->groupBy('asset_type')
            ->get()
            ->keyBy('asset_type');

        return [
            'fixed_assets_general'      => [
                'is_saved'      => ($rows['general']  ?? null)?->cnt > 0,
                'is_calculated' => ($calcRows['general'] ?? null)?->cnt > 0,
            ],
            'fixed_assets_per_employee' => [
                'is_saved'      => ($rows['per_employee']  ?? null)?->cnt > 0,
                'is_calculated' => ($calcRows['per_employee'] ?? null)?->cnt > 0,
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPER — load saved rows for one asset_type
    // ─────────────────────────────────────────────────────────────────
    private function loadRows(int $planId, string $assetType): array
    {
        return DB::table('plan_fixed_asset_rows')
            ->where('plan_id', $planId)
            ->where('asset_type', $assetType)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn($r) => [
                'id'                    => $r->id,
                'fixed_asset_setting_id'=> $r->fixed_asset_setting_id,
                'asset_name'            => $r->asset_name,
                'manpower_department_id'=> $r->manpower_department_id,
                'manpower_title_id'     => $r->manpower_title_id,
                'headcount'             => (int) $r->headcount,
                'unit_cost'             => (float) $r->unit_cost,
                'total_cost'            => (float) $r->total_cost,
                'depreciation_years'    => (int) $r->depreciation_years,
                'start_date'            => $r->start_date,
                'equity_pct'            => (float) $r->equity_pct,
                'debt_pct'              => (float) $r->debt_pct,
                'interest_pct'          => (float) $r->interest_pct,
                'tenor_months'          => (int) $r->tenor_months,
                'grace_months'          => (int) $r->grace_months,
                'payment_term'          => $r->payment_term,
                'installment_config'    => $r->installment_config
                    ? json_decode($r->installment_config, true)
                    : null,
                'custom_payment'        => $r->custom_payment
                    ? json_decode($r->custom_payment, true)
                    : null,
                'sort_order'            => (int) $r->sort_order,
            ])
            ->toArray();
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPER — load calc preview rows for display
    // ─────────────────────────────────────────────────────────────────
    private function loadCalcRows(int $planId, string $assetType): array
    {
        $rowIds = DB::table('plan_fixed_asset_rows')
            ->where('plan_id', $planId)
            ->where('asset_type', $assetType)
            ->pluck('id')
            ->toArray();

        if (empty($rowIds)) return [];

        return DB::table('plan_fixed_asset_calculations')
            ->whereIn('asset_row_id', $rowIds)
            ->get()
            ->map(fn($c) => [
                'asset_row_id'        => $c->asset_row_id,
                'dep'                 => array_map('floatval', [
                    $c->dep_m1,  $c->dep_m2,  $c->dep_m3,  $c->dep_m4,
                    $c->dep_m5,  $c->dep_m6,  $c->dep_m7,  $c->dep_m8,
                    $c->dep_m9,  $c->dep_m10, $c->dep_m11, $c->dep_m12,
                ]),
                'pay'                 => array_map('floatval', [
                    $c->pay_m1,  $c->pay_m2,  $c->pay_m3,  $c->pay_m4,
                    $c->pay_m5,  $c->pay_m6,  $c->pay_m7,  $c->pay_m8,
                    $c->pay_m9,  $c->pay_m10, $c->pay_m11, $c->pay_m12,
                ]),
                'loan_principal'      => array_map('floatval', [
                    $c->loan_principal_m1,  $c->loan_principal_m2,  $c->loan_principal_m3,
                    $c->loan_principal_m4,  $c->loan_principal_m5,  $c->loan_principal_m6,
                    $c->loan_principal_m7,  $c->loan_principal_m8,  $c->loan_principal_m9,
                    $c->loan_principal_m10, $c->loan_principal_m11, $c->loan_principal_m12,
                ]),
                'loan_interest'       => array_map('floatval', [
                    $c->loan_interest_m1,  $c->loan_interest_m2,  $c->loan_interest_m3,
                    $c->loan_interest_m4,  $c->loan_interest_m5,  $c->loan_interest_m6,
                    $c->loan_interest_m7,  $c->loan_interest_m8,  $c->loan_interest_m9,
                    $c->loan_interest_m10, $c->loan_interest_m11, $c->loan_interest_m12,
                ]),
                'total_depreciation'  => (float) $c->total_depreciation,
                'total_equity_payment'=> (float) $c->total_equity_payment,
                'total_loan_principal'=> (float) $c->total_loan_principal,
                'total_loan_interest' => (float) $c->total_loan_interest,
            ])
            ->toArray();
    }

    // ═════════════════════════════════════════════════════════════════
    //  GENERAL FIXED ASSETS
    // ═════════════════════════════════════════════════════════════════

    public function generalIndex(Company $company, FinancialAnnualPlan $plan)
    {
        abort_unless($company->id === $plan->company_id, 403);

        // Only non-employee assets from company settings
        $assetSettings = DB::table('fixed_asset_settings')
            ->where('company_id', $company->id)
            ->where('is_employee_asset', false)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'asset_name', 'asset_type'])
            ->toArray();

        $savedRows = $this->loadRows($plan->id, 'general');
        $calcRows  = $this->loadCalcRows($plan->id, 'general');

        return Inertia::render('FinancialPlan/FixedAssetsGeneral', [
            'company'       => ['id' => $company->id, 'name' => $company->name],
            'plan'          => [
                'id'        => $plan->id,
                'name'      => $plan->name,
                'plan_year' => $plan->plan_year,
                'plan_basis'=> $plan->plan_basis,
            ],
            'assetSettings' => $assetSettings,
            'savedRows'     => $savedRows,
            'calcRows'      => $calcRows,
            'planNav'       => $this->buildPlanNav($company, $plan, 'fixed_assets_general'),
        ]);
    }

    public function generalSave(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        abort_unless($company->id === $plan->company_id, 403);

        $rows = $request->input('rows', []);

        DB::transaction(function () use ($plan, $rows) {
            // Delete removed rows (and their calc rows cascade)
            $incomingIds = collect($rows)->pluck('id')->filter()->values()->toArray();
            DB::table('plan_fixed_asset_rows')
                ->where('plan_id', $plan->id)
                ->where('asset_type', 'general')
                ->when(!empty($incomingIds), fn($q) => $q->whereNotIn('id', $incomingIds))
                ->delete();

            foreach ($rows as $sort => $row) {
                $data = [
                    'plan_id'                => $plan->id,
                    'asset_type'             => 'general',
                    'fixed_asset_setting_id' => $row['fixed_asset_setting_id'] ?? null,
                    'asset_name'             => $row['asset_name'] ?? '',
                    'manpower_department_id' => null,
                    'manpower_title_id'      => null,
                    'headcount'              => 1,
                    'unit_cost'              => 0,
                    'total_cost'             => (float) ($row['total_cost'] ?? 0),
                    'depreciation_years'     => (int)   ($row['depreciation_years'] ?? 0),
                    'start_date'             => $row['start_date'] ?? '',
                    'equity_pct'             => (float) ($row['equity_pct'] ?? 100),
                    'debt_pct'               => (float) ($row['debt_pct']   ?? 0),
                    'interest_pct'           => (float) ($row['interest_pct'] ?? 0),
                    'tenor_months'           => (int)   ($row['tenor_months'] ?? 0),
                    'grace_months'           => (int)   ($row['grace_months'] ?? 0),
                    'payment_term'           => $row['payment_term'] ?? 'cash',
                    'installment_config'     => isset($row['installment_config'])
                        ? json_encode($row['installment_config'])
                        : null,
                    'custom_payment'         => isset($row['custom_payment'])
                        ? json_encode($row['custom_payment'])
                        : null,
                    'sort_order'             => $sort,
                    'updated_at'             => now(),
                ];

                if (!empty($row['id'])) {
                    DB::table('plan_fixed_asset_rows')
                        ->where('id', $row['id'])
                        ->where('plan_id', $plan->id)
                        ->update($data);
                } else {
                    $data['created_at'] = now();
                    DB::table('plan_fixed_asset_rows')->insert($data);
                }
            }
        });

        return response()->json(['success' => true]);
    }

    public function generalCalculate(Company $company, FinancialAnnualPlan $plan)
    {
        abort_unless($company->id === $plan->company_id, 403);

        $service = new FixedAssetPlanService();
        $summary = $service->calculateAndPersist($plan, 'general');

        return response()->json([
            'success' => true,
            'summary' => $summary,
        ]);
    }

    // ═════════════════════════════════════════════════════════════════
    //  PER-EMPLOYEE FIXED ASSETS
    // ═════════════════════════════════════════════════════════════════

    public function perEmployeeIndex(Company $company, FinancialAnnualPlan $plan)
    {
        abort_unless($company->id === $plan->company_id, 403);

        // Employee-tagged assets from company settings
        $assetSettings = DB::table('fixed_asset_settings')
            ->where('company_id', $company->id)
            ->where('is_employee_asset', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'asset_name', 'asset_type'])
            ->toArray();

        // Departments
        $departments = DB::table('manpower_departments')
            ->where('company_id', $company->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'department_name'])
            ->map(fn($d) => ['id' => $d->id, 'name' => $d->department_name])
            ->toArray();

        // All titles with department link
        $allTitles = DB::table('manpower_titles')
            ->where('company_id', $company->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'title_name', 'manpower_department_id'])
            ->toArray();

        $savedRows = $this->loadRows($plan->id, 'per_employee');
        $calcRows  = $this->loadCalcRows($plan->id, 'per_employee');

        return Inertia::render('FinancialPlan/FixedAssetsPerEmployee', [
            'company'       => ['id' => $company->id, 'name' => $company->name],
            'plan'          => [
                'id'        => $plan->id,
                'name'      => $plan->name,
                'plan_year' => $plan->plan_year,
                'plan_basis'=> $plan->plan_basis,
            ],
            'assetSettings' => $assetSettings,
            'departments'   => $departments,
            'allTitles'     => $allTitles,
            'savedRows'     => $savedRows,
            'calcRows'      => $calcRows,
            'planNav'       => $this->buildPlanNav($company, $plan, 'fixed_assets_per_employee'),
        ]);
    }

    public function perEmployeeSave(Request $request, Company $company, FinancialAnnualPlan $plan)
    {
        abort_unless($company->id === $plan->company_id, 403);

        $rows = $request->input('rows', []);

        DB::transaction(function () use ($plan, $rows) {
            $incomingIds = collect($rows)->pluck('id')->filter()->values()->toArray();
            DB::table('plan_fixed_asset_rows')
                ->where('plan_id', $plan->id)
                ->where('asset_type', 'per_employee')
                ->when(!empty($incomingIds), fn($q) => $q->whereNotIn('id', $incomingIds))
                ->delete();

            foreach ($rows as $sort => $row) {
                $unitCost  = (float) ($row['unit_cost']  ?? 0);
                $headcount = (int)   ($row['headcount']  ?? 1);
                $totalCost = round($unitCost * $headcount, 4);

                $data = [
                    'plan_id'                => $plan->id,
                    'asset_type'             => 'per_employee',
                    'fixed_asset_setting_id' => $row['fixed_asset_setting_id'] ?? null,
                    'asset_name'             => $row['asset_name'] ?? '',
                    'manpower_department_id' => $row['manpower_department_id'] ?? null,
                    'manpower_title_id'      => $row['manpower_title_id'] ?? null,
                    'headcount'              => $headcount,
                    'unit_cost'              => $unitCost,
                    'total_cost'             => $totalCost,
                    'depreciation_years'     => (int) ($row['depreciation_years'] ?? 0),
                    'start_date'             => $row['start_date'] ?? '',
                    // Per-employee: always cash, 100% equity — no debt/installment options
                    'equity_pct'             => 100,
                    'debt_pct'               => 0,
                    'interest_pct'           => 0,
                    'tenor_months'           => 0,
                    'grace_months'           => 0,
                    'payment_term'           => 'cash',
                    'installment_config'     => null,
                    'custom_payment'         => null,
                    'sort_order'             => $sort,
                    'updated_at'             => now(),
                ];

                if (!empty($row['id'])) {
                    DB::table('plan_fixed_asset_rows')
                        ->where('id', $row['id'])
                        ->where('plan_id', $plan->id)
                        ->update($data);
                } else {
                    $data['created_at'] = now();
                    DB::table('plan_fixed_asset_rows')->insert($data);
                }
            }
        });

        return response()->json(['success' => true]);
    }

    public function perEmployeeCalculate(Company $company, FinancialAnnualPlan $plan)
    {
        abort_unless($company->id === $plan->company_id, 403);

        $service = new FixedAssetPlanService();
        $summary = $service->calculateAndPersist($plan, 'per_employee');

        return response()->json([
            'success' => true,
            'summary' => $summary,
        ]);
    }
    /**
     * Walk up parent_plan_id chain to find the root master plan ID.
     * Returns the plan's own ID if it has no parent (it IS the master).
     */
    private function resolveMasterPlanId(\App\Models\FinancialAnnualPlan $plan): int
    {
        $current = $plan;
        while ($current->parent_plan_id !== null) {
            $parent = \App\Models\FinancialAnnualPlan::find($current->parent_plan_id);
            if (!$parent) break;
            $current = $parent;
        }
        return $current ? $current->id : $plan->id;
    }

}