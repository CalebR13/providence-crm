<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable(['name', 'slug', 'type', 'purpose', 'event_year_id', 'starts_on', 'ends_on', 'status', 'created_by'])]
class Campaign extends Model
{
    public const STATUSES = ['draft', 'active', 'completed', 'archived'];

    public const DEFAULT_STAGES = [
        ['key' => 'not_contacted', 'name' => 'Not contacted', 'reporting_category' => 'open'],
        ['key' => 'attempted', 'name' => 'Attempted', 'reporting_category' => 'open'],
        ['key' => 'maybe', 'name' => 'Maybe', 'reporting_category' => 'open'],
        ['key' => 'verbal_yes', 'name' => 'Verbal yes', 'reporting_category' => 'positive'],
        ['key' => 'verbal_no', 'name' => 'Verbal no', 'reporting_category' => 'negative', 'is_terminal' => true],
        ['key' => 'registered', 'name' => 'Registered', 'reporting_category' => 'converted', 'is_terminal' => true],
        ['key' => 'do_not_call', 'name' => 'Do not call', 'reporting_category' => 'suppressed', 'is_terminal' => true],
    ];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function eventYear(): BelongsTo
    {
        return $this->belongsTo(EventYear::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(CampaignStage::class)->orderBy('position');
    }

    public function members(): HasMany
    {
        return $this->hasMany(CampaignMember::class);
    }

    public function externalReferences(): MorphMany
    {
        return $this->morphMany(ExternalReference::class, 'referencable');
    }
}
