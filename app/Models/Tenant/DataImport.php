<?php

namespace App\Models\Tenant;

use App\DataImport\ImportTypes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DataImport extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = [
        'headers'     => 'array',
        'mapping'     => 'array',
        'options'     => 'array',
        'counts'      => 'array',
        'checked_at'  => 'datetime',
        'started_at'  => 'datetime',
        'finished_at' => 'datetime',
    ];

    public const STATUSES = [
        'mapping'   => 'Match columns',
        'checking'  => 'Checking rows',
        'review'    => 'Ready to review',
        'importing' => 'Importing',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'failed'    => 'Failed',
    ];

    public function rows(): HasMany { return $this->hasMany(DataImportRow::class, 'import_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function source(): BelongsTo { return $this->belongsTo(ExternalRecordSource::class, 'source_id')->withTrashed(); }

    public function option(string $key, mixed $default = null): mixed
    {
        return ($this->options ?? [])[$key] ?? $default;
    }

    public function typeLabel(): string
    {
        return ImportTypes::has($this->type) ? ImportTypes::get($this->type)->label() : $this->type;
    }

    public function count(string $status): int
    {
        return (int) (($this->counts ?? [])[$status] ?? 0);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['mapping', 'checking', 'review', 'importing'], true);
    }
}
