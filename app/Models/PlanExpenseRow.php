<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanExpenseRow extends Model
{
    protected $table = 'plan_expense_rows';

    protected $fillable = [
        'plan_id',
        'company_id',
        'tab_type',
        'expense_category_id',
        'expense_item_id',
        'service_category_id',
        'service_item_id',
        'start_month',
        'end_month',
        'pct_basis',
        'rate',
        'frequency',
        'amount',
        'amortization_months',
        'annual_increase_pct',
        'payment_policy',
        'applied_department_ids',
        'applied_title_ids',
        'manpower_department_id',
        'department_name',
        'manpower_title_id',
        'title_name',
        'fixed_bonus_months',
        'variable_bonus_config',
        'allocation_config',
        'row_order',
    ];

    protected $casts = [
        'rate'                   => 'float',
        'amount'                 => 'float',
        'annual_increase_pct'    => 'float',
        'fixed_bonus_months'     => 'float',
        'payment_policy'         => 'array',
        'applied_department_ids' => 'array',
        'applied_title_ids'      => 'array',
        'variable_bonus_config'  => 'array',
        'allocation_config'      => 'array',
    ];

    public function plan()
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }

    public function expenseCategory()
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function expenseItem()
    {
        return $this->belongsTo(ExpenseItem::class, 'expense_item_id');
    }
}