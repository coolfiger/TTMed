<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataImportRow extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = [
        'raw'        => 'array',
        'data'       => 'array',
        'candidates' => 'array',
    ];

    public const STATUSES = [
        'ready'     => 'Ready to import',
        'decide'    => 'Needs a decision',
        'duplicate' => 'Already in TTMed',
        'error'     => 'Has errors',
        'imported'  => 'Imported',
        'linked'    => 'Linked to existing patient',
        'skipped'   => 'Skipped',
        'failed'    => 'Failed',
    ];

    public function import(): BelongsTo { return $this->belongsTo(DataImport::class, 'import_id'); }
    public function patient(): BelongsTo { return $this->belongsTo(Patient::class); }
}
