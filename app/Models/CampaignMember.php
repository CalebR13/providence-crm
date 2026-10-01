<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable(['campaign_id', 'person_id', 'current_stage_id', 'current_stage_entered_at', 'source', 'context', 'last_called_at', 'next_follow_up_at', 'suppressed_at', 'suppression_reason', 'suppressed_by', 'suppression_source', 'inactive_at'])]
class CampaignMember extends Model
{
    public const CALL_OUTCOMES = [
        'no_answer' => 'No answer',
        'left_message' => 'Left message',
        'spoke_maybe' => 'Spoke - maybe',
        'spoke_yes' => 'Spoke - yes',
        'spoke_no' => 'Spoke - no',
        'wrong_number' => 'Wrong number',
        'do_not_call' => 'Do not call',
        'other' => 'Other',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'current_stage_entered_at' => 'datetime',
            'last_called_at' => 'datetime',
            'next_follow_up_at' => 'datetime',
            'suppressed_at' => 'datetime',
            'inactive_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('inactive_at');
    }

    public function scopeCallable(Builder $query): Builder
    {
        return $query->active()->whereNull('suppressed_at');
    }

    public function scopeNeedsCall(Builder $query): Builder
    {
        return $query->active()
            ->whereNull('suppressed_at')
            ->whereHas('person', fn (Builder $person) => $person->whereNotNull('phone')->where('phone', '!=', ''))
            ->whereHas('currentStage', fn (Builder $stage) => $stage->where('is_terminal', false))
            ->where(fn (Builder $member) => $member
                ->whereNull('last_called_at')
                ->orWhere(fn (Builder $due) => $due->whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<=', now())));
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function currentStage(): BelongsTo
    {
        return $this->belongsTo(CampaignStage::class, 'current_stage_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(CampaignAssignment::class);
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(CampaignAssignment::class)
            ->ofMany(['started_at' => 'max', 'id' => 'max'], function (Builder $query): void {
                $query->where('role', 'caller')->whereNull('ended_at');
            });
    }

    public function isAssignedTo(User|int $user): bool
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $this->currentAssignment()->where('user_id', $userId)->exists();
    }

    public function stageEvents(): HasMany
    {
        return $this->hasMany(CampaignStageEvent::class);
    }

    public function assignmentEvents(): HasMany
    {
        return $this->hasMany(CampaignAssignmentEvent::class);
    }

    public function suppressionEvents(): HasMany
    {
        return $this->hasMany(CampaignSuppressionEvent::class);
    }

    public function activityTargets(): MorphMany
    {
        return $this->morphMany(ActivityTarget::class, 'target');
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable');
    }

    public function externalReferences(): MorphMany
    {
        return $this->morphMany(ExternalReference::class, 'referencable');
    }

    public function isSuppressed(): bool
    {
        return $this->suppressed_at !== null;
    }
}
