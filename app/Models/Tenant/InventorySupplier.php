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

    protected static function booted(): void
    {
        // Permanent system number, assigned once and never changed or reused.
        static::creating(function (self $s) {
            $prefix = app(\App\Inventory\InventorySettings::class)->get('purchasing.supplier_prefix');
            $s->supplier_number = $prefix . '-' . str_pad((string) \App\Support\NumberSequence::next('supplier'), 5, '0', STR_PAD_LEFT);
        });
        static::updating(function (self $s) {
            if ($s->isDirty('supplier_number')) {
                $s->supplier_number = $s->getOriginal('supplier_number');
            }
        });
    }

    public function orders(): HasMany { return $this->hasMany(PurchaseOrder::class, 'supplier_id'); }
    public function items(): HasMany { return $this->hasMany(InventoryItem::class, 'supplier_id'); }
}
