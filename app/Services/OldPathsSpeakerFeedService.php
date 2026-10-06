<?php

namespace App\Services;

use App\Exceptions\OldPathsSpeakerCursorException;
use App\Models\EventSpeaker;
use App\Models\EventYear;
use App\Models\OldPathsSpeakerAssignmentHistory;
use App\Models\OldPathsSpeakerFeedItem;
use App\Models\OldPathsSpeakerFeedSnapshot;
use App\Models\Person;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

class OldPathsSpeakerFeedService
{
    public function page(EventYear $occurrence, ?string $cursor, ?int $requestedPageSize): array
    {
        if ($cursor !== null) {
            $position = $this->decodeCursor($cursor, $occurrence->public_uuid, $requestedPageSize);
            $snapshot = OldPathsSpeakerFeedSnapshot::query()
                ->where('occurrence_public_uuid', $occurrence->public_uuid)
                ->where('feed_revision', $position['feed_revision'])
                ->first();

            if (! $snapshot) {
                throw new OldPathsSpeakerCursorException;
            }

            if (! $snapshot->items()->where('position', '>=', $position['position'])->exists()) {
                throw new OldPathsSpeakerCursorException;
            }

            return $this->snapshotPage($snapshot, $position['position'], $position['page_size']);
        }

        $pageSize = $requestedPageSize ?? (int) config('integrations.old_paths.default_page_size');
        $snapshot = $this->currentSnapshot($occurrence);

        return $this->snapshotPage($snapshot, 0, $pageSize);
    }

    public function recordWithdrawal(EventSpeaker $speaker, ?string $reason = null): void
    {
        DB::transaction(function () use ($speaker, $reason): void {
            $speaker->loadMissing(['eventYear', 'person.homeChurch', 'person.guestSpeakerProfile']);
            $occurrence = $speaker->eventYear;
            if (! $occurrence) {
                return;
            }

            $latest = $this->latestHistory($speaker->public_uuid);
            if (! $latest) {
                return;
            }

            if ($latest->status !== 'confirmed') {
                return;
            }

            $this->storeProjection($speaker, $occurrence, $this->withdrawalProjection($latest, $reason));
        });
    }

