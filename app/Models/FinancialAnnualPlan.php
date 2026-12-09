<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinancialAnnualPlan extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'company_id', 'created_by', 'name', 'study_currency',
        'start_date', 'end_date', 'plan_basis', 'new_customer_count',
        'corporate_tax_rate', 'salary_tax_rate', 'social_insurance_rate',
        'has_sales_projection', 'has_manpower', 'has_expenses',
        'has_fixed_assets', 'has_opening_balance', 'has_actuals', 'has_other_revenues',
        'is_active',
        // ODA Facility
        'has_oda_facility', 'oda_interest_rate', 'oda_credit_limit',
        'min_cash_balance', 'extra_equity_injection',
        // Master & Modified Plans
        'parent_plan_id', 'modified_stage',
        'bu_depreciation_allocation', 'bonus_payment_config',
    ];

    protected $casts = [
        'start_date'            => 'date',
        'end_date'              => 'date',
        'corporate_tax_rate'    => 'decimal:2',
        'salary_tax_rate'       => 'decimal:2',
        'social_insurance_rate' => 'decimal:2',
        'has_sales_projection'  => 'boolean',
        'has_manpower'          => 'boolean',
        'has_expenses'          => 'boolean',
        'has_fixed_assets'      => 'boolean',
        'has_opening_balance'   => 'boolean',
        'has_actuals'           => 'boolean',
        'has_other_revenues'    => 'boolean',
        'is_active'             => 'boolean',
        'has_oda_facility'      => 'boolean',
        'oda_interest_rate'     => 'decimal:2',
        'oda_credit_limit'      => 'decimal:2',
        'min_cash_balance'      => 'array',
        'extra_equity_injection'=> 'array',
        // New fields
        'parent_plan_id'        => 'integer',
        'modified_stage'        => 'string',
        'bu_depreciation_allocation' => 'array',
    ];

    // Relationships
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function selectedCustomers(): HasMany { return $this->hasMany(PlanSelectedCustomer::class, 'plan_id'); }
    public function selectedServiceItems(): HasMany { return $this->hasMany(PlanSelectedServiceItem::class, 'plan_id'); }
    public function masterForecasts(): HasMany { return $this->hasMany(PlanMasterForecast::class, 'plan_id'); }
    public function q1Forecasts(): HasMany { return $this->hasMany(PlanQ1Forecast::class, 'plan_id'); }
    public function q2Forecasts(): HasMany { return $this->hasMany(PlanQ2Forecast::class, 'plan_id'); }
    public function q3Forecasts(): HasMany { return $this->hasMany(PlanQ3Forecast::class, 'plan_id'); }
    public function actuals(): HasMany { return $this->hasMany(PlanActual::class, 'plan_id'); }
    public function collectionTerms(): HasMany { return $this->hasMany(PlanCollectionTerm::class, 'plan_id'); }

    // New Relationships for Master/Modified Plans
    public function parentPlan(): BelongsTo
    {
        return $this->belongsTo(FinancialAnnualPlan::class, 'parent_plan_id');
    }

    public function modifiedPlans(): HasMany
    {
        return $this->hasMany(FinancialAnnualPlan::class, 'parent_plan_id');
    }

    // Helpers
    public function scopeMaster($query)     { return $query->whereNull('parent_plan_id'); }
    public function scopeModified($query)   { return $query->whereNotNull('parent_plan_id'); }

    public function isMaster(): bool        { return is_null($this->parent_plan_id); }
    public function isModified(): bool      { return !$this->isMaster(); }

    public function getPlanStageAttribute(): string
    {
        return $this->isMaster() ? 'master' : ($this->modified_stage ?? 'unknown');
    }

    // Original Accessors (kept as-is)
    public function getPlanYearAttribute(): string
    {
        return $this->start_date?->format('Y') ?? '—';
    }

    public function getMonthLabelsAttribute(): array
    {
        $labels = [];
        $date = $this->start_date->copy();
        for ($m = 1; $m <= 12; $m++) {
            $labels[$m] = $date->format('M Y');
            $date->addMonth();
        }
        return $labels;
    }

    public function lockedMonthsForQuarter(string $quarter): int
    {
        return match ($quarter) { 'q1' => 3, 'q2' => 6, 'q3' => 9, default => 0 };
    }

    public function getProgressAttribute(): int
    {
        $flags = [$this->has_sales_projection, $this->has_manpower, $this->has_expenses, $this->has_fixed_assets, $this->has_opening_balance];
        return (int) (collect($flags)->filter()->count() / count($flags) * 100);
    }

    public function getStageAttribute(): string
    {
        if ($this->has_opening_balance)  return 'Ready for Results';
        if ($this->has_fixed_assets)     return 'Opening Balance';
        if ($this->has_expenses)         return 'Fixed Assets';
        if ($this->has_manpower)         return 'Expenses';
        if ($this->has_sales_projection) return 'Manpower';
        return 'Sales Projection';
    }

    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }
}