<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryAdjustment extends Model
{
    protected $connection = 'tenant';

    protected $table = 'inventory_adjustments';

    protected $guarded = ['id'];

    protected $casts = ['decided_at' => 'datetime', 'quantity_change' => 'integer', 'value' => 'integer'];

    public const REASONS = [
        'expired' => 'Expired', 'damaged' => 'Damaged / broken', 'lost' => 'Lost / missing', 'recalled' => 'Recalled',
        'count_error' => 'Counting correction', 'found' => 'Found (extra stock)', 'returned_to_supplier' => 'Returned to supplier', 'other' => 'Other',
    ];

    public const DISPOSAL = [
        'returned_to_distributor' => 'Returned to distributor', 'drug_inspectorate' => 'Disposed through the Drug Inspectorate',
        'destroyed_on_site' => 'Destroyed on site (witnessed)', 'other' => 'Other',
    ];

    public function item(): BelongsTo { return $this->belongsTo(InventoryItem::class, 'item_id'); }
    public function batch(): BelongsTo { return $this->belongsTo(InventoryBatch::class, 'batch_id'); }
    public function location(): BelongsTo { return $this->belongsTo(InventoryLocation::class, 'location_id'); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function decider(): BelongsTo { return $this->belongsTo(User::class, 'decided_by'); }
}
