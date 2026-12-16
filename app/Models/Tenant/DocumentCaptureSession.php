<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentCaptureSession extends Model
{
    protected $connection = 'tenant';

    protected $fillable = ['patient_id', 'created_by', 'token_hash', 'expires_at', 'ended_at', 'uploads_count', 'last_used_at'];

    protected $casts = ['expires_at' => 'datetime', 'ended_at' => 'datetime', 'last_used_at' => 'datetime'];

    public function patient(): BelongsTo { return $this->belongsTo(Patient::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function documents(): HasMany { return $this->hasMany(PatientDocument::class, 'capture_session_id'); }

    public function isOpen(): bool
    {
        return $this->ended_at === null && $this->expires_at->isFuture();
    }
}
