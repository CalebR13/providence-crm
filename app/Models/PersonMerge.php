<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PersonMerge extends Model
{
    protected static function booted(): void
    {
        static::creating(function (PersonMerge $merge): void {
            $merge->duplicate_public_uuid ??= data_get($merge->duplicate_snapshot, 'attributes.public_uuid') ?: (string) Str::uuid();
            $merge->survivor_public_uuid ??= $merge->survivor_person_id
                ? Person::query()->whereKey($merge->survivor_person_id)->value('public_uuid')
                : null;
            $merge->duplicate_was_academic ??= (int) data_get($merge->related_summary, 'academic_profiles', 0) > 0
                || (int) data_get($merge->related_summary, 'academic_profiles_merged', 0) > 0
                || collect(data_get($merge->duplicate_snapshot, 'profile_summaries', []))
                    ->contains(fn (mixed $summary) => data_get($summary, 'label') === 'Academic');
        });

        static::created(function (PersonMerge $merge): void {
            if (! $merge->duplicate_public_uuid || ! $merge->survivor_public_uuid) {
                return;
            }

            PersonMerge::query()
                ->whereKeyNot($merge->id)
                ->where('survivor_public_uuid', $merge->duplicate_public_uuid)
                ->update(['survivor_public_uuid' => $merge->survivor_public_uuid]);
        });
    }

    protected $fillable = [
        'survivor_person_id',
        'duplicate_person_id',
        'duplicate_public_uuid',
        'survivor_public_uuid',
        'duplicate_was_academic',
        'merged_by',
        'merged_at',
        'field_decisions',
        'survivor_snapshot',
        'duplicate_snapshot',
        'related_summary',
    ];

    protected function casts(): array
    {
        return [
            'merged_at' => 'datetime',
            'duplicate_was_academic' => 'boolean',
            'field_decisions' => 'array',
            'survivor_snapshot' => 'array',
            'duplicate_snapshot' => 'array',
            'related_summary' => 'array',
        ];
    }

    public function survivor(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'survivor_person_id');
    }

    public function merger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merged_by');
    }
}
