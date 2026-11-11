<?php

namespace App\Jobs;

use App\Mail\EmailBroadcastMail;
use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Services\EmailBroadcasts\BroadcastDispatcher;
use App\Services\EmailBroadcasts\BroadcastProgress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Sends one chunk of a broadcast. Each recipient is claimed with an atomic
 * pending → sending update before its email is sent, so a repeated job never
 * sends twice. Failures are recorded on the row and never retried here.
 */
class SendEmailBroadcastChunk implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    /**
     * @param  list<int>  $recipientIds
     */
    public function __construct(public int $broadcastId, public array $recipientIds) {}

    public function handle(BroadcastDispatcher $dispatcher, BroadcastProgress $progress): void
    {
        $broadcast = EmailBroadcast::find($this->broadcastId);

        if (! $broadcast) {
            return;
        }

        foreach ($this->recipientIds as $recipientId) {
            if (! $this->stillSending()) {
                break;
            }

            if (! $this->claim((int) $recipientId)) {
                continue;
            }

            $this->send($dispatcher, $broadcast, (int) $recipientId);
        }

        $progress->refresh($broadcast);
    }

    private function stillSending(): bool
    {
        return EmailBroadcast::query()->whereKey($this->broadcastId)->value('status') === EmailBroadcast::STATUS_SENDING;
    }

    /**
     * The double-send guard: only one worker can move a row out of pending.
     */
    private function claim(int $recipientId): bool
    {
        return EmailBroadcastRecipient::query()
            ->whereKey($recipientId)
            ->where('email_broadcast_id', $this->broadcastId)
            ->where('status', EmailBroadcastRecipient::STATUS_PENDING)
            ->update([
                'status' => EmailBroadcastRecipient::STATUS_SENDING,
                'claimed_at' => now(),
            ]) === 1;
    }

    private function send(BroadcastDispatcher $dispatcher, EmailBroadcast $broadcast, int $recipientId): void
    {
        try {
            $recipient = EmailBroadcastRecipient::query()
                ->with(['person.homeChurch', 'person.recruitingProfile.recruiter'])
                ->findOrFail($recipientId);

            if (blank($recipient->email)) {
                $this->mark($recipientId, [
                    'status' => EmailBroadcastRecipient::STATUS_SKIPPED,
                    'skip_reason' => EmailBroadcastRecipient::SKIP_NO_EMAIL,
                ]);

                return;
            }

            $rendered = $dispatcher->renderFor($broadcast, $recipient);
            $unsubscribeUrl = route('email.unsubscribe.show', $recipient->unsubscribe_token);

            $mail = new EmailBroadcastMail(
                $rendered,
                (string) $broadcast->from_name,
                (string) $broadcast->from_address,
                $broadcast->reply_to ?: null,
                $unsubscribeUrl,
                ['broadcast_id' => (string) $broadcast->id, 'recipient_id' => (string) $recipient->id],
                'broadcast-'.$broadcast->id,
            );

            $sentMessage = Mail::mailer(config('email_broadcasts.mailer'))->to($recipient->email)->send($mail);

            $this->mark($recipientId, [
                'status' => EmailBroadcastRecipient::STATUS_SENT,
                'sent_at' => now(),
                'postmark_message_id' => $sentMessage?->getMessageId(),
                'error' => null,
            ]);
        } catch (Throwable $exception) {
            if ($this->isInactiveRecipient($exception)) {
                $this->mark($recipientId, [
                    'status' => EmailBroadcastRecipient::STATUS_SKIPPED,
                    'skip_reason' => EmailBroadcastRecipient::SKIP_POSTMARK_SUPPRESSED,
                    'error' => Str::limit($exception->getMessage(), 1000),
                ]);

                return;
            }

            report($exception);

            $this->mark($recipientId, [
                'status' => EmailBroadcastRecipient::STATUS_FAILED,
                'error' => Str::limit($exception->getMessage(), 1000),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function mark(int $recipientId, array $attributes): void
    {
        EmailBroadcastRecipient::query()
            ->whereKey($recipientId)
            ->where('status', EmailBroadcastRecipient::STATUS_SENDING)
            ->update($attributes);
    }

    /**
     * Postmark rejects addresses it has suppressed (hard bounce, spam
     * complaint, manual suppression) with API error code 406.
     */
    private function isInactiveRecipient(Throwable $exception): bool
    {
        return $exception instanceof TransportExceptionInterface
            && preg_match('/\(code 406\)\.?\s*$/', $exception->getMessage()) === 1;
    }
}
