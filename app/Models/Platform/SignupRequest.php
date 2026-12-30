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

    public const TYPES = ['trial' => 'Free trial', 'demo' => 'Demo request', 'contact' => 'Contact message'];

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

    /** The centre's name, or the person's for a contact message that didn't give one. */
    public function displayName(): string
    {
        return $this->centre_name ?: $this->contact_name;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
