<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanManpowerResult extends Model
{
    protected $fillable = [
        'plan_id',
        'month_index',
        'month_label',
        'gross_salary_cost',
        'net_salary_cost',
        'salary_taxes_expense',
        'social_ins_expense',
        'salary_taxes_payable',
        'social_ins_payable',
        'department_breakdown',
    ];

    protected $casts = [
        'month_index'            => 'integer',
        'gross_salary_cost'      => 'float',
        'net_salary_cost'        => 'float',
        'salary_taxes_expense'   => 'float',
        'social_ins_expense'     => 'float',
        'salary_taxes_payable'   => 'float',
        'social_ins_payable'     => 'float',
        'department_breakdown'   => 'array',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }
}