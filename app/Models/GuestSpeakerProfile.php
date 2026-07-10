<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class GuestSpeakerProfile extends Model
{
    protected $fillable = ['person_id', 'bio', 'headshot_path', 'snack_preferences', 'shirt_size'];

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
