<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class ChurchAffiliation extends Model
{
    public const DATE_PRECISIONS = ['year', 'month', 'day'];

    protected $fillable = ['person_id', 'church_id', 'role', 'title', 'started_at', 'started_at_precision', 'ended_at', 'ended_at_precision', 'is_current', 'is_primary', 'source'];

    protected function casts(): array
    {
        return [
            'started_at' => 'date',
            'ended_at' => 'date',
            'is_current' => 'boolean',
            'is_primary' => 'boolean',
        ];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function dateRangeLabel(): string
    {
        return collect([
            $this->dateLabel($this->started_at, $this->started_at_precision),
            $this->ended_at ? $this->dateLabel($this->ended_at, $this->ended_at_precision) : 'Present',
        ])->filter()->join(' - ') ?: 'Dates unknown';
    }

    public function tenureLabel(): ?string
    {
        if (! $this->started_at) {
            return null;
        }

        $start = $this->started_at->copy();
        $end = $this->ended_at?->copy() ?? now();

        if ($end->lt($start)) {
            return null;
        }

        $months = $start->diffInMonths($end);
        $years = intdiv($months, 12);
        $remainingMonths = $months % 12;

        $parts = collect([
            $years > 0 ? $years.' '.str('year')->plural($years) : null,
            $years < 3 && $remainingMonths > 0 ? $remainingMonths.' '.str('month')->plural($remainingMonths) : null,
        ])->filter()->values();

        if ($parts->isEmpty()) {
            $parts->push('less than 1 month');
        }

        $prefix = in_array($this->started_at_precision, ['year', 'month'], true) ? 'about ' : '';

        return $prefix.$parts->join(', ');
    }

    protected function startedAtLabel(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->dateLabel($this->started_at, $this->started_at_precision),
        );
    }

    protected function endedAtLabel(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->dateLabel($this->ended_at, $this->ended_at_precision),
        );
    }

    private function dateLabel(mixed $date, ?string $precision): ?string
    {
        if (! $date) {
            return null;
        }

        $date = $date instanceof Carbon ? $date : Carbon::parse($date);

        return match ($precision) {
            'year' => $date->format('Y'),
            'month' => $date->format('M Y'),
            default => $date->format('M j, Y'),
        };
    }
}
