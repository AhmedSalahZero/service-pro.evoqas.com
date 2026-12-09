<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BusinessPlan extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'created_by',
        'name',
        'study_currency',
        'start_date',
        'end_date',
        'plan_year',
        'corporate_tax_rate',
        'oda_interest_rate',
        'oda_credit_limit',
        'min_cash_balance',
        'extra_equity_injection',
        'has_revenue_projection',
        'has_manpower',
        'has_expenses',
        'has_fixed_assets',
        'has_other_revenues',
        'has_opening_balance',
        'is_active',
    ];

    protected $casts = [
        'start_date'              => 'date',
        'end_date'                => 'date',
        'plan_year'               => 'integer',
        'corporate_tax_rate'      => 'decimal:2',
        'oda_interest_rate'       => 'decimal:2',
        'oda_credit_limit'        => 'decimal:2',
        'min_cash_balance'        => 'array',   // [0..59]
        'extra_equity_injection'  => 'array',   // [0..59]
        'has_revenue_projection'  => 'boolean',
        'has_manpower'            => 'boolean',
        'has_expenses'            => 'boolean',
        'has_fixed_assets'        => 'boolean',
        'has_other_revenues'      => 'boolean',
        'has_opening_balance'     => 'boolean',
        'is_active'               => 'boolean',
    ];

    // ─────────────────────────────────────────────────────────────────
    //  RELATIONSHIPS
    // ─────────────────────────────────────────────────────────────────

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function selectedServiceItems(): HasMany
    {
        return $this->hasMany(BpSelectedServiceItem::class, 'plan_id');
    }

    public function serviceForecasts(): HasMany
    {
        return $this->hasMany(BpServiceForecast::class, 'plan_id');
    }

    public function collectionTerms(): HasMany
    {
        return $this->hasMany(BpCollectionTerm::class, 'plan_id');
    }

    public function otherRevenues(): HasMany
    {
        return $this->hasMany(BpOtherRevenue::class, 'plan_id');
    }

    public function manpowerRows(): HasMany
    {
        return $this->hasMany(BpManpowerRow::class, 'plan_id');
    }

    public function manpowerResults(): HasMany
    {
        return $this->hasMany(BpManpowerResult::class, 'plan_id');
    }

    public function expenseRows(): HasMany
    {
        return $this->hasMany(BpExpenseRow::class, 'plan_id');
    }

    public function expenseResults(): HasMany
    {
        return $this->hasMany(BpExpenseResult::class, 'plan_id');
    }

    public function fixedAssetRows(): HasMany
    {
        return $this->hasMany(BpFixedAssetRow::class, 'plan_id');
    }

    public function fixedAssetCalculations(): HasMany
    {
        return $this->hasMany(BpFixedAssetCalculation::class, 'plan_id');
    }

    public function openingBalance(): HasOne
    {
        return $this->hasOne(BpOpeningBalance::class, 'plan_id');
    }

    // ─────────────────────────────────────────────────────────────────
    //  SCOPES
    // ─────────────────────────────────────────────────────────────────

    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // ─────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────

    /**
     * Study end year (start year + 4).
     */
    public function endYear(): int
    {
        return $this->plan_year + 4;
    }

    /**
     * Progress percentage — how many of the 6 sections are complete.
     */
    public function getProgressAttribute(): int
    {
        $flags = [
            $this->has_revenue_projection,
            $this->has_manpower,
            $this->has_expenses,
            $this->has_fixed_assets,
            $this->has_other_revenues,
            $this->has_opening_balance,
        ];
        $done = count(array_filter($flags));
        return (int) round($done / count($flags) * 100);
    }
}
