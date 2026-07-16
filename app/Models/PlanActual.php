<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanActual extends Model
{
    protected $fillable = [
        'plan_id', 'customer_id', 'service_item_id',
        'is_new_customer', 'new_customer_slot', 'new_customer_name',
        'month', 'quantity', 'value',
    ];

    protected $casts = [
        'is_new_customer'   => 'boolean',
        'new_customer_slot' => 'integer',
        'quantity'          => 'decimal:4',
        'value'             => 'decimal:2',
    ];

    public function plan():        BelongsTo { return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id'); }
    public function customer():    BelongsTo { return $this->belongsTo(Customer::class); }
    public function serviceItem(): BelongsTo { return $this->belongsTo(ServiceItem::class); }
}