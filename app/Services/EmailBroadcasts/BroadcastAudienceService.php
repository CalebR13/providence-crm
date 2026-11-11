<?php

namespace App\Services\EmailBroadcasts;

use App\Models\EmailBroadcast;
use App\Models\EmailBroadcastRecipient;
use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Captures a list's current selection as the fixed audience of a new draft
 * broadcast. Who is captured never changes afterwards; eligibility (email,
 * unsubscribes, duplicates) is decided later against current person data.
 */
final class BroadcastAudienceService
{
    private const INSERT_CHUNK_SIZE = 500;

    /**
     * @param  list<string>  $summary  Human-readable description of the selection.
     */
    public function createDraft(User $user, string $source, array $summary, Builder $personQuery): EmailBroadcast
    {
        $personIds = (clone $personQuery)
            ->reorder()
            ->select('people.id')
            ->distinct()
            ->pluck('people.id')
            ->map(fn (mixed $id) => (int) $id)
            ->filter()
            ->unique()
            ->sort()
            ->values();

        if ($personIds->isEmpty()) {
            throw ValidationException::withMessages(['broadcast' => 'Select at least one person to email.']);
        }

        $maxRecipients = (int) config('email_broadcasts.max_recipients', 10000);

        if ($maxRecipients > 0 && $personIds->count() > $maxRecipients) {
            throw ValidationException::withMessages([
                'broadcast' => 'A broadcast can include at most '.number_format($maxRecipients).' people. '
                    .number_format($personIds->count()).' are selected; narrow the list and try again.',
            ]);
        }

        return DB::transaction(function () use ($user, $source, $summary, $personIds): EmailBroadcast {
            $template = EmailTemplate::query()->active()->latest('updated_at')->latest('id')->first();
            $capturedAt = now();

            $broadcast = EmailBroadcast::create([
                'name' => 'Untitled broadcast – '.(EmailBroadcast::SOURCE_LABELS[$source] ?? Str::headline($source)).' – '.$capturedAt->format('M j, Y'),
                'status' => EmailBroadcast::STATUS_DRAFT,
                'audience_source' => $source,
                'audience_summary' => array_values(array_map('strval', $summary)),
                'audience_captured_at' => $capturedAt,
                'created_by' => $user->id,
                'recipient_count' => $personIds->count(),
                'email_template_id' => $template?->id,
                'subject' => $template?->subject,
                'preheader' => $template?->preheader,
            ]);

            foreach ($personIds->chunk(self::INSERT_CHUNK_SIZE) as $chunk) {
                EmailBroadcastRecipient::query()->insert($chunk
                    ->map(fn (int $personId) => [
                        'email_broadcast_id' => $broadcast->id,
                        'person_id' => $personId,
                        'status' => EmailBroadcastRecipient::STATUS_PENDING,
                        'unsubscribe_token' => Str::random(40),
                        'created_at' => $capturedAt,
                        'updated_at' => $capturedAt,
                    ])
                    ->values()
                    ->all());
            }

            return $broadcast;
        });
    }
}
