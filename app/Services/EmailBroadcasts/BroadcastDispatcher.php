<?php

namespace App\Services\EmailBroadcasts;

use App\Jobs\DispatchEmailBroadcast;
use App\Mail\EmailBroadcastMail;
use App\Models\AppSetting;
use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Checks, tests, queues, cancels and retries broadcasts, and renders the email
 * a recipient receives. Not final so controller tests can mock it.
 */
class BroadcastDispatcher
{
    public const TEST_UNSUBSCRIBE_TOKEN = 'test';

    public function __construct(
        private readonly BroadcastEligibility $eligibility,
        private readonly BroadcastRenderer $renderer,
        private readonly BroadcastProgress $progress,
        private readonly BroadcastBodyRenderer $body,
    ) {}

    /**
     * Hash of everything that changes what recipients receive: template id,
     * template html and updated_at, subject, preheader and message. A test send is
     * "current" when broadcasts.test_content_hash equals this value.
     */
    public function contentHash(EmailBroadcast $broadcast): string
    {
        $template = $broadcast->template;

        return hash('sha256', (string) json_encode([
            $template?->id,
            $template?->html,
            $template?->updated_at?->toIso8601String(),
            (string) $broadcast->subject,
            (string) $broadcast->preheader,
            (string) $broadcast->body_markdown,
        ]));
    }

    /**
     * Human-readable reasons the broadcast cannot be sent yet; empty when ready.
     *
     * @return list<string>
     */
    public function sendRequirementErrors(EmailBroadcast $broadcast): array
    {
        $errors = [];

        if (! $broadcast->isDraft()) {
            $errors[] = 'Only a draft broadcast can be sent; this one is '.Str::lower($broadcast->statusLabel()).'.';
        }

        $template = $broadcast->template;

        if (! $template) {
            $errors[] = 'Choose a template.';
        } elseif ($template->isArchived()) {
            $errors[] = 'The chosen template is archived. Choose an active template.';
        }

        if (trim((string) $broadcast->subject) === '') {
            $errors[] = 'Enter a subject.';
        }

        array_push($errors, ...$this->messageErrors($broadcast));
        array_push($errors, ...$this->mergeTagErrors($broadcast));

        if (AppSetting::broadcastPostalAddress() === null) {
            $errors[] = 'Set the postal address in Settings → General before sending.';
        }

        if ($broadcast->test_sent_at === null || ! hash_equals($this->contentHash($broadcast), (string) $broadcast->test_content_hash)) {
            $errors[] = 'Send a test of the current template, subject, preview text and message before sending.';
        }

        if ($this->eligibility->summarize($broadcast)['eligible'] < 1) {
            $errors[] = 'No recipients can receive this email.';
        }

        return $errors;
    }

    /**
     * Render one recipient's email. Drafts use the live template, subject and
     * preheader; queued/sent broadcasts use their snapshots. With no recipient,
     * sample merge values are used.
     */
    public function renderFor(EmailBroadcast $broadcast, ?EmailBroadcastRecipient $recipient = null, ?User $viewer = null): RenderedEmail
    {
        $unsubscribeUrl = $recipient ? route('email.unsubscribe.show', $recipient->unsubscribe_token) : '#';

        return $this->render($broadcast, $recipient, $viewer, $unsubscribeUrl);
    }

    /**
     * Send a "[TEST]" copy to the user's own account email, personalized as
     * $previewAs (or the first eligible recipient). Records test_sent_at and
     * test_content_hash.
     *
     * @throws ValidationException
     */
    public function sendTest(EmailBroadcast $broadcast, User $user, ?EmailBroadcastRecipient $previewAs = null): void
    {
        $errors = [];

        if (! $broadcast->template) {
            $errors[] = 'Choose a template before sending a test.';
        }

        if (trim((string) $broadcast->subject) === '') {
            $errors[] = 'Enter a subject before sending a test.';
        }

        array_push($errors, ...$this->messageErrors($broadcast));
        array_push($errors, ...$this->mergeTagErrors($broadcast));

        if (! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Your account has no valid email address to send the test to.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['test' => $errors]);
        }

        $previewAs ??= $this->eligibility->eligibleRecipients($broadcast, 1)->first();
        $unsubscribeUrl = route('email.unsubscribe.show', self::TEST_UNSUBSCRIBE_TOKEN);
        $rendered = $this->render($broadcast, $previewAs, $user, $unsubscribeUrl);
        $sender = $this->senderFor($broadcast, $user);

