<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceAddon extends Model
{
    protected $connection = 'tenant';
    protected $fillable = ['service_id', 'addon_service_id', 'default_quantity', 'auto_add', 'sort_order'];
    protected $casts = ['auto_add' => 'boolean', 'default_quantity' => 'integer'];

    public function addon(): BelongsTo { return $this->belongsTo(Service::class, 'addon_service_id'); }
}
