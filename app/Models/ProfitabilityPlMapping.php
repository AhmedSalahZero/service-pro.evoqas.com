<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProfitabilityPlMapping extends Model
{
    protected $fillable = [
        'company_id',
        'expense_category',
        'pl_line',
    ];

    public function Company()
    {
        return $this->belongsTo(Company::class);
    }
}