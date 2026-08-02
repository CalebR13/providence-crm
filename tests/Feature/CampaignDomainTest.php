<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\Church;
use App\Models\Person;
use App\Models\RecruitingProfile;
use App\Models\SavedView;
use App\Models\SegmentScope;
use App\Models\User;
use App\Services\CampaignMemberService;
use App\Services\PersonMergeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

    public function test_campaign_overview_reports_call_queue_and_stage_age_metrics(): void
    {
        Carbon::setTestNow('2026-07-31 12:00:00');
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $service = app(CampaignMemberService::class);
        $never = $service->addMember($campaign, Person::create(['first_name' => 'Never', 'last_name' => 'Phone', 'phone' => '8475550100']), occurredAt: now()->subDays(10));
        $due = $service->addMember($campaign, Person::create(['first_name' => 'Due', 'last_name' => 'Phone', 'phone' => '8475550101']), occurredAt: now()->subDays(4));
        $service->logCall($due, 'no_answer', now()->subDays(2), now()->subHour(), null, $user);
        $service->addMember($campaign, Person::create(['first_name' => 'No', 'last_name' => 'Phone']), occurredAt: now()->subDay());
        $terminal = $service->addMember($campaign, Person::create(['first_name' => 'Terminal', 'last_name' => 'Member', 'phone' => '8475550102']));
        $service->changeStage($terminal, $campaign->stages->firstWhere('key', 'registered'));
        $suppressed = $service->addMember($campaign, Person::create(['first_name' => 'Suppressed', 'last_name' => 'Member', 'phone' => '8475550103']));
        $service->suppress($suppressed, 'Requested.');

        $response = $this->actingAs($user)->get(route('campaigns.show', $campaign));

        $response->assertOk()
            ->assertViewHas('metrics', fn (array $metrics) => $metrics['total'] === 5
                && $metrics['needs_call'] === 2
                && $metrics['follow_up_due'] === 1
                && $metrics['never_called'] === 3
                && $metrics['called'] === 1
                && $metrics['suppressed'] === 1)
            ->assertViewHas('funnel', fn ($funnel) => $funnel->firstWhere('stage.id', $never->current_stage_id)['oldest_age'] === 10.0)
            ->assertSee('Needs Call')
            ->assertSee('Stage funnel');
    }

    public function test_campaign_settings_are_admin_only(): void
    {
        Role::findOrCreate('system_admin');
        $campaign = $this->campaign();
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::CAMPAIGNS]);
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        $this->actingAs($user)->get(route('campaigns.settings', $campaign))->assertForbidden();
        $this->actingAs($admin)->get(route('campaigns.settings', $campaign))->assertOk()->assertSee('Campaign details')->assertSee('Stages');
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
        $outsider = User::factory()->create();
        $outsider->syncSegmentScopes([SegmentScope::RECRUITING]);
        $member = app(CampaignMemberService::class)->addMember($campaign, Person::create(['first_name' => 'Anna', 'last_name' => 'Able', 'phone' => '8475550102']));

        $this->actingAs($manager)->post(route('campaign-members.bulk-assign'), [
            'campaign_id' => $campaign->id, 'selection_mode' => 'explicit', 'ids' => [$member->id], 'bulk_recruiter_id' => $caller->id,
        ])->assertRedirect();
        $this->assertSame($caller->id, $member->fresh()->currentAssignment->user_id);

        $this->actingAs($caller)->get(route('campaign-members.index', ['campaign_id' => $campaign->id, 'assignee_ids' => [$caller->id]]))
            ->assertOk()
            ->assertViewHas('stats', ['total' => 1, 'assigned_to_me' => 1, 'assigned_needs_call' => 1])
            ->assertSee('All People')
            ->assertSee('My People')
            ->assertSee('My People who need a call')
            ->assertSee('Anna Able');
        $this->actingAs($outsider)->get(route('campaign-members.index', ['campaign_id' => $campaign->id]))->assertForbidden();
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

    public function test_campaign_drawer_shows_person_and_church_context_and_only_call_activities(): void
    {
        Role::findOrCreate('system_admin');
        $admin = User::factory()->create();
        $admin->assignRole('system_admin');
        $campaign = $this->campaign();
        $church = Church::create(['name' => 'Context Baptist Church', 'phone' => '8475550200', 'email' => 'church@example.test']);
        $person = Person::create(['first_name' => 'Drawer', 'last_name' => 'Context', 'phone' => '8475550100', 'email' => 'drawer@example.test', 'home_church_id' => $church->id]);
        $member = app(CampaignMemberService::class)->addMember($campaign, $person, $church);
        app(CampaignMemberService::class)->logCall($member, 'no_answer', now(), null, 'Call details', $admin);
        $email = Activity::create(['type' => 'email', 'category' => 'communication', 'title' => 'Unrelated email', 'occurred_at' => now(), 'created_by' => $admin->id]);
        $email->targets()->create(['target_type' => CampaignMember::class, 'target_id' => $member->id, 'role' => 'campaign_member']);

        $response = $this->actingAs($admin)->get(route('campaign-members.drawer', $member));

        $response->assertOk()
            ->assertSee('Context Baptist Church')
            ->assertSee('drawer@example.test')
            ->assertSee(route('people.show', $person), false)
            ->assertSee('Call details')
            ->assertDontSee('Unrelated email');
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

    private function campaign(string $name = 'Old Paths 2026'): Campaign
    {
        $campaign = Campaign::create(['name' => $name, 'slug' => str($name)->slug(), 'type' => 'outreach', 'status' => 'active']);
        foreach (Campaign::DEFAULT_STAGES as $position => $stage) {
            $campaign->stages()->create(array_merge($stage, ['position' => $position + 1, 'is_terminal' => $stage['is_terminal'] ?? false]));
        }

        return $campaign->load('stages');
    }
}