    private function currentSnapshot(EventYear $occurrence): OldPathsSpeakerFeedSnapshot
    {
        return DB::transaction(function () use ($occurrence): OldPathsSpeakerFeedSnapshot {
            $lockedOccurrence = EventYear::query()->whereKey($occurrence->id)->lockForUpdate()->firstOrFail();
            $speakers = EventSpeaker::query()
                ->with(['person.homeChurch', 'person.guestSpeakerProfile'])
                ->where('event_year_id', $lockedOccurrence->id)
                ->orderBy('public_uuid')
                ->get();

            foreach ($speakers as $speaker) {
                $latest = $this->latestHistory($speaker->public_uuid);
                if ($speaker->status === 'confirmed') {
                    $nextRevision = ($latest?->assignment_revision ?? 0) + 1;
                    $projection = $this->confirmedProjection($speaker, $speaker->person, $nextRevision);

                    if (! $latest || $latest->status !== 'confirmed'
                        || $this->projectionContent($latest->projection) !== $this->projectionContent($projection)) {
                        $this->storeProjection($speaker, $lockedOccurrence, $projection);
                    }
                } elseif ($latest?->status === 'confirmed') {
                    $this->recordWithdrawal($speaker, $speaker->status);
                }
            }

            $latestHistoryIds = OldPathsSpeakerAssignmentHistory::query()
                ->where('occurrence_public_uuid', $lockedOccurrence->public_uuid)
                ->selectRaw('MAX(id)')
                ->groupBy('assignment_public_uuid');
            $histories = OldPathsSpeakerAssignmentHistory::query()
                ->whereIn('id', $latestHistoryIds)
                ->orderBy('assignment_public_uuid')
                ->get();

            $currentAssignmentIds = $speakers->pluck('public_uuid')->all();
            foreach ($histories as $history) {
                if ($history->status === 'confirmed' && ! in_array($history->assignment_public_uuid, $currentAssignmentIds, true)) {
                    OldPathsSpeakerAssignmentHistory::query()->create([
                        'event_speaker_id' => null,
                        'event_year_id' => $lockedOccurrence->id,
                        'occurrence_public_uuid' => $lockedOccurrence->public_uuid,
                        'assignment_public_uuid' => $history->assignment_public_uuid,
                        'person_public_uuid' => $history->person_public_uuid,
                        'assignment_revision' => $history->assignment_revision + 1,
                        'status' => 'withdrawn',
                        'projection' => $this->withdrawalProjection($history, 'removed'),
                        'projected_at' => now(),
                    ]);
                }
            }

            if ($histories->contains(fn (OldPathsSpeakerAssignmentHistory $history): bool => $history->status === 'confirmed'
                && ! in_array($history->assignment_public_uuid, $currentAssignmentIds, true))) {
                $latestHistoryIds = OldPathsSpeakerAssignmentHistory::query()
                    ->where('occurrence_public_uuid', $lockedOccurrence->public_uuid)
                    ->selectRaw('MAX(id)')
                    ->groupBy('assignment_public_uuid');
                $histories = OldPathsSpeakerAssignmentHistory::query()
                    ->whereIn('id', $latestHistoryIds)
                    ->orderBy('assignment_public_uuid')
                    ->get();
            }

            $items = $histories->pluck('projection')->all();
            $hash = hash('sha256', json_encode([
                'occurrence_revision' => $lockedOccurrence->revision,
                'items' => $items,
            ], JSON_THROW_ON_ERROR));

            $latestSnapshot = OldPathsSpeakerFeedSnapshot::query()
                ->where('occurrence_public_uuid', $lockedOccurrence->public_uuid)
                ->orderByDesc('feed_revision')
                ->first();
            if ($latestSnapshot?->projection_hash === $hash) {
                return $latestSnapshot;
            }

            $snapshot = OldPathsSpeakerFeedSnapshot::query()->create([
                'event_year_id' => $lockedOccurrence->id,
                'occurrence_public_uuid' => $lockedOccurrence->public_uuid,
                'occurrence_revision' => $lockedOccurrence->revision,
                'feed_revision' => ($latestSnapshot?->feed_revision ?? 0) + 1,
                'projection_hash' => $hash,
                'generated_at' => now(),
            ]);

            foreach ($histories as $position => $history) {
                OldPathsSpeakerFeedItem::query()->create([
                    'feed_snapshot_id' => $snapshot->id,
                    'position' => $position,
                    'assignment_public_uuid' => $history->assignment_public_uuid,
                    'person_public_uuid' => $history->person_public_uuid,
                    'projection' => $history->projection,
                ]);
            }

            return $snapshot;
        }, 3);
    }

    private function confirmedProjection(EventSpeaker $speaker, Person $person, int $revision): array
    {
        $profile = $person->guestSpeakerProfile;
        $unsubscribed = $person->unsubscribe ?? [];

        return [
            'assignment_id' => $speaker->public_uuid,
            'assignment_revision' => $revision,
            'status' => 'confirmed',
            'person_id' => $person->public_uuid,
            'roles' => ['speaker'],
            'profile' => [
                'revision' => $person->profile_revision,
                'first_name' => $person->first_name,
                'last_name' => $person->last_name,
                'title' => null,
                'organization' => $person->homeChurch?->name,
                'biography' => $profile?->bio,
                'headshot_asset_id' => null,
                'email' => $person->email,
                'phone' => $person->phone,
                'preferences' => [
                    'shirt_size' => $profile?->shirt_size,
                    'snack_notes' => $profile?->snack_preferences,
                ],
            ],
            'contact_restrictions' => [
                'email_operational' => filled($person->email) && ! in_array('email', $unsubscribed, true),
                'sms_operational' => filled($person->mobile_phone) && ! in_array('sms', $unsubscribed, true),
            ],
        ];
    }

    private function storeProjection(EventSpeaker $speaker, EventYear $occurrence, array $projection): OldPathsSpeakerAssignmentHistory
    {
        $history = OldPathsSpeakerAssignmentHistory::query()->create([
            'event_speaker_id' => $speaker->exists ? $speaker->id : null,
            'event_year_id' => $occurrence->id,
            'occurrence_public_uuid' => $occurrence->public_uuid,
            'assignment_public_uuid' => $projection['assignment_id'],
            'person_public_uuid' => $projection['person_id'],
            'assignment_revision' => $projection['assignment_revision'],
            'status' => $projection['status'],
            'projection' => $projection,
            'projected_at' => now(),
        ]);

        if ($speaker->exists) {
            EventSpeaker::query()->whereKey($speaker->id)->update(['assignment_revision' => $projection['assignment_revision']]);
            $speaker->assignment_revision = $projection['assignment_revision'];
        }

        return $history;
    }

