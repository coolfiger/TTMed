<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Service extends Model
{
    protected $connection = 'tenant';

    protected $fillable = [
        'category_id',
        'kind',
        'unit_label',
        'code',
        'name',
        'description',
        'price',
        'cost',
        'tax_rate',
        'taxable',
        'is_active',
        'is_default',
        'sort_order',
    ];

    protected $casts = [
        'price'      => 'integer',
        'cost'       => 'integer',
        'tax_rate'   => 'decimal:2',
        'taxable'    => 'boolean',
        'is_active'  => 'boolean',
        'is_default' => 'boolean',
    ];

    public const KINDS = [
        'consultation' => 'Consultation', 'procedure' => 'Procedure', 'iv_therapy' => 'IV therapy',
        'iv_fluid' => 'IV fluid', 'iv_additive' => 'IV additive (vitamins, painkillers…)', 'medication' => 'Medicine given in clinic',
        'consumable' => 'Supplies / consumables', 'observation' => 'Observation / bed time', 'lab' => 'Lab test',
        'imaging' => 'Imaging', 'certificate' => 'Certificate / report', 'other' => 'Other',
    ];

    /** Items offered with this one (e.g. fluids and vitamins with IV therapy). */
    public function addons(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ServiceAddon::class)->orderBy('sort_order')->orderBy('id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id');
    }

    public function getPriceFormattedAttribute(): string
    {
        return number_format($this->price / 100, 2);
    }

    public function getPriceWithTaxAttribute(): int
    {
        if (!$this->taxable || $this->tax_rate <= 0) {
            return $this->price;
        }

        return (int) round($this->price * (1 + $this->tax_rate / 100));
    }
}
