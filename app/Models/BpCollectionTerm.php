<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
