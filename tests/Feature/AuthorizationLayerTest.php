<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Church;
use App\Models\Event;
use App\Models\EventYear;
use App\Models\Person;
use App\Models\SegmentScope;
use App\Models\User;
use App\Services\PersonDuplicateFinder;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthorizationLayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_broad_editor_can_edit_but_cannot_delete_or_merge(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo([
            PermissionCatalog::PEOPLE_EDIT,
            PermissionCatalog::CHURCHES_VIEW,
            PermissionCatalog::CHURCHES_EDIT,
            PermissionCatalog::EVENTS_VIEW,
            PermissionCatalog::EVENTS_EDIT,
            PermissionCatalog::DATA_QUALITY_VIEW,
        ]);
        $user->syncSegmentAccess([], [SegmentScope::RECRUITING]);

        $person = Person::create(['first_name' => 'Editable', 'last_name' => 'Person']);
        $person->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $church = Church::create(['name' => 'Editable Church']);
        $event = Event::create(['name' => 'Editable Event', 'type' => 'conference', 'source' => 'manual']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'source' => 'manual']);

        $this->actingAs($user)
            ->patch(route('people.update', $person), [
                'first_name' => 'Updated',
                'last_name' => 'Person',
                'profile_selection' => 'recruiting',
            ])
            ->assertRedirect(route('people.show', $person));

        $this->actingAs($user)
            ->patch(route('churches.update', $church), ['name' => 'Updated Church'])
            ->assertRedirect(route('churches.show', $church));

        $this->actingAs($user)
            ->patch(route('events.update', $eventYear), [
                'event_id' => $event->id,
                'year' => 2026,
                'status' => 'planned',
            ])
            ->assertRedirect(route('events.show', $eventYear));

        $this->actingAs($user)->delete(route('people.destroy', $person))->assertForbidden();
        $this->actingAs($user)->delete(route('churches.destroy', $church))->assertForbidden();
        $this->actingAs($user)->delete(route('events.destroy', $eventYear))->assertForbidden();
        $this->actingAs($user)->post(route('admin.data-quality.duplicates.merge', 'missing-group'))->assertForbidden();
    }

    public function test_person_deletion_requires_edit_authority_for_every_attached_segment(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(PermissionCatalog::PEOPLE_DELETE);
        $user->syncSegmentAccess([SegmentScope::ACADEMIC], [SegmentScope::RECRUITING]);

        $person = Person::create(['first_name' => 'Multi', 'last_name' => 'Segment']);
        $person->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $person->academicProfile()->create(['student_status' => 'current_student']);

        $this->actingAs($user)->delete(route('people.destroy', $person))->assertForbidden();
        $this->assertDatabaseHas('people', ['id' => $person->id]);

        $user->syncSegmentAccess([], [SegmentScope::RECRUITING, SegmentScope::ACADEMIC]);

        $this->actingAs($user)->delete(route('people.destroy', $person))->assertRedirect(route('people.index'));
        $this->assertDatabaseMissing('people', ['id' => $person->id]);
    }

    public function test_person_merge_requires_edit_authority_for_every_segment_on_both_people(): void
    {
        $user = User::factory()->withoutSegmentAccess()->create();
        $user->givePermissionTo([
            PermissionCatalog::DATA_QUALITY_VIEW,
            PermissionCatalog::PEOPLE_MERGE,
        ]);
        $user->syncSegmentAccess([SegmentScope::ACADEMIC], [SegmentScope::RECRUITING]);

        $survivor = Person::create(['first_name' => 'Scoped', 'last_name' => 'Duplicate', 'email' => 'scoped@example.com']);
        $survivor->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $duplicate = Person::create(['first_name' => 'Scoped', 'last_name' => 'Duplicate', 'email' => 'scoped@example.com']);
        $duplicate->academicProfile()->create(['student_status' => 'current_student']);
        $group = app(PersonDuplicateFinder::class)->groups()->first();
        $payload = [
            'survivor_id' => $survivor->id,
            'duplicate_id' => $duplicate->id,
            'confirm_merge' => '1',
        ];

        $this->actingAs($user)
            ->post(route('admin.data-quality.duplicates.merge', $group['key']), $payload)
            ->assertForbidden();

        $this->assertDatabaseHas('people', ['id' => $duplicate->id]);

        $user->syncSegmentAccess([], [SegmentScope::RECRUITING, SegmentScope::ACADEMIC]);

        $this->actingAs($user)
            ->post(route('admin.data-quality.duplicates.merge', $group['key']), $payload)
            ->assertRedirect(route('admin.data-quality.duplicates.index'));

        $this->assertDatabaseMissing('people', ['id' => $duplicate->id]);
    }

    public function test_view_only_segment_user_can_read_but_cannot_open_mutation_forms(): void
    {
        $user = User::factory()->create();
        $user->syncSegmentAccess([SegmentScope::RECRUITING], []);

        Person::create(['first_name' => 'Visible', 'last_name' => 'Recruit'])
            ->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $this->actingAs($user)->get(route('recruiting.index'))->assertOk();
        $this->actingAs($user)->get(route('recruiting.intake.create'))->assertForbidden();
        $this->actingAs($user)->get(route('recruiting.intake.drawer.create'))->assertForbidden();
    }

    public function test_view_only_campaign_user_can_browse_but_cannot_record_campaign_work(): void
    {
        $user = User::factory()->create();
        $user->syncSegmentAccess([SegmentScope::CAMPAIGNS], []);
        $campaign = Campaign::create(['name' => 'View Only Campaign', 'slug' => 'view-only-campaign', 'status' => 'active']);
        $stage = $campaign->stages()->create(['name' => 'Not Contacted', 'key' => 'not_contacted', 'position' => 1, 'is_active' => true]);
        $person = Person::create(['first_name' => 'Visible', 'last_name' => 'Campaign Member']);
        $member = $campaign->members()->create([
            'person_id' => $person->id,
            'current_stage_id' => $stage->id,
            'current_stage_entered_at' => now(),
        ]);

        $this->actingAs($user)->get(route('campaigns.index'))->assertOk()->assertSee('View Only Campaign');
        $this->actingAs($user)->get(route('campaign-members.index', ['campaign_id' => $campaign->id]))->assertOk()->assertSee('Visible Campaign Member');
        $this->actingAs($user)->get(route('campaign-members.drawer', $member))->assertOk();
        $this->actingAs($user)->get(route('campaign-members.activities.modal', $member))->assertForbidden();
        $this->actingAs($user)->get(route('campaigns.settings', $campaign))->assertForbidden();
    }
}
