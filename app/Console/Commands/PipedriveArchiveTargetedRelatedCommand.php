<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PipedriveArchiveTargetedRelatedCommand extends Command
{
    protected $signature = 'pipedrive:archive:targeted-related
        {archive : Existing Pipedrive archive directory}
        {--api-key= : Pipedrive API token. Defaults to services.pipedrive.api_key}
        {--include-changelog : Fetch changelogs for selected people, linked organizations, and linked deals}
        {--include-deal-participants : Fetch deal participants for selected deals where participants_count > 1}
        {--sample= : Limit selected Prime/Pre-Prime people for a low-volume sample run}
        {--yes : Skip confirmation prompt}';

    protected $description = 'Add targeted Prime/Pre-Prime related Pipedrive data to an existing local archive';

    protected string $baseUrl = 'https://api.pipedrive.com/v1';

    protected float $windowStartedAt = 0.0;

    protected int $requestsInWindow = 0;

    protected array $failures = [];

    protected array $counts = [];

    public function handle(): int
    {
        $archivePath = $this->archivePath();

        if (! is_dir($archivePath)) {
            $this->error('Archive directory not found: '.$archivePath);

            return self::FAILURE;
        }

        $apiKey = (string) ($this->option('api-key') ?: config('services.pipedrive.api_key'));

        if ($apiKey === '') {
            $this->error('PIPEDRIVE_API_KEY is not configured.');

            return self::FAILURE;
        }

        if (! $this->option('include-changelog') && ! $this->option('include-deal-participants')) {
            $this->error('Choose at least one fetch option: --include-changelog or --include-deal-participants.');

            return self::FAILURE;
        }

        $people = $this->readJsonLines($archivePath.'/records/persons.jsonl');
        $organizations = $this->readJsonLines($archivePath.'/records/organizations.jsonl');
        $deals = $this->readJsonLines($archivePath.'/records/deals.jsonl');
        $primeLabelIds = $this->primeLabelIds($archivePath);

        if ($primeLabelIds === []) {
            $this->error('Could not find Prime/Pre-Prime label IDs in metadata/personFields.jsonl.');

            return self::FAILURE;
        }

        $selectedPeople = $this->selectedPeople($people, $primeLabelIds);
        $sample = $this->sampleLimit();

        if ($sample !== null) {
            $selectedPeople = $this->samplePeople($selectedPeople, $sample);
        }

        $selectedPersonIds = collect($selectedPeople)->pluck('id')->filter()->all();
        $selectedPersonIdSet = array_fill_keys($selectedPersonIds, true);
        $selectedOrganizationIds = collect($selectedPeople)
            ->map(fn (array $person) => $this->linkedId($person['org_id'] ?? null))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $selectedOrganizationIdSet = array_fill_keys($selectedOrganizationIds, true);
        $selectedOrganizations = array_values(array_filter($organizations, fn (array $organization) => isset($selectedOrganizationIdSet[$organization['id'] ?? null])));
        $selectedDeals = array_values(array_filter($deals, function (array $deal) use ($selectedPersonIdSet, $selectedOrganizationIdSet) {
            $personId = $this->linkedId($deal['person_id'] ?? null);
            $organizationId = $this->linkedId($deal['org_id'] ?? null);

            return ($personId && isset($selectedPersonIdSet[$personId]))
                || ($organizationId && isset($selectedOrganizationIdSet[$organizationId]));
        }));
        $participantDeals = array_values(array_filter($selectedDeals, fn (array $deal) => (int) ($deal['participants_count'] ?? 0) > 1));

        $this->writeSelections($archivePath, $selectedPeople, $selectedOrganizations, $selectedDeals, $primeLabelIds, $sample);

        $plannedRequests = 0;

        if ($this->option('include-changelog')) {
            $plannedRequests += count($selectedPeople) + count($selectedOrganizations) + count($selectedDeals);
        }

        if ($this->option('include-deal-participants')) {
            $plannedRequests += count($participantDeals);
        }

        $this->info('Target selection');
        $this->line('Prime/Pre-Prime people: '.count($selectedPeople).($sample !== null ? ' (sample)' : ''));
        $this->line('Linked organizations: '.count($selectedOrganizations));
        $this->line('Linked deals: '.count($selectedDeals));
        $this->line('Deals with > 1 participant: '.count($participantDeals));
        $this->line('Estimated API requests: '.$plannedRequests.' plus pagination for endpoints with multiple pages');

        if (! $this->option('yes') && ! $this->confirm('Fetch targeted data from Pipedrive now?')) {
            $this->writeChecksums($archivePath);
            $this->warn('Selection files were written, but no API fetch was run.');

            return self::SUCCESS;
        }

        $runPath = $archivePath.'/targeted/'.now()->format('Y-m-d-His');
        File::ensureDirectoryExists($runPath);
        $this->windowStartedAt = microtime(true);

        if ($this->option('include-changelog')) {
            $this->archiveChangelog($apiKey, $runPath, 'person', 'persons', $selectedPeople);
            $this->archiveChangelog($apiKey, $runPath, 'organization', 'organizations', $selectedOrganizations);
            $this->archiveChangelog($apiKey, $runPath, 'deal', 'deals', $selectedDeals);
        }

        if ($this->option('include-deal-participants')) {
            $this->archiveRelated($apiKey, $runPath, 'deal_participants', 'deals', 'participants', $participantDeals);
        }

        $manifest = [
            'archive_version' => 1,
            'targeted_run_started_at' => basename($runPath),
            'targeted_run_finished_at' => now()->toIso8601String(),
            'source_archive' => $archivePath,
            'selection' => [
                'labels' => $primeLabelIds,
                'sample' => $sample,
                'people' => count($selectedPeople),
                'organizations' => count($selectedOrganizations),
                'deals' => count($selectedDeals),
                'participant_deals' => count($participantDeals),
            ],
            'options' => [
                'include_changelog' => (bool) $this->option('include-changelog'),
                'include_deal_participants' => (bool) $this->option('include-deal-participants'),
            ],
            'counts' => $this->counts,
            'failures' => $this->failures,
        ];

        $this->writeJson($runPath.'/manifest.json', $manifest);
        $this->writeChecksums($archivePath);

        $this->newLine();
        $this->info('Targeted archive data written to: '.$runPath);

        if ($this->failures !== []) {
            $this->warn(count($this->failures).' failures were recorded in '.$runPath.'/manifest.json.');
        }

        return self::SUCCESS;
    }

    protected function archiveChangelog(string $apiKey, string $runPath, string $type, string $endpointRoot, array $records): void
    {
        $this->archiveRelated($apiKey, $runPath, $type.'_changelog', $endpointRoot, 'changelog', $records);
    }

    protected function archiveRelated(string $apiKey, string $runPath, string $archiveName, string $endpointRoot, string $relation, array $records): void
    {
        $path = $runPath.'/'.$archiveName.'.jsonl';
        $handle = fopen($path, 'wb');

        if (! $handle) {
            $this->recordFailure($endpointRoot.'/{id}/'.$relation, 'Unable to open '.$path);

            return;
        }

        $count = 0;
        $progress = $this->output->createProgressBar(count($records));
        $progress->setFormat('%current%/%max% [%bar%] %percent:3s%% %message%');
        $progress->setMessage($archiveName);
        $progress->start();

        foreach ($records as $record) {
            $id = $record['id'] ?? null;

            if (! $id) {
                $progress->advance();

                continue;
            }

            $endpoint = $endpointRoot.'/'.$id.'/'.$relation;

            try {
                foreach ($this->fetchAll($apiKey, $endpoint) as $row) {
                    fwrite($handle, json_encode([
                        'parent_type' => Str::singular($endpointRoot),
                        'parent_id' => $id,
                        'relation' => $relation,
                        'data' => $row,
                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
                    $count++;
                }
            } catch (\Throwable $exception) {
                $this->recordFailure($endpoint, $exception->getMessage());
            }

            $progress->setMessage($archiveName.' id='.$id);
            $progress->advance();
        }

        $progress->finish();
        $this->newLine();

        fclose($handle);
        $this->counts[$archiveName] = $count;
        $this->line($archiveName.': '.$count.' rows archived');
    }

    protected function fetchAll(string $apiKey, string $endpoint): array
    {
        $start = 0;
        $all = [];

        do {
            $this->throttle();

            $response = Http::baseUrl($this->baseUrl)
                ->acceptJson()
                ->timeout(120)
                ->get($endpoint, [
                    'api_token' => $apiKey,
                    'start' => $start,
                    'limit' => 500,
                ]);

            $this->requestsInWindow++;

            if ($response->status() === 429) {
                $retryAfter = max(1, (int) $response->header('Retry-After', 10));
                sleep($retryAfter);

                continue;
            }

            $response->throw();
            $body = $response->json() ?? [];

            if (! ($body['success'] ?? false)) {
                throw new \RuntimeException('API response did not report success.');
            }

            $rows = $body['data'] ?? [];

            if (is_array($rows)) {
                $all = array_merge($all, $rows);
            }

            $pagination = data_get($body, 'additional_data.pagination', []);
            $start = $pagination['next_start'] ?? null;
        } while (($pagination['more_items_in_collection'] ?? false) && $start !== null);

        return $all;
    }

    protected function writeSelections(string $archivePath, array $people, array $organizations, array $deals, array $primeLabelIds, ?int $sample): void
    {
        File::ensureDirectoryExists($archivePath.'/selections');
        $this->writeJsonLines($archivePath.'/selections/prime_preprime_people.jsonl', $people);
        $this->writeJsonLines($archivePath.'/selections/prime_preprime_organizations.jsonl', $organizations);
        $this->writeJsonLines($archivePath.'/selections/prime_preprime_deals.jsonl', $deals);
        $this->writeJson($archivePath.'/selections/prime_preprime_manifest.json', [
            'written_at' => now()->toIso8601String(),
            'description' => 'Prime/Pre-Prime selection preserved from local Pipedrive archive metadata and person label_ids.',
            'labels' => $primeLabelIds,
            'sample' => $sample,
            'counts' => [
                'people' => count($people),
                'organizations' => count($organizations),
                'deals' => count($deals),
            ],
        ]);
    }

    protected function selectedPeople(array $people, array $primeLabelIds): array
    {
        $ids = array_fill_keys(array_column($primeLabelIds, 'id'), true);

        return array_values(array_filter($people, function (array $person) use ($ids) {
            foreach ($this->labelIds($person) as $labelId) {
                if (isset($ids[$labelId])) {
                    return true;
                }
            }

            return false;
        }));
    }

    protected function samplePeople(array $people, int $limit): array
    {
        usort($people, fn (array $a, array $b) => $this->engagementScore($b) <=> $this->engagementScore($a));

        return array_slice($people, 0, $limit);
    }

    protected function engagementScore(array $person): int
    {
        return ((int) ($person['activities_count'] ?? 0) * 10)
            + ((int) ($person['notes_count'] ?? 0) * 5)
            + ((int) ($person['files_count'] ?? 0) * 3)
            + (int) ($person['open_deals_count'] ?? 0)
            + (int) ($person['closed_deals_count'] ?? 0)
            + (int) ($person['participant_open_deals_count'] ?? 0)
            + (int) ($person['participant_closed_deals_count'] ?? 0);
    }

    protected function primeLabelIds(string $archivePath): array
    {
        $fields = $this->readJsonLines($archivePath.'/metadata/personFields.jsonl');
        $labels = [];

        foreach ($fields as $field) {
            if (! in_array($field['key'] ?? null, ['label', 'label_ids'], true)) {
                continue;
            }

            foreach ($field['options'] ?? [] as $option) {
                $label = (string) ($option['label'] ?? '');

                if ($label === 'Prime' || str_starts_with($label, 'Pre-Prime')) {
                    $labels[(int) $option['id']] = [
                        'id' => (int) $option['id'],
                        'label' => $label,
                    ];
                }
            }
        }

        return array_values($labels);
    }

    protected function labelIds(array $record): array
    {
        if (isset($record['label_ids']) && is_array($record['label_ids'])) {
            return array_map('intval', $record['label_ids']);
        }

        return isset($record['label']) ? [(int) $record['label']] : [];
    }

    protected function linkedId(mixed $value): ?int
    {
        if (is_array($value) && isset($value['value'])) {
            return (int) $value['value'];
        }

        return is_numeric($value) ? (int) $value : null;
    }

    protected function readJsonLines(string $path): array
    {
        if (! is_file($path)) {
            throw new \RuntimeException('Archive file not found: '.$path);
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

            $row = json_decode($line, true);

            if (! is_array($row)) {
                throw new \RuntimeException('Invalid JSONL row in '.$path);
            }

            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    protected function writeJsonLines(string $path, array $rows): void
    {
        $handle = fopen($path, 'wb');

        if (! $handle) {
            throw new \RuntimeException('Unable to write '.$path);
        }

        foreach ($rows as $row) {
            fwrite($handle, json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        }

        fclose($handle);
    }

    protected function writeJson(string $path, array $data): void
    {
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }

    protected function writeChecksums(string $archivePath): void
    {
        $checksums = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($archivePath, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $relativePath = Str::after($file->getPathname(), $archivePath.'/');

            if ($relativePath === 'checksums.sha256') {
                continue;
            }

            $checksums[] = hash_file('sha256', $file->getPathname()).'  '.$relativePath;
        }

        sort($checksums);
        file_put_contents($archivePath.'/checksums.sha256', implode("\n", $checksums)."\n");
    }

    protected function throttle(): void
    {
        $elapsed = microtime(true) - $this->windowStartedAt;

        if ($elapsed >= 10) {
            $this->windowStartedAt = microtime(true);
            $this->requestsInWindow = 0;

            return;
        }

        if ($this->requestsInWindow < 90) {
            return;
        }

        usleep((int) max(0, (10 - $elapsed) * 1000000));
        $this->windowStartedAt = microtime(true);
        $this->requestsInWindow = 0;
    }

    protected function recordFailure(string $endpoint, string $message): void
    {
        $this->failures[] = [
            'endpoint' => $endpoint,
            'message' => $message,
        ];
    }

    protected function archivePath(): string
    {
        $path = (string) $this->argument('archive');

        return str_starts_with($path, '/') ? $path : base_path($path);
    }

    protected function sampleLimit(): ?int
    {
        $sample = $this->option('sample');

        if ($sample === null || $sample === '') {
            return null;
        }

        return max(1, (int) $sample);
    }
}
