<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class GuestSpeakerProfile extends Model
{
    protected $fillable = ['person_id', 'bio', 'headshot_path', 'snack_preferences', 'shirt_size'];

    protected static function booted(): void
    {
        static::created(function (self $profile): void {
            if (filled($profile->bio)) {
                Person::query()->whereKey($profile->person_id)->increment('profile_revision');
            }
        });

        static::updated(function (self $profile): void {
            if ($profile->wasChanged('bio')) {
                Person::query()->whereKey($profile->person_id)->increment('profile_revision');
            }
        });
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function eventSpeakers(): HasMany
    {
        return $this->hasMany(EventSpeaker::class, 'person_id', 'person_id');
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable')
            ->forScope(Tag::SCOPE_GUEST_SPEAKER)
            ->withPivot('source')
            ->withTimestamps();
    }
}
