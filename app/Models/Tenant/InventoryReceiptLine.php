<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryReceiptLine extends Model
{
    protected $connection = 'tenant';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['expiry_date' => 'date', 'created_at' => 'datetime', 'quantity' => 'integer', 'unit_cost' => 'integer'];

    public function item(): BelongsTo { return $this->belongsTo(InventoryItem::class, 'item_id'); }
    public function batch(): BelongsTo { return $this->belongsTo(InventoryBatch::class, 'batch_id'); }
}
