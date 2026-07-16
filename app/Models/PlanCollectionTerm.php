<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanCollectionTerm extends Model
{
    const TERM_TYPES = [
        'cash'          => 'Cash (Same Month)',
        'monthly'       => 'Monthly',
        'quarterly'     => 'Quarterly',
        'semi_annually' => 'Semi-Annually',
        'annually'      => 'Annually',
        'net30'         => 'Net 30 Days',
        'net60'         => 'Net 60 Days',
        'net90'         => 'Net 90 Days',
        'advance'       => 'Advance Payment',
        'custom'        => 'Custom',
    ];

    protected $fillable = [
        'plan_id',
        'service_item_id',
        'customer_id',
        'is_new_customer',
        'new_customer_slot',
        'term_type',
        'custom_splits',
        'advance_pct',
    ];

    protected $casts = [
        'is_new_customer' => 'boolean',
        'custom_splits'   => 'array',
        'advance_pct'     => 'decimal:2',
    ];

    public function plan():        BelongsTo { return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id'); }
    public function serviceItem(): BelongsTo { return $this->belongsTo(ServiceItem::class); }
    public function customer():    BelongsTo { return $this->belongsTo(Customer::class); }
}