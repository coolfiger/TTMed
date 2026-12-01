<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class ExternalPatientLink extends Model
{
    protected $connection = 'tenant';
    protected $guarded = ['id'];
}
