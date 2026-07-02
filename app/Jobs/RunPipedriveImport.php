<?php

namespace App\Jobs;

use App\Models\ImportRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;

class RunPipedriveImport implements ShouldQueue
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

        $run->forceFill([
            'status' => 'running',
            'started_at' => now(),
            'error' => null,
        ])->save();
        $label = $run->type === 'pipedrive_event_attendance' ? 'Pipedrive event attendance' : 'Pipedrive';
        $run->updateProgress('starting', 0, null, 'Queue worker started '.$label.' '.$run->mode.'.');

        $arguments = [
            '--import-run-id' => $run->id,
        ];

        if ($run->mode === 'dry-run') {
            $arguments['--dry-run'] = true;
        }

        if ($run->source === 'archive') {
            $arguments['--archive'] = $run->archive_path;
        } else {
            $arguments['--api-key'] = (string) config('services.pipedrive.api_key');
        }

        try {
            $exitCode = Artisan::call($run->type === 'pipedrive_event_attendance' ? 'pipedrive:import-event-attendance' : 'pipedrive:migrate', $arguments);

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
                $run->updateProgress($run->progress_step ?: 'failed', $run->progress_current ?: 0, $run->progress_total, $label.' '.$run->mode.' failed.');
            }
        } catch (\Throwable $exception) {
            $run->refresh()->forceFill([
                'status' => 'failed',
                'finished_at' => now(),
                'exit_code' => 1,
                'error' => $exception->getMessage(),
            ])->save();
            $run->updateProgress($run->progress_step ?: 'failed', $run->progress_current ?: 0, $run->progress_total, $label.' '.$run->mode.' failed: '.$exception->getMessage());

            throw $exception;
        }
    }
}
