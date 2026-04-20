<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanExpenseResult extends Model
{
    protected $table = 'plan_expense_results';

    protected $fillable = [
        'plan_id',
        'month_index',
        'month_label',
        'total_percentage',
        'total_fixed_recurring',
        'total_one_time',
        'total_per_employee',
        'total_employee_bonus',
        'total_opex',
        'bu_breakdown',
        'row_breakdown',
        'payment_schedule',
    ];

    protected $casts = [
        'total_percentage'      => 'float',
        'total_fixed_recurring' => 'float',
        'total_one_time'        => 'float',
        'total_per_employee'    => 'float',
        'total_employee_bonus'  => 'float',
        'total_opex'            => 'float',
        'bu_breakdown'          => 'array',
        'row_breakdown'         => 'array',
        'payment_schedule'      => 'array',
    ];

    public function plan()
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }
}