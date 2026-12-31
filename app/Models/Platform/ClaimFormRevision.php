<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of an insurer's claim form: the blank PDF and where each value goes on it.
 * Drafts can be edited or deleted. A published revision is fixed (printed claims refer to it);
 * changes go into a new revision.
 */
class ClaimFormRevision extends Model
{
    protected $connection = 'platform';

    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';
    public const SUPERSEDED = 'superseded';
    public const WITHDRAWN = 'withdrawn';

    public const STATUS_LABELS = ['draft' => 'Draft', 'published' => 'Live', 'superseded' => 'Replaced', 'withdrawn' => 'Withdrawn'];

    protected $fillable = ['claim_form_id', 'revision_label', 'revision_date', 'status', 'original_path', 'fill_path', 'original_name', 'file_hash',
        'file_size', 'pages', 'fields', 'change_note', 'uploaded_by', 'published_at', 'published_by', 'superseded_at'];

    protected $casts = ['revision_date' => 'date', 'pages' => 'array', 'fields' => 'array', 'published_at' => 'datetime', 'superseded_at' => 'datetime'];

    public function form(): BelongsTo
    {
        return $this->belongsTo(ClaimForm::class, 'claim_form_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'uploaded_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'published_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }
}
