<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProfitabilityManualInput extends Model
{
    protected $fillable = [
        'company_id',
        'period_type',
        'period_label',
        'da_amount',
        'interest_amount',
        'tax_amount',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'da_amount'       => 'decimal:2',
        'interest_amount' => 'decimal:2',
        'tax_amount'      => 'decimal:2',
    ];

    public function Company()
    {
        return $this->belongsTo(Company::class);
    }
}