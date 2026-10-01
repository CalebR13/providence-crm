<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Church;
use App\Models\ExternalReference;
use App\Models\MinistryProfile;
use App\Models\Note;
use App\Models\Person;
use App\Models\RecruitingProfile;
use App\Models\SavedView;
use App\Models\SegmentScope;
use App\Models\Tag;
use App\Models\User;
use App\Services\CampaignMemberService;
use App\Services\PersonMergeService;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CampaignDomainTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_person_can_belong_to_multiple_campaigns_without_recruiting_state(): void
    {
        $person = Person::create(['first_name' => 'John', 'last_name' => 'Smith']);
        $first = $this->campaign('Old Paths 2026');
        $second = $this->campaign('Youth Conference 2027');
        $service = app(CampaignMemberService::class);

        $service->addMember($first, $person);
        $service->addMember($second, $person);

        $this->assertCount(2, $person->campaignMembers);
        $this->assertNull($person->recruitingProfile);
        $this->assertDatabaseCount('campaign_stage_events', 2);
    }

    public function test_stage_assignment_and_suppression_history_is_append_only(): void
    {
        $campaign = $this->campaign();
        $person = Person::create(['first_name' => 'Jane', 'last_name' => 'Doe', 'phone' => '8475550100']);
        $callerA = User::factory()->create();
        $callerB = User::factory()->create();
        $campaign->callers()->attach([$callerA->id, $callerB->id]);
        $service = app(CampaignMemberService::class);
        $member = $service->addMember($campaign, $person);

        $service->assign($member, $callerA, $callerA);
        $service->assign($member, $callerB, $callerA);
        $service->changeStage($member, $campaign->stages()->where('key', 'maybe')->firstOrFail(), $callerA);
        $service->suppress($member, 'Requested no more calls.', $callerB);
        $service->assign($member, $callerA, $callerB);

        $member->refresh();
        $this->assertTrue($member->isSuppressed());
        $this->assertSame('do_not_call', $member->currentStage->key);
        $this->assertDatabaseCount('campaign_assignment_events', 3);
        $this->assertDatabaseCount('campaign_stage_events', 3);
        $this->assertDatabaseHas('campaign_assignments', ['user_id' => $callerB->id]);
        $this->assertDatabaseHas('campaign_suppression_events', ['campaign_member_id' => $member->id, 'suppressed' => true]);
    }

    public function test_current_stage_entered_at_tracks_projection_event_time(): void
    {
        $campaign = $this->campaign();
        $service = app(CampaignMemberService::class);
        $entered = Carbon::parse('2026-04-01 09:30:00');
        $changed = Carbon::parse('2026-04-05 14:15:00');
        $member = $service->addMember(
            $campaign,
            Person::create(['first_name' => 'Projection', 'last_name' => 'Clock']),
            occurredAt: $entered,
        );

        $this->assertSame($entered->toDateTimeString(), $member->current_stage_entered_at->toDateTimeString());

        $member = $service->changeStage($member, $campaign->stages->firstWhere('key', 'maybe'), occurredAt: $changed);

        $this->assertSame($changed->toDateTimeString(), $member->current_stage_entered_at->toDateTimeString());
        $this->assertDatabaseHas('campaign_stage_events', [
            'campaign_member_id' => $member->id,
            'to_stage_id' => $member->current_stage_id,
            'occurred_at' => $changed->toDateTimeString(),
        ]);
    }

    public function test_campaign_card_shows_actionable_stats_and_opens_members(): void
    {
        Carbon::setTestNow('2026-07-31 12:00:00');
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $service = app(CampaignMemberService::class);
        $service->addMember($campaign, Person::create(['first_name' => 'Never', 'last_name' => 'Phone', 'phone' => '8475550100']), occurredAt: now()->subDays(10));
        $due = $service->addMember($campaign, Person::create(['first_name' => 'Due', 'last_name' => 'Phone', 'phone' => '8475550101']), occurredAt: now()->subDays(4));
        $service->logCall($due, 'no_answer', now()->subDays(2), now()->subHour(), null, $user);
        $service->addMember($campaign, Person::create(['first_name' => 'No', 'last_name' => 'Phone']), occurredAt: now()->subDay());
        $terminal = $service->addMember($campaign, Person::create(['first_name' => 'Terminal', 'last_name' => 'Member', 'phone' => '8475550102']));
        $service->changeStage($terminal, $campaign->stages->firstWhere('key', 'registered'));
        $suppressed = $service->addMember($campaign, Person::create(['first_name' => 'Suppressed', 'last_name' => 'Member', 'phone' => '8475550103']));
        $service->suppress($suppressed, 'Requested.');

        $response = $this->actingAs($user)->get(route('campaigns.index'));

        $response->assertOk()
            ->assertViewHas('campaigns', fn ($campaigns) => ($card = $campaigns->firstWhere('id', $campaign->id)) !== null
                && $card->active_members_count === 5
                && $card->needs_call_count === 2
                && $card->follow_up_due_count === 1
                && $card->unassigned_count === 5)
            ->assertSee(route('campaign-members.index', ['campaign_id' => $campaign->id]), false)
            ->assertSee('Members')
            ->assertSee('Needs call')
            ->assertSee('Follow-up due')
            ->assertSee('Unassigned')
            ->assertDontSee('Callable')
            ->assertDontSee('Event link');

        $this->actingAs($user)->get(route('campaigns.show', $campaign))
            ->assertRedirect(route('campaign-members.index', ['campaign_id' => $campaign->id]));
    }

    public function test_campaign_settings_require_campaign_edit_access(): void
    {
        Role::findOrCreate('system_admin');
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        $this->actingAs($user)->get(route('campaigns.settings', $campaign))->assertOk();
        $this->actingAs($admin)->get(route('campaigns.settings', $campaign))
            ->assertOk()
            ->assertSee('Campaign details')
            ->assertSee('Stages')
            ->assertSee('Add members')
            ->assertDontSee('Campaign navigation');
        $this->actingAs($admin)->get(route('campaigns.index'))
            ->assertOk()
            ->assertSee(route('campaigns.settings', $campaign), false);
    }

    public function test_campaign_index_hides_archived_campaigns_by_default_and_filters_a_table(): void
    {
        $active = $this->campaign('Active Campaign');
        $completed = $this->campaign('Completed Campaign', ['status' => 'completed']);
        $archived = $this->campaign('Archived Campaign', ['status' => 'archived']);
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);

        $this->actingAs($user)->get(route('campaigns.index'))
            ->assertOk()
            ->assertSee('<table', false)
            ->assertSee($active->name)
            ->assertSee($completed->name)
            ->assertDontSee($archived->name);

        $this->actingAs($user)->get(route('campaigns.index', ['status' => 'archived']))
            ->assertOk()
            ->assertSee($archived->name)
            ->assertDontSee($active->name)
            ->assertDontSee($completed->name);
    }

    public function test_admin_can_import_people_from_a_campaign_with_stage_exclusions(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $source = $this->campaign('Source Campaign');
        $service = app(CampaignMemberService::class);
        $included = $service->addMember($source, Person::create(['first_name' => 'Included', 'last_name' => 'Person']));
        $caller = User::factory()->create();
        $source->callers()->attach($caller->id, ['added_by' => $admin->id]);
        $service->assign($included, $caller, $admin);
        $excluded = $service->addMember($source, Person::create(['first_name' => 'Maybe', 'last_name' => 'Person']));
        $service->changeStage($excluded, $source->stages->firstWhere('key', 'maybe'));
        $suppressed = $service->addMember($source, Person::create(['first_name' => 'Suppressed', 'last_name' => 'Person']));
        $service->suppress($suppressed, 'Requested no calls.');
        $reset = $service->addMember($source, Person::create(['first_name' => 'Registered', 'last_name' => 'Person']));
        $service->changeStage($reset, $source->stages->firstWhere('key', 'registered'));

        $response = $this->actingAs($admin)->post(route('campaigns.store'), [
            'name' => 'Imported Campaign',
            'status' => 'active',
            'source_campaign_id' => $source->id,
            'excluded_stage_ids' => [
                $source->stages->firstWhere('key', 'maybe')->id,
                $source->stages->firstWhere('key', 'do_not_call')->id,
            ],
        ]);
        $campaign = Campaign::query()->where('name', 'Imported Campaign')->firstOrFail();
        $response->assertRedirect(route('campaign-members.index', ['campaign_id' => $campaign->id]));
        $this->assertSame([$included->person_id, $reset->person_id], $campaign->members()->orderBy('person_id')->pluck('person_id')->all());
        $this->assertSame(['not_contacted'], $campaign->members()->with('currentStage')->get()->pluck('currentStage.key')->unique()->values()->all());
        $this->assertSame(['campaign_import'], $campaign->members()->pluck('source')->unique()->values()->all());
        $this->assertFalse($campaign->hasCaller($caller));
        $this->assertNull($campaign->members()->where('person_id', $included->person_id)->firstOrFail()->currentAssignment);
        $this->assertDatabaseMissing('campaign_members', ['campaign_id' => $campaign->id, 'person_id' => $excluded->person_id]);
        $this->assertDatabaseMissing('campaign_members', ['campaign_id' => $campaign->id, 'person_id' => $suppressed->person_id]);
    }

    public function test_admin_can_copy_active_callers_and_current_assignments_when_importing_a_campaign(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $source = $this->campaign('Assigned Source Campaign');
        $service = app(CampaignMemberService::class);
        $previousCaller = User::factory()->create();
        $currentCaller = User::factory()->create();
        $unusedCaller = User::factory()->create();
        $disabledCaller = User::factory()->create();
        $source->callers()->attach(
            [$previousCaller->id, $currentCaller->id, $unusedCaller->id, $disabledCaller->id],
            ['added_by' => $admin->id],
        );

        $assigned = $service->addMember($source, Person::create(['first_name' => 'Currently', 'last_name' => 'Assigned']));
        $service->assign($assigned, $previousCaller, $admin);
        $service->assign($assigned, $currentCaller, $admin);
        $unassigned = $service->addMember($source, Person::create(['first_name' => 'Never', 'last_name' => 'Assigned']));
        $disabledAssigned = $service->addMember($source, Person::create(['first_name' => 'Disabled', 'last_name' => 'Caller']));
        $service->assign($disabledAssigned, $disabledCaller, $admin);
        $disabledCaller->update(['disabled_at' => now()]);
        $excluded = $service->addMember($source, Person::create(['first_name' => 'Excluded', 'last_name' => 'Assignment']));
        $service->assign($excluded, $currentCaller, $admin);
        $service->changeStage($excluded, $source->stages->firstWhere('key', 'maybe'));

        $this->actingAs($admin)->get(route('campaigns.drawer.create'))
            ->assertOk()
            ->assertSee('Copy caller assignments too');

        $response = $this->actingAs($admin)->post(route('campaigns.store'), [
            'name' => 'Assigned Import Campaign',
            'status' => 'active',
            'source_campaign_id' => $source->id,
            'copy_caller_assignments' => '1',
            'excluded_stage_ids' => [$source->stages->firstWhere('key', 'maybe')->id],
        ]);

        $campaign = Campaign::query()->where('name', 'Assigned Import Campaign')->firstOrFail();
        $response->assertRedirect(route('campaign-members.index', ['campaign_id' => $campaign->id]));
        $this->assertSame(
            [$previousCaller->id, $currentCaller->id, $unusedCaller->id],
            $campaign->callers()->orderBy('users.id')->pluck('users.id')->all(),
        );
        $this->assertFalse($campaign->hasCaller($disabledCaller));
        $this->assertSame(
            $currentCaller->id,
            $campaign->members()->where('person_id', $assigned->person_id)->firstOrFail()->currentAssignment?->user_id,
        );
        $this->assertNull($campaign->members()->where('person_id', $unassigned->person_id)->firstOrFail()->currentAssignment);
        $this->assertNull($campaign->members()->where('person_id', $disabledAssigned->person_id)->firstOrFail()->currentAssignment);
        $this->assertDatabaseMissing('campaign_members', ['campaign_id' => $campaign->id, 'person_id' => $excluded->person_id]);
        $destinationMemberIds = $campaign->members()->pluck('id');
        $this->assertSame(1, $campaign->members()->whereHas('assignments')->count());
        $this->assertSame(1, DB::table('campaign_assignment_events')->whereIn('campaign_member_id', $destinationMemberIds)->count());
        $this->assertDatabaseHas('campaign_assignments', [
            'campaign_member_id' => $campaign->members()->where('person_id', $assigned->person_id)->value('id'),
            'user_id' => $currentCaller->id,
            'source' => 'campaign_import',
        ]);
    }

    public function test_completed_campaign_is_read_only_but_can_be_reactivated(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $campaign = $this->campaign('Completed Campaign Guard');
        $caller = User::factory()->create();
        $campaign->callers()->attach($caller->id, ['added_by' => $admin->id]);
        $member = app(CampaignMemberService::class)->addMember($campaign, Person::create(['first_name' => 'Read', 'last_name' => 'Only']));
        $activity = app(CampaignMemberService::class)->logCall($member, 'no_answer', now(), null, 'Original activity', $admin);
        $campaign->update(['status' => 'completed']);

        $this->actingAs($admin)->patch(route('campaign-members.stage.update', $member), [
            'stage_id' => $campaign->stages->firstWhere('key', 'maybe')->id,
        ])->assertSessionHasErrors('campaign');
        $this->assertSame('attempted', $member->fresh()->currentStage->key);

        $this->actingAs($admin)->post(route('campaigns.stages.store', $campaign), ['name' => 'Blocked Stage'])
            ->assertSessionHasErrors('campaign');
        $this->assertDatabaseMissing('campaign_stages', ['campaign_id' => $campaign->id, 'key' => 'blocked_stage']);

        $this->actingAs($admin)->patch(route('activities.update', $activity), [
            'title' => 'Changed activity',
            'type' => 'call',
            'occurred_at' => now()->toDateTimeString(),
            'person_id' => $member->person_id,
        ])->assertSessionHasErrors('campaign');
        $this->assertSame('Call: No answer', $activity->fresh()->title);
        $this->actingAs($admin)->delete(route('activities.destroy', $activity))
            ->assertSessionHasErrors('campaign');
        $this->assertModelExists($activity);

        $this->actingAs($admin)->patch(route('campaigns.update', $campaign), ['status' => 'active'])
            ->assertRedirect();
        $this->assertSame('active', $campaign->fresh()->status);
        $this->assertTrue($campaign->hasCaller($caller));
    }

    public function test_campaign_no_longer_has_unused_type_or_date_properties(): void
    {
        $this->assertFalse(Schema::hasColumn('campaigns', 'type'));
        $this->assertFalse(Schema::hasColumn('campaigns', 'starts_on'));
        $this->assertFalse(Schema::hasColumn('campaigns', 'ends_on'));
        $this->assertSame(['active', 'completed', 'archived'], Campaign::STATUSES);
    }

    public function test_admin_can_manage_and_reorder_custom_campaign_stages_with_protections(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $campaign = $this->campaign();

        $this->actingAs($admin)->post(route('campaigns.stages.store', $campaign), ['name' => 'Needs Prayer'])
            ->assertRedirect();
        $custom = $campaign->stages()->where('key', 'needs_prayer')->firstOrFail();
        $this->actingAs($admin)->get(route('campaigns.stages.drawer.edit', [$campaign, $custom]))->assertOk()->assertSee('Edit Needs Prayer');
        $this->actingAs($admin)->patch(route('campaigns.stages.update', [$campaign, $custom]), [
            'name' => 'Prayer Follow-up', 'reporting_category' => 'open', 'is_terminal' => '1',
        ])->assertRedirect();
        $this->assertDatabaseHas('campaign_stages', ['id' => $custom->id, 'name' => 'Prayer Follow-up', 'is_terminal' => true]);

        $this->actingAs($admin)->patch(route('campaigns.stages.reorder', [$campaign, $custom]), ['direction' => 'up'])->assertRedirect();
        $positions = $campaign->stages()->orderBy('position')->pluck('position')->all();
        $this->assertSame(range(1, count($positions)), $positions);
        $this->assertSame(count($positions) - 1, $custom->fresh()->position);

        $this->actingAs($admin)->patch(route('campaigns.stages.status', [$campaign, $custom]), ['is_active' => false])->assertRedirect();
        $this->assertFalse($custom->fresh()->is_active);
        $this->actingAs($admin)->delete(route('campaigns.stages.destroy', [$campaign, $custom]))->assertRedirect();
        $this->assertModelMissing($custom);

        $default = $campaign->stages()->where('key', 'not_contacted')->firstOrFail();
        $dnc = $campaign->stages()->where('key', 'do_not_call')->firstOrFail();
        $this->actingAs($admin)->delete(route('campaigns.stages.destroy', [$campaign, $default]))->assertSessionHasErrors('stage');
        $this->actingAs($admin)->patch(route('campaigns.stages.status', [$campaign, $dnc]), ['is_active' => false])->assertSessionHasErrors('stage');
        $this->assertTrue($dnc->fresh()->is_active);

        $this->actingAs($admin)->post(route('campaigns.stages.store', $campaign), ['name' => 'Used Custom'])->assertRedirect();
        $used = $campaign->stages()->where('key', 'used_custom')->firstOrFail();
        app(CampaignMemberService::class)->addMember($campaign, Person::create(['first_name' => 'Uses', 'last_name' => 'Stage']), stage: $used);
        $this->actingAs($admin)->delete(route('campaigns.stages.destroy', [$campaign, $used]))->assertSessionHasErrors('stage');
        $usedMember = $used->members()->firstOrFail();
        app(CampaignMemberService::class)->changeStage($usedMember, $default);
        $this->actingAs($admin)->delete(route('campaigns.stages.destroy', [$campaign, $used]))->assertSessionHasErrors('stage');
        $this->assertModelExists($used);
    }

    public function test_suppressed_members_cannot_change_stage_and_unsuppress_restores_prior_stage(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $service = app(CampaignMemberService::class);
        $member = $service->addMember($campaign, Person::create(['first_name' => 'Stage', 'last_name' => 'Guard']));
        $maybe = $campaign->stages->firstWhere('key', 'maybe');
        $attempted = $campaign->stages->firstWhere('key', 'attempted');
        $service->changeStage($member, $maybe, $user);
        $service->suppress($member, 'Requested DNC.', $user);

        $this->actingAs($user)->post(route('campaign-members.bulk-stage'), [
            'campaign_id' => $campaign->id,
            'selection_mode' => 'explicit',
            'ids' => [$member->id],
            'bulk_stage' => $attempted->id,
        ])->assertSessionHasErrors('stage_id');
        $this->assertSame('do_not_call', $member->fresh()->currentStage->key);

        $before = $member->stageEvents()->count();
        $service->unsuppress($member, 'Consent restored.', $user);

        $this->assertFalse($member->fresh()->isSuppressed());
        $this->assertSame('maybe', $member->fresh()->currentStage->key);
        $this->assertSame($before + 1, $member->stageEvents()->count());
    }

    public function test_unsuppress_uses_campaign_default_when_there_is_no_prior_callable_stage(): void
    {
        $campaign = $this->campaign();
        $service = app(CampaignMemberService::class);
        $member = $service->addMember(
            $campaign,
            Person::create(['first_name' => 'Default', 'last_name' => 'Restore']),
            stage: $campaign->stages->firstWhere('key', 'do_not_call'),
        );
        $member->update(['suppressed_at' => now()]);

        $before = $member->stageEvents()->count();
        $service->unsuppress($member, 'Allowed again.');

        $this->assertSame('not_contacted', $member->fresh()->currentStage->key);
        $this->assertSame($before + 1, $member->stageEvents()->count());
    }

    public function test_campaign_activity_records_activity_stage_and_follow_up_together(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $church = Church::create(['name' => 'Activity Church']);
        $member = app(CampaignMemberService::class)->addMember(
            $campaign,
            Person::create(['first_name' => 'Outcome', 'last_name' => 'Only', 'home_church_id' => $church->id]),
        );
        $maybe = $campaign->stages->firstWhere('key', 'maybe');

        $this->actingAs($user)->post(route('campaign-members.activities.store', $member), [
            'type' => 'call',
            'title' => 'Conversation',
            'occurred_at' => '2026-08-01 10:00:00',
            'follow_up_at' => '2026-08-05 09:00:00',
            'stage_id' => $maybe->id,
            'body' => 'Interested, but needs to confirm the dates.',
        ])->assertRedirect()->assertSessionHas('status', 'Campaign activity recorded.');

        $member->refresh();
        $this->assertSame('maybe', $member->currentStage->key);
        $this->assertSame('2026-08-01 15:00:00', $member->last_called_at->toDateTimeString());
        $this->assertSame('2026-08-05 14:00:00', $member->next_follow_up_at->toDateTimeString());
        $activity = Activity::where('title', 'Conversation')->firstOrFail();
        $this->assertSame('call', $activity->type);
        $this->assertSame('Interested, but needs to confirm the dates.', $activity->body);
        $this->assertSame('2026-08-05 14:00:00', $activity->follow_up_at->toDateTimeString());
        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => CampaignMember::class,
            'target_id' => $member->id,
        ]);
        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => Person::class,
            'target_id' => $member->person_id,
        ]);
        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => Church::class,
            'target_id' => $church->id,
        ]);
        $this->assertDatabaseCount('notes', 0);

        $this->actingAs($user)->post(route('campaign-members.activities.store', $member), [
            'type' => 'email',
            'occurred_at' => '2026-08-02 11:00:00',
            'stage_id' => '',
        ])->assertRedirect();

        $member->refresh();
        $this->assertSame('maybe', $member->currentStage->key);
        $this->assertNull($member->next_follow_up_at);
        $this->assertDatabaseHas('activities', ['type' => 'email', 'title' => 'Email', 'body' => null]);
    }

    public function test_htmx_campaign_activity_refreshes_drawer_and_invalidates_member_table(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $member = app(CampaignMemberService::class)->addMember($campaign, Person::create([
            'first_name' => 'HTMX',
            'last_name' => 'Refresh',
            'phone' => '8475550100',
        ]));
        $attempted = $campaign->stages->firstWhere('key', 'attempted');
        $url = route('campaign-members.activities.store', array_merge(['campaignMember' => $member->id], [
            'campaign_id' => $campaign->id,
            'columns' => ['name', 'stage', 'last_call', 'follow_up'],
            'sort' => 'name',
            'direction' => 'asc',
            'per_page' => 50,
        ]));

        $response = $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post($url, [
                'type' => 'call',
                'occurred_at' => '2026-08-01 10:00:00',
                'follow_up_at' => '2026-08-05 09:00:00',
                'stage_id' => $attempted->id,
            ]);

        $response->assertOk()
            ->assertHeader('HX-Retarget', '#record-drawer')
            ->assertHeader('HX-Trigger', json_encode([
                'campaign-members-changed' => [
                    'memberId' => $member->id,
                    'message' => 'Campaign activity recorded.',
                    'removed' => false,
                ],
            ]))
            ->assertSee('Attempted')
            ->assertSee('Follow-up')
            ->assertSee('campaign_id='.$campaign->id, false)
            ->assertDontSee('hx-swap-oob', false);
    }

    public function test_campaign_table_refresh_excludes_member_that_no_longer_matches_filter(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $member = app(CampaignMemberService::class)->addMember($campaign, Person::create([
            'first_name' => 'Filtered',
            'last_name' => 'Refresh',
            'phone' => '8475550101',
        ]));
        $notContacted = $campaign->stages->firstWhere('key', 'not_contacted');
        $attempted = $campaign->stages->firstWhere('key', 'attempted');
        $url = route('campaign-members.activities.store', array_merge(['campaignMember' => $member->id], [
            'campaign_id' => $campaign->id,
            'stage_ids' => [$notContacted->id],
            'columns' => ['name', 'stage'],
            'sort' => 'name',
            'direction' => 'asc',
            'per_page' => 50,
        ]));

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post($url, [
                'type' => 'call',
                'occurred_at' => '2026-08-01 10:00:00',
                'stage_id' => $attempted->id,
            ])
            ->assertOk()
            ->assertHeader('HX-Trigger', json_encode([
                'campaign-members-changed' => [
                    'memberId' => $member->id,
                    'message' => 'Campaign activity recorded.',
                    'removed' => false,
                ],
            ]));

        $this->actingAs($user)->get(route('campaign-members.index', [
            'campaign_id' => $campaign->id,
            'stage_ids' => [$notContacted->id],
            'columns' => ['name', 'stage'],
            'sort' => 'name',
            'direction' => 'asc',
            'per_page' => 50,
        ]))->assertOk()->assertDontSee('Filtered Refresh');
    }

    public function test_htmx_caller_update_retains_table_context_and_invalidates_member_table(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $caller = User::factory()->create();
        $campaign->callers()->attach($caller->id);
        $member = app(CampaignMemberService::class)->addMember($campaign, Person::create([
            'first_name' => 'Caller',
            'last_name' => 'Refresh',
        ]));

        $response = $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->patch(route('campaign-members.caller.update', [
                'campaignMember' => $member->id,
                'campaign_id' => $campaign->id,
                'assignee_ids' => ['__unassigned'],
                'sort' => 'assignee',
                'direction' => 'asc',
            ]), ['assignee_id' => $caller->id]);

        $response->assertOk()
            ->assertHeader('HX-Retarget', '#record-drawer')
            ->assertHeader('HX-Trigger', json_encode([
                'campaign-members-changed' => [
                    'memberId' => $member->id,
                    'message' => 'Campaign caller updated.',
                    'removed' => false,
                ],
            ]))
            ->assertSee('assignee_ids%5B0%5D=__unassigned', false)
            ->assertSee('sort=assignee', false);

        $this->assertSame($caller->id, $member->fresh()->currentAssignment->user_id);
    }

    public function test_campaign_negative_stage_and_do_not_call_have_distinct_activity_behavior(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $service = app(CampaignMemberService::class);
        $member = $service->addMember($campaign, Person::create(['first_name' => 'Consent', 'last_name' => 'Choice']));
        $verbalNo = $campaign->stages->firstWhere('key', 'verbal_no');
        $doNotCall = $campaign->stages->firstWhere('key', 'do_not_call');

        $this->actingAs($user)->post(route('campaign-members.activities.store', $member), [
            'type' => 'call',
            'occurred_at' => '2026-08-01 10:00:00',
            'stage_id' => $verbalNo->id,
        ])->assertRedirect();

        $this->assertSame('verbal_no', $member->fresh()->currentStage->key);
        $this->assertFalse($member->fresh()->isSuppressed());

        $this->actingAs($user)->post(route('campaign-members.activities.store', $member), [
            'type' => 'call',
            'occurred_at' => '2026-08-01 11:00:00',
            'stage_id' => $doNotCall->id,
        ])->assertSessionHasErrors('body');

        $this->assertSame('verbal_no', $member->fresh()->currentStage->key);
        $this->assertFalse($member->fresh()->isSuppressed());

        $this->actingAs($user)->post(route('campaign-members.activities.store', $member), [
            'type' => 'call',
            'occurred_at' => '2026-08-01 12:00:00',
            'stage_id' => $doNotCall->id,
            'body' => 'Asked to be removed from this campaign call list.',
        ])->assertRedirect();

        $member->refresh();
        $this->assertTrue($member->isSuppressed());
        $this->assertSame('do_not_call', $member->currentStage->key);
        $this->assertSame('Asked to be removed from this campaign call list.', $member->suppression_reason);
    }

    public function test_campaign_activity_restores_calling_directly_to_the_selected_stage(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $service = app(CampaignMemberService::class);
        $member = $service->addMember($campaign, Person::create(['first_name' => 'Calling', 'last_name' => 'Restored']));
        $service->suppress($member, 'Previously requested.', $user);
        $stageEventsBefore = $member->stageEvents()->count();

        $this->actingAs($user)->post(route('campaign-members.activities.store', $member), [
            'type' => 'text_sms',
            'title' => 'Permission conversation',
            'occurred_at' => '2026-08-01 10:00:00',
            'stage_id' => $campaign->stages->firstWhere('key', 'maybe')->id,
            'body' => 'Permission to call was restored.',
        ])->assertRedirect();

        $member->refresh();
        $this->assertFalse($member->isSuppressed());
        $this->assertSame('maybe', $member->currentStage->key);
        $this->assertSame($stageEventsBefore + 1, $member->stageEvents()->count());
        $this->assertDatabaseHas('campaign_suppression_events', [
            'campaign_member_id' => $member->id,
            'suppressed' => false,
            'reason' => 'Permission to call was restored.',
        ]);
    }

    public function test_calls_are_activities_notes_are_not_calls_and_suppression_is_enforced(): void
    {
        $campaign = $this->campaign();
        $person = Person::create(['first_name' => 'Caleb', 'last_name' => 'Jones', 'phone' => '8475550101']);
        $user = User::factory()->create();
        $member = app(CampaignMemberService::class)->addMember($campaign, $person);

        $call = app(CampaignMemberService::class)->logCall(
            $member, 'spoke_maybe', Carbon::parse('2026-07-29 15:00:00'), Carbon::parse('2026-08-01 15:00:00'), 'Considering it.', $user,
        );
        $this->actingAs($user)->post(route('campaign-members.notes.store', $member), ['body' => 'Internal-only context.'])->assertRedirect();

        $this->assertSame('call', $call->type);
        $this->assertSame('spoke_maybe', $call->call_outcome);
        $this->assertDatabaseHas('activity_targets', ['activity_id' => $call->id, 'target_type' => Person::class, 'target_id' => $person->id]);
        $this->assertDatabaseHas('activity_targets', ['activity_id' => $call->id, 'target_type' => CampaignMember::class, 'target_id' => $member->id]);
        $this->assertDatabaseCount('activities', 1);
        $this->assertDatabaseCount('notes', 1);

        app(CampaignMemberService::class)->suppress($member, 'Do not call.', $user);
        $this->expectException(ValidationException::class);
        app(CampaignMemberService::class)->logCall($member, 'other', now(), null, null, $user);
    }

    public function test_campaign_workspace_supports_my_call_list_bulk_assignment_and_scope_authorization(): void
    {
        $campaign = $this->campaign();
        $manager = User::factory()->create();
        $caller = User::factory()->create();
        $caller->syncSegmentAccess([SegmentScope::CAMPAIGNS], []);
        $campaign->callers()->attach($caller->id);
        $outsider = User::factory()->create();
        $outsider->syncSegmentScopes([SegmentScope::RECRUITING]);
        $member = app(CampaignMemberService::class)->addMember($campaign, Person::create(['first_name' => 'Anna', 'last_name' => 'Able', 'phone' => '8475550102']));

        $this->actingAs($manager)->post(route('campaign-members.bulk-assign'), [
            'campaign_id' => $campaign->id, 'selection_mode' => 'explicit', 'ids' => [$member->id], 'bulk_recruiter_id' => $caller->id,
        ])->assertRedirect();
        $this->assertSame($caller->id, $member->fresh()->currentAssignment->user_id);

        $response = $this->actingAs($caller)->get(route('campaign-members.index', ['campaign_id' => $campaign->id, 'assignee_ids' => [$caller->id]]));
        $response
            ->assertOk()
            ->assertViewHas('stats', ['total' => 1, 'assigned_to_me' => 1, 'assigned_needs_call' => 1])
            ->assertSee('All People')
            ->assertSee('My People')
            ->assertSee('My People who need a call')
            ->assertSee('Anna Able');
        $content = str_replace('\/', '/', $response->getContent());
        $this->assertStringNotContainsString(route('campaign-members.bulk-assign', ['campaign_id' => $campaign->id], false), $content);
        $this->assertStringNotContainsString(route('campaign-members.bulk-stage', ['campaign_id' => $campaign->id], false), $content);
        $this->actingAs($outsider)->get(route('campaign-members.index', ['campaign_id' => $campaign->id]))->assertForbidden();
    }

    public function test_campaign_member_can_be_hard_removed_without_deleting_person_activities(): void
    {
        $campaign = $this->campaign();
        $otherCampaign = $this->campaign('Other Campaign');
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $person = Person::create(['first_name' => 'Remove', 'last_name' => 'Member', 'phone' => '8475550102']);
        $service = app(CampaignMemberService::class);
        $member = $service->addMember($campaign, $person);
        $otherMember = $service->addMember($otherCampaign, $person);
        $caller = User::factory()->create();
        $campaign->callers()->attach($caller->id);
        $service->assign($member, $caller, $user);
        $preservedActivity = $service->logCall($member, 'no_answer', now(), null, 'Person activity to keep.', $user);
        $service->changeStage($member, $campaign->stages->firstWhere('key', 'maybe'), $user);
        $service->suppress($member, 'Campaign-specific suppression.', $user);
        $note = $member->notes()->create([
            'body' => 'Campaign-only note.',
            'format' => 'markdown',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $memberReference = ExternalReference::create([
            'referencable_type' => CampaignMember::class,
            'referencable_id' => $member->id,
            'source' => 'test',
            'external_id' => 'member:'.$member->id,
        ]);
        $noteReference = ExternalReference::create([
            'referencable_type' => Note::class,
            'referencable_id' => $note->id,
            'source' => 'test',
            'external_id' => 'note:'.$note->id,
        ]);
        $orphanedActivity = Activity::create([
            'type' => 'note',
            'category' => 'communication',
            'title' => 'Campaign-only activity',
            'occurred_at' => now(),
            'created_by' => $user->id,
        ]);
        $orphanedActivity->targets()->create([
            'target_type' => CampaignMember::class,
            'target_id' => $member->id,
            'role' => 'campaign_member',
        ]);
        $orphanedActivityReference = ExternalReference::create([
            'referencable_type' => Activity::class,
            'referencable_id' => $orphanedActivity->id,
            'source' => 'test',
            'external_id' => 'activity:'.$orphanedActivity->id,
        ]);
        $orphanedActivityNote = Note::create([
            'notable_type' => Activity::class,
            'notable_id' => $orphanedActivity->id,
            'body' => 'Activity-only note.',
            'format' => 'plain',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $orphanedActivityNoteReference = ExternalReference::create([
            'referencable_type' => Note::class,
            'referencable_id' => $orphanedActivityNote->id,
            'source' => 'test',
            'external_id' => 'activity-note:'.$orphanedActivityNote->id,
        ]);

        $this->actingAs($user)
            ->withHeaders(['HX-Request' => 'true'])
            ->delete(route('campaign-members.destroy', [
                'campaignMember' => $member->id,
                'campaign_id' => $campaign->id,
                'search' => 'Remove',
                'sort' => 'name',
                'direction' => 'desc',
            ]))
            ->assertNoContent()
            ->assertHeader('HX-Trigger', json_encode([
                'campaign-members-changed' => [
                    'memberId' => $member->id,
                    'message' => 'Campaign member removed.',
                    'removed' => true,
                ],
            ]));

        $this->assertDatabaseMissing('campaign_members', ['id' => $member->id]);
        $this->assertDatabaseHas('campaign_members', ['id' => $otherMember->id]);
        $this->assertDatabaseHas('people', ['id' => $person->id]);
        $this->assertDatabaseMissing('campaign_assignments', ['campaign_member_id' => $member->id]);
        $this->assertDatabaseMissing('campaign_stage_events', ['campaign_member_id' => $member->id]);
        $this->assertDatabaseMissing('campaign_assignment_events', ['campaign_member_id' => $member->id]);
        $this->assertDatabaseMissing('campaign_suppression_events', ['campaign_member_id' => $member->id]);
        $this->assertDatabaseMissing('notes', ['id' => $note->id]);
        $this->assertDatabaseMissing('external_references', ['id' => $memberReference->id]);
        $this->assertDatabaseMissing('external_references', ['id' => $noteReference->id]);
        $this->assertDatabaseMissing('external_references', ['id' => $orphanedActivityReference->id]);
        $this->assertDatabaseMissing('external_references', ['id' => $orphanedActivityNoteReference->id]);
        $this->assertDatabaseMissing('activity_targets', ['target_type' => CampaignMember::class, 'target_id' => $member->id]);
        $this->assertDatabaseHas('activities', ['id' => $preservedActivity->id]);
        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $preservedActivity->id,
            'target_type' => Person::class,
            'target_id' => $person->id,
        ]);
        $this->assertDatabaseMissing('notes', ['id' => $orphanedActivityNote->id]);
        $this->assertDatabaseMissing('activities', ['id' => $orphanedActivity->id]);
    }

    public function test_campaign_member_bulk_removal_handles_explicit_selection_and_campaign_scope(): void
    {
        $campaign = $this->campaign();
        $otherCampaign = $this->campaign('Other Campaign');
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $service = app(CampaignMemberService::class);
        $selected = $service->addMember($campaign, Person::create(['first_name' => 'Selected', 'last_name' => 'Member']));
        $unselected = $service->addMember($campaign, Person::create(['first_name' => 'Unselected', 'last_name' => 'Member']));
        $otherCampaignMember = $service->addMember($otherCampaign, Person::create(['first_name' => 'Other', 'last_name' => 'Campaign']));

        $this->actingAs($user)->post(route('campaign-members.bulk-remove'), [
            'campaign_id' => $campaign->id,
            'selection_mode' => 'explicit',
            'ids' => [$selected->id, $otherCampaignMember->id],
        ])->assertRedirect()->assertSessionHas('status', 'Removed 1 campaign members.');

        $this->assertDatabaseMissing('campaign_members', ['id' => $selected->id]);
        $this->assertDatabaseHas('campaign_members', ['id' => $unselected->id]);
        $this->assertDatabaseHas('campaign_members', ['id' => $otherCampaignMember->id]);
    }

    public function test_campaign_member_bulk_removal_honors_filtered_selection_and_exclusions(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $service = app(CampaignMemberService::class);
        $matching = $service->addMember($campaign, Person::create(['first_name' => 'Filtered', 'last_name' => 'Match']));
        $excluded = $service->addMember($campaign, Person::create(['first_name' => 'Filtered', 'last_name' => 'Excluded']));
        $nonMatching = $service->addMember($campaign, Person::create(['first_name' => 'Other', 'last_name' => 'Member']));

        $this->actingAs($user)->post(route('campaign-members.bulk-remove'), [
            'campaign_id' => $campaign->id,
            'selection_mode' => 'all',
            'search' => 'Filtered',
            'exclude_ids' => [$excluded->id],
        ])->assertRedirect()->assertSessionHas('status', 'Removed 1 campaign members.');

        $this->assertDatabaseMissing('campaign_members', ['id' => $matching->id]);
        $this->assertDatabaseHas('campaign_members', ['id' => $excluded->id]);
        $this->assertDatabaseHas('campaign_members', ['id' => $nonMatching->id]);
    }

    public function test_campaign_member_removal_requires_campaign_access_and_is_available_in_the_ui(): void
    {
        $campaign = $this->campaign();
        $member = app(CampaignMemberService::class)->addMember($campaign, Person::create(['first_name' => 'Drawer', 'last_name' => 'Removal']));
        $campaignUser = User::factory()->create();
        $campaignUser->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $outsider = User::factory()->create();
        $outsider->syncSegmentScopes([SegmentScope::RECRUITING]);

        $this->actingAs($outsider)->delete(route('campaign-members.destroy', $member))->assertForbidden();
        $this->assertDatabaseHas('campaign_members', ['id' => $member->id]);

        $response = $this->actingAs($campaignUser)->get(route('campaign-members.index', ['campaign_id' => $campaign->id]));
        $response->assertOk()->assertSee('Remove from campaign');
        $this->assertStringContainsString(
            route('campaign-members.bulk-remove', ['campaign_id' => $campaign->id], false),
            str_replace('\/', '/', $response->getContent()),
        );
        $this->actingAs($campaignUser)->get(route('campaign-members.drawer', $member))
            ->assertOk()
            ->assertSee('campaign-members/'.$member->id.'?campaign_id='.$campaign->id, false)
            ->assertSee('Remove from campaign');
    }

    public function test_campaign_members_can_be_sorted_by_stage_position(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $service = app(CampaignMemberService::class);
        $early = $service->addMember($campaign, Person::create(['first_name' => 'Early', 'last_name' => 'Stage']), stage: $campaign->stages->firstWhere('key', 'not_contacted'));
        $late = $service->addMember($campaign, Person::create(['first_name' => 'Late', 'last_name' => 'Stage']), stage: $campaign->stages->firstWhere('key', 'registered'));
        $middle = $service->addMember($campaign, Person::create(['first_name' => 'Middle', 'last_name' => 'Stage']), stage: $campaign->stages->firstWhere('key', 'maybe'));

        $this->actingAs($user)->get(route('campaign-members.index', [
            'campaign_id' => $campaign->id,
            'sort' => 'stage',
            'direction' => 'asc',
        ]))
            ->assertOk()
            ->assertViewHas('members', fn ($members) => $members->pluck('id')->all() === [$early->id, $middle->id, $late->id]);
    }

    public function test_campaign_members_can_be_sorted_by_caller_and_church(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $alphaCaller = User::factory()->create(['name' => 'Alpha Caller']);
        $zetaCaller = User::factory()->create(['name' => 'Zeta Caller']);
        $campaign->callers()->attach([$alphaCaller->id, $zetaCaller->id]);
        $alphaChurch = Church::create(['name' => 'Alpha Baptist Church']);
        $zetaChurch = Church::create(['name' => 'Zeta Baptist Church']);
        $service = app(CampaignMemberService::class);
        $zeta = $service->addMember($campaign, Person::create([
            'first_name' => 'Zeta',
            'last_name' => 'Church',
            'home_church_id' => $zetaChurch->id,
        ]));
        $alpha = $service->addMember($campaign, Person::create([
            'first_name' => 'Alpha',
            'last_name' => 'Church',
            'home_church_id' => $alphaChurch->id,
        ]));
        $service->assign($zeta, $zetaCaller, $user);
        $service->assign($alpha, $alphaCaller, $user);

        $this->actingAs($user)->get(route('campaign-members.index', [
            'campaign_id' => $campaign->id,
            'sort' => 'assignee',
            'direction' => 'asc',
        ]))
            ->assertOk()
            ->assertViewHas('members', fn ($members) => $members->pluck('id')->all() === [$alpha->id, $zeta->id]);

        $this->actingAs($user)->get(route('campaign-members.index', [
            'campaign_id' => $campaign->id,
            'sort' => 'church',
            'direction' => 'asc',
        ]))
            ->assertOk()
            ->assertViewHas('members', fn ($members) => $members->pluck('id')->all() === [$alpha->id, $zeta->id]);
    }

    public function test_campaign_enrollment_only_accepts_people_visible_to_the_actor(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $person = Person::create(['first_name' => 'Recruiting', 'last_name' => 'Only']);
        RecruitingProfile::create(['person_id' => $person->id]);

        $this->actingAs($user)->post(route('campaigns.members.store', $campaign), [
            'person_id' => $person->id,
        ])->assertNotFound();

        $this->assertDatabaseMissing('campaign_members', ['campaign_id' => $campaign->id, 'person_id' => $person->id]);
    }

    public function test_optional_campaign_stage_key_is_generated_from_name(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $campaign = $this->campaign();

        $this->actingAs($admin)->post(route('campaigns.stages.store', $campaign), [
            'name' => 'Needs Prayer',
        ])->assertRedirect();

        $this->assertDatabaseHas('campaign_stages', ['campaign_id' => $campaign->id, 'key' => 'needs_prayer']);
    }

    public function test_campaign_default_saved_view_applies_with_route_campaign_and_uses_saved_page_size(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $view = SavedView::create([
            'user_id' => $user->id,
            'resource' => 'campaign-members',
            'name' => 'Default campaign view',
            'visibility' => 'private',
            'filters' => ['search' => 'Needle'],
            'per_page' => 100,
            'is_default' => true,
        ]);

        $this->actingAs($user)->get(route('campaign-members.index', ['campaign_id' => $campaign->id]))
            ->assertOk()
            ->assertViewHas('currentView', fn (SavedView $current) => $current->is($view))
            ->assertViewHas('filters', fn (array $filters) => $filters['campaign_id'] === (string) $campaign->id && $filters['search'] === 'Needle')
            ->assertViewHas('perPage', 100);
    }

    public function test_campaign_saved_view_preserves_explicit_columns_without_profiles(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $view = SavedView::create([
            'user_id' => $user->id,
            'resource' => 'campaign-members',
            'name' => 'Compact campaign view',
            'visibility' => 'private',
            'filters' => [],
            'columns' => ['name', 'stage', 'church'],
        ]);

        $this->actingAs($user)->get(route('campaign-members.index', ['campaign_id' => $campaign->id, 'view' => $view->id]))
            ->assertOk()
            ->assertViewHas('currentView', fn (SavedView $current) => $current->is($view))
            ->assertViewHas('selectedColumns', ['name', 'stage', 'church']);
    }

    public function test_never_called_filter_matches_the_metric_definition(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $service = app(CampaignMemberService::class);
        $never = $service->addMember($campaign, Person::create(['first_name' => 'Never', 'last_name' => 'Called']));
        $called = $service->addMember($campaign, Person::create(['first_name' => 'Already', 'last_name' => 'Called']));
        $service->logCall($called, 'no_answer', now(), null, null, $user);

        $response = $this->actingAs($user)->get(route('campaign-members.index', [
            'campaign_id' => $campaign->id,
            'callability' => 'callable',
            'call_status' => 'never',
        ]));
        $response->assertOk()->assertSee($never->person->full_name)->assertDontSee($called->person->full_name);
        $response->assertSee(route('campaign-members.index', [
            'campaign_id' => $campaign->id,
            'callability' => 'callable',
            'call_status' => 'never',
        ]));
    }

    public function test_multiple_people_can_be_enrolled_with_one_stage_and_caller_while_existing_members_are_skipped(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $caller = User::factory()->create();
        $caller->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $campaign = $this->campaign();
        $campaign->callers()->attach($caller->id);
        $people = collect([
            Person::create(['first_name' => 'Existing', 'last_name' => 'Member']),
            Person::create(['first_name' => 'New', 'last_name' => 'One']),
            Person::create(['first_name' => 'New', 'last_name' => 'Two']),
        ]);
        $service = app(CampaignMemberService::class);
        $existing = $service->addMember($campaign, $people[0], stage: $campaign->stages->firstWhere('key', 'maybe'));

        $response = $this->actingAs($admin)->post(route('campaigns.members.store', $campaign), [
            'person_ids' => $people->pluck('id')->all(),
            'stage_id' => $campaign->stages->firstWhere('key', 'attempted')->id,
            'assignee_id' => $caller->id,
        ]);

        $response->assertRedirect()->assertSessionHas('status', '2 added, 1 skipped, 0 failed.');
        $this->assertSame('maybe', $existing->fresh()->currentStage->key);
        $this->assertNull($existing->fresh()->currentAssignment);
        $this->assertSame(3, $campaign->members()->count());
        $this->assertSame(2, $campaign->members()->whereHas('currentAssignment', fn ($query) => $query->where('user_id', $caller->id))->count());
    }

    public function test_campaign_member_drawer_uses_one_unbounded_person_picker(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $campaign = $this->campaign();

        $this->actingAs($admin)->get(route('campaigns.members.drawer.create', $campaign))
            ->assertOk()
            ->assertSee('Search for people and add them to this campaign.')
            ->assertSee('campaignMemberPicker()', false)
            ->assertSee('name="person_ids[]"', false)
            ->assertDontSee('Another person (optional)')
            ->assertDontSee('Choose up to five people');
    }

    public function test_campaign_enrollment_accepts_more_than_five_people(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $campaign = $this->campaign();
        $people = collect(range(1, 7))->map(fn (int $number) => Person::create([
            'first_name' => 'Bulk '.$number,
            'last_name' => 'Member',
        ]));

        $this->actingAs($admin)->post(route('campaigns.members.store', $campaign), [
            'person_ids' => $people->pluck('id')->all(),
            'stage_id' => $campaign->stages->firstWhere('key', 'not_contacted')->id,
        ])->assertRedirect()->assertSessionHas('status', '7 added, 0 skipped, 0 failed.');

        $this->assertSame(7, $campaign->members()->count());
    }

    public function test_needs_call_queue_includes_only_never_called_or_due_callable_people(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $service = app(CampaignMemberService::class);
        $never = $service->addMember($campaign, Person::create(['first_name' => 'Needs', 'last_name' => 'First Call', 'phone' => '8475550100']));
        $due = $service->addMember($campaign, Person::create(['first_name' => 'Needs', 'last_name' => 'Follow Up', 'phone' => '8475550101']));
        $upcoming = $service->addMember($campaign, Person::create(['first_name' => 'Upcoming', 'last_name' => 'Later', 'phone' => '8475550102']));
        $terminal = $service->addMember($campaign, Person::create(['first_name' => 'Terminal', 'last_name' => 'Person', 'phone' => '8475550103']));
        $missingPhone = $service->addMember($campaign, Person::create(['first_name' => 'Missing', 'last_name' => 'Phone']));
        $service->logCall($due, 'no_answer', now()->subDay(), now()->subHour(), null, $user);
        $service->logCall($upcoming, 'no_answer', now(), now()->addDay(), null, $user);
        $service->changeStage($terminal, $campaign->stages->firstWhere('key', 'verbal_no'), $user);

        $response = $this->actingAs($user)->get(route('campaign-members.index', ['campaign_id' => $campaign->id, 'queue' => 'needs_call']));

        $response->assertOk()->assertSee($never->person->full_name)->assertSee($due->person->full_name);
        $response->assertDontSee($upcoming->person->full_name)->assertDontSee($terminal->person->full_name)->assertDontSee($missingPhone->person->full_name);
    }

    public function test_people_bulk_action_adds_explicit_and_filtered_selections_to_a_campaign(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $campaign = $this->campaign();
        $stage = $campaign->stages->firstWhere('key', 'not_contacted');
        $explicit = Person::create(['first_name' => 'Bulk', 'last_name' => 'Explicit']);
        $filtered = Person::create(['first_name' => 'Filtered', 'last_name' => 'Campaign Match']);
        Person::create(['first_name' => 'Excluded', 'last_name' => 'Person']);

        $this->actingAs($admin)->post(route('people.bulk-campaign'), [
            'selection_mode' => 'explicit',
            'ids' => [$explicit->id],
            'campaign_id' => $campaign->id,
            'campaign_stage_id' => $stage->id,
        ])->assertRedirect()->assertSessionHas('status', '1 added, 0 skipped, 0 failed.');

        $this->post(route('people.bulk-campaign'), [
            'selection_mode' => 'all',
            'search' => 'Campaign Match',
            'campaign_id' => $campaign->id,
            'campaign_stage_id' => $stage->id,
        ])->assertRedirect()->assertSessionHas('status', '1 added, 0 skipped, 0 failed.');

        $this->assertDatabaseHas('campaign_members', ['campaign_id' => $campaign->id, 'person_id' => $explicit->id]);
        $this->assertDatabaseHas('campaign_members', ['campaign_id' => $campaign->id, 'person_id' => $filtered->id]);
        $this->assertSame(2, $campaign->members()->count());
    }

    public function test_campaign_drawer_reuses_person_activity_notes_and_tags_while_preserving_campaign_context(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $campaign = $this->campaign();
        $church = Church::create(['name' => 'Context Baptist Church', 'phone' => '8475550200', 'email' => 'church@example.test']);
        $person = Person::create(['first_name' => 'Drawer', 'last_name' => 'Context', 'phone' => '8475550100', 'email' => 'drawer@example.test', 'home_church_id' => $church->id]);
        $member = app(CampaignMemberService::class)->addMember($campaign, $person);
        app(CampaignMemberService::class)->logCall($member, 'no_answer', now(), null, 'Call details', $admin);
        $email = Activity::create(['type' => 'email', 'category' => 'communication', 'title' => 'Unrelated email', 'occurred_at' => now(), 'created_by' => $admin->id]);
        $email->targets()->create(['target_type' => CampaignMember::class, 'target_id' => $member->id, 'role' => 'campaign_member']);
        $personActivity = Activity::create(['type' => 'meeting', 'category' => 'communication', 'title' => 'Person meeting', 'body' => 'Shared activity details', 'occurred_at' => now()->subMinute(), 'created_by' => $admin->id]);
        $personActivity->targets()->create(['target_type' => Person::class, 'target_id' => $person->id, 'role' => 'person']);
        $person->notes()->create(['body' => 'Person-wide context', 'format' => 'markdown', 'created_by' => $admin->id, 'updated_by' => $admin->id]);
        $member->notes()->create(['body' => 'Campaign-only context', 'format' => 'markdown', 'created_by' => $admin->id, 'updated_by' => $admin->id]);
        $tag = Tag::create(['name' => 'Priority', 'slug' => 'priority', 'type' => Tag::SCOPE_PERSON, 'status' => Tag::STATUS_ACTIVE]);
        $person->tags()->attach($tag, ['source' => 'manual']);
        $campaignUser = User::factory()->create();
        $campaignUser->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $campaignUser->givePermissionTo(PermissionCatalog::PEOPLE_EDIT);

        $response = $this->actingAs($campaignUser)->get(route('campaign-members.drawer', $member));

        $response->assertOk()
            ->assertSee('Context Baptist Church')
            ->assertSee('drawer@example.test')
            ->assertSee(route('people.show', $person), false)
            ->assertSee('Call details')
            ->assertSee('Campaign activities')
            ->assertSee('Person meeting')
            ->assertSee('Shared activity details')
            ->assertSee('Person-wide context')
            ->assertSee('Campaign notes')
            ->assertSee('Campaign-only context')
            ->assertSee('Add campaign note')
            ->assertSee('Add activity')
            ->assertSee('Current stage')
            ->assertSee('Person activity')
            ->assertSee('Person notes')
            ->assertSee('person-drawer-recent-activity-card')
            ->assertSee('person-drawer-notes-card')
            ->assertSee('person-field-tags')
            ->assertSee('person-drawer-modal')
            ->assertSee(route('people.activities.modal.create', $person), false)
            ->assertSee(route('people.notes.modal.create', $person), false)
            ->assertSee('Priority')
            ->assertDontSee('Mark do not call')
            ->assertDontSee('Log call')
            ->assertDontSee('max-h-72')
            ->assertDontSee('max-h-64')
            ->assertSee('Unrelated email');
        $this->assertSame(1, substr_count($response->getContent(), 'Call details'));
        $this->assertMatchesRegularExpression('/<\/aside>\s*<div id="campaign-member-modal"><\/div>/', $response->getContent());
        $this->get(route('campaign-members.activities.modal', $member))
            ->assertOk()
            ->assertSee('Add campaign activity')
            ->assertSee('Keep current stage')
            ->assertSee('value=""', false)
            ->assertSee('Follow-up date and time')
            ->assertSee('Email')
            ->assertSee('Text Message')
            ->assertSee('data-activity-date-time="occurred_at"', false)
            ->assertSee('data-activity-date-time="follow_up_at"', false)
            ->assertSee('<template x-teleport="body">', false)
            ->assertSee('name="follow_up_at" value=""', false)
            ->assertDontSee('type="datetime-local"', false)
            ->assertSee('Do not call')
            ->assertSee('different from recording a negative response', false);

        $this->actingAs($campaignUser)
            ->withHeader('HX-Request', 'true')
            ->post(route('campaign-members.activities.store', $member), [
                'type' => '',
                'occurred_at' => '2026-08-27 11:46:00',
                'follow_up_at' => '2026-08-28 11:45:00',
            ])
            ->assertUnprocessable()
            ->assertSee('name="occurred_at" value="2026-08-27 11:46:00"', false)
            ->assertSee('name="follow_up_at" value="2026-08-28 11:45:00"', false);
        $this->get(route('people.activities.modal.create', $person))->assertOk()->assertSee('Add Activity');
        $this->get(route('people.notes.modal.create', $person))->assertOk()->assertSee('Add Note');
    }

    public function test_campaign_checkbox_filters_use_any_semantics_and_survive_bulk_email_selection(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $user->givePermissionTo(PermissionCatalog::DATA_EXPORT);
        $illinois = Church::create(['name' => 'Illinois Church', 'address_state' => 'IL']);
        $indiana = Church::create(['name' => 'Indiana Church', 'address_state' => 'IN']);
        $tagA = Tag::create(['name' => 'Alumni', 'slug' => 'alumni', 'type' => Tag::SCOPE_PERSON, 'status' => Tag::STATUS_ACTIVE]);
        $tagB = Tag::create(['name' => 'Priority', 'slug' => 'priority', 'type' => Tag::SCOPE_PERSON, 'status' => Tag::STATUS_ACTIVE]);
        $tagC = Tag::create(['name' => 'Other', 'slug' => 'other', 'type' => Tag::SCOPE_PERSON, 'status' => Tag::STATUS_ACTIVE]);
        $matches = collect([
            Person::create(['first_name' => 'Illinois', 'last_name' => 'Pastor', 'email' => 'il@example.test', 'home_church_id' => $illinois->id]),
            Person::create(['first_name' => 'Indiana', 'last_name' => 'Missionary', 'email' => 'in@example.test', 'home_church_id' => $indiana->id]),
        ]);
        $excluded = Person::create(['first_name' => 'Excluded', 'last_name' => 'Member', 'email' => 'excluded@example.test']);
        $matches[0]->tags()->attach($tagA, ['source' => 'manual']);
        $matches[1]->tags()->attach($tagB, ['source' => 'manual']);
        $excluded->tags()->attach($tagC, ['source' => 'manual']);
        MinistryProfile::create(['person_id' => $matches[0]->id, 'primary_role' => 'pastor']);
        MinistryProfile::create(['person_id' => $matches[1]->id, 'primary_role' => 'missionary']);
        MinistryProfile::create(['person_id' => $excluded->id, 'primary_role' => 'teacher']);
        $service = app(CampaignMemberService::class);
        $members = $matches->map(fn (Person $person) => $service->addMember($campaign, $person));
        $service->addMember($campaign, $excluded);

        $filters = [
            'campaign_id' => $campaign->id,
            'tag_ids' => [$tagA->id, $tagB->id],
            'ministry_role' => ['pastor', 'missionary'],
            'states' => ['IL', 'IN'],
            'stage_ids' => [$campaign->stages->firstWhere('key', 'not_contacted')->id],
            'assignee_ids' => ['__unassigned'],
        ];
        $response = $this->actingAs($user)->get(route('campaign-members.index', $filters));

        $response->assertOk()->assertSee('Illinois Pastor')->assertSee('Indiana Missionary')->assertDontSee('Excluded Member')
            ->assertSee('Tags: Alumni, Priority')->assertSee('Role: Pastor, Missionary')->assertSee('State: IL, IN')
            ->assertSee('name="tag_ids[]"', false)->assertSee('name="ministry_role[]"', false)->assertSee('name="states[]"', false);
        $this->getJson(route('campaign-members.bulk-emails', $filters))
            ->assertOk()->assertJson(['count' => 2, 'emails' => ['il@example.test', 'in@example.test']]);
        $this->assertCount(2, $members);
    }

    public function test_campaign_stage_and_caller_filters_match_multiple_values_and_unassigned(): void
    {
        $campaign = $this->campaign();
        $viewer = User::factory()->create();
        $viewer->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $viewer->givePermissionTo(PermissionCatalog::DATA_EXPORT);
        $callerA = User::factory()->create(['name' => 'Caller Alpha']);
        $callerA->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $callerB = User::factory()->create(['name' => 'Caller Beta']);
        $callerB->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $campaign->callers()->attach([$callerA->id, $callerB->id]);
        $service = app(CampaignMemberService::class);
        $attempted = $campaign->stages->firstWhere('key', 'attempted');
        $maybe = $campaign->stages->firstWhere('key', 'maybe');
        $verbalYes = $campaign->stages->firstWhere('key', 'verbal_yes');
        $alpha = $service->addMember($campaign, Person::create(['first_name' => 'Alpha', 'last_name' => 'Match', 'email' => 'alpha@example.test']), stage: $attempted);
        $unassigned = $service->addMember($campaign, Person::create(['first_name' => 'Unassigned', 'last_name' => 'Match', 'email' => 'unassigned@example.test']), stage: $maybe);
        $wrongCaller = $service->addMember($campaign, Person::create(['first_name' => 'Wrong', 'last_name' => 'Caller', 'email' => 'wrong-caller@example.test']), stage: $attempted);
        $wrongStage = $service->addMember($campaign, Person::create(['first_name' => 'Wrong', 'last_name' => 'Stage', 'email' => 'wrong-stage@example.test']), stage: $verbalYes);
        $service->assign($alpha, $callerA, $viewer);
        $service->assign($wrongCaller, $callerB, $viewer);
        $service->assign($wrongStage, $callerA, $viewer);
        $filters = [
            'campaign_id' => $campaign->id,
            'stage_ids' => [$attempted->id, $maybe->id],
            'assignee_ids' => [$callerA->id, '__unassigned'],
        ];

        $this->actingAs($viewer)->get(route('campaign-members.index', $filters))
            ->assertOk()
            ->assertSee('Alpha Match')
            ->assertSee('Unassigned Match')
            ->assertDontSee('Wrong Caller')
            ->assertDontSee('Wrong Stage')
            ->assertSee('Stage: Attempted +1')
            ->assertSee('Caller: Unassigned +1');
        $this->getJson(route('campaign-members.bulk-emails', $filters))
            ->assertOk()
            ->assertJson(['count' => 2, 'emails' => ['alpha@example.test', 'unassigned@example.test']]);
        $this->assertNotNull($unassigned);
    }

    public function test_campaign_header_hidden_operational_filters_and_profile_default_match_people_ux(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $campaign = $this->campaign();
        $person = Person::create(['first_name' => 'Profile', 'last_name' => 'Default', 'phone' => '8475550100']);
        RecruitingProfile::create(['person_id' => $person->id, 'engagement_stage' => 'prospect']);
        $person->academicProfile()->create(['student_status' => 'current_student']);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);
        $person->guestSpeakerProfile()->create([]);
        $member = app(CampaignMemberService::class)->addMember($campaign, $person);

        $response = $this->actingAs($admin)->get(route('campaign-members.index', [
            'campaign_id' => $campaign->id,
            'queue' => 'needs_call',
            'callability' => 'callable',
            'call_status' => 'never',
            'follow_up' => 'none',
            'has_phone' => 'yes',
            'sort' => 'name',
            'direction' => 'desc',
            'per_page' => 100,
        ]));

        $response->assertOk()->assertSee('Add members')->assertDontSee('Add people')
            ->assertDontSee('Campaign navigation')
            ->assertViewHas('selectedColumns', fn (array $columns) => array_slice($columns, 0, 2) === ['name', 'profiles'])
            ->assertSee('Profiles')->assertSee('Recruiting')->assertSee('name="queue" value="needs_call"', false)
            ->assertSee('name="callability" value="callable"', false)->assertSee('name="call_status" value="never"', false)
            ->assertSee('name="follow_up" value="none"', false)->assertSee('name="has_phone" value="yes"', false)
            ->assertSee('name="sort" value="name"', false)->assertSee('name="direction" value="desc"', false)
            ->assertSee('name="per_page" value="100"', false)->assertDontSee('<select name="queue"', false)
            ->assertViewHas('members', fn ($members) => collect(['homeChurch', 'recruitingProfile', 'academicProfile', 'ministryProfile', 'guestSpeakerProfile'])
                ->every(fn (string $relation) => $members->first()->person->relationLoaded($relation))
                && array_key_exists('used_speaker_event_count', $members->first()->person->getAttributes()));

        $exportRequest = [
            'campaign_id' => $campaign->id, 'selection_mode' => 'explicit', 'ids' => [$member->id],
            'export_columns' => ['name', 'profiles'],
        ];
        $this->assertStringContainsString('Recruiting', $this->post(route('campaign-members.bulk-export'), $exportRequest)->streamedContent());
        $campaignUser = User::factory()->create();
        $campaignUser->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $campaignUser->givePermissionTo(PermissionCatalog::DATA_EXPORT);
        $this->actingAs($campaignUser);
        $this->assertStringNotContainsString('Recruiting', $this->post(route('campaign-members.bulk-export'), $exportRequest)->streamedContent());
        $this->get(route('campaign-members.index', ['campaign_id' => $campaign->id]))
            ->assertOk()->assertSee('Contact')->assertDontSee('Recruiting')->assertDontSee('Academic')->assertDontSee('Ministry')->assertDontSee('Guest Speaker');
        $this->get(route('campaign-members.drawer', $member))
            ->assertOk()->assertDontSee('Recruiting')->assertDontSee('Academic')->assertDontSee('Ministry')->assertDontSee('Guest Speaker');
        $academicUser = User::factory()->create();
        $academicUser->syncSegmentScopes([SegmentScope::CAMPAIGNS, SegmentScope::ACADEMIC]);
        $this->actingAs($academicUser)->get(route('campaign-members.index', ['campaign_id' => $campaign->id]))
            ->assertOk()->assertSee('Academic')->assertDontSee('Recruiting')->assertDontSee('Ministry')->assertDontSee('Guest Speaker');
    }

    public function test_campaign_uses_current_home_church_without_campaign_persistence_for_rows_calls_and_export(): void
    {
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $user->givePermissionTo(PermissionCatalog::DATA_EXPORT);
        $oldChurch = Church::create(['name' => 'Old Home Church', 'address_state' => 'IL']);
        $currentChurch = Church::create(['name' => 'Current Home Church', 'address_state' => 'IN']);
        $person = Person::create(['first_name' => 'Current', 'last_name' => 'Church', 'home_church_id' => $oldChurch->id]);
        $member = app(CampaignMemberService::class)->addMember($campaign, $person);
        $oldCall = app(CampaignMemberService::class)->logCall($member, 'no_answer', now()->subDay(), null, null, $user);
        $person->update(['home_church_id' => $currentChurch->id]);
        $newCall = app(CampaignMemberService::class)->logCall($member, 'no_answer', now(), null, null, $user);

        $this->assertFalse(Schema::hasColumn('campaign_members', 'church_id'));
        $this->assertDatabaseHas('activity_targets', ['activity_id' => $oldCall->id, 'target_type' => Church::class, 'target_id' => $oldChurch->id]);
        $this->assertDatabaseHas('activity_targets', ['activity_id' => $newCall->id, 'target_type' => Church::class, 'target_id' => $currentChurch->id]);
        $this->actingAs($user)->get(route('campaign-members.index', ['campaign_id' => $campaign->id]))
            ->assertOk()->assertSee('Current Home Church')->assertDontSee('Old Home Church');
        $this->get(route('campaign-members.index', ['campaign_id' => $campaign->id, 'states' => ['IL']]))
            ->assertOk()->assertDontSee('Current Church');
        $this->get(route('campaign-members.index', ['campaign_id' => $campaign->id, 'states' => ['IN']]))
            ->assertOk()->assertSee('Current Church')
            ->assertViewHas('states', fn ($states) => $states->contains('IN') && ! $states->contains('IL'));
        $this->get(route('campaign-members.drawer', $member))->assertOk()->assertSee('Current home church')->assertSee('Current Home Church');
        $csv = $this->post(route('campaign-members.bulk-export'), [
            'campaign_id' => $campaign->id, 'selection_mode' => 'explicit', 'ids' => [$member->id],
            'export_columns' => ['name', 'profiles', 'church'],
        ]);
        $content = $csv->streamedContent();
        $this->assertStringContainsString('Current Home Church', $content);
        $this->assertStringNotContainsString('Old Home Church', $content);
    }

    public function test_person_merge_deduplicates_campaign_members_and_preserves_suppression(): void
    {
        $campaign = $this->campaign();
        $survivor = Person::create(['first_name' => 'Merge', 'last_name' => 'Survivor']);
        $duplicate = Person::create(['first_name' => 'Merge', 'last_name' => 'Duplicate']);
        $service = app(CampaignMemberService::class);
        $survivorMember = $service->addMember($campaign, $survivor, context: ['prior_attendance' => '2024']);
        $duplicateMember = $service->addMember($campaign, $duplicate, context: ['alumni_year' => 2004]);
        $service->suppress($duplicateMember, 'Imported DNC.');

        app(PersonMergeService::class)->merge($survivor, $duplicate, [], User::factory()->create());

        $this->assertDatabaseCount('campaign_members', 1);
        $merged = $survivorMember->fresh();
        $this->assertNotNull($merged->suppressed_at);
        $this->assertSame(2004, $merged->context['alumni_year']);
        $this->assertSame('2024', $merged->context['prior_attendance']);
        $this->assertDatabaseHas('campaign_suppression_events', ['campaign_member_id' => $merged->id]);
    }

    public function test_person_merge_reconciles_campaign_stage_call_follow_up_and_assignment_from_latest_history(): void
    {
        $campaign = $this->campaign();
        $survivor = Person::create(['first_name' => 'History', 'last_name' => 'Survivor']);
        $duplicate = Person::create(['first_name' => 'History', 'last_name' => 'Duplicate']);
        $callerA = User::factory()->create();
        $callerB = User::factory()->create();
        $campaign->callers()->attach([$callerA->id, $callerB->id]);
        $service = app(CampaignMemberService::class);
        $survivorMember = $service->addMember($campaign, $survivor, occurredAt: Carbon::parse('2026-01-01 09:00'));
        $duplicateMember = $service->addMember($campaign, $duplicate, occurredAt: Carbon::parse('2026-01-01 10:00'));

        $service->assign($survivorMember, $callerA, occurredAt: Carbon::parse('2026-01-02 09:00'), source: 'sync', sourceReference: 'shared-assignment');
        $service->assign($duplicateMember, $callerB, occurredAt: Carbon::parse('2026-01-03 09:00'), source: 'sync', sourceReference: 'shared-assignment');
        $service->changeStage($survivorMember, $campaign->stages->firstWhere('key', 'maybe'), occurredAt: Carbon::parse('2026-01-04 09:00'), source: 'sync', sourceReference: 'shared-stage');
        $service->logCall($survivorMember, 'no_answer', Carbon::parse('2026-01-05 09:00'), Carbon::parse('2026-01-08 09:00'), null);
        $service->logCall($duplicateMember, 'spoke_yes', Carbon::parse('2026-01-06 09:00'), Carbon::parse('2026-01-12 09:00'), null);
        $service->changeStage($duplicateMember, $campaign->stages->firstWhere('key', 'verbal_yes'), occurredAt: Carbon::parse('2026-01-07 09:00'), source: 'sync', sourceReference: 'shared-stage');

        app(PersonMergeService::class)->merge($survivor, $duplicate, [], User::factory()->create());

        $merged = $survivorMember->fresh();
        $this->assertSame('verbal_yes', $merged->currentStage->key);
        $this->assertSame('2026-01-06 09:00:00', $merged->current_stage_entered_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-06 09:00:00', $merged->last_called_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-12 09:00:00', $merged->next_follow_up_at->format('Y-m-d H:i:s'));
        $this->assertSame($callerB->id, $merged->currentAssignment->user_id);
        $this->assertDatabaseCount('campaign_members', 1);
        $this->assertSame(1, $merged->stageEvents()->where('source', 'sync')->where('source_reference', 'shared-stage')->count());
        $this->assertSame(1, $merged->assignmentEvents()->where('source', 'sync')->where('source_reference', 'shared-assignment')->count());
    }

    public function test_caller_assignment_requires_campaign_roster_but_can_always_be_cleared(): void
    {
        $campaign = $this->campaign();
        $caller = User::factory()->create();
        $member = app(CampaignMemberService::class)->addMember(
            $campaign,
            Person::create(['first_name' => 'Roster', 'last_name' => 'Required']),
        );

        try {
            app(CampaignMemberService::class)->assign($member, $caller);
            $this->fail('An unrostered caller was assigned.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('assignee_id', $exception->errors());
        }

        $campaign->callers()->attach($caller->id, ['added_by' => $caller->id]);
        app(CampaignMemberService::class)->assign($member, $caller);
        $campaign->callers()->detach($caller->id);
        app(CampaignMemberService::class)->assign($member, null);

        $this->assertNull($member->fresh()->currentAssignment);
    }

    public function test_current_assignment_is_explicitly_the_active_caller_role(): void
    {
        $campaign = $this->campaign();
        $caller = User::factory()->create();
        $observer = User::factory()->create();
        $campaign->callers()->attach($caller->id);
        $member = app(CampaignMemberService::class)->addMember(
            $campaign,
            Person::create(['first_name' => 'Role', 'last_name' => 'Projection']),
        );
        app(CampaignMemberService::class)->assign($member, $caller, role: 'caller');
        app(CampaignMemberService::class)->assign($member, $observer, role: 'observer');

        $this->assertSame($caller->id, $member->fresh()->currentAssignment->user_id);
    }

    public function test_campaign_roster_cannot_remove_a_caller_with_an_active_assignment(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $campaign = $this->campaign();
        $caller = User::factory()->create();
        $campaign->callers()->attach($caller->id, ['added_by' => $admin->id]);
        $member = app(CampaignMemberService::class)->addMember($campaign, Person::create(['first_name' => 'Active', 'last_name' => 'Assignment']));
        app(CampaignMemberService::class)->assign($member, $caller, $admin);
        $payload = [
            'name' => $campaign->name,
            'purpose' => $campaign->purpose,
            'status' => $campaign->status,
            'event_year_id' => $campaign->event_year_id,
            'caller_ids' => [],
        ];

        $this->actingAs($admin)->patch(route('campaigns.update', $campaign), $payload)
            ->assertSessionHasErrors('caller_ids');
        $this->assertTrue($campaign->hasCaller($caller));

        app(CampaignMemberService::class)->assign($member, null, $admin);
        $this->actingAs($admin)->patch(route('campaigns.update', $campaign), $payload)
            ->assertRedirect();
        $this->assertFalse($campaign->hasCaller($caller));
    }

    public function test_roster_only_caller_is_limited_to_their_assignments_and_recording_work(): void
    {
        $campaign = $this->campaign();
        $manager = User::factory()->create();
        $caller = User::factory()->create();
        $caller->syncSegmentAccess([], []);
        $campaign->callers()->attach($caller->id, ['added_by' => $manager->id]);
        $service = app(CampaignMemberService::class);
        $assigned = $service->addMember($campaign, Person::create(['first_name' => 'Assigned', 'last_name' => 'Caller', 'email' => 'assigned@example.test']));
        $other = $service->addMember($campaign, Person::create(['first_name' => 'Other', 'last_name' => 'Member', 'email' => 'other@example.test']));
        $service->assign($assigned, $caller, $manager);

        $this->actingAs($caller)->get(route('campaign-members.index', ['campaign_id' => $campaign->id]))
            ->assertOk()
            ->assertSee('Assigned Caller')
            ->assertDontSee('Other Member')
            ->assertDontSee('Remove from campaign');
        $this->actingAs($caller)->get(route('campaign-members.drawer', $other))->assertForbidden();
        $this->getJson(route('campaign-members.bulk-emails', ['campaign_id' => $campaign->id]))->assertForbidden();
        $caller->givePermissionTo(PermissionCatalog::DATA_EXPORT);
        $this->getJson(route('campaign-members.bulk-emails', ['campaign_id' => $campaign->id]))
            ->assertOk()
            ->assertJson(['count' => 1, 'emails' => ['assigned@example.test']]);
        $this->actingAs($caller)->post(route('campaign-members.notes.store', $assigned), ['body' => 'Caller note.'])
            ->assertRedirect();
        $this->actingAs($caller)->patch(route('campaign-members.caller.update', $assigned), ['assignee_id' => null])
            ->assertForbidden();
        $this->actingAs($caller)->post(route('campaign-members.suppress', $assigned), ['reason' => 'No calls.'])
            ->assertForbidden();
        $this->actingAs($caller)->post(route('campaign-members.bulk-stage'), [
            'campaign_id' => $campaign->id,
            'selection_mode' => 'explicit',
            'ids' => [$assigned->id],
            'bulk_stage' => $campaign->stages->firstWhere('key', 'attempted')->id,
        ])->assertForbidden();

        $this->assertDatabaseHas('notes', [
            'notable_type' => CampaignMember::class,
            'notable_id' => $assigned->id,
            'body' => 'Caller note.',
        ]);
    }

    private function campaign(string $name = 'Old Paths 2026', array $attributes = []): Campaign
    {
        $campaign = Campaign::create(array_merge(['name' => $name, 'slug' => str($name)->slug(), 'status' => 'active'], $attributes));
        foreach (Campaign::DEFAULT_STAGES as $position => $stage) {
            $campaign->stages()->create(array_merge($stage, ['position' => $position + 1, 'is_terminal' => $stage['is_terminal'] ?? false]));
        }

        return $campaign->load('stages');
    }
}
