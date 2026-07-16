<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// ─────────────────────────────────────────────────────────────────
//  BpManpowerRow
// ─────────────────────────────────────────────────────────────────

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


// ─────────────────────────────────────────────────────────────────
//  BpManpowerResult
// ─────────────────────────────────────────────────────────────────

class BpManpowerResult extends Model
{
    protected $table = 'bp_manpower_results';

    protected $fillable = [
        'plan_id',
        'month_index',          // 1-based: 1..60
        'gross_salary_cost',
        'net_salary_cost',
        'salary_taxes_expense',
        'social_ins_expense',
        'department_breakdown', // JSON {deptName: {gross, net}}
    ];

    protected $casts = [
        'month_index'           => 'integer',
        'gross_salary_cost'     => 'decimal:2',
        'net_salary_cost'       => 'decimal:2',
        'salary_taxes_expense'  => 'decimal:2',
        'social_ins_expense'    => 'decimal:2',
        'department_breakdown'  => 'array',
    ];

    // ─────────────────────────────────────────────────────────────
    //  RELATIONSHIPS
    // ─────────────────────────────────────────────────────────────

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BusinessPlan::class, 'plan_id');
    }

    // ─────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────

    /**
     * Zero-based month index (0..59) — used by aggregator loops.
     */
    public function zeroBasedIndex(): int
    {
        return $this->month_index - 1;
    }

    /**
     * Year number (1..5) this result belongs to.
     */
    public function yearNumber(): int
    {
        return (int) ceil($this->month_index / 12);
    }
}
