<?php

namespace App\Services\EmailBroadcasts;

use App\Models\AppSetting;
use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Models\Person;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Decides which captured recipients may be emailed, using each person's
 * current email address and unsubscribe flags. Recipients are processed in
 * person_id order so that, when people share an address, the lowest person
 * id receives the email and the others are skipped as duplicates.
 */
final class BroadcastEligibility
{
    private const CHUNK_SIZE = 1000;

    private const UPDATE_CHUNK_SIZE = 250;

    /**
     * Channels a person can opt out of without making an email send unclear.
     */
    private const KNOWN_CHANNELS = ['email', 'sms', 'mail'];

    /**
     * @return array{decisions: array<int, array{email: ?string, skip_reason: ?string}>, summary: array{total: int, eligible: int, skipped: array<string, int>}}
     */
    public function evaluate(EmailBroadcast $broadcast): array
    {
        $decisions = [];

        $this->walk($broadcast, function (EmailBroadcastRecipient $recipient, array $decision) use (&$decisions): bool {
            $decisions[(int) $recipient->id] = $decision;

            return true;
        });

        return [
            'decisions' => $decisions,
            'summary' => $this->summaryFor($decisions),
        ];
    }

    /**
     * @return array{total: int, eligible: int, skipped: array<string, int>}
     */
    public function summarize(EmailBroadcast $broadcast): array
    {
        return $this->evaluate($broadcast)['summary'];
    }

    /**
     * Writes the decisions: eligible rows keep `pending` with their email
     * fixed; the rest become `skipped` with a reason. Only rows that are still
     * pending are touched. Callers should run this inside a transaction.
     *
     * @return array{total: int, eligible: int, skipped: array<string, int>}
     */
    public function finalize(EmailBroadcast $broadcast): array
    {
        $evaluation = $this->evaluate($broadcast);
        $timestamp = now();

        foreach (array_chunk($evaluation['decisions'], self::UPDATE_CHUNK_SIZE, true) as $chunk) {
            $emailCases = [];
            $statusCases = [];
            $reasonCases = [];
            $emailBindings = [];
            $statusBindings = [];
            $reasonBindings = [];

            foreach ($chunk as $recipientId => $decision) {
                $emailCases[] = 'when ? then ?';
                $emailBindings[] = $recipientId;
                $emailBindings[] = $decision['email'];

                $statusCases[] = 'when ? then ?';
                $statusBindings[] = $recipientId;
                $statusBindings[] = $decision['skip_reason'] === null
                    ? EmailBroadcastRecipient::STATUS_PENDING
                    : EmailBroadcastRecipient::STATUS_SKIPPED;

                $reasonCases[] = 'when ? then ?';
                $reasonBindings[] = $recipientId;
                $reasonBindings[] = $decision['skip_reason'];
            }

            $ids = array_keys($chunk);
            $table = (new EmailBroadcastRecipient)->getTable();

            DB::update(
                'update '.$table.' set '
                    .'email = case id '.implode(' ', $emailCases).' end, '
                    .'status = case id '.implode(' ', $statusCases).' end, '
                    .'skip_reason = case id '.implode(' ', $reasonCases).' end, '
                    .'updated_at = ? '
                    .'where email_broadcast_id = ? and status = ? and id in ('.implode(', ', array_fill(0, count($ids), '?')).')',
                array_merge(
                    $emailBindings,
                    $statusBindings,
                    $reasonBindings,
                    [$timestamp, $broadcast->id, EmailBroadcastRecipient::STATUS_PENDING],
                    $ids,
                ),
            );
        }

        return $evaluation['summary'];
    }

