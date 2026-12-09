<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BpManpowerRow extends Model
{
    protected $table = 'bp_manpower_rows';

    protected $fillable = [
        'plan_id',
        'manpower_department_id',
        'manpower_title_id',
        'monthly_count',
        'basic_salary',
        'allowances_pct',
        'annual_increase_pct',
        'social_ins_pct',
        'salary_tax_pct',
    ];

    protected $casts = [
        'monthly_count'       => 'array',   // [0..59] headcount per month
        'basic_salary'        => 'decimal:2',
        'allowances_pct'      => 'decimal:2',
        'annual_increase_pct' => 'decimal:2',
        'social_ins_pct'      => 'decimal:2',
        'salary_tax_pct'      => 'decimal:2',
    ];

    // ─────────────────────────────────────────────────────────────
    //  RELATIONSHIPS
    // ─────────────────────────────────────────────────────────────

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BusinessPlan::class, 'plan_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(ManpowerDepartment::class, 'manpower_department_id');
    }

    public function title(): BelongsTo
    {
        return $this->belongsTo(ManpowerTitle::class, 'manpower_title_id');
    }

    // ─────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────

    /**
     * Headcount for a specific month index (0-based: 0..59).
     */
    public function headcountAt(int $monthIndex): float
    {
        $counts = $this->monthly_count ?? [];
        return (float) ($counts[$monthIndex] ?? 0);
    }

    /**
     * Peak headcount across all 60 months.
     */
    public function peakHeadcount(): float
    {
        return max($this->monthly_count ?? [0]);
    }
}
