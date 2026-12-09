<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExpenseData extends Model
{
    protected $fillable = [
        'company_id',
        'upload_id',
        'date',
        'expense_category',
        'expense_sub_category',
        'expense_name',
        'expense_amount',
    ];

    protected $casts = [
        'date'           => 'date',
        'expense_amount' => 'decimal:2',
    ];

    public function Company()
    {
        return $this->belongsTo(Company::class);
    }

    public function upload()
    {
        return $this->belongsTo(ExpenseUpload::class, 'upload_id');
    }
}