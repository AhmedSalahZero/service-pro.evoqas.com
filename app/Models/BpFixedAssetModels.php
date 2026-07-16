<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

// ─────────────────────────────────────────────────────────────────
//  BpFixedAssetRow
// ─────────────────────────────────────────────────────────────────

class BpFixedAssetRow extends Model
{
    protected $table = 'bp_fixed_asset_rows';

    protected $fillable = [
        'plan_id',
        'asset_type',
        'asset_name',
        'fixed_asset_setting_id',
        'total_cost',
        'depreciation_years',
        'start_date',
        'equity_pct',
        'debt_pct',
        'loan_interest_rate',
        'loan_tenor_months',
        'grace_period_months',
        'payment_schedule',
        'manpower_department_id',
        'manpower_title_id',
        'units_per_employee',
        'row_order',
    ];

    protected $casts = [
        'total_cost'           => 'decimal:2',
        'depreciation_years'   => 'integer',
        'equity_pct'           => 'decimal:2',
        'debt_pct'             => 'decimal:2',
        'loan_interest_rate'   => 'decimal:2',
        'loan_tenor_months'    => 'integer',
        'grace_period_months'  => 'integer',
        'payment_schedule'     => 'array',  // [{month_index, amount}]
        'units_per_employee'   => 'integer',
        'row_order'            => 'integer',
    ];

    // ─────────────────────────────────────────────────────────────
    //  RELATIONSHIPS
    // ─────────────────────────────────────────────────────────────

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BusinessPlan::class, 'plan_id');
    }

    public function fixedAssetSetting(): BelongsTo
    {
        return $this->belongsTo(FixedAssetSetting::class, 'fixed_asset_setting_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(ManpowerDepartment::class, 'manpower_department_id');
    }

    public function title(): BelongsTo
    {
        return $this->belongsTo(ManpowerTitle::class, 'manpower_title_id');
    }

    public function calculation(): HasOne
    {
        return $this->hasOne(BpFixedAssetCalculation::class, 'asset_row_id');
    }

    // ─────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────

    public function isPerEmployee(): bool
    {
        return $this->asset_type === 'per_employee';
    }

    public function isFinanced(): bool
    {
        return $this->debt_pct > 0;
    }
}


// ─────────────────────────────────────────────────────────────────
//  BpFixedAssetCalculation
//
//  NOTE: The 240 monthly columns (dep_m1..dep_m60 × 4 series) are
//  NOT declared in $fillable individually — the controller uses
//  DB::table()->updateOrInsert() or a raw array merge to write them
//  efficiently, exactly like FixedAssetPlanService does for the
//  annual plan. They are readable as $calc->dep_m1 etc.
// ─────────────────────────────────────────────────────────────────

class BpFixedAssetCalculation extends Model
{
    protected $table = 'bp_fixed_asset_calculations';

    protected $fillable = [
        'plan_id',
        'asset_row_id',
        'total_depreciation',
        'total_loan_interest',
        // month columns are set via array_merge in the service —
        // no need to list all 240 here individually.
    ];

    protected $casts = [
        'total_depreciation'  => 'decimal:2',
        'total_loan_interest' => 'decimal:2',
    ];

    // ─────────────────────────────────────────────────────────────
    //  RELATIONSHIPS
    // ─────────────────────────────────────────────────────────────

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BusinessPlan::class, 'plan_id');
    }

    public function assetRow(): BelongsTo
    {
        return $this->belongsTo(BpFixedAssetRow::class, 'asset_row_id');
    }

    // ─────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────

    /**
     * Get depreciation for a specific month (1-based: 1..60).
     */
    public function depAt(int $month): float
    {
        return (float) ($this->{"dep_m{$month}"} ?? 0);
    }

    /**
     * Get equity payment for a specific month (1-based: 1..60).
     */
    public function payAt(int $month): float
    {
        return (float) ($this->{"pay_m{$month}"} ?? 0);
    }

    /**
     * Get loan principal repayment for a specific month (1-based: 1..60).
     */
    public function loanPrincipalAt(int $month): float
    {
        return (float) ($this->{"loan_principal_m{$month}"} ?? 0);
    }

    /**
     * Get loan interest for a specific month (1-based: 1..60).
     */
    public function loanInterestAt(int $month): float
    {
        return (float) ($this->{"loan_interest_m{$month}"} ?? 0);
    }

    /**
     * Total depreciation across all 60 months (recomputed from columns).
     */
    public function totalDepreciation(): float
    {
        $total = 0.0;
        for ($m = 1; $m <= 60; $m++) {
            $total += (float) ($this->{"dep_m{$m}"} ?? 0);
        }
        return round($total, 2);
    }
}
