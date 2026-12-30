<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A free-trial sign-up or demo request from the TTMed website, waiting for a platform admin. */
class SignupRequest extends Model
{
    protected $connection = 'platform';

    protected $guarded = ['id'];

    protected $casts = [
        'handled_at' => 'datetime',
        'captcha_score' => 'float',
    ];

    public const TYPES = ['trial' => 'Free trial', 'demo' => 'Demo request'];

    public const STATUSES = [
        'new' => 'New',
        'contacted' => 'Contacted',
        'approved' => 'Approved',
        'rejected' => 'Declined',
        'spam' => 'Spam',
    ];

    public const CENTRE_TYPES = [
        'general_practice' => 'General practice',
        'specialist' => 'Specialist practice',
        'polyclinic' => 'Polyclinic or medical centre',
        'hospital' => 'Private hospital',
        'dental' => 'Dental practice',
        'other' => 'Other',
    ];

    protected static function booted(): void
    {
        static::creating(fn (self $s) => $s->uuid ??= (string) Str::uuid());
    }

    public function tenant(): BelongsTo { return $this->belongsTo(Tenant::class); }
    public function handler(): BelongsTo { return $this->belongsTo(PlatformUser::class, 'handled_by'); }

    public function isOpen(): bool
    {
        return in_array($this->status, ['new', 'contacted'], true);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
