<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stock-keeping item. Quantities are in the base unit ($unit, e.g. tablet, ml, each);
 * pack_size converts packs to base units. quantity_on_hand is a cached centre-wide total kept
 * in step with inventory_stock by StockService; the batches and stock rows are the truth.
 */
class InventoryItem extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = [
        'quantity_on_hand'  => 'integer',
        'reorder_level'     => 'integer',
        'reorder_quantity'  => 'integer',
        'max_level'         => 'integer',
        'unit_cost'         => 'integer',
        'pack_size'         => 'integer',
        'expiry_warn_days'  => 'integer',
        'is_active'         => 'boolean',
        'track_expiry'      => 'boolean',
        'is_controlled'     => 'boolean',
        'expiry_date'       => 'date',
    ];

    public const TYPES = [
        'medicine' => 'Medicine', 'vaccine' => 'Vaccine', 'consumable' => 'Consumable', 'reagent' => 'Lab reagent / test kit',
        'equipment' => 'Equipment / instrument', 'other' => 'Other',
    ];

    public const STORAGE = ['room' => 'Room temperature', 'fridge' => 'Fridge 2–8 °C', 'freezer' => 'Freezer', 'controlled' => 'Locked (controlled)'];

    public function category(): BelongsTo { return $this->belongsTo(InventoryCategory::class, 'category_id'); }
    public function supplierRef(): BelongsTo { return $this->belongsTo(InventorySupplier::class, 'supplier_id'); }
    public function batches(): HasMany { return $this->hasMany(InventoryBatch::class, 'item_id'); }
    public function stock(): HasMany { return $this->hasMany(InventoryStock::class, 'item_id'); }
    public function levels(): HasMany { return $this->hasMany(InventoryLevel::class, 'item_id'); }
    public function movements(): HasMany { return $this->hasMany(InventoryMovement::class, 'item_id'); }

    /** Medicines, vaccines and reagents must be received with a lot number and expiry date. */
    public function needsBatchDetails(): bool
    {
        return $this->track_expiry || in_array($this->item_type, ['medicine', 'vaccine', 'reagent'], true);
    }

    public function displayName(): string
    {
        return trim($this->name . ($this->strength && !str_contains($this->name, $this->strength) ? ' ' . $this->strength : ''));
    }

    public function scopeActive($query) { return $query->where('is_active', true); }
}
