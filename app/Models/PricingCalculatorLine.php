<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingCalculatorLine extends Model
{
    protected $fillable = [
        'pricing_calculator_id', 'company_id', 'line_group', 'label',
        'manpower_title_id', 'expense_item_id',
        'quantity', 'unit_cost', 'pct_of_price', 'fixed_cost', 'suggested_unit_cost', 'sort_order',
    ];

    protected $casts = [
        'quantity'            => 'float',
        'unit_cost'           => 'float',
        'pct_of_price'        => 'float',
        'fixed_cost'          => 'float',
        'suggested_unit_cost' => 'float',
    ];

    public function calculator(): BelongsTo
    {
        return $this->belongsTo(PricingCalculator::class, 'pricing_calculator_id');
    }
}
