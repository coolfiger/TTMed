<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DataMigration extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = [
        'steps'        => 'array',
        'completed_at' => 'datetime',
    ];

    public const STATUSES = ['in_progress' => 'In progress', 'completed' => 'Completed', 'abandoned' => 'Abandoned'];

    public function imports(): HasMany { return $this->hasMany(DataImport::class, 'migration_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function isOpen(): bool
    {
        return $this->status === 'in_progress';
    }

    public function stepTypes(): array
    {
        return array_column($this->steps ?? [], 'type');
    }

    public function isSkipped(string $type): bool
    {
        foreach ($this->steps ?? [] as $s) if ($s['type'] === $type) return !empty($s['skipped']);
        return false;
    }
}
