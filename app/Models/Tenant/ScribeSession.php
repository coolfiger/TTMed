<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScribeSession extends Model
{
    protected $connection = 'tenant';

    protected $guarded = ['id'];

    protected $casts = [
        'draft'            => 'array',
        'consent_at'       => 'datetime',
        'audio_deleted_at' => 'datetime',
        'drafted_at'       => 'datetime',
        'applied_at'       => 'datetime',
        'purged_at'        => 'datetime',
    ];

    protected $hidden = ['audio_path'];

    public const BUSY = ['uploaded', 'transcribing', 'drafting'];

    public function encounter(): BelongsTo { return $this->belongsTo(Encounter::class); }
    public function patient(): BelongsTo   { return $this->belongsTo(Patient::class); }
    public function user(): BelongsTo      { return $this->belongsTo(User::class); }

    public function isBusy(): bool { return in_array($this->status, self::BUSY, true); }
}
