<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BpOtherRevenue extends Model
{
    protected $table = 'bp_other_revenues';

    protected $fillable = [
        'plan_id',
        'name',
        'service_item_ids',
        'pct_values',
        'collection_terms',
        'sort_order',
    ];

    protected $casts = [
        'service_item_ids' => 'array',  // [service_item_id, ...]
        'pct_values'       => 'array',  // [0..59] monthly %
        'collection_terms' => 'array',  // {term_type, advance_pct, custom_splits}
        'sort_order'       => 'integer',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BusinessPlan::class, 'plan_id');
    }

    public function costs(): HasMany
    {
        return $this->hasMany(BpOtherRevenueCost::class, 'bp_other_revenue_id');
    }
}