    private function latestHistory(string $assignmentId): ?OldPathsSpeakerAssignmentHistory
    {
        return OldPathsSpeakerAssignmentHistory::query()
            ->where('assignment_public_uuid', $assignmentId)
            ->orderByDesc('assignment_revision')
            ->first();
    }

    private function projectionContent(array $projection): array
    {
        unset($projection['assignment_revision']);
        unset($projection['profile']['revision']);

        return $projection;
    }

    private function withdrawalProjection(OldPathsSpeakerAssignmentHistory $latest, ?string $reason): array
    {
        $projection = [
            'assignment_id' => $latest->assignment_public_uuid,
            'assignment_revision' => $latest->assignment_revision + 1,
            'status' => 'withdrawn',
            'person_id' => $latest->person_public_uuid,
            'roles' => ['speaker'],
            'withdrawn_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
        if (filled($reason)) {
            $projection['withdrawal_reason'] = $reason;
        }

        return $projection;
    }

    private function snapshotPage(OldPathsSpeakerFeedSnapshot $snapshot, int $position, int $pageSize): array
    {
        $items = $snapshot->items()->where('position', '>=', $position)->limit($pageSize + 1)->get();
        $hasMore = $items->count() > $pageSize;
        $pageItems = $items->take($pageSize);
        $nextPosition = $position + $pageItems->count();

        return [
            'feed' => [
                'schema' => (string) config('integrations.old_paths.speaker_feed_schema'),
                'occurrence_id' => $snapshot->occurrence_public_uuid,
                'occurrence_revision' => $snapshot->occurrence_revision,
                'feed_revision' => $snapshot->feed_revision,
                'generated_at' => $snapshot->generated_at->utc()->format('Y-m-d\TH:i:s\Z'),
                'items' => $pageItems->pluck('projection')->values()->all(),
                'next_cursor' => $hasMore ? $this->encodeCursor($snapshot, $nextPosition, $pageSize) : null,
            ],
            'snapshot' => $snapshot,
            'resource_ids' => $pageItems
                ->flatMap(fn (OldPathsSpeakerFeedItem $item): array => [$item->assignment_public_uuid, $item->person_public_uuid])
                ->unique()
                ->values()
                ->all(),
        ];
    }

    private function encodeCursor(OldPathsSpeakerFeedSnapshot $snapshot, int $position, int $pageSize): string
    {
        return Crypt::encryptString(json_encode([
            'occurrence_id' => $snapshot->occurrence_public_uuid,
            'feed_revision' => $snapshot->feed_revision,
            'position' => $position,
            'page_size' => $pageSize,
            'expires_at' => now()->addMinutes((int) config('integrations.old_paths.cursor_ttl_minutes'))->getTimestamp(),
        ], JSON_THROW_ON_ERROR));
    }

    private function decodeCursor(string $cursor, string $occurrenceId, ?int $requestedPageSize): array
    {
        try {
            $payload = json_decode(Crypt::decryptString($cursor), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new OldPathsSpeakerCursorException;
        }

        if (! is_array($payload)
            || array_keys($payload) !== ['occurrence_id', 'feed_revision', 'position', 'page_size', 'expires_at']
            || $payload['occurrence_id'] !== $occurrenceId
            || ! is_int($payload['feed_revision']) || $payload['feed_revision'] < 1
            || ! is_int($payload['position']) || $payload['position'] < 1
            || ! is_int($payload['page_size']) || $payload['page_size'] < 1
            || $payload['page_size'] > (int) config('integrations.old_paths.maximum_page_size')
            || ! is_int($payload['expires_at']) || $payload['expires_at'] <= now()->getTimestamp()
            || ($requestedPageSize !== null && $requestedPageSize !== $payload['page_size'])) {
            throw new OldPathsSpeakerCursorException;
        }

        return $payload;
    }
}
