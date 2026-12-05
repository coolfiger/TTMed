<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryLevel extends Model
{
    protected $connection = 'tenant';

    protected $table = 'inventory_levels';

    protected $guarded = ['id'];

    protected $casts = ['min_level' => 'integer', 'max_level' => 'integer'];
}
