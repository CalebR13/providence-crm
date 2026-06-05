<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChurchVisit extends Model
{
    use HasFactory;

    public const TOUR_GROUPS = ['mens', 'ladies'];

    public const TEENAGER_ATTENDANCE_OPTIONS = ['0-5', '6-10', '11-20', '20+'];

    public const PROVIDED_BY_CHURCH_OPTIONS = ['Love Offering', 'Meals', 'Lodging'];

    protected $fillable = [
        'church_id',
        'visit_date',
        'tour_group',
        'submitted_by',
        'teenagers_in_attendance',
        'pbc_connections',
        'pbc_connection_details',
        'pbc_connected_people',
        'other_bible_college_connections',
        'provided_by_church',
        'soul_winning_rating',
        'differences_from_standards',
        'notes_for_future_visits',
        'recommend_returning',
        'source_timestamp',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'pbc_connections' => 'boolean',
            'pbc_connected_people' => 'array',
            'provided_by_church' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (ChurchVisit $visit) => $visit->refreshChurchAggregates());
        static::deleted(fn (ChurchVisit $visit) => $visit->refreshChurchAggregates());
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function refreshChurchAggregates(): void
    {
        $church = $this->church()->with(['churchVisits' => fn ($query) => $query->latest('visit_date')])->first();

        if (! $church) {
            return;
        }

        $latestVisit = $church->churchVisits->first();

        $church->update([
            'latest_soul_winning_rating' => $latestVisit?->soul_winning_rating,
            'latest_recommend_returning' => $latestVisit?->recommend_returning,
            'total_visits' => $church->churchVisits->count(),
        ]);
    }
}
