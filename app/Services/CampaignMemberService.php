<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\Campaign;
use App\Models\CampaignAssignment;
use App\Models\CampaignAssignmentEvent;
use App\Models\CampaignMember;
use App\Models\CampaignStage;
use App\Models\CampaignStageEvent;
use App\Models\CampaignSuppressionEvent;
use App\Models\Church;
use App\Models\ImportRun;
use App\Models\Note;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CampaignMemberService
{
    public function addMember(
        Campaign $campaign,
        Person $person,
        ?CampaignStage $stage = null,
        ?User $actor = null,
        string $source = 'manual',
        ?string $sourceReference = null,
        ?ImportRun $importRun = null,
        array $context = [],
        ?Carbon $occurredAt = null,
    ): CampaignMember {
        return DB::transaction(function () use ($campaign, $person, $stage, $actor, $source, $sourceReference, $importRun, $context, $occurredAt) {
            $campaign->refresh()->ensureActive();
            $stage ??= $campaign->stages()->where('is_active', true)->orderBy('position')->first();
            if ($stage && (int) $stage->campaign_id !== (int) $campaign->id) {
                throw ValidationException::withMessages(['stage_id' => 'The selected stage does not belong to this campaign.']);
            }

            $when = $occurredAt ?? now();
            $member = CampaignMember::query()->firstOrCreate([
                'campaign_id' => $campaign->id,
                'person_id' => $person->id,
            ], [
                'current_stage_id' => $stage?->id,
                'current_stage_entered_at' => $stage ? $when : null,
                'source' => $source,
                'context' => $context ?: null,
            ]);

            if (! $member->wasRecentlyCreated) {
                $updates = [];
                if ($context !== []) {
                    $updates['context'] = array_replace($member->context ?? [], $context);
                }
                if ($updates !== []) {
                    $member->update($updates);
                }

                return $member->refresh();
            }

            if ($stage) {
                CampaignStageEvent::create([
                    'campaign_member_id' => $member->id,
                    'to_stage_id' => $stage->id,
                    'occurred_at' => $when,
                    'created_by' => $actor?->id,
                    'source' => $source,
                    'source_reference' => $sourceReference,
                    'import_run_id' => $importRun?->id,
                    'metadata' => ['initial' => true],
                ]);
            }

            return $member->refresh();
        });
    }

    public function deleteMember(CampaignMember $member): void
    {
        $this->deleteMembers([$member]);
    }

    public function deleteMembers(iterable $members): int
    {
        return DB::transaction(function () use ($members): int {
            $memberIds = collect($members)
                ->map(fn ($member) => $member instanceof CampaignMember ? $member->id : (int) $member)
                ->filter()
                ->unique()
                ->values();

            if ($memberIds->isEmpty()) {
                return 0;
            }

            $existingMembers = CampaignMember::query()
                ->lockForUpdate()
                ->whereIn('id', $memberIds)
                ->get(['id', 'campaign_id', 'person_id']);

            if ($existingMembers->isEmpty()) {
                return 0;
            }

            Campaign::query()->whereIn('id', $existingMembers->pluck('campaign_id')->unique())->get()
                ->each->ensureActive();

            $memberIds = $existingMembers->pluck('id');
            $activityIds = DB::table('activity_targets')
                ->where('target_type', CampaignMember::class)
                ->whereIn('target_id', $memberIds)
                ->pluck('activity_id');
            $noteIds = DB::table('notes')
                ->where('notable_type', CampaignMember::class)
                ->whereIn('notable_id', $memberIds)
                ->pluck('id');

            if ($noteIds->isNotEmpty()) {
                DB::table('external_references')
                    ->where('referencable_type', Note::class)
                    ->whereIn('referencable_id', $noteIds)
                    ->delete();
                DB::table('notes')->whereIn('id', $noteIds)->delete();
            }

            DB::table('external_references')
                ->where('referencable_type', CampaignMember::class)
                ->whereIn('referencable_id', $memberIds)
                ->delete();
            DB::table('activity_targets')
                ->where('target_type', CampaignMember::class)
                ->whereIn('target_id', $memberIds)
                ->delete();

            if ($activityIds->isNotEmpty()) {
                $orphanedActivityIds = Activity::query()
                    ->whereIn('id', $activityIds)
                    ->whereDoesntHave('targets')
                    ->pluck('id');

                if ($orphanedActivityIds->isNotEmpty()) {
                    $orphanedNoteIds = DB::table('notes')
                        ->where('notable_type', Activity::class)
                        ->whereIn('notable_id', $orphanedActivityIds)
                        ->pluck('id');

                    if ($orphanedNoteIds->isNotEmpty()) {
                        DB::table('external_references')
                            ->where('referencable_type', Note::class)
                            ->whereIn('referencable_id', $orphanedNoteIds)
                            ->delete();
                        DB::table('notes')->whereIn('id', $orphanedNoteIds)->delete();
                    }

                    DB::table('external_references')
                        ->where('referencable_type', Activity::class)
                        ->whereIn('referencable_id', $orphanedActivityIds)
                        ->delete();
                    Activity::query()->whereKey($orphanedActivityIds)->delete();
                }
            }

            CampaignMember::query()->whereIn('id', $memberIds)->delete();
            app(PersonActivityProjection::class)->recalculateMany($existingMembers->pluck('person_id'));

            return $memberIds->count();
        });
    }

    public function changeStage(
        CampaignMember $member,
        CampaignStage $stage,
        ?User $actor = null,
        string $source = 'manual',
        ?string $sourceReference = null,
        ?ImportRun $importRun = null,
        ?Carbon $occurredAt = null,
        array $metadata = [],
    ): CampaignMember {
        return DB::transaction(function () use ($member, $stage, $actor, $source, $sourceReference, $importRun, $occurredAt, $metadata) {
            $member = CampaignMember::query()->lockForUpdate()->findOrFail($member->id);
            $this->ensureMemberCampaignIsActive($member);
            if ((int) $stage->campaign_id !== (int) $member->campaign_id) {
                throw ValidationException::withMessages(['stage_id' => 'The selected stage does not belong to this campaign.']);
            }

            if ($member->suppressed_at && $stage->key !== 'do_not_call') {
                throw ValidationException::withMessages(['stage_id' => 'A suppressed campaign member must remain in the Do Not Call stage.']);
            }

            if ($sourceReference && CampaignStageEvent::query()
                ->where('campaign_member_id', $member->id)
                ->where('source', $source)
                ->where('source_reference', $sourceReference)
                ->exists()) {
                return $member;
            }

            if ((int) $member->current_stage_id === (int) $stage->id) {
                return $member;
            }

            $when = $occurredAt ?? now();
            $fromStageId = $member->current_stage_id;
            $member->update(['current_stage_id' => $stage->id, 'current_stage_entered_at' => $when]);
            CampaignStageEvent::create([
                'campaign_member_id' => $member->id,
                'from_stage_id' => $fromStageId,
                'to_stage_id' => $stage->id,
                'occurred_at' => $when,
                'created_by' => $actor?->id,
                'source' => $source,
                'source_reference' => $sourceReference,
                'import_run_id' => $importRun?->id,
                'metadata' => $metadata ?: null,
            ]);

            return $member->refresh();
        });
    }

    public function recordActivity(
        CampaignMember $member,
        string $type,
        ?string $title,
        Carbon $occurredAt,
        ?Carbon $followUpAt,
        ?string $body,
        ?CampaignStage $stage = null,
        ?User $actor = null,
    ): Activity {
        return DB::transaction(function () use ($member, $type, $title, $occurredAt, $followUpAt, $body, $stage, $actor) {
            $member = CampaignMember::query()->lockForUpdate()->with(['person.homeChurch', 'campaign'])->findOrFail($member->id);
            $member->campaign->ensureActive();
            $activityType = ActivityType::query()->active()->where('slug', $type)->first();
            $title = trim((string) $title);
            $body = trim((string) $body);
            $body = $body !== '' ? $body : null;

            if (! $activityType) {
                throw ValidationException::withMessages(['type' => 'Select an active activity type.']);
            }

            if ($stage && ((int) $stage->campaign_id !== (int) $member->campaign_id || ! $stage->is_active)) {
                throw ValidationException::withMessages(['stage_id' => 'Select an active stage from this campaign.']);
            }

            if ($type === 'call' && $member->suppressed_at) {
                throw ValidationException::withMessages(['type' => 'This campaign member is suppressed and cannot be called.']);
            }

            if ($stage?->key === 'do_not_call' && ! $body) {
                throw ValidationException::withMessages(['body' => 'Enter why this person should not be called.']);
            }

            $activity = Activity::create([
                'type' => $type,
                'category' => $activityType->category,
                'title' => $title !== '' ? $title : $activityType->name,
                'body' => $body,
                'occurred_at' => $occurredAt,
                'follow_up_at' => $followUpAt,
                'created_by' => $actor?->id,
                'source' => 'manual',
                'decays' => false,
            ]);
            $targets = [
                ['target_type' => Person::class, 'target_id' => $member->person_id, 'role' => 'person'],
                ['target_type' => CampaignMember::class, 'target_id' => $member->id, 'role' => 'campaign_member'],
            ];
            if ($member->person->home_church_id) {
                $targets[] = ['target_type' => Church::class, 'target_id' => $member->person->home_church_id, 'role' => 'church'];
            }
            $activity->targets()->createMany($targets);

            if ($stage) {
                if ($stage->key === 'do_not_call') {
                    $member = $this->suppress($member, $body, $actor, occurredAt: $occurredAt);
                } elseif ($member->suppressed_at) {
                    $member = $this->unsuppress($member, $body, $actor, $stage);
                } else {
                    $member = $this->changeStage($member, $stage, $actor, occurredAt: $occurredAt);
                }
            }

            $shouldProjectFollowUp = ! $member->last_called_at || $occurredAt->greaterThanOrEqualTo($member->last_called_at);
            $memberUpdates = [];
            if ($type === 'call' && $shouldProjectFollowUp) {
                $memberUpdates['last_called_at'] = $occurredAt;
            }
            if ($shouldProjectFollowUp) {
                $memberUpdates['next_follow_up_at'] = $followUpAt;
            }
            if ($memberUpdates !== []) {
                $member->update($memberUpdates);
            }
            app(PersonActivityProjection::class)->touchForActivity($activity);

            return $activity->refresh();
        });
    }

    public function assign(
        CampaignMember $member,
        ?User $assignee,
        ?User $actor = null,
        string $source = 'manual',
        ?string $sourceReference = null,
        ?ImportRun $importRun = null,
        ?Carbon $occurredAt = null,
        string $role = 'caller',
        array $metadata = [],
    ): CampaignMember {
        return DB::transaction(function () use ($member, $assignee, $actor, $source, $sourceReference, $importRun, $occurredAt, $role, $metadata) {
            $member = CampaignMember::query()->lockForUpdate()->findOrFail($member->id);
            $this->ensureMemberCampaignIsActive($member);
            if ($assignee && $role === 'caller' && ($assignee->isDisabled() || ! $member->campaign()->firstOrFail()->hasCaller($assignee))) {
                throw ValidationException::withMessages([
                    'assignee_id' => 'The selected caller must be an active user on this campaign roster.',
                ]);
            }
            $when = $occurredAt ?? now();
            $current = CampaignAssignment::query()
                ->where('campaign_member_id', $member->id)
                ->where('role', $role)
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->latest('started_at')
                ->first();

            if ($sourceReference && CampaignAssignmentEvent::query()
                ->where('campaign_member_id', $member->id)
                ->where('source', $source)
                ->where('source_reference', $sourceReference)
                ->exists()) {
                return $member;
            }

            if ((int) $current?->user_id === (int) $assignee?->id) {
                return $member;
            }

            $current?->update(['ended_at' => $when]);
            if ($assignee) {
                CampaignAssignment::create([
                    'campaign_member_id' => $member->id,
                    'user_id' => $assignee->id,
                    'role' => $role,
                    'started_at' => $when,
                    'assigned_by' => $actor?->id,
                    'source' => $source,
                ]);
            }

            CampaignAssignmentEvent::create([
                'campaign_member_id' => $member->id,
                'from_user_id' => $current?->user_id,
                'to_user_id' => $assignee?->id,
                'role' => $role,
                'occurred_at' => $when,
                'created_by' => $actor?->id,
                'source' => $source,
                'source_reference' => $sourceReference,
                'import_run_id' => $importRun?->id,
                'metadata' => $metadata ?: null,
            ]);

            return $member->refresh();
        });
    }

    public function suppress(
        CampaignMember $member,
        ?string $reason,
        ?User $actor = null,
        string $source = 'manual',
        ?string $sourceReference = null,
        ?ImportRun $importRun = null,
        ?Carbon $occurredAt = null,
    ): CampaignMember {
        return DB::transaction(function () use ($member, $reason, $actor, $source, $sourceReference, $importRun, $occurredAt) {
            $member = CampaignMember::query()->lockForUpdate()->with('campaign')->findOrFail($member->id);
            $member->campaign->ensureActive();
            $doNotCall = $member->campaign->stages()->where('key', 'do_not_call')->first();
            if (! $doNotCall) {
                throw ValidationException::withMessages(['stage_id' => 'This campaign must have a Do Not Call stage before members can be suppressed.']);
            }
            if ($sourceReference && CampaignSuppressionEvent::query()
                ->where('campaign_member_id', $member->id)
                ->where('source', $source)
                ->where('source_reference', $sourceReference)
                ->exists()) {
                return $member;
            }

            $when = $occurredAt ?? now();
            if (! $member->suppressed_at) {
                $member->update([
                    'suppressed_at' => $when,
                    'suppression_reason' => $reason,
                    'suppressed_by' => $actor?->id,
                    'suppression_source' => $source,
                ]);
                CampaignSuppressionEvent::create([
                    'campaign_member_id' => $member->id,
                    'suppressed' => true,
                    'reason' => $reason,
                    'occurred_at' => $when,
                    'created_by' => $actor?->id,
                    'source' => $source,
                    'source_reference' => $sourceReference,
                    'import_run_id' => $importRun?->id,
                ]);
            }

            $this->changeStage($member, $doNotCall, $actor, $source, $sourceReference ? $sourceReference.':stage' : null, $importRun, $when);

            return $member->refresh();
        });
    }

    public function unsuppress(
        CampaignMember $member,
        ?string $reason,
        ?User $actor = null,
        ?CampaignStage $restoreStage = null,
    ): CampaignMember {
        return DB::transaction(function () use ($member, $reason, $actor, $restoreStage) {
            $member = CampaignMember::query()->lockForUpdate()->findOrFail($member->id);
            $this->ensureMemberCampaignIsActive($member);
            if (! $member->suppressed_at) {
                return $member;
            }

            $member->update([
                'suppressed_at' => null,
                'suppression_reason' => null,
                'suppressed_by' => null,
                'suppression_source' => null,
            ]);
            CampaignSuppressionEvent::create([
                'campaign_member_id' => $member->id,
                'suppressed' => false,
                'reason' => $reason,
                'occurred_at' => now(),
                'created_by' => $actor?->id,
                'source' => 'manual',
            ]);

            $restoreStageId = $restoreStage ? null : $member->stageEvents()
                ->join('campaign_stages', 'campaign_stages.id', '=', 'campaign_stage_events.to_stage_id')
                ->where('campaign_stages.campaign_id', $member->campaign_id)
                ->where('campaign_stages.key', '!=', 'do_not_call')
                ->orderByDesc('campaign_stage_events.occurred_at')
                ->orderByDesc('campaign_stage_events.id')
                ->value('campaign_stage_events.to_stage_id');
            $restoreStage ??= $restoreStageId ? CampaignStage::find($restoreStageId) : null;
            $restoreStage ??= $member->campaign->stages()
                ->where('is_active', true)
                ->where('key', '!=', 'do_not_call')
                ->orderBy('position')
                ->first();

            if ($restoreStage) {
                $this->changeStage($member, $restoreStage, $actor, metadata: ['unsuppressed' => true]);
            }

            return $member->refresh();
        });
    }

    public function logCall(
        CampaignMember $member,
        string $outcome,
        Carbon $occurredAt,
        ?Carbon $followUpAt,
        ?string $body,
        ?User $actor = null,
        string $source = 'manual',
        ?string $sourceReference = null,
    ): Activity {
        if (! array_key_exists($outcome, CampaignMember::CALL_OUTCOMES)) {
            throw ValidationException::withMessages(['outcome' => 'Select a valid call outcome.']);
        }

        return DB::transaction(function () use ($member, $outcome, $occurredAt, $followUpAt, $body, $actor, $source, $sourceReference) {
            $member = CampaignMember::query()->lockForUpdate()->with(['person.homeChurch', 'campaign'])->findOrFail($member->id);
            $member->campaign->ensureActive();
            if ($sourceReference) {
                $existing = Activity::query()->where('source', $source)->where('source_reference', $sourceReference)->first();
                if ($existing) {
                    return $existing;
                }
            }

            if ($member->suppressed_at) {
                throw ValidationException::withMessages(['campaign_member' => 'This campaign member is suppressed and cannot be called.']);
            }

            $activity = Activity::create([
                'type' => 'call',
                'category' => 'communication',
                'title' => 'Call: '.CampaignMember::CALL_OUTCOMES[$outcome],
                'body' => $body,
                'call_outcome' => $outcome,
                'occurred_at' => $occurredAt,
                'follow_up_at' => $followUpAt,
                'created_by' => $actor?->id,
                'source' => $source,
                'source_reference' => $sourceReference,
                'decays' => false,
            ]);
            $targets = [
                ['target_type' => Person::class, 'target_id' => $member->person_id, 'role' => 'person'],
                ['target_type' => CampaignMember::class, 'target_id' => $member->id, 'role' => 'campaign_member'],
            ];
            if ($member->person->home_church_id) {
                $targets[] = ['target_type' => Church::class, 'target_id' => $member->person->home_church_id, 'role' => 'church'];
            }
            $activity->targets()->createMany($targets);

            if (! $member->last_called_at || $occurredAt->greaterThanOrEqualTo($member->last_called_at)) {
                $member->update(['last_called_at' => $occurredAt, 'next_follow_up_at' => $followUpAt]);
            }
            app(PersonActivityProjection::class)->touchForActivity($activity);

            $stageKey = match ($outcome) {
                'spoke_yes' => 'verbal_yes',
                'spoke_maybe' => 'maybe',
                'spoke_no' => 'verbal_no',
                'do_not_call' => 'do_not_call',
                default => 'attempted',
            };
            $stage = $member->campaign->stages()->where('key', $stageKey)->first();
            if ($outcome === 'do_not_call') {
                $this->suppress($member, $body ?: 'Do not call requested during call.', $actor, $source, $sourceReference ? $sourceReference.':suppression' : null, occurredAt: $occurredAt);
            } elseif ($stage) {
                $this->changeStage($member, $stage, $actor, $source, $sourceReference ? $sourceReference.':stage' : null, occurredAt: $occurredAt);
            }

            return $activity->refresh();
        });
    }

    private function ensureMemberCampaignIsActive(CampaignMember $member): void
    {
        Campaign::query()->findOrFail($member->campaign_id)->ensureActive();
    }
}
