<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Validation\ValidationException;

#[Fillable(['name', 'slug', 'purpose', 'event_year_id', 'status', 'created_by'])]
class Campaign extends Model
{
    public const STATUSES = ['active', 'completed', 'archived'];

    public const DEFAULT_STAGES = [
        ['key' => 'not_contacted', 'name' => 'Not contacted', 'reporting_category' => 'open'],
        ['key' => 'attempted', 'name' => 'Attempted', 'reporting_category' => 'open'],
        ['key' => 'maybe', 'name' => 'Maybe', 'reporting_category' => 'open'],
        ['key' => 'verbal_yes', 'name' => 'Verbal yes', 'reporting_category' => 'positive'],
        ['key' => 'verbal_no', 'name' => 'Verbal no', 'reporting_category' => 'negative', 'is_terminal' => true],
        ['key' => 'registered', 'name' => 'Registered', 'reporting_category' => 'converted', 'is_terminal' => true],
        ['key' => 'do_not_call', 'name' => 'Do not call', 'reporting_category' => 'suppressed', 'is_terminal' => true],
    ];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function ensureActive(): void
    {
        if (! $this->isActive()) {
            throw ValidationException::withMessages([
                'campaign' => 'This campaign is completed or archived and cannot be changed. Reactivate it in campaign settings first.',
            ]);
        }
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

    public function callers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'campaign_callers')
            ->using(CampaignCaller::class)
            ->withPivot('added_by')
            ->withTimestamps();
    }

    public function callerRoster(): HasMany
    {
        return $this->hasMany(CampaignCaller::class);
    }

    public function hasCaller(User|int $user): bool
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $this->callers()->whereKey($userId)->exists();
    }

    public function externalReferences(): MorphMany
    {
        return $this->morphMany(ExternalReference::class, 'referencable');
    }
}
