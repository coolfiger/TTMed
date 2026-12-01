<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = [
        'counts'      => 'array',
        'started_at'  => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function source(): BelongsTo { return $this->belongsTo(ExternalRecordSource::class, 'source_id')->withTrashed(); }
    public function records(): HasMany  { return $this->hasMany(StagedRecord::class, 'batch_id'); }
}
