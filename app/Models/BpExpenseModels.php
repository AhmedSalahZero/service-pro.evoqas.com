<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// ─────────────────────────────────────────────────────────────────
//  BpExpenseRow
// ─────────────────────────────────────────────────────────────────

class BpExpenseRow extends Model
{
    protected $table = 'bp_expense_rows';

    protected $fillable = [
        'plan_id',
        'expense_category_id',
        'expense_item_id',
        'tab_type',
        'amount',
        'start_month',
        'end_month',
        'pct_basis',
        'percentage',
        'service_category_id',
        'service_item_id',
        'applied_department_ids',
        'applied_title_ids',
        'annual_increase_pct',
        'payment_policy',
        'bonus_payment_config',
        'row_order',
    ];

    protected $casts = [
        'amount'                => 'decimal:2',
        'percentage'            => 'decimal:2',
        'annual_increase_pct'   => 'decimal:2',
        'applied_department_ids'=> 'array',
        'applied_title_ids'     => 'array',
        'payment_policy'        => 'array',  // {preset, advance_pct, tranches}
        'bonus_payment_config'  => 'array',
        'row_order'             => 'integer',
    ];

    // ─────────────────────────────────────────────────────────────
    //  RELATIONSHIPS
    // ─────────────────────────────────────────────────────────────

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BusinessPlan::class, 'plan_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ExpenseItem::class, 'expense_item_id');
    }

    public function serviceItem(): BelongsTo
    {
        return $this->belongsTo(ServiceItem::class, 'service_item_id');
    }

    // ─────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────

    /**
     * Cost center resolved via the expense category relationship.
     * Returns: cost_of_service | sales_marketing | admin_general
     */
    public function costCenter(): string
    {
        return $this->category?->cost_center ?? 'admin_general';
    }

    /**
     * Human-readable label for P&L display.
     */
    public function label(): string
    {
        return $this->item?->item_name
            ?? $this->category?->category_name
            ?? 'Expense';
    }
}


// ─────────────────────────────────────────────────────────────────
//  BpExpenseResult
// ─────────────────────────────────────────────────────────────────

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
