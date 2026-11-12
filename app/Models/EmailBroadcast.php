<?php

namespace App\Models;

use App\Support\PermissionCatalog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A bulk email sent to an audience captured from a Bridge list. Named
 * EmailBroadcast to avoid Laravel's event-broadcasting "Broadcast" facade.
 */
#[Fillable([
    'name', 'email_template_id', 'subject', 'preheader', 'body_markdown', 'status', 'audience_source', 'audience_summary',
    'audience_captured_at', 'test_sent_at', 'test_content_hash', 'html_snapshot', 'text_snapshot',
    'from_name', 'from_address', 'reply_to', 'recipient_count', 'eligible_count', 'sent_count',
    'failed_count', 'skipped_count', 'unsubscribed_count', 'created_by', 'sent_by', 'queued_at',
    'completed_at', 'cancelled_at',
])]
class EmailBroadcast extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT = 'sent';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_SENDING => 'Sending',
        self::STATUS_SENT => 'Sent',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    public const SOURCE_PEOPLE = 'people';

    public const SOURCE_RECRUITING = 'recruiting';

    public const SOURCE_ACADEMIC = 'academic';

    public const SOURCE_MINISTRY = 'ministry';

    public const SOURCE_GUEST_SPEAKERS = 'guest_speakers';

    public const SOURCE_LABELS = [
        self::SOURCE_PEOPLE => 'People',
        self::SOURCE_RECRUITING => 'Recruiting',
        self::SOURCE_ACADEMIC => 'Academic',
        self::SOURCE_MINISTRY => 'Ministry',
        self::SOURCE_GUEST_SPEAKERS => 'Guest Speakers',
    ];

    protected function casts(): array
    {
        return [
            'audience_summary' => 'array',
            'audience_captured_at' => 'datetime',
            'test_sent_at' => 'datetime',
            'queued_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'recipient_count' => 'integer',
            'eligible_count' => 'integer',
            'sent_count' => 'integer',
            'failed_count' => 'integer',
            'skipped_count' => 'integer',
            'unsubscribed_count' => 'integer',
        ];
    }

    public function scopeVisibleToUser(Builder $query, User $user): Builder
    {
        return $user->can(PermissionCatalog::BROADCASTS_VIEW_ALL)
            ? $query
            : $query->where('created_by', $user->id);
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->can(PermissionCatalog::BROADCASTS_VIEW_ALL) || (int) $this->created_by === (int) $user->id;
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isSending(): bool
    {
        return $this->status === self::STATUS_SENDING;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? str($this->status)->headline()->toString();
    }

    public function sourceLabel(): string
    {
        return self::SOURCE_LABELS[$this->audience_source] ?? str($this->audience_source)->headline()->toString();
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(EmailBroadcastRecipient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
