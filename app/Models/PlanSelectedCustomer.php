<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanSelectedCustomer extends Model
{
    protected $fillable = [
        'plan_id',
        'customer_id',
        'service_item_id',
        'is_new_customer',
        'sort_order',
    ];

    protected $casts = [
        'is_new_customer' => 'boolean',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function serviceItem(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class);
    }
}