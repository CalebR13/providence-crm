<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ActivityTarget extends Model
{
    protected $fillable = ['activity_id', 'target_type', 'target_id', 'role'];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function target(): MorphTo
    {
        return $this->morphTo();
    }
}