        $mail = new EmailBroadcastMail(
            new RenderedEmail('[TEST] '.$rendered->subject, $rendered->html, $rendered->text),
            $sender->fromName,
            $sender->fromAddress,
            $sender->replyTo,
            $unsubscribeUrl,
            ['broadcast_id' => (string) $broadcast->id, 'test' => 'true'],
            'broadcast-test',
        );

        try {
            Mail::mailer(config('email_broadcasts.mailer'))->to($user->email)->send($mail);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'test' => 'The test email could not be sent: '.Str::limit($exception->getMessage(), 300),
            ]);
        }

        $broadcast->forceFill([
            'test_sent_at' => now(),
            'test_content_hash' => $this->contentHash($broadcast),
        ])->save();
    }

    /**
     * Lock the broadcast, re-check requirements, finalize eligibility, snapshot
     * sender and HTML, mark it sending, and dispatch the send jobs after commit.
     *
     * @throws ValidationException
     */
    public function queue(EmailBroadcast $broadcast, User $user): void
    {
        DB::transaction(function () use ($broadcast, $user): void {
            $locked = EmailBroadcast::query()->lockForUpdate()->findOrFail($broadcast->id);

            $errors = $this->sendRequirementErrors($locked);

            if ($errors !== []) {
                throw ValidationException::withMessages(['broadcast' => $errors]);
            }

            $summary = $this->eligibility->finalize($locked);
            $sender = SenderIdentity::for($user);

            $locked->forceFill([
                'from_name' => $sender->fromName,
                'from_address' => $sender->fromAddress,
                'reply_to' => $sender->replyTo,
                'html_snapshot' => $this->renderer->shell((string) $locked->template->html, $locked->preheader, $locked->body_markdown),
                'status' => EmailBroadcast::STATUS_SENDING,
                'sent_by' => $user->id,
                'queued_at' => now(),
                'completed_at' => null,
                'eligible_count' => $summary['eligible'],
                'skipped_count' => array_sum($summary['skipped']),
            ])->save();

            DispatchEmailBroadcast::dispatch((int) $locked->id)
                ->onQueue(config('email_broadcasts.queue'))
                ->afterCommit();
        });

        $broadcast->refresh();
    }

    /**
     * Skip every still-pending recipient (reason "cancelled") and mark the
     * broadcast cancelled. Returns the number of recipients skipped.
     *
     * @throws ValidationException
     */
    public function cancel(EmailBroadcast $broadcast, User $user): int
    {
        $skipped = DB::transaction(function () use ($broadcast): int {
            $locked = EmailBroadcast::query()->lockForUpdate()->findOrFail($broadcast->id);

            if (! in_array($locked->status, [EmailBroadcast::STATUS_DRAFT, EmailBroadcast::STATUS_SENDING], true)) {
                throw ValidationException::withMessages([
                    'broadcast' => 'Only a draft or sending broadcast can be cancelled.',
                ]);
            }

            $skipped = EmailBroadcastRecipient::query()
                ->where('email_broadcast_id', $locked->id)
                ->where('status', EmailBroadcastRecipient::STATUS_PENDING)
                ->update([
                    'status' => EmailBroadcastRecipient::STATUS_SKIPPED,
                    'skip_reason' => EmailBroadcastRecipient::SKIP_CANCELLED,
                ]);

            $locked->forceFill([
                'status' => EmailBroadcast::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ])->save();

            $this->progress->refresh($locked);

            return $skipped;
        });

        $broadcast->refresh();

        return $skipped;
    }

    /**
     * Put failed recipients back to pending and dispatch them again. Returns
     * the number of recipients requeued. Rows left in `sending` (unknown
     * delivery) are never retried.
     *
     * @throws ValidationException
     */
    public function retryFailed(EmailBroadcast $broadcast, User $user): int
    {
        $requeued = DB::transaction(function () use ($broadcast): int {
            $locked = EmailBroadcast::query()->lockForUpdate()->findOrFail($broadcast->id);

            if (! in_array($locked->status, [EmailBroadcast::STATUS_SENDING, EmailBroadcast::STATUS_SENT], true)) {
                throw ValidationException::withMessages([
                    'broadcast' => 'Only a sending or sent broadcast can retry failed recipients.',
                ]);
            }

            $requeued = EmailBroadcastRecipient::query()
                ->where('email_broadcast_id', $locked->id)
                ->where('status', EmailBroadcastRecipient::STATUS_FAILED)
                ->update([
                    'status' => EmailBroadcastRecipient::STATUS_PENDING,
                    'error' => null,
                    'claimed_at' => null,
                ]);

            if ($requeued === 0) {
                return 0;
            }

            $locked->forceFill([
                'status' => EmailBroadcast::STATUS_SENDING,
                'completed_at' => null,
            ])->save();

            $this->progress->refresh($locked);

            DispatchEmailBroadcast::dispatch((int) $locked->id)
                ->onQueue(config('email_broadcasts.queue'))
                ->afterCommit();

            return $requeued;
        });

        $broadcast->refresh();

        return $requeued;
    }

    /**
     * Whether the message fits the template: a template with a {{ content }}
     * slot needs a message, one without it would silently drop the message,
     * and message images must load over https.
     *
     * @return list<string>
     */
    public function messageErrors(EmailBroadcast $broadcast): array
    {
        $template = $broadcast->template;
        $body = trim((string) $broadcast->body_markdown);

        if (! $template) {
            return [];
        }

        $hasSlot = MergeTags::hasContentSlot((string) $template->html);

        if ($hasSlot && $body === '') {
            return ['Write the message.'];
        }

        if (! $hasSlot && $body !== '') {
            return ['The "'.$template->name.'" template has no message area ({{ content }}), so the message would not be sent. Choose a template with a message area, or clear the message.'];
        }

        if ($insecure = $this->body->insecureImageUrls($body)) {
            return ['Pictures in the message must use https:// links: '.implode(', ', array_map(fn ($url) => Str::limit($url, 80), $insecure)).'.'];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function mergeTagErrors(EmailBroadcast $broadcast): array
    {
        $sources = [
            'subject' => (string) $broadcast->subject,
            'preview text' => (string) $broadcast->preheader,
            'message' => MergeTags::unescapeMarkdown((string) $broadcast->body_markdown),
            'template' => (string) $broadcast->template?->html,
        ];
        $errors = [];

        foreach ($sources as $label => $source) {
            $unknown = array_values(array_unique(MergeTags::unknownTags($source, allowContentSlot: $label === 'template')));
            $malformed = MergeTags::malformedTags($source);

            if ($unknown !== []) {
                $errors[] = 'Unknown merge tags in the '.$label.': '.implode(', ', array_map(fn ($tag) => '{{ '.$tag.' }}', $unknown)).'.';
            }

            if ($malformed !== []) {
                $errors[] = 'Malformed merge tags in the '.$label.': '.implode(', ', $malformed).'.';
            }
        }

        return $errors;
    }

    private function render(EmailBroadcast $broadcast, ?EmailBroadcastRecipient $recipient, ?User $viewer, string $unsubscribeUrl): RenderedEmail
    {
        $useSnapshot = ! $broadcast->isDraft() && $broadcast->html_snapshot !== null;
        $shell = $useSnapshot
            ? (string) $broadcast->html_snapshot
            : $this->renderer->shell((string) $broadcast->template?->html, $broadcast->preheader, $broadcast->body_markdown);
        $sender = $this->senderFor($broadcast, $viewer);

        $context = [
            'sender_name' => $sender->fromName,
            'sender_email' => $sender->replyTo ?: $sender->fromAddress,
            'postal_address' => AppSetting::broadcastPostalAddress() ?? '',
            'unsubscribe_url' => $unsubscribeUrl,
        ];

        if ($recipient) {
            $recipient->loadMissing(['person.homeChurch', 'person.recruitingProfile.recruiter']);
            $variables = MergeTags::variablesFor($recipient->person, $context);
        } else {
            $variables = MergeTags::sampleVariables($context);
        }

        return $this->renderer->render($shell, (string) $broadcast->subject, $variables);
    }

    /**
     * Drafts show the viewer (or creator) as sender; queued broadcasts use the
     * sender snapshotted when they were queued.
     */
    private function senderFor(EmailBroadcast $broadcast, ?User $viewer): SenderIdentity
    {
        if (! $broadcast->isDraft() && filled($broadcast->from_address)) {
            return new SenderIdentity((string) $broadcast->from_name, (string) $broadcast->from_address, $broadcast->reply_to ?: null);
        }

        $user = $viewer ?? $broadcast->creator;

        if ($user) {
            return SenderIdentity::for($user);
        }

        return new SenderIdentity((string) config('mail.from.name'), (string) config('mail.from.address'), null);
    }
}
