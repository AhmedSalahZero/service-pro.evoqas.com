<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanSelectedServiceItem extends Model
{
    protected $fillable = ['plan_id', 'service_item_id', 'sort_order'];

    public function plan():        BelongsTo { return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id'); }
    public function serviceItem(): BelongsTo { return $this->belongsTo(ServiceItem::class); }
}
