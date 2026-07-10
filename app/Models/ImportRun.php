<?php

namespace App\Models;

use App\Support\LocalDateTime;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['type', 'mode', 'source', 'status', 'progress_step', 'progress_current', 'progress_total', 'progress_message', 'archive_path', 'started_by', 'started_at', 'finished_at', 'exit_code', 'summary', 'output', 'error'])]
class ImportRun extends Model
{
    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'progress_current' => 'integer',
            'progress_total' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function appendOutput(string $line): void
    {
        $line = trim($line);

        if ($line === '') {
            return;
        }

        $this->forceFill([
            'output' => trim(($this->output ? $this->output."\n" : '').'['.LocalDateTime::format(now(), 'H:i:s').'] '.$line),
        ])->save();
    }

    public function updateProgress(string $step, int $current, ?int $total, string $message): void
    {
        $this->forceFill([
            'progress_step' => $step,
            'progress_current' => max(0, $current),
            'progress_total' => $total !== null ? max(0, $total) : null,
            'progress_message' => $message,
        ])->save();
    }

    public function progressPercentage(): ?int
    {
        if (! $this->progress_total) {
            return null;
        }

        return min(100, (int) floor(($this->progress_current / $this->progress_total) * 100));
    }

    public function reviewItems(): HasMany
    {
        return $this->hasMany(ImportReviewItem::class);
    }
}
