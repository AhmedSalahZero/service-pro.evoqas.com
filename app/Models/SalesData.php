<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesData extends Model
{
    protected $fillable = [
        'company_id',
        'upload_id',
         'date'     ,
        'document_type'      ,
        'document_number' ,
        'country'  ,
        'branch',
        'business_unit' ,
        'customer_name'   ,
        'business_sector'  ,
        'zone'  ,
        'sales_channel',
        'sales_person'  ,
        'brand' ,
        'service_category' ,
        'service_sub_category' ,
        'service_item' ,
        'quantity' ,
        'measurement_unit',
        'price_per_unit',
        'sales_value' ,
        'cash_discount' ,
        'quantity_discount' ,
        'special_discount' ,
        'other_discounts'  ,
        'net_sales_value',
    ];

    protected $casts = [
        'date'                    => 'date',
        'price_per_unit'          => 'decimal:4',
        'quantity'                => 'decimal:4',
        'sales_value'             => 'decimal:2',
        'cash_discount'           => 'decimal:2',
        'quantity_discount'       => 'decimal:2',
        'special_discount'        => 'decimal:2',
        'other_discounts'         => 'decimal:2',
        'net_sales_value'         => 'decimal:2',
    ];

    public function Company()
    {
        return $this->belongsTo(Company::class);
    }

    public function upload()
    {
        return $this->belongsTo(SalesUpload::class, 'upload_id');
    }
}