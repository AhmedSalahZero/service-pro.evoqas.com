<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContractReport extends Model
{
    protected $fillable = [
        'company_id',
        'name',
        'report_type',
        'config',
        'is_system',
        'created_by',
    ];

    protected $casts = [
        'config'    => 'array',
        'is_system' => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
