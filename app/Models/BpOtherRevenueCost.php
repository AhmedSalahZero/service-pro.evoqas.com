<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BpOtherRevenueCost extends Model
{
    protected $table = 'bp_other_revenue_costs';

    protected $fillable = [
        'bp_other_revenue_id',
        'plan_id',
        'name',
        'pct_values',
        'payment_terms',
        'sort_order',
    ];

    protected $casts = [
        'pct_values'    => 'array',  // [0..59] monthly %
        'payment_terms' => 'array',  // {preset, advance_pct, tranches}
        'sort_order'    => 'integer',
    ];

    public function otherRevenue(): BelongsTo
    {
        return $this->belongsTo(BpOtherRevenue::class, 'bp_other_revenue_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BusinessPlan::class, 'plan_id');
    }
}
