<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanOpeningBalance extends Model
{
    protected $table = 'plan_opening_balances';

    protected $fillable = [
        'plan_id',
        'company_id',
        'as_of_date',
        'notes',
        // Assets — Non-Current
        'fixed_assets',
        'lt_investments',
        'other_lt_assets',
        'rou_assets',
        // Assets — Current
        'cash_bank',
        'accounts_receivable',
        'notes_receivable',
        'other_debtors',
        // Liabilities — Current
        'oda_amount',
        'accounts_payable',
        'notes_payable',
        'other_creditors',
        // Liabilities — Non-Current
        'lease_rent_liabilities',
        'lt_bank_loans',
        'other_lt_liabilities',
        // Equity
        'equity_data',
        // Summary
        'total_assets',
        'total_liabilities',
        'total_equity',
        'total_net_fa',
        'is_balanced',
    ];

    protected $casts = [
        'as_of_date'             => 'date',
        'fixed_assets'           => 'array',
        'lt_investments'         => 'array',
        'other_lt_assets'        => 'array',
        'rou_assets'             => 'array',
        'accounts_receivable'    => 'array',
        'notes_receivable'       => 'array',
        'other_debtors'          => 'array',
        'accounts_payable'       => 'array',
        'notes_payable'          => 'array',
        'other_creditors'        => 'array',
        'lease_rent_liabilities' => 'array',
        'lt_bank_loans'          => 'array',
        'other_lt_liabilities'   => 'array',
        'equity_data'            => 'array',
        'cash_bank'              => 'decimal:4',
        'oda_amount'             => 'decimal:4',
        'total_assets'           => 'decimal:4',
        'total_liabilities'      => 'decimal:4',
        'total_equity'           => 'decimal:4',
        'total_net_fa'           => 'decimal:4',
        'is_balanced'            => 'boolean',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }
}