<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BpServiceForecast extends Model
{
    protected $fillable = [
        'plan_id',
        'service_item_id',
        'vat_pct',
        'withholding_pct',
        'contract_type',
        'quantity_values',
        'unit_price_values',
        // month1 .. month60 are filled dynamically in controllers
        // but declaring them here allows mass-assignment via array_merge
        ...array_map(fn($m) => "month{$m}", range(1, 60)),
    ];

    protected $casts = [
        'vat_pct'          => 'decimal:2',
        'withholding_pct'  => 'decimal:2',
        'quantity_values'  => 'array',   // [0..59]
        'unit_price_values'=> 'array',   // [0..59]
    ];

    // ─────────────────────────────────────────────────────────────────
    //  RELATIONSHIPS
    // ─────────────────────────────────────────────────────────────────

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BusinessPlan::class, 'plan_id');
    }

    public function serviceItem(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class, 'service_item_id');
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────

    /**
     * Return all 60 monthly revenue values as a plain array [0..59].
     */
    public function monthlyValues(): array
    {
        $vals = [];
        for ($m = 1; $m <= 60; $m++) {
            $vals[] = (float) ($this->{"month{$m}"} ?? 0);
        }
        return $vals;
    }

    /**
     * Annual total for a given year (1-based: 1..5).
     */
    public function yearTotal(int $year): float
    {
        $start = ($year - 1) * 12 + 1;
        $total = 0.0;
        for ($m = $start; $m < $start + 12; $m++) {
            $total += (float) ($this->{"month{$m}"} ?? 0);
        }
        return $total;
    }
}
