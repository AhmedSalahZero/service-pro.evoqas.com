<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanFixedAssetRow extends Model
{
    protected $table = 'plan_fixed_asset_rows';

    protected $fillable = [
        'plan_id',
        'asset_type',               // 'general' | 'per_employee'
        'fixed_asset_setting_id',
        'asset_name',
        'manpower_department_id',   // per_employee only
        'manpower_title_id',        // per_employee only
        'headcount',                // per_employee only
        'unit_cost',                // per_employee only
        'total_cost',
        'depreciation_years',
        'start_date',               // YYYY-MM
        'equity_pct',
        'debt_pct',
        'interest_pct',
        'tenor_months',
        'grace_months',
        'installment_interval',     // monthly | quarterly | semi_annual (loan installments)
        'payment_term',             // cash | installment | customize
        'installment_config',       // JSON
        'custom_payment',           // JSON
        'sort_order',
    ];

    protected $casts = [
        'total_cost'          => 'float',
        'unit_cost'           => 'float',
        'equity_pct'          => 'float',
        'debt_pct'            => 'float',
        'interest_pct'        => 'float',
        'headcount'           => 'integer',
        'depreciation_years'  => 'integer',
        'tenor_months'        => 'integer',
        'grace_months'        => 'integer',
        'sort_order'          => 'integer',
        'installment_config'  => 'array',   // Laravel auto-encodes/decodes JSON
        'custom_payment'      => 'array',   // Laravel auto-encodes/decodes JSON
    ];

    // ── Relationships ─────────────────────────────────────────────

    /** The plan this row belongs to */
    public function plan()
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }

    /** The persisted 12-month calculation for this row */
    public function calculation()
    {
        return $this->hasOne(PlanFixedAssetCalculation::class, 'asset_row_id');
    }
}