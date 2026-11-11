<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person in a broadcast's captured audience. Rows are created as
 * `pending` when the audience is captured; when the broadcast is queued each
 * row is finalized to `pending` (with its lowercased email) or `skipped`
 * (with a skip_reason). Sending atomically claims `pending` → `sending`, so a
 * row is never sent twice, and failures are never retried automatically.
 */
#[Fillable([
    'email_broadcast_id', 'person_id', 'email', 'status', 'skip_reason', 'unsubscribe_token',
    'postmark_message_id', 'claimed_at', 'sent_at', 'unsubscribed_at', 'error',
])]
class EmailBroadcastRecipient extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Pending',
        self::STATUS_SKIPPED => 'Skipped',
        self::STATUS_SENDING => 'Sending',
        self::STATUS_SENT => 'Sent',
        self::STATUS_FAILED => 'Failed',
    ];

    public const SKIP_NO_EMAIL = 'no_email';

    public const SKIP_INVALID_EMAIL = 'invalid_email';

    public const SKIP_UNSUBSCRIBED = 'unsubscribed';

    public const SKIP_UNCLEAR_UNSUBSCRIBE_FLAG = 'unclear_unsubscribe_flag';

    public const SKIP_DUPLICATE_EMAIL = 'duplicate_email';

    public const SKIP_POSTMARK_SUPPRESSED = 'postmark_suppressed';

    public const SKIP_CANCELLED = 'cancelled';

    public const SKIP_REASON_LABELS = [
        self::SKIP_NO_EMAIL => 'No email address',
        self::SKIP_INVALID_EMAIL => 'Invalid or placeholder email',
        self::SKIP_UNSUBSCRIBED => 'Unsubscribed from email',
        self::SKIP_UNCLEAR_UNSUBSCRIBE_FLAG => 'Unclear unsubscribe flag',
        self::SKIP_DUPLICATE_EMAIL => 'Duplicate email address',
        self::SKIP_POSTMARK_SUPPRESSED => 'Suppressed by Postmark (bounce or complaint)',
        self::SKIP_CANCELLED => 'Broadcast cancelled',
    ];

    protected function casts(): array
    {
        return [
            'claimed_at' => 'datetime',
            'sent_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    public function scopeStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    /**
     * Rows claimed for sending that never finished (for example, the worker
     * died mid-send). They may or may not have been delivered.
     */
    public function scopeStaleSending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_SENDING)
            ->where('claimed_at', '<', now()->subMinutes((int) config('email_broadcasts.stale_sending_minutes', 15)));
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? str($this->status)->headline()->toString();
    }

    public function skipReasonLabel(): ?string
    {
        return $this->skip_reason ? (self::SKIP_REASON_LABELS[$this->skip_reason] ?? str($this->skip_reason)->headline()->toString()) : null;
    }

    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(EmailBroadcast::class, 'email_broadcast_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
