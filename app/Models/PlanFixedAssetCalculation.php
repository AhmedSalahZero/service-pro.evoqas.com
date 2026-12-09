<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanFixedAssetCalculation extends Model
{
    protected $table = 'plan_fixed_asset_calculations';

    protected $fillable = [
        'plan_id',
        'asset_row_id',

        // 12-month depreciation
        'dep_m1',  'dep_m2',  'dep_m3',  'dep_m4',
        'dep_m5',  'dep_m6',  'dep_m7',  'dep_m8',
        'dep_m9',  'dep_m10', 'dep_m11', 'dep_m12',

        // 12-month equity cash payment (CAPEX outflow)
        'pay_m1',  'pay_m2',  'pay_m3',  'pay_m4',
        'pay_m5',  'pay_m6',  'pay_m7',  'pay_m8',
        'pay_m9',  'pay_m10', 'pay_m11', 'pay_m12',

        // 12-month loan principal repayment
        'loan_principal_m1',  'loan_principal_m2',  'loan_principal_m3',
        'loan_principal_m4',  'loan_principal_m5',  'loan_principal_m6',
        'loan_principal_m7',  'loan_principal_m8',  'loan_principal_m9',
        'loan_principal_m10', 'loan_principal_m11', 'loan_principal_m12',

        // 12-month loan interest expense
        'loan_interest_m1',  'loan_interest_m2',  'loan_interest_m3',
        'loan_interest_m4',  'loan_interest_m5',  'loan_interest_m6',
        'loan_interest_m7',  'loan_interest_m8',  'loan_interest_m9',
        'loan_interest_m10', 'loan_interest_m11', 'loan_interest_m12',

        // Annual totals (quick-read for Financial Results)
        'total_capex',
        'total_depreciation',
        'total_equity_payment',
        'total_loan_principal',
        'total_loan_interest',
        'loan_interest_accrued',
    ];

    protected $casts = [
        'dep_m1'  => 'float', 'dep_m2'  => 'float', 'dep_m3'  => 'float',
        'dep_m4'  => 'float', 'dep_m5'  => 'float', 'dep_m6'  => 'float',
        'dep_m7'  => 'float', 'dep_m8'  => 'float', 'dep_m9'  => 'float',
        'dep_m10' => 'float', 'dep_m11' => 'float', 'dep_m12' => 'float',

        'pay_m1'  => 'float', 'pay_m2'  => 'float', 'pay_m3'  => 'float',
        'pay_m4'  => 'float', 'pay_m5'  => 'float', 'pay_m6'  => 'float',
        'pay_m7'  => 'float', 'pay_m8'  => 'float', 'pay_m9'  => 'float',
        'pay_m10' => 'float', 'pay_m11' => 'float', 'pay_m12' => 'float',

        'loan_principal_m1'  => 'float', 'loan_principal_m2'  => 'float',
        'loan_principal_m3'  => 'float', 'loan_principal_m4'  => 'float',
        'loan_principal_m5'  => 'float', 'loan_principal_m6'  => 'float',
        'loan_principal_m7'  => 'float', 'loan_principal_m8'  => 'float',
        'loan_principal_m9'  => 'float', 'loan_principal_m10' => 'float',
        'loan_principal_m11' => 'float', 'loan_principal_m12' => 'float',

        'loan_interest_m1'  => 'float', 'loan_interest_m2'  => 'float',
        'loan_interest_m3'  => 'float', 'loan_interest_m4'  => 'float',
        'loan_interest_m5'  => 'float', 'loan_interest_m6'  => 'float',
        'loan_interest_m7'  => 'float', 'loan_interest_m8'  => 'float',
        'loan_interest_m9'  => 'float', 'loan_interest_m10' => 'float',
        'loan_interest_m11' => 'float', 'loan_interest_m12' => 'float',

        'total_capex'          => 'float',
        'total_depreciation'   => 'float',
        'total_equity_payment' => 'float',
        'total_loan_principal' => 'float',
        'total_loan_interest'  => 'float',
    ];

    // ── Relationships ─────────────────────────────────────────────

    /** The asset row this calculation belongs to */
    public function assetRow()
    {
        return $this->belongsTo(PlanFixedAssetRow::class, 'asset_row_id');
    }

    /** The plan this calculation belongs to */
    public function plan()
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }

    // ── Convenience helpers for Financial Results ─────────────────

    /**
     * Returns all 12 depreciation values as a plain array [0..11]
     * Ready to loop in Financial Results without any extra logic.
     */
    public function depArray(): array
    {
        return [
            $this->dep_m1,  $this->dep_m2,  $this->dep_m3,
            $this->dep_m4,  $this->dep_m5,  $this->dep_m6,
            $this->dep_m7,  $this->dep_m8,  $this->dep_m9,
            $this->dep_m10, $this->dep_m11, $this->dep_m12,
        ];
    }

    /** Returns all 12 equity cash payment values as a plain array [0..11] */
    public function payArray(): array
    {
        return [
            $this->pay_m1,  $this->pay_m2,  $this->pay_m3,
            $this->pay_m4,  $this->pay_m5,  $this->pay_m6,
            $this->pay_m7,  $this->pay_m8,  $this->pay_m9,
            $this->pay_m10, $this->pay_m11, $this->pay_m12,
        ];
    }

    /** Returns all 12 loan principal values as a plain array [0..11] */
    public function loanPrincipalArray(): array
    {
        return [
            $this->loan_principal_m1,  $this->loan_principal_m2,  $this->loan_principal_m3,
            $this->loan_principal_m4,  $this->loan_principal_m5,  $this->loan_principal_m6,
            $this->loan_principal_m7,  $this->loan_principal_m8,  $this->loan_principal_m9,
            $this->loan_principal_m10, $this->loan_principal_m11, $this->loan_principal_m12,
        ];
    }

    /** Returns all 12 loan interest values as a plain array [0..11] */
    public function loanInterestArray(): array
    {
        return [
            $this->loan_interest_m1,  $this->loan_interest_m2,  $this->loan_interest_m3,
            $this->loan_interest_m4,  $this->loan_interest_m5,  $this->loan_interest_m6,
            $this->loan_interest_m7,  $this->loan_interest_m8,  $this->loan_interest_m9,
            $this->loan_interest_m10, $this->loan_interest_m11, $this->loan_interest_m12,
        ];
    }
}