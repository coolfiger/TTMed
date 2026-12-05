<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventorySupplier extends Model
{
    protected $connection = 'tenant';

    protected $table = 'inventory_suppliers';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];
}
