<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
