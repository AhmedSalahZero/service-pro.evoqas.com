<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanCustomerDirectExpense extends Model
{
    protected $fillable = [
        'plan_id',
        'customer_id',
        'new_customer_slot',
        'sort_order',
        'expense_type',
        'expense_name',
        'applied_service_ids',
        'rate_pct',
        'monthly_amount',
        'start_month',
        'end_month',
        'monthly_values',
        'payment_terms',
    ];

    protected $casts = [
        'applied_service_ids' => 'array',
        'monthly_values'      => 'array',
        'payment_terms'       => 'array',
        'rate_pct'            => 'decimal:4',
        'monthly_amount'      => 'decimal:2',
    ];

    // ── Relationships ────────────────────────────────────────────────

    public function plan(): BelongsTo
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    // ── Accessors ────────────────────────────────────────────────────

    /**
     * Return monthly_values as a guaranteed 12-element float array,
     * filling any missing slots with 0.
     */
    public function getMonthlyValuesAttribute($value): array
    {
        $decoded = is_array($value) ? $value : (json_decode($value ?? '[]', true) ?? []);
        return array_map('floatval', array_pad(array_slice($decoded, 0, 12), 12, 0));
    }

    /**
     * Return payment_terms with safe defaults if not set.
     */
    public function getPaymentTermsAttribute($value): array
    {
        $decoded = is_array($value) ? $value : (json_decode($value ?? '{}', true) ?? []);
        return array_merge([
            'preset'      => 'cash',
            'advance_pct' => 0,
            'tranches'    => [['pct' => 100, 'days' => 0]],
        ], $decoded);
    }

    /**
     * Return applied_service_ids as a guaranteed array of integers.
     */
    public function getAppliedServiceIdsAttribute($value): array
    {
        $decoded = is_array($value) ? $value : (json_decode($value ?? '[]', true) ?? []);
        return array_map('intval', $decoded);
    }
}