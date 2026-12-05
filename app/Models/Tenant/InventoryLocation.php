<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryLocation extends Model
{
    protected $connection = 'tenant';

    protected $table = 'inventory_locations';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public const TYPES = [
        'store' => 'Store room', 'room' => 'Treatment / consult room', 'fridge' => 'Fridge (2–8 °C)', 'trolley' => 'Emergency trolley',
        'controlled' => 'Controlled drugs cabinet', 'dispensary' => 'Dispensary', 'other' => 'Other',
    ];

    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function stock(): HasMany { return $this->hasMany(InventoryStock::class, 'location_id'); }
    public function label(): string { return $this->name . ($this->relationLoaded('branch') && $this->branch ? ' · ' . $this->branch->name : ''); }
}
