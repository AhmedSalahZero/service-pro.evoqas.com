<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanAllocation extends Model
{
    protected $fillable = [
        'plan_id',
        'company_id',
        'financial_row_id',
        'business_unit_id',
        'month',
        'percentage',
        'amount',
        'actual_value_snapshot',
        'is_auto_calculated',
        'created_by',
    ];

    protected $casts = [
        'month'                 => 'date',
        'percentage'            => 'decimal:4',
        'amount'                => 'decimal:2',
        'actual_value_snapshot' => 'decimal:2',
        'is_auto_calculated'    => 'boolean',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }

    public function financialRow(): BelongsTo
    {
        return $this->belongsTo(PlanExpenseRow::class, 'financial_row_id');
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }
}
