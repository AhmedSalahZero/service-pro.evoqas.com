<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractUpload extends Model
{
    protected $fillable = [
        'company_id',
        'uploaded_by',
        'original_filename',
        'stored_filename',
        'period_from',
        'period_to',
        'row_count',
        'status',
        'error_message',
        'date_format',
    ];

    protected $casts = [
        'period_from' => 'date',
        'period_to'   => 'date',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function uploadedBy()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function contractData()
    {
        return $this->hasMany(ContractData::class, 'upload_id');
    }
}
