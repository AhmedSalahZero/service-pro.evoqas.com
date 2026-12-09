<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanPriorIncomeStatement extends Model
{
    protected $table = 'plan_prior_income_statements';

    protected $fillable = ['company_id', 'plan_id', 'mode', 'data', 'notes'];

    protected $casts = ['data' => 'array'];
}
