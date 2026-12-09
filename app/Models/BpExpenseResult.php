<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BpExpenseResult extends Model
{
    protected $table = 'bp_expense_results';

    protected $fillable = [
        'plan_id',
        'month_index',        // 1-based: 1..60
        'total_fixed',
        'total_percentage',
        'total_one_time',
        'total_per_emp',
        'total_bonus',
        'grand_total',
        'row_breakdown',      // JSON [{row_id, amount}]
    ];

    protected $casts = [
        'month_index'      => 'integer',
        'total_fixed'      => 'decimal:2',
        'total_percentage' => 'decimal:2',
        'total_one_time'   => 'decimal:2',
        'total_per_emp'    => 'decimal:2',
        'total_bonus'      => 'decimal:2',
        'grand_total'      => 'decimal:2',
        'row_breakdown'    => 'array',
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
     * Zero-based month index (0..59).
     */
    public function zeroBasedIndex(): int
    {
        return $this->month_index - 1;
    }

    /**
     * Year number (1..5).
     */
    public function yearNumber(): int
    {
        return (int) ceil($this->month_index / 12);
    }
}
