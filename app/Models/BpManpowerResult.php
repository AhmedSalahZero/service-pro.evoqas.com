<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
