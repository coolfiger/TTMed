<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryCountLine extends Model
{
    protected $connection = 'tenant';

    protected $table = 'inventory_count_lines';

    protected $guarded = ['id'];

    protected $casts = ['expected' => 'integer', 'counted' => 'integer'];

    public $timestamps = false;

    public function item(): BelongsTo { return $this->belongsTo(InventoryItem::class, 'item_id'); }
    public function batch(): BelongsTo { return $this->belongsTo(InventoryBatch::class, 'batch_id'); }
}
