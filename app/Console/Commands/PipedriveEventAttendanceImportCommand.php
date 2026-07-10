<?php

namespace App\Console\Commands;

use App\Models\Church;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventYear;
use App\Models\ExternalReference;
use App\Models\ImportRun;
use App\Models\Person;
use App\Services\EventAttendanceStatusRecorder;
use App\Support\LocalDateTime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class PipedriveEventAttendanceImportCommand extends Command
{
    protected $signature = 'pipedrive:import-event-attendance {--api-key=} {--dry-run} {--archive=} {--import-run-id=}';

    protected $description = 'Import event attendance from Pipedrive deals and activities using event title mappings';

    protected string $baseUrl = 'https://api.pipedrive.com/v1';

    protected ?ImportRun $importRun = null;

    protected array $archiveRecords = [];

    protected array $summary = [
        'matched' => 0,
        'created' => 0,
        'skipped' => 0,
        'duplicates' => 0,
    ];

    protected array $eventAliases = [
        'Youth Conference' => [
            '/^YC\s*\d{2}\b/i',
            '/^\d{4}\s+YC\b/i',
            '/^NBBC:\s*YC\b/i',
        ],
        'Old Paths Conference' => [
            '/^OP\s*\d{2}\b/i',
            '/^NBBC:\s*OP$/i',
            '/^OP Registration Form$/i',
            '/^Old Paths Attendance$/i',
        ],
        'CRBC Teen Camp' => [
            '/^CRBC\s*\d{2}\b/i',
            '/^\d{4}\s+CRBC Attendance$/i',
            '/^\d{4}\s+Teen Camp Attendance$/i',
            '/^CRBC:\s*Spanish Camp$/i',
            '/^CBRC:\s*Spanish Camp$/i',
        ],
        'Kyte River Camps' => [
            '/^KRRC\s*\d{2}\b/i',
            '/^KRRC:\s*(Junior\/Teen|JR\/TEEN|Teen [123]|TEEN [123]|WEEK 3)$/i',
        ],
        'Ladies Retreat' => [
            '/^LADIES\s*\d{2}\b/i',
        ],
        'Family Camp' => [
            '/^FAMILY\s*\d{2}\b/i',
        ],
        'Young Adult Retreat' => [
            '/^YA\s*\d{2}\b/i',
        ],
        'Men\'s Retreat' => [
            '/^MENS\s*\d{2}\b/i',
        ],
        'Sportsman\'s Shoot' => [
            '/^SHOOT\s*\d{2}\b/i',
        ],
    ];

    protected array $attendanceActivityPatterns = [
        '/^NBBC:\s*YC$/i',
        '/^NBBC:\s*OP$/i',
        '/^OP Registration Form$/i',
        '/^Old Paths Attendance$/i',
        '/^\d{4}\s+CRBC Attendance$/i',
        '/^\d{4}\s+Teen Camp Attendance$/i',
        '/^CRBC:\s*Spanish Camp$/i',
        '/^CBRC:\s*Spanish Camp$/i',
        '/^KRRC:\s*(Junior\/Teen|JR\/TEEN|Teen [123]|TEEN [123]|WEEK 3)$/i',
    ];

    public function handle(): int
    {
        $apiKey = (string) $this->option('api-key');
        $archivePath = $this->archivePath();
        $this->importRun = $this->option('import-run-id') ? ImportRun::find((int) $this->option('import-run-id')) : null;

        try {
            $this->abortIfCanceled();

            if ($archivePath === null && $apiKey === '') {
                $this->error('The --api-key option is required.');

                return self::FAILURE;
            }

            if ($archivePath !== null) {
                $this->loadArchive($archivePath);
            }

            $this->infoAndReport('Starting Pipedrive event attendance '.($this->isDryRun() ? 'dry run' : 'import').'.');
            $this->reportProgress('starting', 0, null, 'Loading Pipedrive deals and activities.');

            $deals = $this->fetchAll('deals');
            $dealTargets = $this->dealTargets($deals);
            $activities = $this->fetchAll('activities');
            $records = collect()
                ->merge(collect($deals)->map(fn (array $deal) => $this->recordFromDeal($deal)))
                ->merge(collect($activities)->map(fn (array $activity) => $this->recordFromActivity($activity, $dealTargets)))
                ->filter()
                ->values();

            $total = $records->count();
            $this->reportProgress('mapping', 0, $total, 'Mapping '.number_format($total).' Pipedrive event candidates.');

            foreach ($records as $index => $record) {
                $this->abortIfCanceled();
                $this->processRecord($record);
                $current = $index + 1;

                if ($current === $total || $current % 100 === 0) {
                    $this->reportProgress('mapping', $current, $total, 'Mapped '.number_format($current).' of '.number_format($total).' event candidates.');
                }
            }

            $this->newLine();
            $this->infoAndReport($this->isDryRun() ? 'Event attendance dry-run summary' : 'Event attendance import summary');
            $this->table(['Metric', 'Count'], collect($this->summary)->map(fn (int $count, string $metric) => [str($metric)->title(), $count])->values()->all());
            $this->updateImportRunSummary();

            return self::SUCCESS;
        } catch (PipedriveEventAttendanceImportCanceled) {
            $this->warnAndReport('Pipedrive event attendance '.($this->isDryRun() ? 'dry run' : 'import').' canceled.');

            return self::FAILURE;
        }
    }

    protected function processRecord(array $record): void
    {
        $attendanceStatus = $this->attendanceStatus($record);

        if (! $attendanceStatus) {
            $this->skip($record, $record['source_type'] === 'deal' ? 'non-attending deal status' : 'not an attendance activity');

            return;
        }

        $event = $this->matchedEvent($record['title']);

        if (! $event) {
            $this->skip($record, 'no matching base event');

            return;
        }

        $year = $this->inferYear($record);

        if (! $year) {
            $this->skip($record, 'no event year inferred');

            return;
        }

        $personId = $record['person_pipedrive_id'] ? $this->personIdForPipedrive($record['person_pipedrive_id']) : null;
        $churchId = $record['church_pipedrive_id'] ? $this->churchIdForPipedrive($record['church_pipedrive_id']) : null;

        if (! $personId && ! $churchId) {
            $this->skip($record, 'no linked CRM person or church');

            return;
        }

        $this->summary['matched']++;
        $eventYear = $this->eventYear($event, $year, $record);
        $targets = $personId
            ? [['type' => 'person', 'person_id' => $personId, 'church_id' => $churchId]]
            : [['type' => 'church', 'person_id' => null, 'church_id' => $churchId]];

        foreach ($targets as $target) {
            $externalId = $record['source_type'].':'.$record['source_id'].':'.$target['type'].':'.($target['person_id'] ?? $target['church_id']);
            $existingReference = $this->existingExternalReference($externalId);
            $existingAttendance = $existingReference
                ? EventAttendance::query()->find($existingReference->referencable_id)
                : $this->existingAttendance($eventYear, $target);

            if ($existingAttendance) {
                if (! $this->isDryRun()) {
                    $reference = $existingReference ?: $this->syncExternalReference($existingAttendance, $externalId, [
                        'pipedrive_type' => $record['source_type'],
                        'pipedrive_id' => $record['source_id'],
                        'title' => $record['title'],
                    ]);

                    if (! $existingAttendance->external_reference_id) {
                        $existingAttendance->update(['external_reference_id' => $reference->id]);
                    }

                    app(EventAttendanceStatusRecorder::class)->record(
                        attendance: $existingAttendance->refresh(),
                        status: $attendanceStatus,
                        occurredAt: $record['occurred_at'],
                        source: 'pipedrive_event_attendance',
                        externalReference: $reference,
                        metadata: [
                            'pipedrive_type' => $record['source_type'],
                            'pipedrive_id' => $record['source_id'],
                            'title' => $record['title'],
                        ],
                    );
                }

                $this->summary['duplicates']++;
                $this->lineAndReport('SKIP duplicate '.$externalId.' -> '.$eventYear->display_name);

                continue;
            }

            $this->lineAndReport(($this->isDryRun() ? 'WOULD CREATE ' : 'CREATE ').$target['type'].' attendance ('.$attendanceStatus.') for '.$eventYear->display_name.' from '.$record['source_type'].' #'.$record['source_id'].' "'.$record['title'].'"');

            if (! $this->isDryRun()) {
                $attendance = EventAttendance::create([
                    'event_id' => $event->id,
                    'event_year_id' => $eventYear->id,
                    'person_id' => $target['person_id'],
                    'church_id' => $target['church_id'],
                    'status' => $attendanceStatus,
                    'occurred_at' => $record['occurred_at'],
                    'source' => 'pipedrive_event_attendance',
                ]);
                $reference = $this->syncExternalReference($attendance, $externalId, [
                    'pipedrive_type' => $record['source_type'],
                    'pipedrive_id' => $record['source_id'],
                    'title' => $record['title'],
                ]);
                $attendance->update(['external_reference_id' => $reference->id]);
                app(EventAttendanceStatusRecorder::class)->record(
                    attendance: $attendance->refresh(),
                    status: $attendanceStatus,
                    occurredAt: $record['occurred_at'],
                    source: 'pipedrive_event_attendance',
                    externalReference: $reference,
                    metadata: [
                        'pipedrive_type' => $record['source_type'],
                        'pipedrive_id' => $record['source_id'],
                        'title' => $record['title'],
                    ],
                );
            }

            $this->summary['created']++;
        }
    }

    protected function recordFromDeal(array $deal): ?array
    {
        $id = (int) ($deal['id'] ?? 0);
        $title = $this->stringValue($deal['title'] ?? null);

        if ($id <= 0 || ! $title) {
            return null;
        }

        return [
            'source_type' => 'deal',
            'source_id' => $id,
            'title' => $title,
            'occurred_at' => $this->dateTimeValue($deal['won_time'] ?? null)
                ?? $this->dateTimeValue($deal['close_time'] ?? null)
                ?? $this->dateTimeValue($deal['update_time'] ?? null)
                ?? $this->dateTimeValue($deal['add_time'] ?? null),
            'pipedrive_status' => $this->stringValue($deal['status'] ?? null),
            'person_pipedrive_id' => $this->linkedEntityId($deal['person_id'] ?? null),
            'church_pipedrive_id' => $this->linkedEntityId($deal['org_id'] ?? null),
        ];
    }

    protected function recordFromActivity(array $activity, array $dealTargets): ?array
    {
        $id = (int) ($activity['id'] ?? 0);
        $title = $this->stringValue($activity['subject'] ?? null) ?? $this->stringValue($activity['type_name'] ?? null);

        if ($id <= 0 || ! $title) {
            return null;
        }

        $dealId = $this->linkedEntityId($activity['deal_id'] ?? null);
        $dealTarget = $dealId ? ($dealTargets[$dealId] ?? []) : [];

        return [
            'source_type' => 'activity',
            'source_id' => $id,
            'title' => $title,
            'occurred_at' => $this->activityOccurredAt($activity),
            'pipedrive_status' => $activity['done'] ?? null,
            'person_pipedrive_id' => $this->linkedEntityId($activity['person_id'] ?? null) ?? ($dealTarget['person_pipedrive_id'] ?? null),
            'church_pipedrive_id' => $this->linkedEntityId($activity['org_id'] ?? null) ?? ($dealTarget['church_pipedrive_id'] ?? null),
        ];
    }

    protected function dealTargets(array $deals): array
    {
        return collect($deals)
            ->mapWithKeys(fn (array $deal) => [(int) ($deal['id'] ?? 0) => [
                'person_pipedrive_id' => $this->linkedEntityId($deal['person_id'] ?? null),
                'church_pipedrive_id' => $this->linkedEntityId($deal['org_id'] ?? null),
            ]])
            ->filter(fn (array $target, int $id) => $id > 0)
            ->all();
    }

    protected function matchedEvent(string $title): ?Event
    {
        $normalizedTitle = $this->normalize($title);
        $events = Event::query()->where('active', true)->orWhereNull('active')->orderBy('name')->get();

        foreach ($this->eventAliases as $eventName => $patterns) {
            foreach ($patterns as $pattern) {
                if (! preg_match($pattern, $title)) {
                    continue;
                }

                $event = $events->first(fn (Event $event) => $event->name === $eventName);

                if ($event) {
                    return $event;
                }
            }
        }

        foreach ($events as $event) {
            if (str_contains($normalizedTitle, $this->normalize($event->name))) {
                return $event;
            }
        }

        return null;
    }

    protected function inferYear(array $record): ?int
    {
        if ($year = $this->yearFromTitle($record['title'])) {
            return $year;
        }

        if ($record['occurred_at']) {
            return (int) date('Y', strtotime($record['occurred_at']));
        }

        return null;
    }

    protected function yearFromTitle(string $title): ?int
    {
        if (preg_match('/^(YC|OP|CRBC|KRRC|LADIES|FAMILY|YA|MENS|SHOOT)\s*(\d{2})\b/i', $title, $matches)) {
            return 2000 + (int) $matches[2];
        }

        return preg_match('/\b(19|20)\d{2}\b/', $title, $matches) ? (int) $matches[0] : null;
    }

    protected function attendanceStatus(array $record): ?string
    {
        if ($record['source_type'] === 'activity') {
            return $this->isAttendanceActivity($record['title']) ? 'attended' : null;
        }

        return match ($record['pipedrive_status'] ?? null) {
            'lost' => null,
            'open' => 'registered',
            default => 'attended',
        };
    }

    protected function isAttendanceActivity(string $title): bool
    {
        return (bool) collect($this->attendanceActivityPatterns)
            ->first(fn (string $pattern): bool => (bool) preg_match($pattern, $title));
    }

    protected function eventYear(Event $event, int $year, array $record): EventYear
    {
        if ($this->isDryRun()) {
            $eventYear = EventYear::query()->firstOrNew([
                'event_id' => $event->id,
                'year' => $year,
            ], [
                'status' => 'completed',
                'source' => 'pipedrive_event_attendance',
                'starts_at' => $record['occurred_at'],
            ]);
            $eventYear->setRelation('event', $event);

            return $eventYear;
        }

        return EventYear::query()->firstOrCreate([
            'event_id' => $event->id,
            'year' => $year,
        ], [
            'status' => 'completed',
            'source' => 'pipedrive_event_attendance',
            'starts_at' => $record['occurred_at'],
        ]);
    }

    protected function existingAttendance(EventYear $eventYear, array $target): ?EventAttendance
    {
        if (! $eventYear->exists) {
            return null;
        }

        return $eventYear->attendances()
            ->when($target['person_id'], fn ($query) => $query->where('person_id', $target['person_id']))
            ->when(! $target['person_id'], fn ($query) => $query->whereNull('person_id')->where('church_id', $target['church_id']))
            ->first();
    }

    protected function existingExternalReference(string $externalId): ?ExternalReference
    {
        return ExternalReference::query()
            ->where('source', 'pipedrive_event_attendance')
            ->where('external_id', $externalId)
            ->where('referencable_type', EventAttendance::class)
            ->first();
    }

    protected function syncExternalReference(EventAttendance $attendance, string $externalId, array $metadata): ExternalReference
    {
        return ExternalReference::query()->updateOrCreate([
            'source' => 'pipedrive_event_attendance',
            'external_id' => $externalId,
            'referencable_type' => EventAttendance::class,
        ], [
            'referencable_id' => $attendance->id,
            'metadata' => $metadata,
            'last_synced_at' => now(),
        ]);
    }

    protected function personIdForPipedrive(int $pipedriveId): ?int
    {
        return ExternalReference::query()
            ->where('source', 'pipedrive')
            ->where('external_id', (string) $pipedriveId)
            ->where('referencable_type', Person::class)
            ->value('referencable_id');
    }

    protected function churchIdForPipedrive(int $pipedriveId): ?int
    {
        return ExternalReference::query()
            ->where('source', 'pipedrive')
            ->where('external_id', (string) $pipedriveId)
            ->where('referencable_type', Church::class)
            ->value('referencable_id');
    }

    protected function skip(array $record, string $reason): void
    {
        $this->summary['skipped']++;
        $this->lineAndReport('SKIP '.$record['source_type'].' #'.$record['source_id'].' "'.$record['title'].'": '.$reason.'.');
    }

    protected function fetchAll(string $endpoint, int $limit = 500): array
    {
        if ($this->archiveRecords !== []) {
            return $this->archiveRecords[$endpoint] ?? [];
        }

        $start = 0;
        $all = [];

        do {
            $response = Http::baseUrl($this->baseUrl)
                ->acceptJson()
                ->timeout(60)
                ->get($endpoint, [
                    'api_token' => $this->option('api-key'),
                    'start' => $start,
                    'limit' => $limit,
                ]);

            $response->throw();
            $json = $response->json();
            $all = array_merge($all, $json['data'] ?? []);
            $pagination = data_get($json, 'additional_data.pagination', []);
            $start = $pagination['next_start'] ?? null;
        } while (($pagination['more_items_in_collection'] ?? false) && $start !== null);

        return $all;
    }

    protected function loadArchive(string $archivePath): void
    {
        if (! is_dir($archivePath)) {
            throw new \InvalidArgumentException('Archive directory not found: '.$archivePath);
        }

        $this->archiveRecords = [
            'deals' => $this->readArchiveJsonLinesIfExists($archivePath.'/records/deals.jsonl'),
            'activities' => $this->readArchiveJsonLinesIfExists($archivePath.'/records/activities.jsonl'),
        ];
        $this->lineAndReport('Archive loaded: '.count($this->archiveRecords['deals']).' deals, '.count($this->archiveRecords['activities']).' activities.');
    }

    protected function readArchiveJsonLinesIfExists(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $rows = [];
        $handle = fopen($path, 'rb');

        if (! $handle) {
            throw new \RuntimeException('Unable to open archive file: '.$path);
        }

        while (($line = fgets($handle)) !== false) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $decoded = json_decode($line, true);

            if (is_array($decoded)) {
                $rows[] = $decoded;
            }
        }

        fclose($handle);

        return $rows;
    }

    protected function activityOccurredAt(array $activity): ?string
    {
        $dueDate = $this->stringValue($activity['due_date'] ?? null);
        $dueTime = $this->stringValue($activity['due_time'] ?? null) ?: '00:00:00';

        return $this->dateTimeValue($dueDate ? trim($dueDate.' '.$dueTime) : null)
            ?? $this->dateTimeValue($activity['marked_as_done_time'] ?? null)
            ?? $this->dateTimeValue($activity['add_time'] ?? null);
    }

    protected function linkedEntityId(mixed $value): ?int
    {
        if (is_array($value)) {
            $value = $value['value'] ?? $value['id'] ?? null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    protected function dateTimeValue(mixed $value): ?string
    {
        $value = $this->stringValue($value);

        if ($value === null) {
            return null;
        }

        return LocalDateTime::fromInput($value)?->toDateTimeString();
    }

    protected function stringValue(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['label'] ?? $value['name'] ?? $value['value'] ?? null;
        }

        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    protected function normalize(string $value): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower($value)) ?: '';
    }

    protected function archivePath(): ?string
    {
        $archive = trim((string) $this->option('archive'));

        if ($archive === '') {
            return null;
        }

        return str_starts_with($archive, '/') ? $archive : base_path($archive);
    }

    protected function isDryRun(): bool
    {
        return (bool) $this->option('dry-run');
    }

    protected function updateImportRunSummary(): void
    {
        $this->importRun?->forceFill(['summary' => $this->summary])->save();
        $this->reportProgress('complete', 1, 1, 'Pipedrive event attendance '.($this->isDryRun() ? 'dry run' : 'import').' complete.');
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
        if ($this->importRun?->refresh()->status === 'canceled') {
            throw new PipedriveEventAttendanceImportCanceled;
        }
    }
}

class PipedriveEventAttendanceImportCanceled extends \RuntimeException {}
