<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanOtherRevenue extends Model
{
    protected $fillable = [
        'plan_id',
        'name',
        'service_item_ids',    // JSON — array of service_item ids
        'pct_values',          // JSON — 12 monthly percentages
        'collection_terms',    // JSON — preset, advance_pct, tranches
        'sort_order',
    ];

    protected $casts = [
        'service_item_ids' => 'array',
        'pct_values'       => 'array',
        'collection_terms' => 'array',
        'sort_order'       => 'integer',
    ];

    // ── Relationships ───────────────────────────────────────────────────

    public function plan(): BelongsTo
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }

    public function costs(): HasMany
    {
        return $this->hasMany(PlanOtherRevenueCost::class, 'plan_other_revenue_id')
                    ->orderBy('sort_order');
    }

    // ── Accessors ───────────────────────────────────────────────────────

    /**
     * Always returns a 12-element float array regardless of what was stored.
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
     * Always returns a valid collection_terms array.
     */
    public function getCollectionTermsAttribute(mixed $value): array
    {
        $default = ['preset' => 'cash', 'advance_pct' => 0, 'tranches' => [['pct' => 100, 'days' => 0]]];
        if (!$value) {
            return $default;
        }
        $arr = is_string($value) ? json_decode($value, true) : $value;
        return is_array($arr) ? array_merge($default, $arr) : $default;
    }
}