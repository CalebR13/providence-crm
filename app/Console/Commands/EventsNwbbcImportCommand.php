<?php

namespace App\Console\Commands;

use App\Exceptions\SeniorPastorAssignmentException;
use App\Models\AppSetting;
use App\Models\Church;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventYear;
use App\Models\ExternalReference;
use App\Models\ImportReviewItem;
use App\Models\ImportRun;
use App\Models\Person;
use App\Services\EventAttendanceStatusRecorder;
use App\Services\EventsBridgeSnapshotImporter;
use App\Services\EventsNwbbcClient;
use App\Services\SeniorPastorAssignmentService;
use App\Services\SeniorPastorMatcher;
use App\Support\PersonPhone;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class EventsNwbbcImportCommand extends Command
{
    protected $signature = 'events-nwbbc:import {--event-ids=} {--event-id=*} {--dry-run} {--import-run-id=} {--review-run-id=} {--contract-version=}';

    protected $description = 'Import event attendance from production events.nwbbc.com into NW Bridge';

    protected ?ImportRun $importRun = null;

    protected ?ImportRun $reviewRun = null;

    protected array $reviewSnapshotHashes = [];

    protected bool $lastPersonRequiresReview = false;

    protected bool $lastPersonReviewDecisionHandled = false;

    protected bool $usesV2Contract = false;

    protected array $summary = [
        'events_processed' => 0,
        'events_created' => 0,
        'event_years_created' => 0,
        'churches_created' => 0,
        'churches_linked' => 0,
        'people_created' => 0,
        'people_linked' => 0,
        'people_needing_review' => 0,
        'person_creates_blocked' => 0,
        'attendances_created' => 0,
        'attendances_updated' => 0,
        'duplicates' => 0,
        'senior_pastor_links' => 0,
        'senior_pastor_reviews' => 0,
        'skipped' => 0,
    ];

    public function handle(EventsNwbbcClient $client): int
    {
        $this->importRun = $this->option('import-run-id') ? ImportRun::find((int) $this->option('import-run-id')) : null;
        $this->reviewRun = $this->option('review-run-id') ? ImportRun::find((int) $this->option('review-run-id')) : null;
        $actualContract = $client->usesV2Contract() ? EventsBridgeSnapshotImporter::CONTRACT_VERSION : 'legacy';
        $optionContract = (string) $this->option('contract-version');
        $pinnedContract = (string) ($this->importRun?->summary['contract_version'] ?? '');
        if ($optionContract !== '' && $pinnedContract !== '' && $optionContract !== $pinnedContract) {
            $this->error('The requested Events contract does not match the queued run contract. Queue a new run.');

            return self::FAILURE;
        }
        $expectedContract = $pinnedContract ?: $optionContract;
        if ($this->importRun && $expectedContract === '') {
            $this->error('The queued Events import is missing its pinned contract version. Queue a new run.');

            return self::FAILURE;
        }
        if ($expectedContract !== '' && $expectedContract !== $actualContract) {
            $this->error("The queued Events import requires {$expectedContract}, but the current configuration selects {$actualContract}. Restore the pinned configuration or queue a new run.");

            return self::FAILURE;
        }

        $this->usesV2Contract = $actualContract === EventsBridgeSnapshotImporter::CONTRACT_VERSION;
        $eventIds = $this->eventIds();

        if ($this->usesV2Contract && ! $this->isDryRun()
            && (! $this->reviewRun || $this->reviewRun->type !== 'events_nwbbc'
                || $this->reviewRun->mode !== 'dry-run' || $this->reviewRun->status !== 'completed'
                || ($this->reviewRun->summary['contract_version'] ?? null) !== EventsBridgeSnapshotImporter::CONTRACT_VERSION
                || ! $this->validReviewedSnapshot($this->reviewRun->summary ?? [], $eventIds))) {
            $this->error('A completed Events v2 dry run is required before syncing.');

            return self::FAILURE;
        }
        if ($this->usesV2Contract && ! $this->isDryRun() && $this->importRun
            && ($this->importRun->summary['review_snapshot_digest'] ?? null) !== ($this->reviewRun->summary['review_snapshot_digest'] ?? null)) {
            $this->error('The queued Events sync does not match the reviewed snapshot digest. Queue it again from the reviewed dry run.');

            return self::FAILURE;
        }

        if ($eventIds === []) {
            $this->error('At least one --event-id or --event-ids value is required.');

            return self::FAILURE;
        }

        try {
            $this->abortIfCanceled();
            $this->infoAndReport('Starting events.nwbbc.com '.($this->isDryRun() ? 'dry run' : 'sync').' for '.count($eventIds).' event(s).');
            $this->reportProgress('events', 0, count($eventIds), 'Loading selected events from events.nwbbc.com.');

            foreach ($eventIds as $index => $eventId) {
                $this->abortIfCanceled();
                $snapshot = $client->eventSnapshot($eventId);
                if ($this->usesV2Contract) {
                    $hash = $this->reviewSnapshotHash($snapshot);
                    if ($this->isDryRun()) {
                        $this->reviewSnapshotHashes[(string) $eventId] = $hash;
                    } elseif ($this->reviewRun) {
                        $reviewHash = ($this->reviewRun->summary['review_snapshot_hashes'] ?? [])[(string) $eventId] ?? null;
                        if (! is_string($reviewHash) || ! hash_equals($reviewHash, $hash)) {
                            throw new \RuntimeException('The Events snapshot changed after review. Run a new dry run before syncing approved decisions.');
                        }
                    }
                }
                $this->processSnapshot($snapshot);
                $this->reportProgress('events', $index + 1, count($eventIds), 'Synced '.($index + 1).' of '.count($eventIds).' selected events.');
            }

            $this->newLine();
            $this->infoAndReport($this->isDryRun() ? 'events.nwbbc.com dry-run summary' : 'events.nwbbc.com sync summary');
            $this->table(['Metric', 'Count'], collect($this->summary)->map(fn (int $count, string $metric) => [str($metric)->replace('_', ' ')->title(), $count])->values()->all());
            $this->updateImportRunSummary();

            return self::SUCCESS;
        } catch (EventsNwbbcImportCanceled) {
            $this->warnAndReport('events.nwbbc.com '.($this->isDryRun() ? 'dry run' : 'sync').' canceled.');

            return self::FAILURE;
        }
    }

    protected function processSnapshot(array $snapshot): void
    {
        if ($this->usesV2Contract) {
            $summary = app(EventsBridgeSnapshotImporter::class)->import($snapshot, $this->importRun, $this->isDryRun(), $this->reviewRun);
            foreach ($summary as $key => $value) {
                $this->summary[$key] = ($this->summary[$key] ?? 0) + $value;
            }

            return;
        }

        if (array_key_exists('contract_version', $snapshot)) {
            throw new \RuntimeException('Configured legacy Events importer received a versioned snapshot.');
        }

        $eventData = $snapshot['event'] ?? [];
        $sourceEventId = $this->intValue($eventData['id'] ?? null);

        if (! $sourceEventId) {
            $this->summary['skipped']++;
            $this->lineAndReport('SKIP event snapshot without an event id.');

            return;
        }

        $eventYear = $this->eventYearFor($eventData);
        $this->summary['events_processed']++;

        foreach ($snapshot['registrations'] ?? [] as $registration) {
            $church = $this->churchFor($registration['church'] ?? null);
            $this->syncChurchAttendance($eventYear, $eventData, $registration, $church);

            foreach ($registration['registrees'] ?? [] as $registree) {
                $personData = $registree['person'] ?? null;

                if (! is_array($personData)) {
                    $this->summary['skipped']++;
                    $this->lineAndReport('SKIP registree #'.($registree['id'] ?? 'unknown').': no named person.');

                    continue;
                }

                $person = $this->personFor($personData, $church);

                if (! $person) {
                    if (! $this->lastPersonRequiresReview) {
                        $this->summary['skipped']++;
                        $this->lineAndReport('SKIP person #'.($personData['id'] ?? 'unknown').': no safe CRM match or create path.');
                    }

                    continue;
                }

                $registeredAt = $this->dateTime($registration['created_officially_at'] ?? null)
                    ?? $this->dateTime($registration['created_at'] ?? null)
                    ?? $this->dateTime($eventData['starts_at'] ?? null);
                $attendedAt = $this->dateTime($registree['checked_in_at'] ?? null);
                $status = $attendedAt ? 'attended' : 'registered';
                $occurredAt = $attendedAt ?? $registeredAt;
                $statusEvents = [[
                    'status' => 'registered',
                    'occurred_at' => $registeredAt,
                    'metadata' => ['eventful_status_event' => 'registered'],
                ]];

                if ($attendedAt) {
                    $statusEvents[] = [
                        'status' => 'attended',
                        'occurred_at' => $attendedAt,
                        'metadata' => ['eventful_status_event' => 'attended'],
                    ];
                }

                $this->syncAttendance($eventYear, $person, $church, $status, 'ticket:'.$registree['id'], $occurredAt, [
                    'eventful_type' => 'registree',
                    'eventful_event_id' => $eventData['id'] ?? null,
                    'eventful_registration_id' => $registration['id'] ?? null,
                    'eventful_registree_id' => $registree['id'] ?? null,
                    'ticket_type' => $registree['ticket_type']['title'] ?? null,
                ], $statusEvents);
            }

            $this->linkEventChurchSeniorPastor($church);
        }
    }

    protected function eventYearFor(array $eventData): EventYear
    {
        $sourceEventId = (int) $eventData['id'];
        $externalId = 'event:'.$sourceEventId;
        $existingReference = $this->externalReference(EventYear::class, $externalId);

        if ($existingReference) {
            $eventYear = EventYear::find($existingReference->referencable_id);

            if ($eventYear) {
                $this->updateEventYearFromSource($eventYear, $eventData);

                return $eventYear;
            }
        }

        $startsAt = $this->dateTime($eventData['starts_at'] ?? null);
        $year = (int) ($eventData['year'] ?? 0) ?: ($startsAt?->year ?: now()->year);
        $event = $this->baseEventFor($eventData, $year);
        $attributes = [
            'name' => $this->stringValue($eventData['title'] ?? null),
            'starts_at' => $this->dateTime($eventData['starts_at'] ?? null),
            'ends_at' => $this->dateTime($eventData['ends_at'] ?? null),
            'location' => $this->locationFromEvent($eventData),
            'status' => $this->eventYearStatus($eventData),
            'source' => 'events_nwbbc',
        ];

        if ($this->isDryRun()) {
            if (! $event->exists || ! EventYear::where('event_id', $event->id)->where('year', $year)->exists()) {
                $this->summary['event_years_created']++;
                $this->lineAndReport('WOULD CREATE event occurrence "'.$attributes['name'].'" for '.$year.'.');
            }

            $eventYear = new EventYear(array_merge(['event_id' => $event->id, 'year' => $year], $attributes));
            $eventYear->setRelation('event', $event);

            return $eventYear;
        }

        $eventYear = EventYear::query()->firstOrCreate([
            'event_id' => $event->id,
            'year' => $year,
        ], $attributes);

        if ($eventYear->wasRecentlyCreated) {
            $this->summary['event_years_created']++;
            $this->lineAndReport('CREATE event occurrence '.$eventYear->display_name.'.');
        } else {
            $this->updateEventYearFromSource($eventYear, $eventData);
        }

        $this->syncExternalReference($eventYear, $externalId, [
            'eventful_type' => 'event',
            'eventful_event_id' => $sourceEventId,
            'title' => $eventData['title'] ?? null,
        ], $eventData['url'] ?? null);

        return $eventYear->refresh();
    }

    protected function baseEventFor(array $eventData, int $year): Event
    {
        $name = $this->baseEventName((string) ($eventData['title'] ?? 'Event'), $year);
        $existing = Event::query()
            ->get()
            ->first(fn (Event $event) => $this->normalize($event->name) === $this->normalize($name));

        if ($existing) {
            return $existing;
        }

        $attributes = [
            'name' => $name,
            'type' => $this->eventType($name),
            'target_audience' => $this->targetAudience($name),
            'default_location' => $this->locationFromEvent($eventData),
            'active' => true,
            'source' => 'events_nwbbc',
        ];

        if ($this->isDryRun()) {
            $this->summary['events_created']++;
            $this->lineAndReport('WOULD CREATE base event "'.$name.'".');

            return new Event($attributes);
        }

        $event = Event::create($attributes);
        $this->summary['events_created']++;
        $this->lineAndReport('CREATE base event "'.$name.'".');

        return $event;
    }

    protected function updateEventYearFromSource(EventYear $eventYear, array $eventData): void
    {
        if ($this->isDryRun()) {
            return;
        }

        $eventYear->fill([
            'name' => $this->stringValue($eventData['title'] ?? null) ?: $eventYear->name,
            'starts_at' => $this->dateTime($eventData['starts_at'] ?? null),
            'ends_at' => $this->dateTime($eventData['ends_at'] ?? null),
            'location' => $this->locationFromEvent($eventData),
            'status' => $this->eventYearStatus($eventData),
            'source' => $eventYear->source ?: 'events_nwbbc',
        ])->save();

        $this->syncExternalReference($eventYear, 'event:'.$eventData['id'], [
            'eventful_type' => 'event',
            'eventful_event_id' => $eventData['id'] ?? null,
            'title' => $eventData['title'] ?? null,
        ], $eventData['url'] ?? null);
    }

    protected function churchFor(?array $churchData): ?Church
    {
        if (! is_array($churchData) || ! $this->intValue($churchData['id'] ?? null)) {
            return null;
        }

        $externalId = 'church:'.$churchData['id'];
        $existing = $this->modelForExternalReference(Church::class, $externalId)
            ?? $this->findChurchBySignature(
                $this->stringValue($churchData['name'] ?? $churchData['title'] ?? null),
                $this->stringValue(data_get($churchData, 'address.city')),
                $this->stateValue(data_get($churchData, 'address.state')),
            );

        $attributes = [
            'name' => $this->stringValue($churchData['name'] ?? $churchData['title'] ?? null) ?: 'Unknown Church',
            'pastor' => $this->stringValue($churchData['pastor'] ?? null),
            'phone' => PhoneNumber::normalizeForStorage($this->stringValue($churchData['phone'] ?? null)),
            'address_street' => $this->stringValue(data_get($churchData, 'address.street')),
            'address_city' => $this->stringValue(data_get($churchData, 'address.city')),
            'address_state' => $this->stateValue(data_get($churchData, 'address.state')),
            'address_zip' => $this->stringValue(data_get($churchData, 'address.zip')),
        ];

        if ($this->isDryRun()) {
            if ($existing) {
                $this->summary['churches_linked']++;

                return $existing;
            }

            $this->summary['churches_created']++;
            $this->lineAndReport('WOULD CREATE church "'.$attributes['name'].'".');

            return new Church($attributes);
        }

        if ($existing) {
            $matcher = app(SeniorPastorMatcher::class);

            if ($existing->senior_pastor_id && filled($attributes['pastor'])) {
                $existing->loadMissing('seniorPastor');

                if ($matcher->normalizeName($existing->seniorPastor?->full_name) !== $matcher->normalizeName($attributes['pastor'])) {
                    $this->summary['senior_pastor_reviews']++;
                    $this->lineAndReport('REVIEW church '.$existing->display_name.': source pastor conflicts with the established senior-pastor link.');
                }

                unset($attributes['pastor']);
            } elseif (blank($attributes['pastor']) || (filled($existing->pastor) && $matcher->normalizeName($existing->pastor) !== $matcher->normalizeName($attributes['pastor']))) {
                if (filled($attributes['pastor']) && filled($existing->pastor) && $matcher->normalizeName($existing->pastor) !== $matcher->normalizeName($attributes['pastor'])) {
                    $this->summary['senior_pastor_reviews']++;
                    $this->lineAndReport('REVIEW church '.$existing->display_name.': source pastor name changed.');
                }

                unset($attributes['pastor']);
            }

            $this->fillBlankAttributes($existing, $attributes);
            $this->summary['churches_linked']++;
            $church = $existing->refresh();
        } else {
            $church = Church::create($attributes);
            $this->summary['churches_created']++;
            $this->lineAndReport('CREATE church "'.$church->display_name.'".');
        }

        $this->syncExternalReference($church, $externalId, [
            'eventful_type' => 'church',
            'eventful_church_id' => $churchData['id'],
        ]);

        return $church;
    }

    protected function linkEventChurchSeniorPastor(?Church $church): void
    {
        if (! $church || $church->senior_pastor_id || blank($church->pastor)) {
            return;
        }

        $report = app(SeniorPastorMatcher::class)->analyze($church);

        if ($report['confidence'] !== 'high' || ! $report['selected_person_id']) {
            if ($report['review_reason']) {
                $this->summary['senior_pastor_reviews']++;
                $this->lineAndReport('REVIEW church #'.$church->id.' senior pastor: '.$report['review_reason'].'.');
            }

            return;
        }

        $person = Person::query()->find($report['selected_person_id']);

        if (! $person) {
            $this->summary['senior_pastor_reviews']++;

            return;
        }

        $this->summary['senior_pastor_links']++;

        if ($this->isDryRun()) {
            $this->lineAndReport('WOULD LINK senior pastor '.$person->full_name.' to '.$church->display_name.'.');

            return;
        }

        try {
            app(SeniorPastorAssignmentService::class)->assign($church, $person, source: 'events_nwbbc');
            $this->lineAndReport('LINK senior pastor '.$person->full_name.' to '.$church->display_name.'.');
        } catch (SeniorPastorAssignmentException $exception) {
            $this->summary['senior_pastor_reviews']++;
            $this->lineAndReport('REVIEW church #'.$church->id.' senior pastor: '.$exception->getMessage().'.');
        }
    }

    protected function personFor(array $personData, ?Church $church): ?Person
    {
        $this->lastPersonRequiresReview = false;
        $sourcePersonId = $this->intValue($personData['id'] ?? null);

        if (! $sourcePersonId) {
            return null;
        }

        $externalId = 'person:'.$sourcePersonId;
        $existing = $this->modelForExternalReference(Person::class, $externalId)
            ?? $this->findAutomaticPersonMatch($personData, $church);
        $attributes = $this->personAttributes($personData, $church);

        if ($existing) {
            return $this->useExistingPerson($existing, $externalId, $sourcePersonId, $attributes);
        }

        if (! $this->isDryRun()) {
            $this->lastPersonReviewDecisionHandled = false;
            $reviewPerson = $this->personFromReviewDecision($sourcePersonId, $externalId, $attributes);

            if ($reviewPerson) {
                return $reviewPerson;
            }

            if ($this->lastPersonReviewDecisionHandled) {
                $this->lastPersonRequiresReview = true;

                return null;
            }
        }

        $candidates = $this->personReviewCandidates($personData, $church);

        if ($candidates->isNotEmpty()) {
            $this->lastPersonRequiresReview = true;
            $this->summary['people_needing_review']++;
            $this->recordPersonReviewItem($sourcePersonId, $personData, $church, $attributes, 'match_person', $candidates, [
                'Possible CRM matches found. A user must choose one or approve a new person before sync imports this attendee.',
            ]);
            $this->lineAndReport('REVIEW person #'.$sourcePersonId.' "'.trim(($attributes['first_name'] ?? '').' '.($attributes['last_name'] ?? '')).'": possible CRM match requires approval.');

            return null;
        }

        if (! $this->canCreatePerson($attributes)) {
            return null;
        }

        if ($this->isDryRun()) {
            $this->lastPersonRequiresReview = true;
            $this->summary['people_needing_review']++;
            $this->recordPersonReviewItem($sourcePersonId, $personData, $church, $attributes, 'create_person', collect(), [
                'New CRM person creation requires explicit approval before sync.',
            ]);
            $this->lineAndReport('REVIEW person #'.$sourcePersonId.' "'.trim($attributes['first_name'].' '.$attributes['last_name']).'": new person creation requires approval.');

            return new Person($attributes);
        }

        $this->summary['person_creates_blocked']++;
        $this->lastPersonRequiresReview = true;
        $this->lineAndReport('SKIP person #'.$sourcePersonId.' "'.trim($attributes['first_name'].' '.$attributes['last_name']).'": new person creation requires an approved review item.');

        return null;
    }

    protected function useExistingPerson(Person $existing, string $externalId, int $sourcePersonId, array $attributes): Person
    {
        if ($this->isDryRun()) {
            $this->summary['people_linked']++;

            return $existing;
        }

        $this->fillBlankAttributes($existing, $attributes);
        $this->summary['people_linked']++;
        $person = $existing->refresh();

        $this->syncExternalReference($person, $externalId, [
            'eventful_type' => 'person',
            'eventful_person_id' => $sourcePersonId,
        ]);

        return $person;
    }

    protected function personFromReviewDecision(int $sourcePersonId, string $externalId, array $attributes): ?Person
    {
        $reviewItem = $this->personReviewDecision($sourcePersonId);

        if (! $reviewItem) {
            return null;
        }

        if ($reviewItem->status === 'skipped' || $reviewItem->selected_action === 'skip') {
            $this->lastPersonReviewDecisionHandled = true;
            $this->summary['skipped']++;
            $this->lineAndReport('SKIP person #'.$sourcePersonId.': review decision skipped this attendee.');

            return null;
        }

        if ($reviewItem->status !== 'approved') {
            return null;
        }

        if ($reviewItem->selected_action === 'match_person' && $reviewItem->selected_person_id) {
            $person = Person::find($reviewItem->selected_person_id);

            if (! $person) {
                $this->lastPersonReviewDecisionHandled = true;
                $this->summary['skipped']++;
                $this->lineAndReport('SKIP person #'.$sourcePersonId.': approved CRM match no longer exists.');

                return null;
            }

            $this->fillBlankAttributes($person, $attributes);
            $this->syncExternalReference($person->refresh(), $externalId, [
                'eventful_type' => 'person',
                'eventful_person_id' => $sourcePersonId,
                'review_item_id' => $reviewItem->id,
            ]);
            $reviewItem->forceFill(['applied_at' => now()])->save();
            $this->summary['people_linked']++;
            $this->lineAndReport('APPROVED MATCH person #'.$sourcePersonId.' -> '.$person->full_name.'.');

            return $person->refresh();
        }

        if ($reviewItem->selected_action === 'create_person') {
            if (! $this->canCreatePerson($attributes)) {
                $this->lastPersonReviewDecisionHandled = true;
                $this->summary['skipped']++;
                $this->lineAndReport('SKIP person #'.$sourcePersonId.': approved creation no longer has enough identifying data.');

                return null;
            }

            $person = Person::create($attributes);
            $this->syncExternalReference($person, $externalId, [
                'eventful_type' => 'person',
                'eventful_person_id' => $sourcePersonId,
                'review_item_id' => $reviewItem->id,
            ]);
            $reviewItem->forceFill([
                'selected_person_id' => $person->id,
                'applied_at' => now(),
            ])->save();
            $this->summary['people_created']++;
            $this->lineAndReport('CREATE approved person "'.$person->full_name.'" from review item #'.$reviewItem->id.'.');

            return $person;
        }

        return null;
    }

    protected function syncChurchAttendance(EventYear $eventYear, array $eventData, array $registration, ?Church $church): void
    {
        if (! $church || ! $this->intValue($registration['id'] ?? null)) {
            return;
        }

        $registeredAt = $this->dateTime($registration['created_officially_at'] ?? null)
            ?? $this->dateTime($registration['created_at'] ?? null)
            ?? $this->dateTime($eventData['starts_at'] ?? null);
        $attendedAt = ((int) ($registration['checkin_count'] ?? 0)) > 0
            ? ($this->dateTime($eventData['starts_at'] ?? null) ?? $registeredAt)
            : null;
        $status = $attendedAt ? 'attended' : 'registered';
        $occurredAt = $attendedAt ?? $registeredAt;
        $statusEvents = [[
            'status' => 'registered',
            'occurred_at' => $registeredAt,
            'metadata' => ['eventful_status_event' => 'registered'],
        ]];

        if ($attendedAt) {
            $statusEvents[] = [
                'status' => 'attended',
                'occurred_at' => $attendedAt,
                'metadata' => ['eventful_status_event' => 'attended'],
            ];
        }

        $churchKey = data_get($registration, 'church.id', $church->id ?: 'unknown');

        $this->syncAttendance($eventYear, null, $church, $status, 'registration:'.$registration['id'].':church:'.$churchKey, $occurredAt, [
            'eventful_type' => 'registration',
            'eventful_event_id' => $eventData['id'] ?? null,
            'eventful_registration_id' => $registration['id'] ?? null,
        ], $statusEvents);
    }

    protected function syncAttendance(EventYear $eventYear, ?Person $person, ?Church $church, string $status, string $externalId, ?Carbon $occurredAt, array $metadata, array $statusEvents = []): void
    {
        if (! $eventYear->exists || ($person && ! $person->exists) || ($church && ! $church->exists)) {
            $this->lineAndReport(($this->isDryRun() ? 'WOULD CREATE ' : 'SKIP ').$this->attendanceLabel($eventYear, $person, $church, $status).' from '.$externalId.'.');
            $this->summary[$this->isDryRun() ? 'attendances_created' : 'skipped']++;

            return;
        }

        $existing = $this->attendanceForExternalId($externalId) ?? $this->existingAttendance($eventYear, $person, $church);

        if ($this->isDryRun()) {
            if ($existing) {
                $this->summary['duplicates']++;
                $this->lineAndReport('SKIP duplicate '.$externalId.' -> '.$eventYear->display_name.'.');
            } else {
                $this->summary['attendances_created']++;
                $this->lineAndReport('WOULD CREATE '.$this->attendanceLabel($eventYear, $person, $church, $status).' from '.$externalId.'.');
            }

            return;
        }

        if ($existing) {
            $updated = false;

            if ($this->shouldUpgradeStatus($existing->status, $status)) {
                $existing->status = $status;
                $existing->occurred_at = $occurredAt ?: $existing->occurred_at;
                $updated = true;
            }

            $reference = $this->syncExternalReference($existing, $externalId, $metadata);

            if (! $existing->external_reference_id) {
                $existing->external_reference_id = $reference->id;
                $updated = true;
            }

            if ($updated) {
                $existing->save();
                $this->summary['attendances_updated']++;
                $this->lineAndReport('UPDATE '.$this->attendanceLabel($eventYear, $person, $church, $status).' from '.$externalId.'.');
            } else {
                $this->summary['duplicates']++;
                $this->lineAndReport('SKIP duplicate '.$externalId.' -> '.$eventYear->display_name.'.');
            }

            $this->recordStatusEvents($existing->refresh(), $reference, $metadata, $occurredAt, $status, $statusEvents);

            return;
        }

        $attendance = EventAttendance::create([
            'event_id' => $eventYear->event_id,
            'event_year_id' => $eventYear->id,
            'person_id' => $person?->id,
            'church_id' => $church?->id,
            'status' => $status,
            'occurred_at' => $occurredAt,
            'source' => 'events_nwbbc',
        ]);
        $reference = $this->syncExternalReference($attendance, $externalId, $metadata);
        $attendance->update(['external_reference_id' => $reference->id]);
        $this->recordStatusEvents($attendance->refresh(), $reference, $metadata, $occurredAt, $status, $statusEvents);
        $this->summary['attendances_created']++;
        $this->lineAndReport('CREATE '.$this->attendanceLabel($eventYear, $person, $church, $status).' from '.$externalId.'.');
    }

    protected function recordStatusEvents(EventAttendance $attendance, ExternalReference $reference, array $metadata, ?Carbon $occurredAt, string $status, array $statusEvents): void
    {
        $events = $statusEvents ?: [[
            'status' => $status,
            'occurred_at' => $occurredAt,
            'metadata' => [],
        ]];

        foreach ($events as $event) {
            app(EventAttendanceStatusRecorder::class)->record(
                attendance: $attendance,
                status: $event['status'],
                occurredAt: $event['occurred_at'] ?? $occurredAt,
                source: 'events_nwbbc',
                externalReference: $reference,
                metadata: array_filter(array_merge($metadata, $event['metadata'] ?? []), fn ($value) => $value !== null),
            );
        }
    }

    protected function existingAttendance(EventYear $eventYear, ?Person $person, ?Church $church): ?EventAttendance
    {
        return EventAttendance::query()
            ->where('event_year_id', $eventYear->id)
            ->when($person, fn ($query) => $query->where('person_id', $person->id))
            ->when(! $person && $church, fn ($query) => $query->whereNull('person_id')->where('church_id', $church->id))
            ->first();
    }

    protected function attendanceForExternalId(string $externalId): ?EventAttendance
    {
        $reference = $this->externalReference(EventAttendance::class, $externalId);

        return $reference ? EventAttendance::find($reference->referencable_id) : null;
    }

    protected function shouldUpgradeStatus(?string $current, string $incoming): bool
    {
        return $current !== 'attended' && $incoming === 'attended';
    }

    protected function attendanceLabel(EventYear $eventYear, ?Person $person, ?Church $church, string $status): string
    {
        $target = $person?->full_name ?: $church?->display_name ?: 'unknown target';

        return $status.' attendance for '.$target.' at '.$eventYear->display_name;
    }

    protected function modelForExternalReference(string $modelClass, string $externalId): ?Model
    {
        $reference = $this->externalReference($modelClass, $externalId);

        return $reference ? $modelClass::query()->find($reference->referencable_id) : null;
    }

    protected function externalReference(string $modelClass, string $externalId): ?ExternalReference
    {
        return ExternalReference::query()
            ->where('source', 'events_nwbbc')
            ->where('external_id', $externalId)
            ->where('referencable_type', $modelClass)
            ->first();
    }

    protected function syncExternalReference(Model $model, string $externalId, array $metadata = [], ?string $externalUrl = null): ExternalReference
    {
        return ExternalReference::query()->updateOrCreate([
            'source' => 'events_nwbbc',
            'external_id' => $externalId,
            'referencable_type' => $model::class,
        ], [
            'referencable_id' => $model->getKey(),
            'external_url' => $externalUrl,
            'metadata' => array_filter($metadata, fn ($value) => $value !== null),
            'last_synced_at' => now(),
        ]);
    }

    protected function personAttributes(array $personData, ?Church $church): array
    {
        return [
            'first_name' => $this->stringValue($personData['first_name'] ?? null),
            'last_name' => $this->stringValue($personData['last_name'] ?? null),
            'email' => $this->emailValue($personData['email'] ?? null),
            'phone' => PhoneNumber::normalizeForStorage($this->stringValue($personData['phone'] ?? null)),
            'home_church_id' => $church?->id,
            'gender' => $this->genderValue($personData['gender']['value'] ?? $personData['gender']['title'] ?? null),
            'birthday' => $this->dateValue($personData['birthdate'] ?? null),
            'address_street' => $this->stringValue(data_get($personData, 'address.street')),
            'address_city' => $this->stringValue(data_get($personData, 'address.city')),
            'address_state' => $this->stateValue(data_get($personData, 'address.state')),
            'address_zip' => $this->stringValue(data_get($personData, 'address.zip')),
        ];
    }

    protected function canCreatePerson(array $attributes): bool
    {
        return filled($attributes['first_name'])
            && filled($attributes['last_name'])
            && (filled($attributes['email']) || filled($attributes['birthday']) || filled($attributes['phone']) || filled($attributes['home_church_id']));
    }

    protected function findAutomaticPersonMatch(array $personData, ?Church $church): ?Person
    {
        return $this->findPersonByNameChurchBirthday($personData, $church)
            ?? $this->findPersonByNameBirthday($personData);
    }

    protected function findPersonByNameBirthday(array $personData): ?Person
    {
        $firstName = $this->stringValue($personData['first_name'] ?? null);
        $lastName = $this->stringValue($personData['last_name'] ?? null);
        $birthday = $this->dateValue($personData['birthdate'] ?? null);

        if (! $firstName || ! $lastName || ! $birthday) {
            return null;
        }

        return $this->uniquePerson(Person::query()
            ->where('first_name', $firstName)
            ->where('last_name', $lastName)
            ->whereDate('birthday', $birthday));
    }

    protected function findPersonByNameChurchBirthday(array $personData, ?Church $church): ?Person
    {
        $firstName = $this->stringValue($personData['first_name'] ?? null);
        $lastName = $this->stringValue($personData['last_name'] ?? null);
        $birthday = $this->dateValue($personData['birthdate'] ?? null);

        if (! $firstName || ! $lastName || ! $birthday || ! $church) {
            return null;
        }

        return $this->uniquePerson(Person::query()
            ->where('first_name', $firstName)
            ->where('last_name', $lastName)
            ->where('home_church_id', $church->id)
            ->whereDate('birthday', $birthday));
    }

    protected function personReviewCandidates(array $personData, ?Church $church)
    {
        $firstName = $this->stringValue($personData['first_name'] ?? null);
        $lastName = $this->stringValue($personData['last_name'] ?? null);
        $birthday = $this->dateValue($personData['birthdate'] ?? null);
        $phone = PhoneNumber::normalizeForStorage($this->stringValue($personData['phone'] ?? null));
        $email = $this->emailValue($personData['email'] ?? null);

        if (! $firstName || ! $lastName) {
            return collect();
        }

        $candidates = collect();

        if ($birthday) {
            $candidates = $candidates->concat(Person::query()
                ->where('first_name', $firstName)
                ->where('last_name', $lastName)
                ->whereDate('birthday', $birthday)
                ->with('homeChurch')
                ->limit(10)
                ->get());
        }

        if ($church) {
            $candidates = $candidates->concat(Person::query()
                ->where('first_name', $firstName)
                ->where('last_name', $lastName)
                ->where('home_church_id', $church->id)
                ->with('homeChurch')
                ->limit(10)
                ->get());

            if ($phone) {
                $candidates = $candidates->concat(Person::query()
                    ->where('first_name', $firstName)
                    ->where('last_name', $lastName)
                    ->where('home_church_id', $church->id)
                    ->where(fn (Builder $query) => PersonPhone::whereMatches($query, $phone))
                    ->with('homeChurch')
                    ->limit(10)
                    ->get());
            }
        }

        if ($email) {
            $candidates = $candidates->concat(Person::query()
                ->where('first_name', $firstName)
                ->where('last_name', $lastName)
                ->whereRaw('lower(email) = ?', [$email])
                ->with('homeChurch')
                ->limit(10)
                ->get());
        }

        return $candidates->unique('id')->values();
    }

    protected function uniquePerson(Builder $query): ?Person
    {
        $matches = $query->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    protected function personReviewDecision(int $sourcePersonId): ?ImportReviewItem
    {
        if (! $this->reviewRun) {
            return null;
        }

        return ImportReviewItem::query()
            ->where('import_run_id', $this->reviewRun->id)
            ->where('type', ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON)
            ->where('source_key', 'person:'.$sourcePersonId)
            ->whereIn('status', ['approved', 'skipped'])
            ->first();
    }

    protected function recordPersonReviewItem(int $sourcePersonId, array $personData, ?Church $church, array $attributes, string $proposedAction, $candidates, array $warnings): void
    {
        if (! $this->isDryRun() || ! $this->importRun) {
            return;
        }

        ImportReviewItem::query()->updateOrCreate([
            'import_run_id' => $this->importRun->id,
            'source_key' => 'person:'.$sourcePersonId,
        ], [
            'type' => ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON,
            'source_id' => (string) $sourcePersonId,
            'status' => 'pending',
            'proposed_action' => $proposedAction,
            'selected_action' => null,
            'selected_person_id' => null,
            'source_payload' => [
                'person' => $personData,
                'church' => $church ? [
                    'id' => $church->id,
                    'name' => $church->display_name,
                ] : null,
            ],
            'proposed_payload' => $attributes,
            'candidate_payload' => $this->personCandidatePayload($candidates),
            'warnings' => $warnings,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'applied_at' => null,
        ]);
    }

    protected function personCandidatePayload($candidates): array
    {
        return collect($candidates)
            ->map(fn (Person $person) => [
                'id' => $person->id,
                'name' => $person->full_name,
                'email' => $person->email,
                'phone' => $person->formatted_phone,
                'birthday' => $person->birthday?->toDateString(),
                'age' => $person->age,
                'church' => $person->homeChurch?->display_name,
            ])
            ->values()
            ->all();
    }

    protected function findChurchBySignature(?string $name, ?string $city, ?string $state): ?Church
    {
        if (! $name || ! $city || ! $state) {
            return null;
        }

        return Church::query()
            ->get()
            ->first(fn (Church $church) => $this->churchSignature($church->name, $church->address_city, $church->address_state) === $this->churchSignature($name, $city, $state));
    }

    protected function fillBlankAttributes(Model $model, array $attributes): void
    {
        $changed = false;

        foreach ($attributes as $key => $value) {
            if ($model instanceof Person && $key === 'phone') {
                $changed = PersonPhone::fillBlank($model, $value) || $changed;

                continue;
            }

            if (blank($value) || filled($model->getAttribute($key))) {
                continue;
            }

            $model->setAttribute($key, $value);
            $changed = true;
        }

        if ($changed) {
            $model->save();
        }
    }

    protected function baseEventName(string $title, int $year): string
    {
        $name = Str::squish(preg_replace('/\b'.preg_quote((string) $year, '/').'\b/', '', $title) ?? $title);
        $name = trim($name, " -\t\n\r\0\x0B");

        return $name !== '' ? $name : $title;
    }

    protected function eventType(string $name): string
    {
        $normalized = $this->normalize($name);

        return match (true) {
            str_contains($normalized, 'camp') => 'camp',
            str_contains($normalized, 'conference'), str_contains($normalized, 'retreat') => 'conference',
            default => 'other',
        };
    }

    protected function targetAudience(string $name): ?string
    {
        $normalized = $this->normalize($name);

        return match (true) {
            str_contains($normalized, 'youth'), str_contains($normalized, 'teen') => 'teens',
            str_contains($normalized, 'ladies'), str_contains($normalized, 'lady') => 'ladies',
            str_contains($normalized, 'men') => 'men',
            str_contains($normalized, 'family') => 'families',
            str_contains($normalized, 'pastor') => 'pastors',
            default => null,
        };
    }

    protected function eventYearStatus(array $eventData): string
    {
        $endsAt = $this->dateTime($eventData['ends_at'] ?? null) ?? $this->dateTime($eventData['starts_at'] ?? null);

        if (! $endsAt) {
            return 'planned';
        }

        return $endsAt->isPast() ? 'completed' : 'open';
    }

    protected function locationFromEvent(array $eventData): ?string
    {
        $venue = $eventData['venue'] ?? null;

        if (! is_array($venue)) {
            return null;
        }

        $location = collect([
            $this->stringValue($venue['title'] ?? null),
            collect([
                $this->stringValue(data_get($venue, 'address.city')),
                $this->stateValue(data_get($venue, 'address.state')),
            ])->filter()->join(', '),
        ])->filter()->join(' - ');

        return $location ?: null;
    }

    protected function churchSignature(?string $name, ?string $city, ?string $state): string
    {
        return implode('|', [
            $this->normalize((string) $name),
            $this->normalize((string) $city),
            strtoupper((string) $state),
        ]);
    }

    protected function eventIds(): array
    {
        return collect(array_merge(
            preg_split('/\s*,\s*/', (string) $this->option('event-ids')) ?: [],
            (array) $this->option('event-id'),
        ))
            ->map(fn (mixed $value) => trim((string) $value))
            ->filter(fn (string $value) => $value !== '' && strlen($value) <= 249 && ! preg_match('/[\x00-\x1F\x7F]/', $value))
            ->unique()
            ->values()
            ->all();
    }

    protected function dateTime(mixed $value): ?Carbon
    {
        $value = $this->stringValue($value);

        return $value ? Carbon::parse($value) : null;
    }

    protected function dateValue(mixed $value): ?string
    {
        return $this->dateTime($value)?->toDateString();
    }

    protected function stateValue(mixed $value): ?string
    {
        $value = $this->stringValue($value);

        return $value ? strtoupper($value) : null;
    }

    protected function genderValue(mixed $value): ?string
    {
        return match ($this->normalize((string) $this->stringValue($value))) {
            'male', 'm' => 'male',
            'female', 'f' => 'female',
            default => null,
        };
    }

    protected function intValue(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    protected function stringValue(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['value'] ?? $value['title'] ?? $value['name'] ?? null;
        }

        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    protected function emailValue(mixed $value): ?string
    {
        $email = $this->stringValue($value);

        if (! $email) {
            return null;
        }

        $email = strtolower($email);

        if (in_array($email, AppSetting::eventsNwbbcBlockedEmails(), true)) {
            return null;
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    protected function normalize(string $value): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower($value)) ?: '';
    }

    protected function isDryRun(): bool
    {
        return (bool) $this->option('dry-run');
    }

    protected function updateImportRunSummary(): void
    {
        $additional = ['result' => $this->summary];
        if ($this->reviewSnapshotHashes !== []) {
            $additional['review_snapshot_hashes'] = $this->reviewSnapshotHashes;
            $additional['review_snapshot_digest'] = $this->snapshotDigest($this->reviewSnapshotHashes);
        }
        $this->importRun?->forceFill(['summary' => array_merge($this->importRun->summary ?? [], $additional)])->save();
        $this->reportProgress('complete', 1, 1, 'events.nwbbc.com '.($this->isDryRun() ? 'dry run' : 'sync').' complete.');
    }

    protected function reviewSnapshotHash(array $snapshot): string
    {
        unset($snapshot['generated_at'], $snapshot['next_cursor']);

        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    protected function snapshotDigest(array $hashes): string
    {
        ksort($hashes, SORT_STRING);

        return hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR));
    }

    protected function validReviewedSnapshot(array $summary, array $eventIds): bool
    {
        $digest = $summary['review_snapshot_digest'] ?? null;
        $hashes = $summary['review_snapshot_hashes'] ?? null;
        if (! is_string($digest) || preg_match('/^[a-f0-9]{64}$/', $digest) !== 1 || ! is_array($hashes)) {
            return false;
        }
        if (collect($hashes)->keys()->map(fn (mixed $id) => (string) $id)->sort()->values()->all()
            !== collect($eventIds)->map(fn (mixed $id) => (string) $id)->sort()->values()->all()) {
            return false;
        }
        foreach ($hashes as $hash) {
            if (! is_string($hash) || preg_match('/^[a-f0-9]{64}$/', $hash) !== 1) {
                return false;
            }
        }

        return hash_equals($digest, $this->snapshotDigest($hashes));
    }

    protected function reportProgress(string $step, int $current, ?int $total, string $message): void
    {
        if (! $this->importRun) {
            return;
        }

        $this->abortIfCanceled();
        $this->importRun->updateProgress($step, $current, $total, $message);
        $this->importRun->appendOutput($message);
    }

    protected function infoAndReport(string $message): void
    {
        $this->info($message);
        $this->importRun?->appendOutput($message);
    }

    protected function lineAndReport(string $message): void
    {
        $this->line($message);
        $this->importRun?->appendOutput($message);
    }

    protected function warnAndReport(string $message): void
    {
        $this->warn($message);
        $this->importRun?->appendOutput($message);
    }

    protected function abortIfCanceled(): void
    {
        if ($this->importRun && $this->importRun->refresh()->status === 'canceled') {
            throw new EventsNwbbcImportCanceled;
        }
    }
}

class EventsNwbbcImportCanceled extends \RuntimeException {}
