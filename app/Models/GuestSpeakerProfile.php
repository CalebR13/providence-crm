<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GuestSpeakerProfile extends Model
{
    protected $fillable = ['person_id', 'bio', 'headshot_path', 'snack_preferences', 'shirt_size'];

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
