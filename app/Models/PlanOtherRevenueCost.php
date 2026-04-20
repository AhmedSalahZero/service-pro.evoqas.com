<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanOtherRevenueCost extends Model
{
    protected $fillable = [
        'plan_other_revenue_id',
        'plan_id',
        'name',
        'pct_values',       // JSON — 12 monthly percentages of the parent other-revenue amount
        'payment_terms',    // JSON — preset, advance_pct, tranches
        'sort_order',
    ];

    protected $casts = [
        'pct_values'    => 'array',
        'payment_terms' => 'array',
        'sort_order'    => 'integer',
    ];

    // ── Relationships ───────────────────────────────────────────────────

    public function otherRevenue(): BelongsTo
    {
        return $this->belongsTo(PlanOtherRevenue::class, 'plan_other_revenue_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }

    // ── Accessors ───────────────────────────────────────────────────────

    /**
     * Always returns a 12-element float array.
     */
    public function getPctValuesAttribute(mixed $value): array
    {
        $arr = is_string($value) ? json_decode($value, true) : ($value ?? []);
        $arr = is_array($arr) ? $arr : [];
        while (count($arr) < 12) {
            $arr[] = 0.0;
        }
        return array_map('floatval', array_slice($arr, 0, 12));
    }

    /**
     * Always returns a valid payment_terms array.
     */
    public function getPaymentTermsAttribute(mixed $value): array
    {
        $default = ['preset' => 'cash', 'advance_pct' => 0, 'tranches' => [['pct' => 100, 'days' => 0]]];
        if (!$value) {
            return $default;
        }
        $arr = is_string($value) ? json_decode($value, true) : $value;
        return is_array($arr) ? array_merge($default, $arr) : $default;
    }
}