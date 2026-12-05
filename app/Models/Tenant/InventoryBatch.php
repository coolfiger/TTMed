<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryBatch extends Model
{
    protected $connection = 'tenant';

    protected $table = 'inventory_batches';

    protected $guarded = ['id'];

    protected $casts = ['expiry_date' => 'date', 'received_on' => 'date', 'unit_cost' => 'integer'];

    public function item(): BelongsTo { return $this->belongsTo(InventoryItem::class, 'item_id'); }
    public function supplier(): BelongsTo { return $this->belongsTo(InventorySupplier::class, 'supplier_id'); }
    public function stock(): HasMany { return $this->hasMany(InventoryStock::class, 'batch_id'); }

    public function isExpired(): bool { return $this->expiry_date && $this->expiry_date->lt(today()); }
    public function isUsable(): bool { return $this->status === 'active' && !$this->isExpired(); }
}
