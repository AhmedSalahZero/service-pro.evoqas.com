<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
