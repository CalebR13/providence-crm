<?php

namespace App\Jobs;

use App\Models\ImportRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Artisan;

class RunEventsNwbbcImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 0;

    public int $tries = 3;

    public array $backoff = [60, 300, 900];

    public function __construct(public int $importRunId) {}

    public function handle(): void
    {
        $run = ImportRun::findOrFail($this->importRunId);

        if ($run->status === 'canceled') {
            return;
        }

        $started = ImportRun::query()->whereKey($run->id)->where('status', '!=', 'canceled')->update([
            'status' => 'running',
            'started_at' => now(),
            'error' => null,
        ]);
        if (! $started) {
            return;
        }
        $run->refresh();
        $run->updateProgress('starting', 0, null, 'Queue worker started events.nwbbc.com '.$run->mode.'.');

        $eventIds = collect($run->summary['event_ids'] ?? [])
            ->map(fn (mixed $eventId) => (string) $eventId)
            ->filter(fn (string $eventId) => $eventId !== '' && strlen($eventId) <= 249 && ! preg_match('/[\x00-\x1F\x7F]/', $eventId))
            ->values()
            ->all();

        $arguments = [
            '--import-run-id' => $run->id,
            '--event-id' => $eventIds,
            '--contract-version' => (string) ($run->summary['contract_version'] ?? ''),
        ];

        if ($reviewRunId = (int) ($run->summary['review_run_id'] ?? 0)) {
            $arguments['--review-run-id'] = $reviewRunId;
        }

        if ($run->mode === 'dry-run') {
            $arguments['--dry-run'] = true;
        }

        try {
            $exitCode = Artisan::call('events-nwbbc:import', $arguments);

            if ($run->refresh()->status === 'canceled') {
                $run->forceFill([
                    'finished_at' => $run->finished_at ?? now(),
                    'exit_code' => 130,
                    'output' => trim(($run->output ? $run->output."\n" : '').Artisan::output()),
                ])->save();

                return;
            }

            $run->refresh()->forceFill([
                'status' => $exitCode === 0 ? 'completed' : 'failed',
                'finished_at' => now(),
                'exit_code' => $exitCode,
                'output' => trim(($run->output ? $run->output."\n" : '').Artisan::output()),
            ])->save();

            if ($exitCode !== 0) {
                $run->updateProgress($run->progress_step ?: 'failed', $run->progress_current ?: 0, $run->progress_total, 'events.nwbbc.com '.$run->mode.' failed.');
            }
        } catch (\Throwable $exception) {
            $run->refresh();
            if ($run->status === 'canceled') {
                return;
            }
            if ($this->isTransient($exception)) {
                $run->forceFill(['error' => $exception->getMessage()])->save();
                throw $exception;
            }
            $run->forceFill([
                'status' => 'failed',
                'finished_at' => now(),
                'exit_code' => 1,
                'error' => $exception->getMessage(),
            ])->save();
            $run->updateProgress($run->progress_step ?: 'failed', $run->progress_current ?: 0, $run->progress_total, 'events.nwbbc.com '.$run->mode.' failed: '.$exception->getMessage());

            $this->fail($exception);
        }
    }

    private function isTransient(\Throwable $exception): bool
    {
        return $exception instanceof ConnectionException
            || ($exception instanceof RequestException
                && in_array($exception->response->status(), [408, 429, 500, 502, 503, 504], true));
    }
}
