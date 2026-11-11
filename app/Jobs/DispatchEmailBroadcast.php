<?php

namespace App\Jobs;

use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Services\EmailBroadcasts\BroadcastProgress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Splits a sending broadcast's pending recipients into chunk jobs. Safe to run
 * more than once: each recipient is claimed atomically before it is sent.
 */
class DispatchEmailBroadcast implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $broadcastId) {}

    public function handle(BroadcastProgress $progress): void
    {
        $broadcast = EmailBroadcast::find($this->broadcastId);

        if (! $broadcast || ! $broadcast->isSending()) {
            return;
        }

        $chunkSize = max(1, (int) config('email_broadcasts.chunk_size', 100));
        $queue = config('email_broadcasts.queue');
        $dispatched = false;

        EmailBroadcastRecipient::query()
            ->where('email_broadcast_id', $broadcast->id)
            ->where('status', EmailBroadcastRecipient::STATUS_PENDING)
            ->select('id')
            ->chunkById($chunkSize, function ($recipients) use ($queue, &$dispatched): void {
                SendEmailBroadcastChunk::dispatch($this->broadcastId, $recipients->pluck('id')->map(fn ($id) => (int) $id)->all())
                    ->onQueue($queue);
                $dispatched = true;
            });

        if (! $dispatched) {
            $progress->refresh($broadcast);
        }
    }
}
