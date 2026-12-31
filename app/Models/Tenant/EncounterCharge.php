<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One line on a visit's charge sheet. Add-ons (e.g. vitamins in an IV) point at their parent. */
class EncounterCharge extends Model
{
    protected $connection = 'tenant';

    protected $fillable = [
        'encounter_id', 'patient_id', 'service_id', 'parent_id', 'description', 'quantity', 'unit_price', 'tax_rate',
        'source', 'source_type', 'source_id', 'status', 'invoice_id', 'invoice_item_id', 'notes',
        'added_by', 'voided_by', 'voided_at', 'void_reason',
    ];

    protected $casts = ['quantity' => 'integer', 'unit_price' => 'integer', 'tax_rate' => 'decimal:2', 'voided_at' => 'datetime'];

    public const SOURCES = [
        'doctor' => 'Doctor', 'nurse' => 'Nurse', 'procedure' => 'Procedure recorded', 'observation' => 'Observation',
        'billing' => 'Billing', 'manual' => 'Added', 'lab' => 'Lab test collected',
    ];

    public function service(): BelongsTo { return $this->belongsTo(Service::class); }
    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
    public function addons(): HasMany { return $this->hasMany(self::class, 'parent_id'); }
    public function addedBy(): BelongsTo { return $this->belongsTo(User::class, 'added_by'); }
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }

    public function lineTotal(): int
    {
        $sub = $this->quantity * $this->unit_price;
        return $sub + (int) round($sub * ((float) $this->tax_rate / 100));
    }
}
