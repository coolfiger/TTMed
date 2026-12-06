<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A box taken out of stock and in use in a room, until someone marks it finished. */
class InventoryOpenPack extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = ['opened_at' => 'datetime', 'finished_at' => 'datetime'];

    public function item(): BelongsTo { return $this->belongsTo(InventoryItem::class, 'item_id'); }
    public function batch(): BelongsTo { return $this->belongsTo(InventoryBatch::class, 'batch_id'); }
    public function location(): BelongsTo { return $this->belongsTo(InventoryLocation::class, 'location_id'); }
    public function opener(): BelongsTo { return $this->belongsTo(User::class, 'opened_by'); }
    public function finisher(): BelongsTo { return $this->belongsTo(User::class, 'finished_by'); }
}
