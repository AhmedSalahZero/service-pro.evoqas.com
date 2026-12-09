<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
