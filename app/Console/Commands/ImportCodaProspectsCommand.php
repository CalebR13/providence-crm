<?php

namespace App\Console\Commands;

use App\Models\Campaign;
use App\Models\ImportRun;
use App\Services\CodaClient;
use App\Services\CodaProspectImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class ImportCodaProspectsCommand extends Command
{
    protected $signature = 'campaigns:import-coda-prospects {--campaign=} {--file=} {--dry-run} {--import-run-id=} {--review-run-id=}';

    protected $description = 'Safely import Coda prospect rows into an outreach campaign';

    public function handle(CodaClient $client, CodaProspectImporter $importer): int
    {
        $campaignValue = (string) $this->option('campaign');
        $campaign = Campaign::query()->where('slug', $campaignValue)->orWhere('id', is_numeric($campaignValue) ? (int) $campaignValue : 0)->first();
        if (! $campaign) {
            $this->error('Provide an existing campaign ID or slug with --campaign.');

            return self::FAILURE;
        }

        $reviewRun = $this->option('review-run-id') ? ImportRun::find((int) $this->option('review-run-id')) : null;
        if (! $this->option('dry-run') && (! $reviewRun
            || $reviewRun->type !== 'coda_prospects'
            || $reviewRun->mode !== 'dry-run'
            || $reviewRun->status !== 'completed'
            || (int) data_get($reviewRun->summary, 'campaign_id') !== (int) $campaign->id)) {
            $this->error('A completed dry-run review for this campaign is required before importing.');

            return self::FAILURE;
        }
        $sourceFile = (string) ($reviewRun?->archive_path ?: $this->option('file'));
        if ($reviewRun && ($sourceFile === '' || ! is_file($sourceFile))) {
            $this->error('The reviewed Coda source snapshot is unavailable. Run a new dry run before importing.');

            return self::FAILURE;
        }

        try {
            $rows = $sourceFile !== '' ? $this->rowsFromFile($sourceFile) : $client->prospectRows();
            $importer->validateSourceRows($rows);
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $run = $this->option('import-run-id') ? ImportRun::findOrFail((int) $this->option('import-run-id')) : ImportRun::create([
            'type' => 'coda_prospects', 'mode' => $this->option('dry-run') ? 'dry-run' : 'import',
            'source' => $sourceFile !== '' ? 'file' : 'api', 'status' => 'running', 'started_at' => now(),
            'summary' => ['campaign_id' => $campaign->id, 'source_rows' => count($rows)],
        ]);
        if ($sourceFile === '' && $this->option('dry-run')) {
            $storedPath = 'coda-imports/review-run-'.$run->id.'.json';
            Storage::disk('local')->put($storedPath, json_encode($rows, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            $sourceFile = Storage::disk('local')->path($storedPath);
            $run->forceFill(['archive_path' => $sourceFile])->save();
        }
        try {
            $summary = $importer->import($rows, $campaign, (bool) $this->option('dry-run'), $run, $reviewRun);
            if ($run->fresh()->status === 'canceled') {
                return self::SUCCESS;
            }
            $this->table(['Metric', 'Count'], collect($summary)->map(fn ($count, $metric) => [str($metric)->headline(), $count])->values()->all());
            if ($summary['source_rows'] !== $summary['reconciled_rows']) {
                throw new \RuntimeException('Reconciliation categories do not add up to the source row count.');
            }
            $run->newQuery()->whereKey($run->id)->where('status', '!=', 'canceled')->update(['status' => 'completed', 'finished_at' => now(), 'exit_code' => 0]);

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $run->newQuery()->whereKey($run->id)->where('status', '!=', 'canceled')->update(['status' => 'failed', 'finished_at' => now(), 'exit_code' => 1, 'error' => $exception->getMessage()]);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function rowsFromFile(string $path): array
    {
        if (! is_file($path)) {
            throw new \RuntimeException('Coda fixture file not found: '.$path);
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === 'json') {
            $decoded = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            $rows = array_is_list($decoded) ? $decoded : ($decoded['items'] ?? null);
            if (! is_array($rows) || ! array_is_list($rows)) {
                throw new \RuntimeException('Coda JSON must contain a row array or an items row array.');
            }

            return $rows;
        }
        if (! in_array($extension, ['csv', 'txt'], true)) {
            throw new \RuntimeException('Coda source file must be JSON or CSV.');
        }
        $handle = fopen($path, 'r');
        if (! $handle) {
            throw new \RuntimeException('Coda source file could not be opened.');
        }
        $headers = fgetcsv($handle);
        if (! is_array($headers) || $headers === [] || in_array('', $headers, true) || count($headers) !== count(array_unique($headers))) {
            fclose($handle);
            throw new \RuntimeException('Coda CSV has malformed or duplicate headers.');
        }
        $rows = [];
        while (($values = fgetcsv($handle)) !== false) {
            if (count($values) !== count($headers)) {
                fclose($handle);
                throw new \RuntimeException('Coda CSV row '.(count($rows) + 2).' has the wrong number of columns.');
            }
            $row = array_combine($headers, $values);
            $id = $row['Coda Row ID'] ?? $row['Row ID'] ?? $row['id'] ?? '';
            $rows[] = ['id' => (string) $id, 'values' => $row];
        }
        fclose($handle);

        return $rows;
    }
}
