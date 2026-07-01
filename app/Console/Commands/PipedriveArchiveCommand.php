<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PipedriveArchiveCommand extends Command
{
    protected $signature = 'pipedrive:archive
        {--api-key= : Pipedrive API token. Defaults to services.pipedrive.api_key}
        {--output= : Archive directory. Defaults to storage/app/private/pipedrive-archives/{timestamp}}
        {--include-file-downloads : Download file binaries after exporting file metadata}
        {--include-related : Export per-record related endpoints such as changelogs, followers, and participants}
        {--skip-file-downloads : Export file metadata but do not download file binaries}
        {--skip-related : Export top-level records only, without per-record related endpoints}';

    protected $description = 'Archive raw Pipedrive data locally for account-closure safety';

    protected string $baseUrl = 'https://api.pipedrive.com/v1';

    protected int $requestsInWindow = 0;

    protected float $windowStartedAt = 0.0;

    protected array $manifest = [];

    protected array $counts = [];

    protected array $failures = [];

    protected array $recordIds = [];

    protected array $fileRecords = [];

    protected array $topLevelEndpoints = [
        'metadata/users' => 'users',
        'metadata/pipelines' => 'pipelines',
        'metadata/stages' => 'stages',
        'metadata/currencies' => 'currencies',
        'metadata/organizationFields' => 'organizationFields',
        'metadata/personFields' => 'personFields',
        'metadata/dealFields' => 'dealFields',
        'metadata/activityFields' => 'activityFields',
        'metadata/productFields' => 'productFields',
        'metadata/activityTypes' => 'activityTypes',
        'metadata/leadLabels' => 'leadLabels',
        'records/organizations' => 'organizations',
        'records/persons' => 'persons',
        'records/deals' => 'deals',
        'records/leads' => 'leads',
        'records/activities' => 'activities',
        'records/notes' => 'notes',
        'records/files' => 'files',
        'records/products' => 'products',
    ];

    protected array $relatedEndpoints = [
        'organizations' => ['persons', 'deals', 'activities', 'notes', 'files', 'followers', 'changelog'],
        'persons' => ['deals', 'activities', 'notes', 'files', 'followers', 'changelog'],
        'deals' => ['activities', 'notes', 'files', 'followers', 'participants', 'products', 'changelog'],
        'products' => ['deals'],
    ];

    public function handle(): int
    {
        $apiKey = (string) ($this->option('api-key') ?: config('services.pipedrive.api_key'));

        if ($apiKey === '') {
            $this->error('PIPEDRIVE_API_KEY is not configured.');

            return self::FAILURE;
        }

        $this->windowStartedAt = microtime(true);
        $outputPath = $this->archivePath();
        $this->ensureDirectory($outputPath);
        $this->ensureDirectory($outputPath.'/metadata');
        $this->ensureDirectory($outputPath.'/records');
        $this->ensureDirectory($outputPath.'/related');
        $this->ensureDirectory($outputPath.'/files');

        $this->manifest = [
            'archive_version' => 1,
            'export_started_at' => now()->toIso8601String(),
            'export_finished_at' => null,
            'base_url' => $this->baseUrl,
            'options' => [
                'download_files' => $this->shouldDownloadFiles(),
                'include_related' => $this->shouldIncludeRelated(),
            ],
            'endpoints_exported' => [],
            'counts' => [],
            'failures' => [],
        ];

        $this->info('Archiving Pipedrive top-level endpoints...');

        $progress = $this->output->createProgressBar(count($this->topLevelEndpoints));
        $progress->setFormat('%current%/%max% [%bar%] %percent:3s%% %message%');
        $progress->setMessage('starting');
        $progress->start();

        foreach ($this->topLevelEndpoints as $archiveName => $endpoint) {
            $progress->setMessage($archiveName);
            $count = $this->archiveEndpoint($apiKey, $outputPath, $archiveName, $endpoint, reportLine: false);
            $progress->setMessage($archiveName.': '.$count.' archived');
            $progress->advance();
        }

        $progress->finish();
        $this->newLine();

        if ($this->shouldIncludeRelated()) {
            $this->archiveRelatedEndpoints($apiKey, $outputPath);
        }

        if ($this->shouldDownloadFiles()) {
            $this->downloadFiles($apiKey, $outputPath);
        }

        $this->manifest['export_finished_at'] = now()->toIso8601String();
        $this->manifest['counts'] = $this->counts;
        $this->manifest['failures'] = $this->failures;

        $this->writeJson($outputPath.'/manifest.json', $this->manifest);
        $this->writeChecksums($outputPath);

        $this->newLine();
        $this->info('Pipedrive archive complete: '.$outputPath);

        if ($this->failures !== []) {
            $this->warn(count($this->failures).' failures were recorded in manifest.json.');
        }

        return self::SUCCESS;
    }

    protected function archiveEndpoint(string $apiKey, string $outputPath, string $archiveName, string $endpoint, array $params = [], ?array $parent = null, bool $append = false, bool $reportLine = true): int
    {
        $relativePath = $archiveName.'.jsonl';
        $absolutePath = $outputPath.'/'.$relativePath;
        $handle = fopen($absolutePath, $append ? 'ab' : 'wb');

        if (! $handle) {
            $this->recordFailure($endpoint, $params, 'Unable to open archive file: '.$relativePath, $parent);

            return 0;
        }

        $count = 0;
        $start = 0;
        $page = 1;
        $limit = 500;

        try {
            do {
                $response = $this->request($apiKey, $endpoint, array_merge($params, [
                    'start' => $start,
                    'limit' => $limit,
                ]));

                if (! ($response['success'] ?? false)) {
                    $this->recordFailure($endpoint, $params, 'API response did not report success', $parent);
                    break;
                }

                $rows = $response['data'] ?? [];

                if (! is_array($rows)) {
                    $rows = [];
                }

                foreach ($rows as $row) {
                    $wrapped = $parent ? array_merge($parent, ['data' => $row]) : $row;
                    fwrite($handle, json_encode($wrapped, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
                    $count++;

                    if (! $parent && isset($row['id'])) {
                        $root = basename($archiveName);
                        $this->recordIds[$root][] = $row['id'];
                    }

                    if (! $parent && $archiveName === 'records/files') {
                        $this->fileRecords[] = $row;
                    }
                }

                $pagination = data_get($response, 'additional_data.pagination', []);
                $start = $pagination['next_start'] ?? null;
                $page++;
            } while (($pagination['more_items_in_collection'] ?? false) && $start !== null);
        } catch (\Throwable $exception) {
            $this->recordFailure($endpoint, $params, $exception->getMessage(), $parent);
        } finally {
            fclose($handle);
        }

        $this->counts[$archiveName] = ($this->counts[$archiveName] ?? 0) + $count;
        if (! $append) {
            $this->manifest['endpoints_exported'][] = [
                'archive' => $relativePath,
                'endpoint' => $endpoint,
                'params' => $this->safeParams($params),
                'parent' => $parent,
                'count' => $count,
            ];

            if ($reportLine) {
                $this->line($archiveName.': '.$count.' archived');
            }
        }

        return $count;
    }

    protected function archiveRelatedEndpoints(string $apiKey, string $outputPath): void
    {
        $this->newLine();
        $this->info('Archiving related endpoints...');

        foreach ($this->relatedEndpoints as $root => $related) {
            $this->line($root.': archiving related data for '.count($this->recordIds[$root] ?? []).' records');

            foreach ($this->recordIds[$root] ?? [] as $id) {
                foreach ($related as $relation) {
                    $endpoint = $root.'/'.$id.'/'.$relation;
                    $archiveName = 'related/'.Str::singular($root).'_'.$relation;

                    if (! collect($this->manifest['endpoints_exported'])->contains(fn (array $entry) => $entry['archive'] === $archiveName.'.jsonl')) {
                        $this->manifest['endpoints_exported'][] = [
                            'archive' => $archiveName.'.jsonl',
                            'endpoint_template' => $root.'/{id}/'.$relation,
                            'params' => [],
                            'count' => null,
                        ];
                    }

                    $this->archiveEndpoint($apiKey, $outputPath, $archiveName, $endpoint, [], [
                        'parent_type' => Str::singular($root),
                        'parent_id' => $id,
                        'relation' => $relation,
                    ], true);
                }
            }
        }
    }

    protected function downloadFiles(string $apiKey, string $outputPath): void
    {
        $this->newLine();
        $this->info('Downloading Pipedrive files...');

        $downloaded = 0;
        $skipped = 0;

        foreach ($this->fileRecords as $file) {
            $fileId = $file['id'] ?? null;

            if (! $fileId) {
                $skipped++;

                continue;
            }

            $fileName = $this->safeFilename((string) ($file['file_name'] ?? 'pipedrive-file'));
            $relativePath = 'files/'.$fileId.'-'.$fileName;
            $absolutePath = $outputPath.'/'.$relativePath;

            try {
                $this->throttle();

                $response = Http::baseUrl($this->baseUrl)
                    ->timeout(300)
                    ->withOptions(['allow_redirects' => true])
                    ->sink($absolutePath)
                    ->get('files/'.$fileId.'/download', ['api_token' => $apiKey]);

                $this->requestsInWindow++;

                if (! $response->successful()) {
                    @unlink($absolutePath);
                    $this->recordFailure('files/'.$fileId.'/download', [], 'HTTP '.$response->status(), ['file_id' => $fileId]);
                    $skipped++;

                    continue;
                }

                $downloaded++;
            } catch (\Throwable $exception) {
                @unlink($absolutePath);
                $this->recordFailure('files/'.$fileId.'/download', [], $exception->getMessage(), ['file_id' => $fileId]);
                $skipped++;
            }
        }

        $this->counts['file_downloads'] = $downloaded;
        $this->counts['file_download_failures'] = $skipped;
        $this->line('file_downloads: '.$downloaded.' downloaded, '.$skipped.' skipped');
    }

    protected function request(string $apiKey, string $endpoint, array $params = []): array
    {
        $this->throttle();

        $response = Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->timeout(120)
            ->get($endpoint, array_merge($params, ['api_token' => $apiKey]));

        $this->requestsInWindow++;

        if ($response->status() === 429) {
            $retryAfter = max(1, (int) $response->header('Retry-After', 10));

            $this->newLine();
            $this->warn(sprintf(
                'Pipedrive rate limit hit while requesting %s; retrying in %s.',
                $endpoint,
                $this->durationForHumans($retryAfter),
            ));

            sleep($retryAfter);

            return $this->request($apiKey, $endpoint, $params);
        }

        return $this->jsonResponse($response);
    }

    protected function jsonResponse(Response $response): array
    {
        $response->throw();

        return $response->json() ?? [];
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

    protected function durationForHumans(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $remainingSeconds = $seconds % 60;
        $parts = [];

        if ($hours > 0) {
            $parts[] = $hours.'h';
        }

        if ($minutes > 0) {
            $parts[] = $minutes.'m';
        }

        if ($remainingSeconds > 0 || $parts === []) {
            $parts[] = $remainingSeconds.'s';
        }

        return implode(' ', $parts);
    }

    protected function archivePath(): string
    {
        $output = (string) $this->option('output');

        if ($output !== '') {
            return str_starts_with($output, '/') ? $output : base_path($output);
        }

        return storage_path('app/private/pipedrive-archives/'.now()->format('Y-m-d-His'));
    }

    protected function shouldDownloadFiles(): bool
    {
        return (bool) $this->option('include-file-downloads') && ! $this->option('skip-file-downloads');
    }

    protected function shouldIncludeRelated(): bool
    {
        return (bool) $this->option('include-related') && ! $this->option('skip-related');
    }

    protected function ensureDirectory(string $path): void
    {
        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }

    protected function writeJson(string $path, array $data): void
    {
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }

    protected function writeChecksums(string $outputPath): void
    {
        $checksums = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($outputPath, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $relativePath = Str::after($file->getPathname(), $outputPath.'/');

            if ($relativePath === 'checksums.sha256') {
                continue;
            }

            $checksums[] = hash_file('sha256', $file->getPathname()).'  '.$relativePath;
        }

        sort($checksums);
        file_put_contents($outputPath.'/checksums.sha256', implode("\n", $checksums)."\n");
    }

    protected function recordFailure(string $endpoint, array $params, string $message, ?array $parent = null): void
    {
        $this->failures[] = [
            'endpoint' => $endpoint,
            'params' => $this->safeParams($params),
            'parent' => $parent,
            'message' => $message,
        ];
    }

    protected function safeParams(array $params): array
    {
        unset($params['api_token']);

        return $params;
    }

    protected function safeFilename(string $filename): string
    {
        $filename = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename), '-');

        return $filename !== '' ? Str::limit($filename, 180, '') : 'pipedrive-file';
    }
}
