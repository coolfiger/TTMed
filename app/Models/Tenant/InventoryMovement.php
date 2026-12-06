<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryMovement extends Model
{
    protected $connection = 'tenant';

    protected $table = 'inventory_movements';

    protected $guarded = ['id'];

    protected $casts = ['created_at' => 'datetime', 'quantity' => 'integer', 'balance_after' => 'integer'];

    public const UPDATED_AT = null;

    public const TYPES = [
        'opening' => 'Opening balance', 'receive' => 'Received', 'transfer_in' => 'Transfer in', 'transfer_out' => 'Transfer out',
        'consume' => 'Used', 'dispense' => 'Dispensed', 'administer' => 'Administered', 'adjust' => 'Adjustment',
        'write_off' => 'Write-off', 'count' => 'Stock-take variance', 'return' => 'Returned',
        'open' => 'Box opened (in use)', 'convert' => 'Unit change',
    ];

    /** Movements that mean stock was actually used up (for slow-moving / cover calculations). */
    public const CONSUMPTION = ['consume', 'dispense', 'administer', 'open'];

    public function item(): BelongsTo { return $this->belongsTo(InventoryItem::class, 'item_id'); }
    public function batch(): BelongsTo { return $this->belongsTo(InventoryBatch::class, 'batch_id'); }
    public function location(): BelongsTo { return $this->belongsTo(InventoryLocation::class, 'location_id'); }
    public function performer(): BelongsTo { return $this->belongsTo(User::class, 'performed_by'); }
}
