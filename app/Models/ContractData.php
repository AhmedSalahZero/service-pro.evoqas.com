<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractData extends Model
{
    protected $fillable = [
        'company_id',
        'upload_id',

        // Customer
        'customer_name',
        'customer_business_sector',

        // Contract identity
        'contract_name',
        'contract_code',

        // Dates & duration
        'contract_start_date',
        'contract_end_date',
        'contract_duration_months',

        // Sales info
        'sales_order_number',
        'sales_rep',

        // Classification
        'contract_nature',
        'service_category',
        'service_subcategory',
        'service_name',

        // Financials
        'value',
        'currency',
        'fx_rate',
        'value_main_currency',

        // Terms
        'invoicing_cycle',
        'expected_gross_margin_rate',

        // Renewal
        'renewal_flag',
        'renewal_count',

        // Status
        'contract_status',
        'status_overridden',
    ];

    protected $casts = [
        'contract_start_date'         => 'date',
        'contract_end_date'           => 'date',
        'contract_duration_months'    => 'integer',
        'value'                       => 'decimal:4',
        'fx_rate'                     => 'decimal:6',
        'value_main_currency'         => 'decimal:4',
        'expected_gross_margin_rate'  => 'decimal:4',
        'renewal_flag'                => 'boolean',
        'renewal_count'               => 'integer',
        'status_overridden'           => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function upload()
    {
        return $this->belongsTo(ContractUpload::class, 'upload_id');
    }
}
