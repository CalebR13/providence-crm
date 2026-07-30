<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignMember;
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
            ->assertOk()->assertSee('My Call List')->assertSee('Anna Able');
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
