<?php

namespace App\Services\EmailBroadcasts;

use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;

/**
 * Recomputes a broadcast's counters from its recipient rows and finishes a
 * sending broadcast once nothing is left to send. Every write is derived from
 * the rows and the finish is a conditional update, so concurrent chunk jobs
 * can call this at the same time.
 */
class BroadcastProgress
{
    public function refresh(EmailBroadcast $broadcast): EmailBroadcast
    {
        $recipients = EmailBroadcastRecipient::query()->where('email_broadcast_id', $broadcast->id);

        $counts = (clone $recipients)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count) => (int) $count);

        EmailBroadcast::query()->whereKey($broadcast->id)->update([
            'sent_count' => $counts[EmailBroadcastRecipient::STATUS_SENT] ?? 0,
            'failed_count' => $counts[EmailBroadcastRecipient::STATUS_FAILED] ?? 0,
            'skipped_count' => $counts[EmailBroadcastRecipient::STATUS_SKIPPED] ?? 0,
            'unsubscribed_count' => (clone $recipients)->whereNotNull('unsubscribed_at')->count(),
        ]);

        $pending = $counts[EmailBroadcastRecipient::STATUS_PENDING] ?? 0;
        $sending = $counts[EmailBroadcastRecipient::STATUS_SENDING] ?? 0;

        if ($pending === 0 && $sending > 0) {
            // Rows claimed long ago are "unknown" and no longer hold the broadcast open.
            $sending -= (clone $recipients)->staleSending()->count();
        }

        if ($pending === 0 && $sending === 0) {
            EmailBroadcast::query()
                ->whereKey($broadcast->id)
                ->where('status', EmailBroadcast::STATUS_SENDING)
                ->update([
                    'status' => EmailBroadcast::STATUS_SENT,
                    'completed_at' => now(),
                ]);
        }

        return $broadcast->refresh();
    }
}
