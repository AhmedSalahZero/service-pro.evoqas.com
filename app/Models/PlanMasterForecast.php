<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanMasterForecast extends Model
{
    protected $table = 'plan_master_forecasts';

    protected $fillable = [
        'plan_id',
        'customer_id',
        'service_item_id',
        'is_new_customer',
        'new_customer_slot',

        // Contract type
        'contract_type',

        // Retainer fields (by_customer mode)
        'retainer_start_date',
        'retainer_end_date',
        'withholding_pct',
        'vat_pct',
        'to_be_renewed',
        'renewal_duration_months',
        'renewal_increase_pct',

        // By_service mode — per-month qty and unit price arrays
        'quantity_values',         // JSON — 12 monthly qty values
        'unit_price_values',       // JSON — 12 monthly unit prices

        // Contract base mode (by_service only)
        'projection_mode',             // string: 'delivery' | 'contract'
        'contract_counts',             // JSON — 12 monthly contract counts
        'contract_values',             // JSON — 12 monthly contract values (per signing month)
        'contract_execution_duration', // int — number of execution months per contract
        'contract_execution_rates',    // JSON — {signingMonthIndex: [rate0, rate1, ...]}

        // Upon-completion fields (by_customer mode)
        'uc_start_date',
        'uc_contract_amount',

        // 12-month revenue grid (stored revenue = qty × price for by_service,
        // or direct monthly amount for by_customer)
        'month1',  'month2',  'month3',
        'month4',  'month5',  'month6',
        'month7',  'month8',  'month9',
        'month10', 'month11', 'month12',
    ];

    protected $casts = [
        'is_new_customer'         => 'boolean',
        'to_be_renewed'           => 'boolean',
        'retainer_start_date'     => 'date',
        'retainer_end_date'       => 'date',
        'uc_start_date'           => 'date',
        'withholding_pct'         => 'decimal:2',
        'vat_pct'                 => 'decimal:2',
        'renewal_increase_pct'    => 'decimal:2',
        'uc_contract_amount'      => 'decimal:2',  // added — consistent with Q1/Q2/Q3
        'quantity_values'         => 'array',
        'unit_price_values'       => 'array',
        // Contract base
        'projection_mode'             => 'string',
        'contract_counts'             => 'array',
        'contract_values'             => 'array',
        'contract_execution_duration' => 'integer',
        'contract_execution_rates'    => 'array',
        'month1'  => 'decimal:4', 'month2'  => 'decimal:4', 'month3'  => 'decimal:4',
        'month4'  => 'decimal:4', 'month5'  => 'decimal:4', 'month6'  => 'decimal:4',
        'month7'  => 'decimal:4', 'month8'  => 'decimal:4', 'month9'  => 'decimal:4',
        'month10' => 'decimal:4', 'month11' => 'decimal:4', 'month12' => 'decimal:4',
    ];

    // ── Relationships ─────────────────────────────────────────────────

    public function plan(): BelongsTo
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'plan_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function serviceItem(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class, 'service_item_id');
    }

    // ── Accessors ─────────────────────────────────────────────────────

    /**
     * Total revenue across all 12 months.
     */
    public function getAnnualRevenueAttribute(): float
    {
        $total = 0;
        for ($m = 1; $m <= 12; $m++) {
            $total += (float) ($this->{"month{$m}"} ?? 0);
        }
        return $total;
    }

    /**
     * Return quantity_values as a guaranteed 12-element float array.
     * Used by by_service mode; null/empty returns array of zeros.
     */
    public function getQuantityValuesAttribute($value): array
    {
        $decoded = is_array($value)
            ? $value
            : (json_decode($value ?? '[]', true) ?? []);
        return array_map('floatval', array_pad(array_slice($decoded, 0, 12), 12, 0));
    }

    /**
     * Return unit_price_values as a guaranteed 12-element float array.
     * Used by by_service mode; null/empty returns array of zeros.
     */
    public function getUnitPriceValuesAttribute($value): array
    {
        $decoded = is_array($value)
            ? $value
            : (json_decode($value ?? '[]', true) ?? []);
        return array_map('floatval', array_pad(array_slice($decoded, 0, 12), 12, 0));
    }

    /**
     * Return contract_counts as a guaranteed 12-element float array.
     */
    public function getContractCountsAttribute($value): array
    {
        $decoded = is_array($value)
            ? $value
            : (json_decode($value ?? '[]', true) ?? []);
        return array_map('floatval', array_pad(array_slice($decoded, 0, 12), 12, 0));
    }

    /**
     * Return contract_values as a guaranteed 12-element float array.
     */
    public function getContractValuesAttribute($value): array
    {
        $decoded = is_array($value)
            ? $value
            : (json_decode($value ?? '[]', true) ?? []);
        return array_map('floatval', array_pad(array_slice($decoded, 0, 12), 12, 0));
    }

    /**
     * Return contract_execution_rates as an array keyed by signing month index.
     * Each value is an array of execution rate percentages.
     * Returns empty array if not set (delivery mode).
     */
    public function getContractExecutionRatesAttribute($value): array
    {
        if (is_array($value)) return $value;
        $decoded = json_decode($value ?? '{}', true);
        return is_array($decoded) ? $decoded : [];
    }
}