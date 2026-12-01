<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalHistoryEntry extends Model
{
    protected $connection = 'tenant';
    protected $guarded = ['id'];
    protected $casts = ['occurred_at' => 'datetime'];

    public function source(): BelongsTo { return $this->belongsTo(ExternalRecordSource::class, 'source_id')->withTrashed(); }
}
