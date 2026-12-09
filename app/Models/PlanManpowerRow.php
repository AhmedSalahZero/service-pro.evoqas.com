<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanManpowerRow extends Model
{
    protected $fillable = [
        'plan_id',
        'company_id',
        'manpower_title_id',
        'manpower_department_id',
        'title_name',
        'department_name',
        'net_salary',
        'salary_taxes_pct',
        'social_insurance_pct',
        'annual_increase_pct',
        'monthly_count',
        'row_order',
    ];

    protected $casts = [
        'net_salary'           => 'float',
        'salary_taxes_pct'     => 'float',
        'social_insurance_pct' => 'float',
        'annual_increase_pct'  => 'float',
        'monthly_count'        => 'array',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }
}