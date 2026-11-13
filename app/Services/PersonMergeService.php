<?php

namespace App\Services;

use App\Models\CampaignMember;
use App\Models\Church;
use App\Models\EventSpeaker;
use App\Models\OldPathsSpeakerAssignmentHistory;
use App\Models\Person;
use App\Models\PersonMerge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PersonMergeService
{
    public static function fieldDefinitions(): array
    {
        return [
            ['key' => 'first_name', 'label' => 'First name', 'section' => 'Identity'],
            ['key' => 'last_name', 'label' => 'Last name', 'section' => 'Identity'],
            ['key' => 'legal_first_name', 'label' => 'Legal first name', 'section' => 'Identity'],
            ['key' => 'maiden_name', 'label' => 'Maiden name', 'section' => 'Identity'],
            ['key' => 'gender', 'label' => 'Gender', 'section' => 'Identity'],
            ['key' => 'birthday', 'label' => 'Birthday', 'section' => 'Identity'],
            ['key' => 'is_minor', 'label' => 'Minor flag', 'section' => 'Identity'],
            ['key' => 'visibility', 'label' => 'Visibility', 'section' => 'Identity'],
            ['key' => 'searchable', 'label' => 'Searchable', 'section' => 'Identity'],
            ['key' => 'email', 'label' => 'Email', 'section' => 'Contact'],
            ['key' => 'phone', 'label' => 'Preferred / personal phone', 'section' => 'Contact'],
            ['key' => 'mobile_phone', 'label' => 'Mobile phone', 'section' => 'Contact'],
            ['key' => 'home_phone', 'label' => 'Home phone', 'section' => 'Contact'],
            ['key' => 'preferred_phone_type', 'label' => 'Preferred phone type', 'section' => 'Contact'],
            ['key' => 'mailing_list', 'label' => 'Mailing list', 'section' => 'Contact'],
            ['key' => 'unsubscribe', 'label' => 'Unsubscribe flags', 'section' => 'Contact'],
            ['key' => 'home_church_id', 'label' => 'Home church', 'section' => 'Church and address'],
            ['key' => 'address_street', 'label' => 'Street', 'section' => 'Church and address'],
            ['key' => 'address_city', 'label' => 'City', 'section' => 'Church and address'],
            ['key' => 'address_state', 'label' => 'State', 'section' => 'Church and address'],
            ['key' => 'address_zip', 'label' => 'Zip', 'section' => 'Church and address'],
            ['key' => 'spouse_id', 'label' => 'Spouse link', 'section' => 'Family and source'],
            ['key' => 'spouse_name_unlisted', 'label' => 'Spouse name (unlisted)', 'section' => 'Family and source'],
            ['key' => 'submitted_by', 'label' => 'Submitted by', 'section' => 'Family and source'],
            ['key' => 'nationality', 'label' => 'Nationality', 'section' => 'Family and source'],
            ['key' => 'card_photo_url', 'label' => 'Card photo URL', 'section' => 'Family and source'],
            ['key' => 'notes', 'label' => 'Legacy notes', 'section' => 'Family and source'],
        ];
    }

    public function merge(Person $survivor, Person $duplicate, array $fieldSources, ?User $user = null): PersonMerge
    {
        if ($survivor->is($duplicate)) {
            throw new RuntimeException('A person cannot be merged into itself.');
        }

        return DB::transaction(function () use ($survivor, $duplicate, $fieldSources, $user) {
            $survivor = Person::query()->lockForUpdate()->findOrFail($survivor->id);
            $duplicate = Person::query()->lockForUpdate()->findOrFail($duplicate->id);

            $survivorSnapshot = $this->snapshot($survivor);
            $duplicateSnapshot = $this->snapshot($duplicate);
            $summary = [];

            $this->applyFieldSources($survivor, $duplicate, $fieldSources, $summary);
            $this->repairSpouseLinks($survivor, $duplicate, $summary);
            $this->mergeProfiles($survivor, $duplicate, $summary);
            $this->mergeRoles($survivor, $duplicate, $summary);
            $this->mergeHouseholdMemberships($survivor, $duplicate, $summary);
            $this->mergePersonRelationships($survivor, $duplicate, $summary);
            $this->mergeChurchAffiliations($survivor, $duplicate, $summary);
            $this->mergeCampaignMembers($survivor, $duplicate, $summary);
            $this->reassignPolymorphicRows('notes', 'notable_type', 'notable_id', $survivor, $duplicate, $summary, 'notes');
            $this->reassignPolymorphicRows('external_references', 'referencable_type', 'referencable_id', $survivor, $duplicate, $summary, 'external_references');
            $this->mergeTags($survivor, $duplicate, $summary);
            $this->mergeActivityTargets($survivor, $duplicate, $summary);
            $this->mergeEventAttendances($survivor, $duplicate, $summary);
            $this->mergeEventAttendanceStatusEvents($survivor, $duplicate, $summary);
            $this->mergeEventSpeakers($survivor, $duplicate, $summary);
            $this->mergePersonChangeEvents($survivor, $duplicate, $summary);
            $this->ensureHomeChurchAffiliation($survivor->fresh(), $summary);
            $this->refreshRoles($survivor->fresh(), $summary);

            $this->transferSeniorPastorDesignation($survivor->fresh(), $duplicate, $summary);

            $duplicateId = $duplicate->id;
            $duplicate->delete();

            $merge = PersonMerge::create([
                'survivor_person_id' => $survivor->id,
                'duplicate_person_id' => $duplicateId,
                'merged_by' => $user?->id,
                'merged_at' => now(),
                'field_decisions' => $fieldSources,
                'survivor_snapshot' => $survivorSnapshot,
                'duplicate_snapshot' => $duplicateSnapshot,
                'related_summary' => $summary,
            ]);

            app(PersonHistoryRecorder::class)->record(
                $survivor->fresh(),
                'person_merged',
                'Duplicate person #'.$duplicateId.' was merged into '.$survivor->full_name.'.',
                subject: $merge,
                user: $user,
                metadata: ['related_summary' => $summary],
            );
            app(PersonActivityProjection::class)->recalculate($survivor->id);

            return $merge;
        });
    }

    protected function applyFieldSources(Person $survivor, Person $duplicate, array $fieldSources, array &$summary): void
    {
        $updates = [];

        foreach (self::fieldDefinitions() as $field) {
            $key = $field['key'];
            $source = $fieldSources[$key] ?? 'survivor';
            $survivorValue = $survivor->getAttribute($key);
            $duplicateValue = $duplicate->getAttribute($key);

            if ($source === 'duplicate') {
                $updates[$key] = $duplicateValue;
            } elseif ($this->blankValue($survivorValue) && ! $this->blankValue($duplicateValue)) {
                $updates[$key] = $duplicateValue;
            }
        }

        foreach (['spouse_id'] as $personReferenceField) {
            if (array_key_exists($personReferenceField, $updates) && in_array((int) $updates[$personReferenceField], [$survivor->id, $duplicate->id], true)) {
                $updates[$personReferenceField] = null;
            }
        }

        $resultingMobile = $updates['mobile_phone'] ?? $survivor->mobile_phone;
        $resultingHome = $updates['home_phone'] ?? $survivor->home_phone;

        if (filled($resultingMobile) || filled($resultingHome)) {
            $resultingPreference = $updates['preferred_phone_type'] ?? $survivor->preferred_phone_type;

            if (! in_array($resultingPreference, Person::PHONE_TYPES, true)
                || blank($resultingPreference === Person::PHONE_TYPE_MOBILE ? $resultingMobile : $resultingHome)) {
                $resultingPreference = filled($resultingMobile) ? Person::PHONE_TYPE_MOBILE : Person::PHONE_TYPE_HOME;
            }

            $updates['preferred_phone_type'] = $resultingPreference;
            $updates['phone'] = null;
        } elseif (array_key_exists('mobile_phone', $updates) || array_key_exists('home_phone', $updates)) {
            $updates['preferred_phone_type'] = null;
        }

        if ($updates !== []) {
            foreach ($updates as $key => $value) {
                $survivor->setAttribute($key, $value);
            }
            $survivor->save();
            $this->increment($summary, 'person_fields', count($updates));
        }
    }

    protected function repairSpouseLinks(Person $survivor, Person $duplicate, array &$summary): void
    {
        $updated = DB::table('people')
            ->where('spouse_id', $duplicate->id)
            ->update([
                'spouse_id' => $survivor->id,
                'updated_at' => now(),
            ]);

        if ($updated > 0) {
            $this->increment($summary, 'spouse_links', $updated);
        }

        $cleared = DB::table('people')
            ->where('id', $survivor->id)
            ->where('spouse_id', $survivor->id)
            ->update([
                'spouse_id' => null,
                'updated_at' => now(),
            ]);

        if ($cleared > 0) {
            $this->increment($summary, 'self_spouse_links_cleared', $cleared);
        }
    }

    protected function mergeProfiles(Person $survivor, Person $duplicate, array &$summary): void
    {
        $this->mergeOneToOneProfile('recruiting_profiles', [
            'engagement_stage',
            'hs_grad_year',
            'majors_of_interest',
            'origin',
            'recruited_church_id',
            'recruiter_id',
            'inactive_at',
            'inactive_reason',
        ], $survivor, $duplicate, $summary, ['majors_of_interest']);

        $this->mergeOneToOneProfile('academic_profiles', [
            'student_status',
            'pbc_grad_year',
            'major_studied',
            'completion_status',
        ], $survivor, $duplicate, $summary);

        $this->mergeOneToOneProfile('ministry_profiles', ['primary_role'], $survivor, $duplicate, $summary);
        $this->mergeOneToOneProfile('guest_speaker_profiles', ['bio', 'headshot_path', 'snack_preferences', 'shirt_size'], $survivor, $duplicate, $summary);
    }

    protected function mergeOneToOneProfile(string $table, array $fields, Person $survivor, Person $duplicate, array &$summary, array $arrayFields = []): void
    {
        $duplicateRow = DB::table($table)->where('person_id', $duplicate->id)->first();

        if (! $duplicateRow) {
            return;
        }

        $survivorRow = DB::table($table)->where('person_id', $survivor->id)->first();

        if (! $survivorRow) {
            DB::table($table)
                ->where('id', $duplicateRow->id)
                ->update([
                    'person_id' => $survivor->id,
                    'updated_at' => now(),
                ]);
            $this->increment($summary, $table);

            return;
        }

        $updates = [];

        foreach ($fields as $field) {
            $survivorValue = $survivorRow->{$field} ?? null;
            $duplicateValue = $duplicateRow->{$field} ?? null;

            if (in_array($field, $arrayFields, true)) {
                $merged = collect($this->decodeJsonArray($survivorValue))
                    ->merge($this->decodeJsonArray($duplicateValue))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                if ($merged !== $this->decodeJsonArray($survivorValue)) {
                    $updates[$field] = $merged === [] ? null : json_encode($merged);
                }

                continue;
            }

            if ($this->blankValue($survivorValue) && ! $this->blankValue($duplicateValue)) {
                $updates[$field] = $duplicateValue;
            }
        }

        if ($updates !== []) {
            $updates['updated_at'] = now();
            DB::table($table)->where('id', $survivorRow->id)->update($updates);
        }

        DB::table($table)->where('id', $duplicateRow->id)->delete();
        $this->increment($summary, $table.'_merged');
    }

    protected function mergeRoles(Person $survivor, Person $duplicate, array &$summary): void
    {
        DB::table('people_roles')
            ->where('person_id', $duplicate->id)
            ->orderBy('id')
            ->get()
            ->each(function (object $role) use ($survivor, &$summary) {
                $exists = DB::table('people_roles')
                    ->where('person_id', $survivor->id)
                    ->where('role', $role->role)
                    ->exists();

                if ($exists) {
                    DB::table('people_roles')->where('id', $role->id)->delete();
                    $this->increment($summary, 'roles_deduped');
                } else {
                    DB::table('people_roles')->where('id', $role->id)->update([
                        'person_id' => $survivor->id,
                        'updated_at' => now(),
                    ]);
                    $this->increment($summary, 'roles');
                }
            });
    }

    protected function mergeHouseholdMemberships(Person $survivor, Person $duplicate, array &$summary): void
    {
        DB::table('household_members')
            ->where('person_id', $duplicate->id)
            ->orderBy('id')
            ->get()
            ->each(function (object $membership) use ($survivor, &$summary) {
                $existing = DB::table('household_members')
                    ->where('person_id', $survivor->id)
                    ->where('household_id', $membership->household_id)
                    ->first();

                if ($existing) {
                    DB::table('household_members')->where('id', $existing->id)->update([
                        'role' => $existing->role ?: $membership->role,
                        'is_primary_contact' => (bool) $existing->is_primary_contact || (bool) $membership->is_primary_contact,
                        'joined_at' => $existing->joined_at ?: $membership->joined_at,
                        'left_at' => $existing->left_at ?: $membership->left_at,
                        'updated_at' => now(),
                    ]);
                    DB::table('household_members')->where('id', $membership->id)->delete();
                    $this->increment($summary, 'household_memberships_deduped');
                } else {
                    DB::table('household_members')->where('id', $membership->id)->update([
                        'person_id' => $survivor->id,
                        'updated_at' => now(),
                    ]);
                    $this->increment($summary, 'household_memberships');
                }
            });
    }

    protected function mergePersonRelationships(Person $survivor, Person $duplicate, array &$summary): void
    {
        DB::table('person_relationships')
            ->where('person_id', $duplicate->id)
            ->orWhere('related_person_id', $duplicate->id)
            ->orderBy('id')
            ->get()
            ->each(function (object $relationship) use ($survivor, $duplicate, &$summary) {
                $personId = (int) ($relationship->person_id === $duplicate->id ? $survivor->id : $relationship->person_id);
                $relatedPersonId = (int) ($relationship->related_person_id === $duplicate->id ? $survivor->id : $relationship->related_person_id);

                if ($personId === $relatedPersonId) {
                    DB::table('person_relationships')->where('id', $relationship->id)->delete();
                    $this->increment($summary, 'self_relationships_cleared');

                    return;
                }

                if ($relationship->type === 'spouse' && $personId > $relatedPersonId) {
                    [$personId, $relatedPersonId] = [$relatedPersonId, $personId];
                }

                $existing = DB::table('person_relationships')
                    ->where('person_id', $personId)
                    ->where('related_person_id', $relatedPersonId)
                    ->where('type', $relationship->type)
                    ->where('id', '!=', $relationship->id)
                    ->first();

                if ($existing) {
                    DB::table('person_relationships')->where('id', $existing->id)->update([
                        'category' => $existing->category ?: $relationship->category,
                        'label' => $existing->label ?: $relationship->label,
                        'inverse_label' => $existing->inverse_label ?: $relationship->inverse_label,
                        'started_at' => $existing->started_at ?: $relationship->started_at,
                        'ended_at' => $existing->ended_at ?: $relationship->ended_at,
                        'notes' => $existing->notes ?: $relationship->notes,
                        'updated_at' => now(),
                    ]);
                    DB::table('person_relationships')->where('id', $relationship->id)->delete();
                    $this->increment($summary, 'relationships_deduped');
                } else {
                    DB::table('person_relationships')->where('id', $relationship->id)->update([
                        'person_id' => $personId,
                        'related_person_id' => $relatedPersonId,
                        'updated_at' => now(),
                    ]);
                    $this->increment($summary, 'relationships');
                }
            });
    }

    protected function mergeChurchAffiliations(Person $survivor, Person $duplicate, array &$summary): void
    {
        DB::table('church_affiliations')
            ->where('person_id', $duplicate->id)
            ->orderBy('id')
            ->get()
            ->each(function (object $affiliation) use ($survivor, &$summary) {
                $existing = DB::table('church_affiliations')
                    ->where('person_id', $survivor->id)
                    ->where('church_id', $affiliation->church_id)
                    ->where('role', $affiliation->role)
                    ->where('is_current', $affiliation->is_current)
                    ->where('is_primary', $affiliation->is_primary)
                    ->where('source', $affiliation->source)
                    ->first();

                if ($existing) {
                    DB::table('church_affiliations')->where('id', $affiliation->id)->delete();
                    $this->increment($summary, 'church_affiliations_deduped');
                } else {
                    DB::table('church_affiliations')->where('id', $affiliation->id)->update([
                        'person_id' => $survivor->id,
                        'updated_at' => now(),
                    ]);
                    $this->increment($summary, 'church_affiliations');
                }
            });
    }

    protected function mergeCampaignMembers(Person $survivor, Person $duplicate, array &$summary): void
    {
        DB::table('campaign_members')->where('person_id', $duplicate->id)->orderBy('id')->get()
            ->each(function (object $member) use ($survivor, &$summary): void {
                $existing = DB::table('campaign_members')->where('campaign_id', $member->campaign_id)->where('person_id', $survivor->id)->first();
                if (! $existing) {
                    DB::table('campaign_members')->where('id', $member->id)->update(['person_id' => $survivor->id, 'updated_at' => now()]);
                    $this->increment($summary, 'campaign_members');

                    return;
                }

                $existingContext = $this->decodeJsonObject($existing->context);
                $duplicateContext = $this->decodeJsonObject($member->context);
                $suppressed = $existing->suppressed_at || $member->suppressed_at;
                $latestCall = DB::table('activities')
                    ->join('activity_targets', 'activity_targets.activity_id', '=', 'activities.id')
                    ->where('activities.type', 'call')
                    ->where('activity_targets.target_type', CampaignMember::class)
                    ->whereIn('activity_targets.target_id', [$existing->id, $member->id])
                    ->orderByDesc('activities.occurred_at')
                    ->orderByDesc('activities.id')
                    ->select('activities.occurred_at', 'activities.follow_up_at')
                    ->first();
                $updates = [
                    'context' => json_encode(array_replace($duplicateContext, $existingContext)),
                    'last_called_at' => $latestCall?->occurred_at ?? collect([$existing->last_called_at, $member->last_called_at])->filter()->max(),
                    'next_follow_up_at' => $latestCall ? $latestCall->follow_up_at : ($existing->last_called_at >= $member->last_called_at ? $existing->next_follow_up_at : $member->next_follow_up_at),
                    'suppressed_at' => $existing->suppressed_at ?: $member->suppressed_at,
                    'suppression_reason' => $existing->suppression_reason ?: $member->suppression_reason,
                    'suppressed_by' => $existing->suppressed_by ?: $member->suppressed_by,
                    'suppression_source' => $existing->suppression_source ?: $member->suppression_source,
                    'updated_at' => now(),
                ];
                DB::table('campaign_members')->where('id', $existing->id)->update($updates);

                foreach (['campaign_stage_events', 'campaign_assignment_events', 'campaign_suppression_events'] as $table) {
                    $this->mergeCampaignEventRows($table, (int) $existing->id, (int) $member->id);
                }
                DB::table('campaign_assignments')->where('campaign_member_id', $member->id)->update(['campaign_member_id' => $existing->id, 'updated_at' => now()]);
                DB::table('notes')->where('notable_type', CampaignMember::class)->where('notable_id', $member->id)->update(['notable_id' => $existing->id, 'updated_at' => now()]);
                DB::table('external_references')->where('referencable_type', CampaignMember::class)->where('referencable_id', $member->id)->update(['referencable_id' => $existing->id, 'updated_at' => now()]);

                DB::table('activity_targets')->where('target_type', CampaignMember::class)->where('target_id', $member->id)->orderBy('id')->get()
                    ->each(function (object $target) use ($existing): void {
                        $duplicateTarget = DB::table('activity_targets')->where('activity_id', $target->activity_id)->where('target_type', CampaignMember::class)->where('target_id', $existing->id)->where('role', $target->role)->exists();
                        $duplicateTarget
                            ? DB::table('activity_targets')->where('id', $target->id)->delete()
                            : DB::table('activity_targets')->where('id', $target->id)->update(['target_id' => $existing->id, 'updated_at' => now()]);
                    });

                $latestStageEvent = DB::table('campaign_stage_events')
                    ->where('campaign_member_id', $existing->id)
                    ->orderByDesc('occurred_at')
                    ->orderByDesc('id')
                    ->first(['to_stage_id', 'occurred_at']);
                $latestStageId = $latestStageEvent?->to_stage_id;
                $currentStageEnteredAt = $latestStageEvent?->occurred_at;
                $latestStageId ??= $existing->current_stage_id ?: $member->current_stage_id;
                $currentStageEnteredAt ??= (int) $latestStageId === (int) $existing->current_stage_id
                    ? $existing->current_stage_entered_at
                    : $member->current_stage_entered_at;
                if ($suppressed) {
                    $doNotCallStageId = DB::table('campaign_stages')->where('campaign_id', $existing->campaign_id)->where('key', 'do_not_call')->value('id');
                    if ($doNotCallStageId && (int) $latestStageId !== (int) $doNotCallStageId) {
                        $currentStageEnteredAt = now();
                        DB::table('campaign_stage_events')->insert([
                            'campaign_member_id' => $existing->id,
                            'from_stage_id' => $latestStageId,
                            'to_stage_id' => $doNotCallStageId,
                            'occurred_at' => now(),
                            'source' => 'merge',
                            'metadata' => json_encode(['suppression_invariant' => true]),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                    $latestStageId = $doNotCallStageId ?: $latestStageId;
                }
                DB::table('campaign_members')->where('id', $existing->id)->update([
                    'current_stage_id' => $latestStageId,
                    'current_stage_entered_at' => $currentStageEnteredAt,
                    'updated_at' => now(),
                ]);
                $this->reconcileCampaignAssignments((int) $existing->id);
                DB::table('campaign_members')->where('id', $member->id)->delete();
                $this->increment($summary, 'campaign_members_deduped');
            });
    }

    protected function mergeCampaignEventRows(string $table, int $survivorMemberId, int $duplicateMemberId): void
    {
        DB::table($table)->where('campaign_member_id', $duplicateMemberId)->orderBy('id')->get()
            ->each(function (object $event) use ($table, $survivorMemberId): void {
                $collision = filled($event->source) && filled($event->source_reference)
                    ? DB::table($table)
                        ->where('campaign_member_id', $survivorMemberId)
                        ->where('source', $event->source)
                        ->where('source_reference', $event->source_reference)
                        ->first()
                    : null;

                if ($collision && [$collision->occurred_at, $collision->id] >= [$event->occurred_at, $event->id]) {
                    DB::table($table)->where('id', $event->id)->delete();

                    return;
                }
                if ($collision) {
                    DB::table($table)->where('id', $collision->id)->delete();
                }
                DB::table($table)->where('id', $event->id)->update(['campaign_member_id' => $survivorMemberId, 'updated_at' => now()]);
            });
    }

    protected function reconcileCampaignAssignments(int $campaignMemberId): void
    {
        $roles = DB::table('campaign_assignments')->where('campaign_member_id', $campaignMemberId)->pluck('role')
            ->merge(DB::table('campaign_assignment_events')->where('campaign_member_id', $campaignMemberId)->pluck('role'))
            ->unique();

        $roles->each(function (string $role) use ($campaignMemberId): void {
            $latestEvent = DB::table('campaign_assignment_events')
                ->where('campaign_member_id', $campaignMemberId)
                ->where('role', $role)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->first();
            $active = DB::table('campaign_assignments')
                ->where('campaign_member_id', $campaignMemberId)
                ->where('role', $role)
                ->whereNull('ended_at')
                ->orderByDesc('started_at')
                ->orderByDesc('id')
                ->get();
            $desiredUserId = $latestEvent?->to_user_id;
            $keeper = $latestEvent
                ? ($desiredUserId ? $active->first(fn (object $assignment) => (int) $assignment->user_id === (int) $desiredUserId) : null)
                : $active->first();

            $active->when($keeper, fn ($assignments) => $assignments->where('id', '!=', $keeper->id))->each(
                fn (object $assignment) => DB::table('campaign_assignments')->where('id', $assignment->id)->update(['ended_at' => now(), 'updated_at' => now()]),
            );

            if ($latestEvent && $desiredUserId && ! $keeper) {
                DB::table('campaign_assignments')->insert([
                    'campaign_member_id' => $campaignMemberId,
                    'user_id' => $desiredUserId,
                    'role' => $role,
                    'started_at' => $latestEvent->occurred_at,
                    'assigned_by' => $latestEvent->created_by,
                    'source' => 'merge',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    protected function reassignPolymorphicRows(string $table, string $typeColumn, string $idColumn, Person $survivor, Person $duplicate, array &$summary, string $summaryKey): void
    {
        $updated = DB::table($table)
            ->where($typeColumn, Person::class)
            ->where($idColumn, $duplicate->id)
            ->update([
                $idColumn => $survivor->id,
                'updated_at' => now(),
            ]);

        if ($updated > 0) {
            $this->increment($summary, $summaryKey, $updated);
        }
    }

    protected function mergeTags(Person $survivor, Person $duplicate, array &$summary): void
    {
        DB::table('taggables')
            ->where('taggable_type', Person::class)
            ->where('taggable_id', $duplicate->id)
            ->orderBy('id')
            ->get()
            ->each(function (object $taggable) use ($survivor, &$summary) {
                $exists = DB::table('taggables')
                    ->where('tag_id', $taggable->tag_id)
                    ->where('taggable_type', Person::class)
                    ->where('taggable_id', $survivor->id)
                    ->exists();

                if ($exists) {
                    DB::table('taggables')->where('id', $taggable->id)->delete();
                    $this->increment($summary, 'tags_deduped');
                } else {
                    DB::table('taggables')->where('id', $taggable->id)->update([
                        'taggable_id' => $survivor->id,
                        'updated_at' => now(),
                    ]);
                    $this->increment($summary, 'tags');
                }
            });
    }

    protected function mergeActivityTargets(Person $survivor, Person $duplicate, array &$summary): void
    {
        DB::table('activity_targets')
            ->where('target_type', Person::class)
            ->where('target_id', $duplicate->id)
            ->orderBy('id')
            ->get()
            ->each(function (object $target) use ($survivor, &$summary) {
                $exists = DB::table('activity_targets')
                    ->where('activity_id', $target->activity_id)
                    ->where('target_type', Person::class)
                    ->where('target_id', $survivor->id)
                    ->where('role', $target->role)
                    ->exists();

                if ($exists) {
                    DB::table('activity_targets')->where('id', $target->id)->delete();
                    $this->increment($summary, 'activity_targets_deduped');
                } else {
                    DB::table('activity_targets')->where('id', $target->id)->update([
                        'target_id' => $survivor->id,
                        'updated_at' => now(),
                    ]);
                    $this->increment($summary, 'activity_targets');
                }
            });
    }

    protected function mergeEventAttendances(Person $survivor, Person $duplicate, array &$summary): void
    {
        DB::table('event_attendances')
            ->where('person_id', $duplicate->id)
            ->orderBy('id')
            ->get()
            ->each(function (object $attendance) use ($survivor, &$summary) {
                $existingQuery = DB::table('event_attendances')
                    ->where('person_id', $survivor->id)
                    ->where('event_id', $attendance->event_id)
                    ->where('status', $attendance->status);

                $this->whereNullable($existingQuery, 'event_year_id', $attendance->event_year_id);
                $this->whereNullable($existingQuery, 'church_id', $attendance->church_id);

                $existing = $existingQuery->first();

                if ($existing) {
                    DB::table('event_attendances')->where('id', $existing->id)->update([
                        'occurred_at' => $existing->occurred_at ?: $attendance->occurred_at,
                        'external_reference_id' => $existing->external_reference_id ?: $attendance->external_reference_id,
                        'updated_at' => now(),
                    ]);
                    DB::table('event_attendance_status_events')
                        ->where('event_attendance_id', $attendance->id)
                        ->update([
                            'event_attendance_id' => $existing->id,
                            'person_id' => $survivor->id,
                            'updated_at' => now(),
                        ]);
                    DB::table('event_attendances')->where('id', $attendance->id)->delete();
                    $this->increment($summary, 'event_attendances_deduped');
                } else {
                    DB::table('event_attendances')->where('id', $attendance->id)->update([
                        'person_id' => $survivor->id,
                        'updated_at' => now(),
                    ]);
                    DB::table('event_attendance_status_events')
                        ->where('event_attendance_id', $attendance->id)
                        ->update([
                            'person_id' => $survivor->id,
                            'updated_at' => now(),
                        ]);
                    $this->increment($summary, 'event_attendances');
                }
            });
    }

    protected function mergeEventAttendanceStatusEvents(Person $survivor, Person $duplicate, array &$summary): void
    {
        $updated = DB::table('event_attendance_status_events')
            ->where('person_id', $duplicate->id)
            ->update([
                'person_id' => $survivor->id,
                'updated_at' => now(),
            ]);

        if ($updated > 0) {
            $this->increment($summary, 'event_attendance_status_events', $updated);
        }
    }

    protected function mergeEventSpeakers(Person $survivor, Person $duplicate, array &$summary): void
    {
        DB::table('event_speakers')
            ->where('person_id', $duplicate->id)
            ->orderBy('id')
            ->get()
            ->each(function (object $speaker) use ($survivor, &$summary) {
                $existing = DB::table('event_speakers')
                    ->where('person_id', $survivor->id)
                    ->where('event_year_id', $speaker->event_year_id)
                    ->first();

                if ($existing) {
                    DB::table('event_speakers')->where('id', $existing->id)->update([
                        'status' => $this->strongerSpeakerStatus($existing->status, $speaker->status),
                        'notes' => $this->mergeText($existing->notes, $speaker->notes),
                        'source' => $existing->source ?: $speaker->source,
                        'updated_at' => now(),
                    ]);
                    EventSpeaker::query()->findOrFail($speaker->id)->delete();
                    $this->increment($summary, 'event_speakers_deduped');
                } elseif (OldPathsSpeakerAssignmentHistory::query()->where('assignment_public_uuid', $speaker->public_uuid)->exists()) {
                    $exported = EventSpeaker::query()->findOrFail($speaker->id);
                    $exported->delete();
                    EventSpeaker::query()->create([
                        'event_id' => $speaker->event_id,
                        'event_year_id' => $speaker->event_year_id,
                        'person_id' => $survivor->id,
                        'status' => $speaker->status,
                        'notes' => $speaker->notes,
                        'source' => $speaker->source,
                    ]);
                    $this->increment($summary, 'event_speakers');
                } else {
                    DB::table('event_speakers')->where('id', $speaker->id)->update([
                        'person_id' => $survivor->id,
                        'updated_at' => now(),
                    ]);
                    $this->increment($summary, 'event_speakers');
                }
            });
    }

    protected function mergePersonChangeEvents(Person $survivor, Person $duplicate, array &$summary): void
    {
        $updated = DB::table('person_change_events')
            ->where('person_id', $duplicate->id)
            ->update([
                'person_id' => $survivor->id,
                'updated_at' => now(),
            ]);

        if ($updated > 0) {
            $this->increment($summary, 'person_change_events', $updated);
        }
    }

    protected function ensureHomeChurchAffiliation(Person $survivor, array &$summary): void
    {
        if (! $survivor->home_church_id) {
            return;
        }

        $exists = DB::table('church_affiliations')
            ->where('person_id', $survivor->id)
            ->where('church_id', $survivor->home_church_id)
            ->where('is_current', true)
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('church_affiliations')->insert([
            'person_id' => $survivor->id,
            'church_id' => $survivor->home_church_id,
            'role' => 'member',
            'title' => 'Member',
            'is_current' => true,
            'is_primary' => true,
            'source' => 'merge',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->increment($summary, 'home_church_affiliations_created');
    }

    protected function transferSeniorPastorDesignation(Person $survivor, Person $duplicate, array &$summary): void
    {
        $church = Church::query()->where('senior_pastor_id', $duplicate->id)->first();

        if (! $church) {
            return;
        }

        if ((int) $survivor->home_church_id === (int) $church->id
            && ! Church::query()->where('senior_pastor_id', $survivor->id)->whereKeyNot($church->id)->exists()) {
            app(SeniorPastorAssignmentService::class)->assign($church, $survivor, source: 'person_merge');
            $this->increment($summary, 'senior_pastor_designations_transferred');

            return;
        }

        app(SeniorPastorAssignmentService::class)->clear($church);
        $this->increment($summary, 'senior_pastor_designations_cleared');
    }

    protected function refreshRoles(Person $survivor, array &$summary): void
    {
        $survivor->load(['personRoles', 'recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);

        $roles = $survivor->personRoles
            ->pluck('role')
            ->merge($survivor->derivedRoles())
            ->unique()
            ->values()
            ->all();

        $survivor->syncRoles($roles);
        $this->increment($summary, 'roles_refreshed');
    }

    protected function snapshot(Person $person): array
    {
        $person->load([
            'homeChurch:id,name,address_city,address_state',
            'personRoles:id,person_id,role',
            'recruitingProfile',
            'academicProfile',
            'ministryProfile',
            'guestSpeakerProfile',
            'churchAffiliations',
            'externalReferences',
            'tags',
        ]);

        return [
            'attributes' => $person->getAttributes(),
            'roles' => $person->personRoles->pluck('role')->values()->all(),
            'profile_summaries' => $person->profileSummaries(),
            'tags' => $person->tags->pluck('name')->values()->all(),
            'counts' => [
                'notes' => DB::table('notes')->where('notable_type', Person::class)->where('notable_id', $person->id)->count(),
                'activities' => DB::table('activity_targets')->where('target_type', Person::class)->where('target_id', $person->id)->count(),
                'event_attendances' => DB::table('event_attendances')->where('person_id', $person->id)->count(),
                'event_speakers' => DB::table('event_speakers')->where('person_id', $person->id)->count(),
                'external_references' => DB::table('external_references')->where('referencable_type', Person::class)->where('referencable_id', $person->id)->count(),
                'campaign_members' => DB::table('campaign_members')->where('person_id', $person->id)->count(),
            ],
        ];
    }

    protected function blankValue(mixed $value): bool
    {
        if (is_array($value)) {
            return collect($value)->filter()->isEmpty();
        }

        return $value === null || $value === '';
    }

    protected function decodeJsonArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    protected function decodeJsonObject(mixed $value): array
    {
        return $this->decodeJsonArray($value);
    }

    protected function whereNullable($query, string $column, mixed $value): void
    {
        $value === null ? $query->whereNull($column) : $query->where($column, $value);
    }

    protected function strongerSpeakerStatus(?string $first, ?string $second): ?string
    {
        $rank = ['confirmed' => 5, 'pending' => 4, 'potential' => 3, 'declined' => 2, 'cancelled' => 1];

        return ($rank[$second] ?? 0) > ($rank[$first] ?? 0) ? $second : $first;
    }

    protected function mergeText(?string $first, ?string $second): ?string
    {
        if (blank($first)) {
            return $second;
        }

        if (blank($second) || trim($first) === trim($second)) {
            return $first;
        }

        return trim($first)."\n\n".trim($second);
    }

    protected function increment(array &$summary, string $key, int $amount = 1): void
    {
        $summary[$key] = ($summary[$key] ?? 0) + $amount;
    }
}
