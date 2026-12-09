<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PricingCalculator extends Model
{
    protected $fillable = [
        'company_id', 'pricing_plan_id', 'created_by', 'name', 'calc_date',
        'service_item_id', 'service_category_name', 'service_item_name', 'business_unit_name',
        'service_nature', 'delivery_days', 'use_freelancer',
        'working_days_per_month', 'corporate_tax_pct', 'net_profit_pct', 'vat_pct', 'price_sensitivity_pct',
        'total_fixed_cost', 'total_pct_of_price',
        'price_ex_vat', 'price_inc_vat', 'price_per_day_ex_vat', 'price_per_day_inc_vat',
        'net_profit', 'net_profit_per_day',
        'sens_price_ex_vat', 'sens_price_inc_vat', 'sens_price_per_day_ex_vat', 'sens_price_per_day_inc_vat',
        'sens_net_profit', 'sens_net_profit_per_day', 'sens_net_profit_pct',
        'foreign_currency', 'exchange_rate',
    ];

    protected $casts = [
        'calc_date'                  => 'date:Y-m-d',
        'use_freelancer'             => 'boolean',
        'delivery_days'              => 'float',
        'working_days_per_month'     => 'float',
        'corporate_tax_pct'          => 'float',
        'net_profit_pct'             => 'float',
        'vat_pct'                    => 'float',
        'price_sensitivity_pct'      => 'float',
        'total_fixed_cost'           => 'float',
        'total_pct_of_price'         => 'float',
        'price_ex_vat'               => 'float',
        'price_inc_vat'              => 'float',
        'price_per_day_ex_vat'       => 'float',
        'price_per_day_inc_vat'      => 'float',
        'net_profit'                 => 'float',
        'net_profit_per_day'         => 'float',
        'sens_price_ex_vat'          => 'float',
        'sens_price_inc_vat'         => 'float',
        'sens_price_per_day_ex_vat'  => 'float',
        'sens_price_per_day_inc_vat' => 'float',
        'sens_net_profit'            => 'float',
        'sens_net_profit_per_day'    => 'float',
        'sens_net_profit_pct'        => 'float',
        'exchange_rate'              => 'float',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PricingPlan::class, 'pricing_plan_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PricingCalculatorLine::class)->orderBy('sort_order')->orderBy('id');
    }
}
