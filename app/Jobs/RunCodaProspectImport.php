<?php

namespace App\Jobs;

use App\Models\ImportRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;

class RunCodaProspectImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 0;

    public int $tries = 1;

    public function __construct(public int $importRunId) {}

    public function handle(): void
    {
        $run = ImportRun::findOrFail($this->importRunId);
        if ($run->status === 'canceled') {
            return;
        }
        $started = ImportRun::query()->whereKey($run->id)->where('status', '!=', 'canceled')->update(['status' => 'running', 'started_at' => now(), 'error' => null]);
        if (! $started) {
            return;
        }

        $arguments = [
            '--campaign' => (string) data_get($run->summary, 'campaign_id'),
            '--import-run-id' => $run->id,
        ];
        if ($run->archive_path) {
            $arguments['--file'] = $run->archive_path;
        }
        if ($run->mode === 'dry-run') {
            $arguments['--dry-run'] = true;
        }
        if ($reviewRunId = (int) data_get($run->summary, 'review_run_id')) {
            $arguments['--review-run-id'] = $reviewRunId;
        }

        try {
            $exit = Artisan::call('campaigns:import-coda-prospects', $arguments);
            $run->refresh();
            if ($run->status === 'canceled') {
                return;
            }
            $run->newQuery()->whereKey($run->id)->where('status', '!=', 'canceled')->update([
                'status' => $exit === 0 ? 'completed' : 'failed', 'finished_at' => now(), 'exit_code' => $exit,
                'output' => trim(($run->output ? $run->output."\n" : '').Artisan::output()),
            ]);
        } catch (\Throwable $exception) {
            $run->newQuery()->whereKey($run->id)->where('status', '!=', 'canceled')->update(['status' => 'failed', 'finished_at' => now(), 'exit_code' => 1, 'error' => $exception->getMessage()]);
            throw $exception;
        }
    }
}
