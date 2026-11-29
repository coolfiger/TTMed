<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;

class Specialty extends Model
{
    protected $connection = 'tenant';

    protected $fillable = ['name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
