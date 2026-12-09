<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BpOpeningBalance extends Model
{
    protected $table = 'bp_opening_balances';

    protected $fillable = [
        'plan_id',

        // Cash & ODA
        'cash_bank',
        'oda_amount',

        // Non-Current Assets
        'fixed_assets',       // [{asset_name, gross_amount, accum_dep, monthly_dep_amount, dep_months_remaining}]
        'total_net_fa',
        'lt_investments',     // [{label, amount, dividend_schedule:[{month_index,amount}], settlement_schedule:[...]}]
        'rou_assets',         // [{label, amount, amortization_schedule:[{month_index,amount}]}]
        'other_lt_assets',    // [{name, amount, settlement_schedule:[{month_index,amount}]}]

        // Current Assets
        'accounts_receivable',// {amount, settlement_schedule:[{month_index,amount}]}
        'notes_receivable',   // {amount, settlement_schedule:[{month_index,amount}]}
        'other_debtors',      // [{name, amount, settlement_schedule:[{month_index,amount}]}]

        // Non-Current Liabilities
        'lt_bank_loans',      // [{name, amount, installment_schedule:[{month_index,amount}]}]
        'lease_rent_liabilities', // [{label, amount, rent_schedule, interest_schedule}]
        'other_lt_liabilities',   // [{name, amount, settlement_schedule:[{month_index,amount}]}]

        // Current Liabilities
        'accounts_payable',   // {amount, settlement_schedule:[{month_index,amount}]}
        'notes_payable',      // {amount, settlement_schedule:[{month_index,amount}]}
        'other_creditors',    // [{name, amount, settlement_schedule:[{month_index,amount}]}]

        // Equity
        'equity_data',        // {paid_up_capital, legal_reserve, general_reserve, retained_earnings}
    ];

    protected $casts = [
        'cash_bank'               => 'decimal:2',
        'oda_amount'              => 'decimal:2',
        'total_net_fa'            => 'decimal:2',
        'fixed_assets'            => 'array',
        'lt_investments'          => 'array',
        'rou_assets'              => 'array',
        'other_lt_assets'         => 'array',
        'accounts_receivable'     => 'array',
        'notes_receivable'        => 'array',
        'other_debtors'           => 'array',
        'lt_bank_loans'           => 'array',
        'lease_rent_liabilities'  => 'array',
        'other_lt_liabilities'    => 'array',
        'accounts_payable'        => 'array',
        'notes_payable'           => 'array',
        'other_creditors'         => 'array',
        'equity_data'             => 'array',
    ];

    // ─────────────────────────────────────────────────────────────────
    //  RELATIONSHIPS
    // ─────────────────────────────────────────────────────────────────

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BusinessPlan::class, 'plan_id');
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────

    public function paidUpCapital(): float
    {
        return (float) ($this->equity_data['paid_up_capital'] ?? 0);
    }

    public function retainedEarnings(): float
    {
        return (float) ($this->equity_data['retained_earnings'] ?? 0);
    }

    public function totalEquity(): float
    {
        $eq = $this->equity_data ?? [];
        return (float) ($eq['paid_up_capital'] ?? 0)
             + (float) ($eq['legal_reserve']   ?? 0)
             + (float) ($eq['general_reserve'] ?? 0)
             + (float) ($eq['retained_earnings']?? 0);
    }

    public function arAmount(): float
    {
        return (float) ($this->accounts_receivable['amount'] ?? 0);
    }

    public function apAmount(): float
    {
        return (float) ($this->accounts_payable['amount'] ?? 0);
    }
}
