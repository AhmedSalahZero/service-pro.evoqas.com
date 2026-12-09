<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyRolePermission extends Model
{
    protected $fillable = ['company_id', 'role', 'feature', 'can_view', 'can_create', 'can_edit', 'can_delete'];

    protected $casts = [
        'can_view'   => 'boolean',
        'can_create' => 'boolean',
        'can_edit'   => 'boolean',
        'can_delete' => 'boolean',
    ];
}
