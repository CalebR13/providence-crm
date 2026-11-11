<?php

namespace App\Services\EmailBroadcasts;

use App\Models\EmailBroadcastRecipient;
use App\Models\Person;
use App\Services\PersonHistoryRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Applies a broadcast unsubscribe: every person with the recipient's address
 * gets the `email` unsubscribe flag, with a history entry each. Repeating it
 * changes nothing.
 */
class EmailOptOutService
{
    public function __construct(
        private readonly PersonHistoryRecorder $history,
        private readonly BroadcastProgress $progress,
    ) {}

    /**
     * @return int Number of people newly unsubscribed
     */
    public function unsubscribe(EmailBroadcastRecipient $recipient, string $source = 'broadcast_link'): int
    {
        $recipient->loadMissing(['broadcast', 'person']);
        $broadcast = $recipient->broadcast;
        $address = Str::lower(trim((string) ($recipient->email ?: $recipient->person?->email)));

        $updated = DB::transaction(function () use ($recipient, $broadcast, $address, $source): int {
            // Find matches without locking (the lower() match scans the table),
            // then lock only the matched rows by primary key.
            $ids = Person::query()
                ->when(
                    $address !== '',
                    fn ($query) => $query->where(function ($query) use ($recipient, $address): void {
                        $query->whereRaw('lower(trim(email)) = ?', [$address])
                            ->when($recipient->person_id, fn ($query) => $query->orWhere('id', $recipient->person_id));
                    }),
                    fn ($query) => $query->whereKey($recipient->person_id ?? 0),
                )
                ->pluck('id');

            $people = Person::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();

            // The subject as this recipient saw it, not the raw merge-tag template.
            $subject = trim(MergeTags::replace((string) $broadcast?->subject, MergeTags::variablesFor($recipient->person, []), false));
            $summary = $subject !== ''
                ? 'Unsubscribed from email broadcasts via "'.$subject.'".'
                : 'Unsubscribed from email broadcasts.';
            $updated = 0;

            foreach ($people as $person) {
                if ($person->isUnsubscribedFrom('email')) {
                    continue;
                }

                $before = $person->unsubscribedChannels();
                $after = array_values(array_unique([...$before, 'email']));

                $person->unsubscribe = $after;
                $person->save();

                $this->history->record(
                    person: $person,
                    eventType: 'email_unsubscribed',
                    summary: $summary,
                    field: 'unsubscribe',
                    oldValue: $before,
                    newValue: $after,
                    subject: $broadcast,
                    source: $source,
                    metadata: array_filter([
                        'email_broadcast_id' => $broadcast?->id,
                        'email_broadcast_recipient_id' => $recipient->id,
                    ]),
                );

                $updated++;
            }

            EmailBroadcastRecipient::query()
                ->whereKey($recipient->id)
                ->whereNull('unsubscribed_at')
                ->update(['unsubscribed_at' => now()]);

            return $updated;
        });

        $recipient->refresh();

        if ($broadcast) {
            $this->progress->refresh($broadcast);
        }

        return $updated;
    }
}
