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
}
