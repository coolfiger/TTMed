<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryReceipt extends Model
{
    protected $connection = 'tenant';

    protected $table = 'inventory_receipts';

    protected $guarded = ['id'];

    protected $casts = ['received_on' => 'date'];

    public function supplier(): BelongsTo { return $this->belongsTo(InventorySupplier::class, 'supplier_id'); }
    public function location(): BelongsTo { return $this->belongsTo(InventoryLocation::class, 'location_id'); }
    public function receiver(): BelongsTo { return $this->belongsTo(User::class, 'received_by'); }
    public function lines(): HasMany { return $this->hasMany(InventoryReceiptLine::class, 'receipt_id'); }
    public function order(): BelongsTo { return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id'); }
}
