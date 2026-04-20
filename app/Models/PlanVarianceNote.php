<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanVarianceNote extends Model
{
    protected $table = 'plan_variance_notes';

    protected $fillable = [
        'plan_id',
        'row_key',
        'month',
        'note',
        'action',
        'updated_by',
    ];

    protected $casts = [
        'month'      => 'integer',
        'plan_id'    => 'integer',
        'updated_by' => 'integer',
    ];

    public function plan()
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
