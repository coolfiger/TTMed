<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** An insurer's claim form in TTMed's library. See ClaimFormRevision for the files and layouts. */
class ClaimForm extends Model
{
    protected $connection = 'platform';

    public const KINDS = ['health' => 'Health', 'dental' => 'Dental', 'vision' => 'Vision', 'other' => 'Other'];

    protected $fillable = ['insurer', 'title', 'kind', 'source_url', 'notes', 'is_active', 'last_checked_at', 'last_checked_by', 'created_by'];

    protected $casts = ['is_active' => 'boolean', 'last_checked_at' => 'datetime'];

    public function revisions(): HasMany
    {
        return $this->hasMany(ClaimFormRevision::class)->orderByDesc('id');
    }

    public function current(): HasOne
    {
        return $this->hasOne(ClaimFormRevision::class)->where('status', ClaimFormRevision::PUBLISHED);
    }

    public function name(): string
    {
        return $this->insurer . ': ' . $this->title;
    }

    /** True when nobody has checked the insurer for a newer version within the reminder period. */
    public function checkDue(int $days): bool
    {
        $since = $this->last_checked_at ?? $this->current?->published_at ?? $this->created_at;
        return $since === null || $since->lt(now()->subDays($days));
    }
}
