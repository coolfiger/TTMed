<?php

namespace App\Models\Tenant;

use App\Specialties\SpecialtyRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A structured clinical record captured by a specialty module.
 * Signed records are immutable: corrections are made by amendment (a new record
 * that points back via amends_record_id), never by editing the signed row.
 */
class SpecialtyRecord extends Model
{
    protected $connection = 'tenant';

    protected $fillable = [
        'patient_id', 'encounter_id', 'module_key', 'form_key', 'form_version', 'data', 'computed',
        'summary', 'status', 'attending_doctor_id', 'recorded_by', 'recorded_at', 'signed_by',
        'signed_at', 'content_hash', 'amends_record_id', 'superseded_by_id', 'amendment_reason',
    ];

    protected $casts = [
        'data'        => 'array',
        'computed'    => 'array',
        'recorded_at' => 'datetime',
        'signed_at'   => 'datetime',
    ];

    public function patient(): BelongsTo        { return $this->belongsTo(Patient::class); }
    public function attendingDoctor(): BelongsTo { return $this->belongsTo(User::class, 'attending_doctor_id'); }
    public function recordedBy(): BelongsTo      { return $this->belongsTo(User::class, 'recorded_by'); }
    public function signedBy(): BelongsTo        { return $this->belongsTo(User::class, 'signed_by'); }
    public function amends(): BelongsTo          { return $this->belongsTo(self::class, 'amends_record_id'); }

    public function isSigned(): bool  { return $this->signed_at !== null; }
    public function isEditable(): bool { return !$this->isSigned() && $this->status === 'draft'; }

    public function module(): ?\App\Specialties\SpecialtyModule
    {
        return SpecialtyRegistry::find($this->module_key);
    }

    public function formDefinition(): ?array
    {
        return $this->module()?->form($this->form_key);
    }

    public static function hashData(array $data): string
    {
        return hash('sha256', json_encode($data));
    }

    /** True when the stored data no longer matches the hash taken at signing. */
    public function isTampered(): bool
    {
        return $this->isSigned() && $this->content_hash && !hash_equals($this->content_hash, self::hashData($this->data ?? []));
    }
}
