<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventorySupplier extends Model
{
    protected $connection = 'tenant';

    protected $table = 'inventory_suppliers';

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'payment_terms_days' => 'integer', 'lead_time_days' => 'integer'];

    public function orders(): HasMany { return $this->hasMany(PurchaseOrder::class, 'supplier_id'); }
    public function items(): HasMany { return $this->hasMany(InventoryItem::class, 'supplier_id'); }
}
