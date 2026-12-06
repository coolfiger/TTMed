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
        'pieces_per_pack'   => 'integer',
    ];

    /** Item types that may be tracked by the box. Medicines, vaccines and controlled drugs stay per unit. */
    public const BOXABLE_TYPES = ['consumable', 'reagent', 'equipment', 'other'];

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

    public function byBox(): bool { return $this->track_by === 'pack'; }

    public function canTrackByBox(): bool
    {
        return in_array($this->item_type, self::BOXABLE_TYPES, true) && !$this->is_controlled;
    }

    /** What one piece inside a box is called ("syringe", or "pieces" for generic units like "each"). */
    public function pieceName(): string
    {
        $p = trim((string) $this->piece_unit);
        return $p === '' || in_array(strtolower($p), ['each', 'unit', 'units', 'pc', 'pcs', 'piece'], true) ? 'pieces' : $p;
    }

    /** "box of 100 syringe" for box-tracked items, otherwise the plain unit. */
    public function unitLabel(): string
    {
        return $this->byBox() && $this->pieces_per_pack ? "{$this->unit} of {$this->pieces_per_pack} " . $this->pieceName() : $this->unit;
    }

    public function openPacks(): HasMany { return $this->hasMany(InventoryOpenPack::class, 'item_id'); }

    public function displayName(): string
    {
        return trim($this->name . ($this->strength && !str_contains($this->name, $this->strength) ? ' ' . $this->strength : ''));
    }

    public function scopeActive($query) { return $query->where('is_active', true); }
}
