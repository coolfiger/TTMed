<?php

namespace App\Models\Tenant;

use App\Models\Concerns\HasEncryptedSecrets;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExternalRecordSource extends Model
{
    use HasEncryptedSecrets, SoftDeletes;

    protected $connection = 'tenant';

    protected $guarded = ['id', 'secrets_encrypted'];

    protected $hidden = ['secrets_encrypted'];

    protected $casts = [
        'settings'     => 'array',
        'is_active'    => 'boolean',
        'nightly_sync' => 'boolean',
        'auto_import'  => 'boolean',
        'last_sync_at' => 'datetime',
    ];

    public const KINDS = ['emr' => 'EMR', 'ehr' => 'EHR'];

    public const FORMATS = [
        'fhir_r4' => 'HL7 FHIR R4',
        'hl7_v2'  => 'HL7 v2 messages (ADT / ORU)',
        'csv'     => 'CSV patient list',
    ];

    public const TRANSPORTS = [
        'fhir_api' => 'FHIR REST API (TTMed pulls)',
        'inbox'    => 'File drop folder (nightly pickup)',
        'upload'   => 'Manual file upload only',
    ];

    public function batches(): HasMany { return $this->hasMany(ImportBatch::class, 'source_id'); }
    public function staged(): HasMany  { return $this->hasMany(StagedRecord::class, 'source_id'); }

    public function setting(string $key, mixed $default = null): mixed
    {
        return ($this->settings ?? [])[$key] ?? $default;
    }

    /** Private folder the external system drops files into (via SFTP etc.). */
    public function inboxPath(): string
    {
        return "integrations/{$this->kind}-{$this->id}/inbox";
    }
}