    /**
     * The first eligible recipients in person_id order, with their person
     * loaded, for previewing the email as a real recipient.
     *
     * @return Collection<int, EmailBroadcastRecipient>
     */
    public function eligibleRecipients(EmailBroadcast $broadcast, int $limit = 25): Collection
    {
        if ($limit <= 0) {
            return collect();
        }

        $ids = [];

        $this->walk($broadcast, function (EmailBroadcastRecipient $recipient, array $decision) use (&$ids, $limit): bool {
            if ($decision['skip_reason'] === null) {
                $ids[] = (int) $recipient->id;
            }

            return count($ids) < $limit;
        });

        if ($ids === []) {
            return collect();
        }

        $recipients = EmailBroadcastRecipient::query()
            ->whereKey($ids)
            ->with('person')
            ->get()
            ->keyBy('id');

        return collect($ids)
            ->map(fn (int $id) => $recipients->get($id))
            ->filter()
            ->values();
    }

    /**
     * Visits pending recipients in person_id order with their decision. The
     * callback returns false to stop early.
     *
     * @param  callable(EmailBroadcastRecipient, array{email: ?string, skip_reason: ?string}): bool  $callback
     */
    private function walk(EmailBroadcast $broadcast, callable $callback): void
    {
        $blockedEmails = array_flip(array_map(
            fn (string $email) => Str::lower(trim($email)),
            AppSetting::eventsNwbbcBlockedEmails(),
        ));
        $claimedEmails = [];

        EmailBroadcastRecipient::query()
            ->select(['id', 'email_broadcast_id', 'person_id'])
            ->where('email_broadcast_id', $broadcast->id)
            ->where('status', EmailBroadcastRecipient::STATUS_PENDING)
            ->with('person:id,email,unsubscribe')
            ->orderBy('person_id')
            ->orderBy('id')
            ->chunk(self::CHUNK_SIZE, function (Collection $recipients) use ($callback, $blockedEmails, &$claimedEmails): bool {
                foreach ($recipients as $recipient) {
                    $decision = $this->decide($recipient->person, $blockedEmails, $claimedEmails);

                    if ($decision['skip_reason'] === null) {
                        $claimedEmails[$decision['email']] = true;
                    }

                    if ($callback($recipient, $decision) === false) {
                        return false;
                    }
                }

                return true;
            });
    }

    /**
     * @param  array<string, int>  $blockedEmails
     * @param  array<string, bool>  $claimedEmails
     * @return array{email: ?string, skip_reason: ?string}
     */
    private function decide(?Person $person, array $blockedEmails, array $claimedEmails): array
    {
        $email = $person ? Str::lower(trim((string) $person->email)) : '';

        if ($email === '') {
            return ['email' => null, 'skip_reason' => EmailBroadcastRecipient::SKIP_NO_EMAIL];
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || array_key_exists($email, $blockedEmails)) {
            return ['email' => $email, 'skip_reason' => EmailBroadcastRecipient::SKIP_INVALID_EMAIL];
        }

        if ($person->isUnsubscribedFrom('email')) {
            return ['email' => $email, 'skip_reason' => EmailBroadcastRecipient::SKIP_UNSUBSCRIBED];
        }

        if (array_diff($person->unsubscribedChannels(), self::KNOWN_CHANNELS) !== []) {
            return ['email' => $email, 'skip_reason' => EmailBroadcastRecipient::SKIP_UNCLEAR_UNSUBSCRIBE_FLAG];
        }

        if (array_key_exists($email, $claimedEmails)) {
            return ['email' => $email, 'skip_reason' => EmailBroadcastRecipient::SKIP_DUPLICATE_EMAIL];
        }

        return ['email' => $email, 'skip_reason' => null];
    }

    /**
     * @param  array<int, array{email: ?string, skip_reason: ?string}>  $decisions
     * @return array{total: int, eligible: int, skipped: array<string, int>}
     */
    private function summaryFor(array $decisions): array
    {
        $counts = collect($decisions)
            ->pluck('skip_reason')
            ->filter()
            ->countBy()
            ->all();

        $skipped = [];

        foreach (array_keys(EmailBroadcastRecipient::SKIP_REASON_LABELS) as $reason) {
            if (($counts[$reason] ?? 0) > 0) {
                $skipped[$reason] = $counts[$reason];
            }
        }

        return [
            'total' => count($decisions),
            'eligible' => count($decisions) - array_sum($counts),
            'skipped' => $skipped,
        ];
    }
}
