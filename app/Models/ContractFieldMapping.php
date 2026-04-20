<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractFieldMapping extends Model
{
    /**
     * Valid field_key values (match contract_data columns exactly):
     *
     * customer_name, customer_business_sector,
     * contract_name, contract_code,
     * contract_start_date, contract_end_date, contract_duration_months,
     * sales_order_number, sales_rep,
     * contract_nature, service_category, service_subcategory, service_name,
     * value, currency, fx_rate, value_main_currency,
     * invoicing_cycle, expected_gross_margin_rate,
     * renewal_flag, renewal_count,
     * contract_status
     */
    protected $fillable = [
        'company_id',
        'field_key',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
