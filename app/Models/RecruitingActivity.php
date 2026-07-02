<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecruitingActivity extends Model
{
    use HasFactory;

    public const TYPES = [
        'Campus Visit',
        'Church Presentation',
        'Info Session',
        'Event',
        'Other',
    ];

    protected $fillable = [
        'activity_id',
        'name',
        'type',
        'date',
        'church_id',
        'location',
        'attendee_count',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    public function genericActivity(): BelongsTo
    {
        return $this->belongsTo(Activity::class, 'activity_id');
    }

    public function syncGenericActivity(?int $userId = null): Activity
    {
        $activity = $this->genericActivity ?: new Activity();

        $activity->fill([
            'type' => str($this->type)->replace(' ', '_')->lower()->toString(),
            'category' => 'recruiting',
            'title' => $this->name,
            'body' => $this->notes,
            'occurred_at' => $this->date?->startOfDay() ?? now(),
            'created_by' => $activity->exists ? $activity->created_by : $userId,
            'source' => 'legacy_recruiting_activity',
            'source_reference' => 'recruiting_activities:'.$this->id,
        ]);
        $activity->save();

        if (! $this->activity_id) {
            $this->forceFill(['activity_id' => $activity->id])->save();
        }

        $activity->targets()->delete();

        if ($this->church_id) {
            $activity->targets()->create([
                'target_type' => Church::class,
                'target_id' => $this->church_id,
                'role' => 'church',
            ]);
        }

        return $activity;
    }
}
