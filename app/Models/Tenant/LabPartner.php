<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

/** An outside laboratory the centre sends specimens to. */
class LabPartner extends Model
{
    protected $connection = 'tenant';

    protected $fillable = ['name', 'phone', 'email', 'address', 'account_number', 'notes', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
