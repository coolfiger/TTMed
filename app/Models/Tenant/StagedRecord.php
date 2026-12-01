<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StagedRecord extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = [
        'payload'     => 'array',
        'differences' => 'array',
        'decided_at'  => 'datetime',
        'imported_at' => 'datetime',
    ];

    public function source(): BelongsTo  { return $this->belongsTo(ExternalRecordSource::class, 'source_id')->withTrashed(); }
    public function batch(): BelongsTo   { return $this->belongsTo(ImportBatch::class, 'batch_id'); }
    public function patient(): BelongsTo { return $this->belongsTo(Patient::class, 'matched_patient_id'); }

    /** Short human label for the review screen. */
    public function label(): string
    {
        $p = $this->payload ?? [];
        return match ($this->resource_type) {
            'patient' => trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')) ?: 'Unnamed patient',
            'allergy' => $p['allergen'] ?? 'Allergy',
            'condition' => $p['condition_name'] ?? 'Condition',
            'medication' => $p['medication_name'] ?? 'Medication',
            'vital' => 'Vital signs ' . ($p['recorded_at'] ?? ''),
            default => $p['title'] ?? ucfirst($this->resource_type),
        };
    }
}
