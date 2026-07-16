<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// ─────────────────────────────────────────────────────────────────
//  BpCollectionTerm
// ─────────────────────────────────────────────────────────────────

class BpCollectionTerm extends Model
{
    protected $table = 'bp_collection_terms';

    protected $fillable = [
        'plan_id',
        'service_item_id',
        'term_type',
        'advance_pct',
        'custom_splits',
    ];

    protected $casts = [
        'advance_pct'   => 'decimal:2',
        'custom_splits' => 'array',  // [{pct, days}]
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BusinessPlan::class, 'plan_id');
    }

    public function serviceItem(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class, 'service_item_id');
    }
}


// ─────────────────────────────────────────────────────────────────
//  BpOtherRevenue
// ─────────────────────────────────────────────────────────────────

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


// ─────────────────────────────────────────────────────────────────
//  BpOtherRevenueCost
// ─────────────────────────────────────────────────────────────────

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
