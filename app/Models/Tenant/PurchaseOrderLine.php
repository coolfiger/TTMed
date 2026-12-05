<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderLine extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'integer', 'quantity_received' => 'integer', 'quantity_cancelled' => 'integer',
        'unit_cost' => 'integer', 'line_total' => 'integer', 'pack_size' => 'integer', 'vat_rate' => 'float'];

    public function order(): BelongsTo { return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id'); }
    public function item(): BelongsTo { return $this->belongsTo(InventoryItem::class, 'item_id'); }

    public function outstanding(): int
    {
        return max(0, $this->quantity - $this->quantity_received - $this->quantity_cancelled);
    }

    public function vatAmount(): int
    {
        return (int) round($this->line_total * $this->vat_rate / 100);
    }
}
