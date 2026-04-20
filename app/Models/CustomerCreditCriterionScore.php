<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerCreditCriterionScore extends Model
{
    protected $fillable = [
        'session_id',
        'criterion_key',
        'selected_option_label',
        'score',
        'earned',
    ];

    protected $casts = [
        'score'  => 'float',
        'earned' => 'float',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(CustomerCreditSession::class, 'session_id');
    }
}