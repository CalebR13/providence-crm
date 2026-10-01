<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Church;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventYear;
use App\Models\Person;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase3ArchitectureTest extends TestCase
{
    use RefreshDatabase;

    private function peopleEditor(array $attributes = []): User
    {
        return User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create($attributes);
    }

    public function test_person_notes_are_authored_records_and_legacy_notes_are_not_overwritten(): void
    {
        $user = $this->peopleEditor(['name' => 'Note Writer']);
        $person = Person::create([
            'first_name' => 'Timeline',
            'last_name' => 'Person',
            'profile_selection' => 'none',
            'notes' => 'Legacy note body.',
        ]);

        $this->actingAs($user)
            ->post(route('people.notes.store', $person), ['body' => 'First-class note body.'])
            ->assertRedirect(route('people.show', $person));

        $this->assertDatabaseHas('notes', [
            'notable_type' => Person::class,
            'notable_id' => $person->id,
            'body' => 'First-class note body.',
            'format' => 'markdown',
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->put(route('people.update', $person), [
                'first_name' => 'Timeline',
                'last_name' => 'Person',
                'profile_selection' => 'none',
                'notes' => 'This should not replace legacy notes.',
            ])
            ->assertRedirect(route('people.show', $person));

        $this->assertSame('Legacy note body.', $person->refresh()->notes);

        $this->actingAs($user)
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('First-class note body.')
            ->assertSee('Note Writer');
    }

    public function test_person_timeline_displays_activity_and_event_attendance(): void
    {
        $user = User::factory()->create();
        $church = Church::create(['name' => 'Timeline Baptist Church']);
        $person = Person::create([
            'first_name' => 'Activity',
            'last_name' => 'Person',
            'profile_selection' => 'none',
        ]);

        $activity = Activity::create([
            'type' => 'mailout',
            'category' => 'communication',
            'title' => 'Postcard sent',
            'body' => 'Sent a postcard.',
            'occurred_at' => now()->subDay(),
            'source' => 'manual',
        ]);
        $activity->targets()->create([
            'target_type' => Person::class,
            'target_id' => $person->id,
            'role' => 'recipient',
        ]);

        $event = Event::create([
            'name' => 'Youth Conference',
            'type' => 'conference',
            'source' => 'manual',
        ]);
        $eventYear = EventYear::create([
            'event_id' => $event->id,
            'year' => now()->year,
            'starts_at' => now(),
            'source' => 'manual',
        ]);
        EventAttendance::create([
            'event_id' => $event->id,
            'event_year_id' => $eventYear->id,
            'person_id' => $person->id,
            'church_id' => $church->id,
            'status' => 'attended',
            'occurred_at' => now(),
            'source' => 'manual',
        ]);

        $this->actingAs($user)
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('Sent a postcard.')
            ->assertSee('Youth Conference')
            ->assertSee('Timeline Baptist Church');
    }

    public function test_person_drawer_and_timeline_render_markdown_notes_and_activity_bodies(): void
    {
        $user = User::factory()->create(['name' => 'Markdown Writer']);
        $person = Person::create([
            'first_name' => 'Markdown',
            'last_name' => 'Person',
            'profile_selection' => 'none',
        ]);
        $person->notes()->create([
            'body' => '**Important** [note link](https://example.com) <script>alert("x")</script>',
            'format' => 'markdown',
            'created_by' => $user->id,
        ]);
        $activity = Activity::create([
            'type' => 'email',
            'category' => 'communication',
            'title' => 'Markdown activity',
            'body' => '- First item'."\n".'- Second item',
            'occurred_at' => now(),
            'source' => 'manual',
            'created_by' => $user->id,
        ]);
        $activity->targets()->create([
            'target_type' => Person::class,
            'target_id' => $person->id,
            'role' => 'person',
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee('<strong>Important</strong>', false)
            ->assertSee('<a href="https://example.com">note link</a>', false)
            ->assertSee('<li>First item</li>', false)
            ->assertDontSee('<script>', false);

        $this->actingAs($user)
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('<strong>Important</strong>', false)
            ->assertSee('<li>Second item</li>', false);

        $this->actingAs($user)
            ->get(route('activities.show', $activity))
            ->assertOk()
            ->assertSee('<li>First item</li>', false);
    }

    public function test_person_drawer_prioritizes_summary_cards_activity_and_notes(): void
    {
        $user = User::factory()->create(['name' => 'Drawer Tester']);
        $homeChurch = Church::create([
            'name' => 'Home Baptist Church',
            'pastor' => 'Bruce Goddard',
            'address_street' => '100 Church Way',
            'address_city' => 'Wildomar',
            'address_state' => 'CA',
            'address_zip' => '92595',
        ]);
        $recruitedChurch = Church::create(['name' => 'Recruited Baptist Church']);
        $person = Person::create([
            'first_name' => 'Drawer',
            'last_name' => 'Prospect',
            'email' => 'drawer@example.com',
            'phone' => '9514092605',
            'home_church_id' => $homeChurch->id,
            'gender' => 'male',
            'birthday' => '2008-09-25',
            'address_street' => '2190 Lemon Street',
            'address_city' => 'Wildomar',
            'address_state' => 'CA',
            'address_zip' => '92595',
            'last_engagement_at' => '2026-07-08 12:00:00',
        ]);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'hs_grad_year' => 2026,
            'origin' => 'referral',
            'recruited_church_id' => $recruitedChurch->id,
        ]);
        $person->notes()->create([
            'body' => 'Drawer note body.',
            'format' => 'plain',
            'created_by' => $user->id,
        ]);
        $activity = Activity::create([
            'type' => 'mailout',
            'category' => 'communication',
            'title' => 'Drawer follow-up',
            'body' => 'Sent drawer follow-up details.',
            'occurred_at' => '2026-07-09 10:40:00',
            'source' => 'manual',
        ]);
        $activity->targets()->create([
            'target_type' => Person::class,
            'target_id' => $person->id,
            'role' => 'recipient',
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee('Person Info')
            ->assertSee('2190 Lemon Street')
            ->assertSee('Church')
            ->assertSee('Home Baptist Church')
            ->assertSee('Recruiting Snapshot')
            ->assertSee('Last activity')
            ->assertSee('Mailout · Jul 9, 2026')
            ->assertSee('Recent Activity')
            ->assertSee('Drawer follow-up')
            ->assertSee('Sent drawer follow-up details.')
            ->assertSee('Notes')
            ->assertSee('Drawer note body.')
            ->assertDontSee('Church Relationships')
            ->assertDontSee('Recruited Church')
            ->assertDontSee('Recruited Baptist Church')
            ->assertDontSee('Updated');
    }

    public function test_person_drawer_does_not_show_ministry_snapshot_for_member_church_affiliation(): void
    {
        $user = User::factory()->create();
        $church = Church::create(['name' => 'Member Baptist Church']);
        $person = Person::create([
            'first_name' => 'Member',
            'last_name' => 'Only',
            'home_church_id' => $church->id,
            'profile_selection' => 'none',
        ]);
        $person->churchAffiliations()->create([
            'church_id' => $church->id,
            'role' => 'member',
            'title' => 'Member',
            'is_current' => true,
            'is_primary' => true,
            'source' => 'legacy_people',
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee('Member Baptist Church')
            ->assertDontSee('Profile Snapshot')
            ->assertDontSee('Ministry');
    }

    public function test_person_drawer_shows_ministry_snapshot_for_real_ministry_profile(): void
    {
        $user = User::factory()->create();
        $church = Church::create(['name' => 'Ministry Baptist Church']);
        $person = Person::create([
            'first_name' => 'Ministry',
            'last_name' => 'Profile',
            'home_church_id' => $church->id,
            'profile_selection' => 'none',
        ]);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);

        $this->actingAs($user)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee('Ministry Snapshot')
            ->assertSee('Ministry')
            ->assertSee('Pastor');
    }

    public function test_person_drawer_uses_requested_profile_snapshot_context(): void
    {
        $user = User::factory()->create();
        $person = Person::create([
            'first_name' => 'Context',
            'last_name' => 'Person',
            'profile_selection' => 'none',
        ]);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'hs_grad_year' => 2027,
        ]);
        $person->academicProfile()->create([
            'student_status' => 'current_student',
            'pbc_grad_year' => 2029,
        ]);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);
        $person->guestSpeakerProfile()->create(['shirt_size' => 'L']);

        $this->actingAs($user)
            ->get(route('people.drawer', ['person' => $person, 'snapshot' => 'ministry']))
            ->assertOk()
            ->assertSee('Ministry Snapshot')
            ->assertSee('Pastor')
            ->assertDontSee('Recruiting Snapshot')
            ->assertDontSee('Academic Snapshot')
            ->assertDontSee('Guest Speaker Snapshot');

        $this->actingAs($user)
            ->get(route('people.drawer', ['person' => $person, 'snapshot' => 'guest-speaker']))
            ->assertOk()
            ->assertSee('Guest Speaker Snapshot')
            ->assertSee('Shirt size')
            ->assertDontSee('Recruiting Snapshot')
            ->assertDontSee('Academic Snapshot')
            ->assertDontSee('Ministry Snapshot');
    }

    public function test_person_drawer_quick_note_modal_creates_note_and_refreshes_notes_card(): void
    {
        $user = $this->peopleEditor(['name' => 'Quick Note User']);
        $person = Person::create([
            'first_name' => 'Quick',
            'last_name' => 'Note',
            'profile_selection' => 'none',
        ]);

        $this->actingAs($user)
            ->get(route('people.notes.modal.create', $person))
            ->assertOk()
            ->assertSee('Add Note')
            ->assertSee('Quick Note')
            ->assertSee('data-markdown-editor', false);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post(route('people.notes.store', $person), ['body' => 'Sidebar quick note.'])
            ->assertOk()
            ->assertSee('person-drawer-notes-card')
            ->assertSee('hx-swap-oob="outerHTML"', false)
            ->assertSee('Sidebar quick note.')
            ->assertSee('Quick Note User');

        $this->assertDatabaseHas('notes', [
            'notable_type' => Person::class,
            'notable_id' => $person->id,
            'body' => 'Sidebar quick note.',
            'format' => 'markdown',
            'created_by' => $user->id,
        ]);
    }

    public function test_person_drawer_quick_activity_modal_creates_person_activity_and_refreshes_activity_card(): void
    {
        $user = $this->peopleEditor(['name' => 'Quick Activity User']);
        $church = Church::create(['name' => 'Quick Activity Church']);
        $person = Person::create([
            'first_name' => 'Quick',
            'last_name' => 'Activity',
            'home_church_id' => $church->id,
            'profile_selection' => 'none',
        ]);

        $this->actingAs($user)
            ->get(route('people.activities.modal.create', $person))
            ->assertOk()
            ->assertSee('Add Activity')
            ->assertSee('Quick Activity')
            ->assertSee('Quick Activity Church')
            ->assertDontSee('Will also attach')
            ->assertDontSee('name="church_id"', false)
            ->assertSee('name="type" value=""', false)
            ->assertSee('Call')
            ->assertSee('Text Message')
            ->assertSee('Email')
            ->assertSee('data-activity-date-time="occurred_at"', false)
            ->assertSee('data-markdown-editor', false);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post(route('activities.store'), [
                'activity_form_context' => 'person_drawer',
                'person_id' => $person->id,
                'title' => 'Sidebar quick activity',
                'type' => 'call',
                'occurred_at' => '2026-07-08 09:30:00',
                'body' => 'Logged from the sidebar.',
            ])
            ->assertOk()
            ->assertSee('person-drawer-recent-activity-card')
            ->assertSee('hx-swap-oob="outerHTML"', false)
            ->assertSee('Sidebar quick activity')
            ->assertSee('Logged from the sidebar.');

        $activity = Activity::where('title', 'Sidebar quick activity')->firstOrFail();

        $this->assertSame('2026-07-08 14:30:00', $activity->occurred_at->utc()->toDateTimeString());

        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => Person::class,
            'target_id' => $person->id,
            'role' => 'person',
        ]);
        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => Church::class,
            'target_id' => $church->id,
            'role' => 'church',
        ]);
    }

    public function test_person_drawer_quick_activity_without_home_church_only_targets_person(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'No',
            'last_name' => 'Church',
            'profile_selection' => 'none',
        ]);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post(route('activities.store'), [
                'activity_form_context' => 'person_drawer',
                'person_id' => $person->id,
                'title' => 'Person only activity',
                'type' => 'text_sms',
                'occurred_at' => '2026-07-08 09:30:00',
                'body' => null,
            ])
            ->assertOk();

        $activity = Activity::where('title', 'Person only activity')->firstOrFail();

        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => Person::class,
            'target_id' => $person->id,
            'role' => 'person',
        ]);
        $this->assertDatabaseMissing('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => Church::class,
            'role' => 'church',
        ]);
    }

    public function test_global_activity_drawer_requires_person_and_derives_church_target(): void
    {
        $user = $this->peopleEditor();
        $church = Church::create(['name' => 'Drawer Activity Church']);
        $person = Person::create([
            'first_name' => 'Drawer',
            'last_name' => 'Activity',
            'home_church_id' => $church->id,
            'profile_selection' => 'none',
        ]);

        $this->actingAs($user)
            ->get(route('activities.drawer.create'))
            ->assertOk()
            ->assertSee('name="person_id"', false)
            ->assertSee('Type at least 2 letters to search people.')
            ->assertSee('name="activity_form_context" value="record_drawer"', false)
            ->assertSee('Email')
            ->assertSee('data-activity-date-time="occurred_at"', false)
            ->assertDontSee('name="church_id"', false)
            ->assertDontSee('Church connection');

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post(route('activities.store'), [
                'activity_form_context' => 'record_drawer',
                'title' => 'Drawer global activity',
                'type' => 'call',
                'occurred_at' => '2026-07-08 09:30:00',
                'body' => 'Logged from dashboard drawer.',
            ])
            ->assertUnprocessable()
            ->assertSee('The person field is required.');

        $response = $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post(route('activities.store'), [
                'activity_form_context' => 'record_drawer',
                'person_id' => $person->id,
                'title' => 'Drawer global activity',
                'type' => 'call',
                'occurred_at' => '2026-07-08 09:30:00',
                'body' => 'Logged from dashboard drawer.',
            ]);

        $activity = Activity::where('title', 'Drawer global activity')->firstOrFail();

        $response
            ->assertNoContent()
            ->assertHeader('HX-Redirect', route('activities.show', $activity));

        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => Person::class,
            'target_id' => $person->id,
            'role' => 'person',
        ]);
        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => Church::class,
            'target_id' => $church->id,
            'role' => 'church',
        ]);
    }

    public function test_person_drawer_note_actions_are_limited_to_creator_or_system_admin(): void
    {
        $owner = $this->peopleEditor(['name' => 'Note Owner']);
        $otherUser = $this->peopleEditor(['name' => 'Other User']);
        $person = Person::create([
            'first_name' => 'Permission',
            'last_name' => 'Note',
            'profile_selection' => 'none',
        ]);
        $note = $person->notes()->create([
            'body' => 'Owned note body.',
            'format' => 'plain',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
        ]);

        $this->actingAs($owner)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee('Edit note')
            ->assertSee('Delete note');

        $this->actingAs($otherUser)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertDontSee('Edit note')
            ->assertDontSee('Delete note');

        $this->actingAs($otherUser)
            ->withHeader('HX-Request', 'true')
            ->get(route('people.notes.modal.edit', [$person, $note]))
            ->assertForbidden()
            ->assertSee('You can only edit or delete notes you created.');

        $this->actingAs($owner)
            ->withHeader('HX-Request', 'true')
            ->patch(route('people.notes.update', [$person, $note]), ['body' => 'Updated owned note.'])
            ->assertOk()
            ->assertSee('person-drawer-notes-card')
            ->assertSee('Updated owned note.');

        $this->assertDatabaseHas('notes', [
            'id' => $note->id,
            'body' => 'Updated owned note.',
            'format' => 'markdown',
            'updated_by' => $owner->id,
        ]);

        $admin = User::factory()->create();
        Role::findOrCreate('system_admin');
        $admin->assignRole('system_admin');

        $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->delete(route('people.notes.destroy', [$person, $note]))
            ->assertOk()
            ->assertSee('person-drawer-notes-card');

        $this->assertDatabaseMissing('notes', ['id' => $note->id]);
    }

    public function test_person_drawer_activity_actions_are_limited_to_creator_or_system_admin(): void
    {
        $owner = $this->peopleEditor(['name' => 'Activity Owner']);
        $otherUser = $this->peopleEditor(['name' => 'Other Activity User']);
        $person = Person::create([
            'first_name' => 'Permission',
            'last_name' => 'Activity',
            'profile_selection' => 'none',
        ]);
        $activity = Activity::create([
            'type' => 'call',
            'category' => 'communication',
            'title' => 'Owned activity',
            'body' => 'Owned activity body.',
            'occurred_at' => '2026-07-08 09:30:00',
            'created_by' => $owner->id,
            'source' => 'manual',
        ]);
        $activity->targets()->create([
            'target_type' => Person::class,
            'target_id' => $person->id,
            'role' => 'person',
        ]);

        $this->actingAs($owner)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee('Edit activity')
            ->assertSee('Delete activity');

        $this->actingAs($otherUser)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertDontSee('Edit activity')
            ->assertDontSee('Delete activity');

        $this->actingAs($otherUser)
            ->withHeader('HX-Request', 'true')
            ->get(route('people.activities.modal.edit', [$person, $activity]))
            ->assertForbidden()
            ->assertSee('You can only edit or delete activities you created.');

        $this->actingAs($otherUser)
            ->get(route('activities.edit', $activity))
            ->assertForbidden();

        $this->actingAs($owner)
            ->withHeader('HX-Request', 'true')
            ->patch(route('activities.update', $activity), [
                'activity_form_context' => 'person_drawer',
                'person_id' => $person->id,
                'title' => 'Updated owned activity',
                'type' => 'email',
                'occurred_at' => '2026-07-09 10:15:00',
                'body' => 'Updated activity body.',
            ])
            ->assertOk()
            ->assertSee('person-drawer-recent-activity-card')
            ->assertSee('Updated owned activity');

        $this->assertDatabaseHas('activities', [
            'id' => $activity->id,
            'title' => 'Updated owned activity',
            'type' => 'email',
        ]);

        $admin = User::factory()->create();
        Role::findOrCreate('system_admin');
        $admin->assignRole('system_admin');

        $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->delete(route('activities.destroy', $activity))
            ->assertOk()
            ->assertSee('person-drawer-recent-activity-card');

        $this->assertDatabaseMissing('activities', ['id' => $activity->id]);
    }

    public function test_activity_datetime_inputs_and_displays_use_chicago_time_while_storage_remains_utc(): void
    {
        config(['app.display_timezone' => 'America/Chicago']);
        Carbon::setTestNow(Carbon::parse('2026-07-08 14:30:00', 'UTC'));

        try {
            $user = $this->peopleEditor();
            $person = Person::create([
                'first_name' => 'Timezone',
                'last_name' => 'Prospect',
                'profile_selection' => 'none',
            ]);

            $this->actingAs($user)
                ->get(route('people.activities.modal.create', $person))
                ->assertOk()
                ->assertSee('value="2026-07-08T09:30"', false);

            $this->actingAs($user)
                ->withHeader('HX-Request', 'true')
                ->post(route('activities.store'), [
                    'activity_form_context' => 'person_drawer',
                    'person_id' => $person->id,
                    'title' => 'Timezone check',
                    'type' => 'call',
                    'occurred_at' => '2026-07-08T09:30',
                    'body' => 'Verify local display.',
                ])
                ->assertOk()
                ->assertSee('July 8, 2026 9:30 AM');

            $activity = Activity::where('title', 'Timezone check')->firstOrFail();

            $this->assertSame('2026-07-08 14:30:00', $activity->occurred_at->utc()->toDateTimeString());

            $this->actingAs($user)
                ->get(route('activities.index'))
                ->assertOk()
                ->assertSee('Jul 8, 2026 9:30 AM');

            $this->actingAs($user)
                ->get(route('activities.edit', $activity))
                ->assertOk()
                ->assertSee('value="2026-07-08T09:30"', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_activity_timing_filter_uses_chicago_day_boundary(): void
    {
        config(['app.display_timezone' => 'America/Chicago']);
        Carbon::setTestNow(Carbon::parse('2026-07-08 02:00:00', 'UTC'));

        try {
            $user = User::factory()->create();

            Activity::create([
                'type' => 'call',
                'category' => 'communication',
                'title' => 'Previous local day activity',
                'occurred_at' => '2026-07-07 04:59:00',
                'source' => 'manual',
            ]);
            Activity::create([
                'type' => 'call',
                'category' => 'communication',
                'title' => 'Current local day activity',
                'occurred_at' => '2026-07-07 05:00:00',
                'source' => 'manual',
            ]);

            $this->actingAs($user)
                ->get(route('activities.index', ['timing' => 'upcoming']))
                ->assertOk()
                ->assertSee('Current local day activity')
                ->assertDontSee('Previous local day activity');

            $this->actingAs($user)
                ->get(route('activities.index', ['timing' => 'past']))
                ->assertOk()
                ->assertSee('Previous local day activity')
                ->assertDontSee('Current local day activity');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_event_attendance_timeline_displays_calendar_date_without_timezone_shift(): void
    {
        $user = User::factory()->create();
        $person = Person::create([
            'first_name' => 'Attendance',
            'last_name' => 'Date',
            'profile_selection' => 'none',
        ]);
        $event = Event::create([
            'name' => 'Date-Safe Conference',
            'type' => 'conference',
            'source' => 'manual',
        ]);
        $eventYear = EventYear::create([
            'event_id' => $event->id,
            'year' => 2026,
            'starts_at' => '2026-07-08 00:00:00',
            'source' => 'manual',
        ]);
        EventAttendance::create([
            'event_id' => $event->id,
            'event_year_id' => $eventYear->id,
            'person_id' => $person->id,
            'status' => 'attended',
            'occurred_at' => '2026-07-08 00:00:00',
            'source' => 'manual',
        ]);

        $this->actingAs($user)
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('Jul 8, 2026')
            ->assertDontSee('Jul 7, 2026 7:00 PM');
    }

    public function test_recruiting_activities_resource_uses_generic_activities_and_targets(): void
    {
        $user = $this->peopleEditor();
        $church = Church::create(['name' => 'Bridge Baptist Church']);
        $person = Person::create([
            'first_name' => 'Bridge',
            'last_name' => 'Prospect',
            'home_church_id' => $church->id,
            'profile_selection' => 'none',
        ]);
        $personWithoutChurch = Person::create([
            'first_name' => 'Unchurched',
            'last_name' => 'Prospect',
            'profile_selection' => 'none',
        ]);

        $this->actingAs($user)
            ->post(route('activities.store'), [
                'person_id' => $person->id,
                'title' => 'Campus Visit',
                'type' => 'campus_visit',
                'occurred_at' => '2026-07-02 10:00:00',
                'body' => 'Met several prospects.',
            ])
            ->assertRedirect();

        $activity = Activity::firstOrFail();

        $this->assertSame('campus_visit', $activity->type);
        $this->assertSame('visit', $activity->category);
        $this->assertSame('Met several prospects.', $activity->body);
        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => Person::class,
            'target_id' => $person->id,
            'role' => 'person',
        ]);
        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => Church::class,
            'target_id' => $church->id,
            'role' => 'church',
        ]);

        $this->actingAs($user)
            ->get(route('activities.index'))
            ->assertOk()
            ->assertSee('Campus Visit')
            ->assertSee('Bridge Baptist Church');

        $this->actingAs($user)
            ->put(route('activities.update', $activity), [
                'person_id' => $personWithoutChurch->id,
                'title' => 'Updated Visit',
                'type' => 'info_session',
                'occurred_at' => '2026-07-03 11:00:00',
                'body' => 'Updated notes.',
            ])
            ->assertRedirect(route('activities.show', $activity));

        $activity->refresh();
        $this->assertSame('info_session', $activity->type);
        $this->assertSame('Updated Visit', $activity->title);
        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => Person::class,
            'target_id' => $personWithoutChurch->id,
            'role' => 'person',
        ]);
        $this->assertDatabaseMissing('activity_targets', [
            'activity_id' => $activity->id,
            'target_type' => Church::class,
            'role' => 'church',
        ]);
    }

    public function test_event_attendance_can_target_person_and_church(): void
    {
        $user = User::factory()->withPermissions([
            PermissionCatalog::EVENTS_VIEW,
            PermissionCatalog::EVENT_ATTENDANCE_EDIT,
        ])->create();
        $church = Church::create(['name' => 'Event Baptist Church']);
        $person = Person::create([
            'first_name' => 'Event',
            'last_name' => 'Attendee',
            'profile_selection' => 'none',
        ]);
        $event = Event::create([
            'name' => 'College Days',
            'type' => 'college_event',
            'source' => 'manual',
        ]);
        $eventYear = EventYear::create([
            'event_id' => $event->id,
            'year' => 2026,
            'starts_at' => '2026-07-02 10:00:00',
            'source' => 'manual',
        ]);

        $this->actingAs($user)
            ->post(route('events.attendances.store', $eventYear), [
                'person_id' => $person->id,
                'church_id' => $church->id,
                'status' => 'attended',
                'occurred_at' => '2026-07-02 10:30:00',
            ])
            ->assertRedirect(route('events.show', $eventYear));

        $this->assertDatabaseHas('event_attendances', [
            'event_id' => $event->id,
            'event_year_id' => $eventYear->id,
            'person_id' => $person->id,
            'church_id' => $church->id,
            'status' => 'attended',
            'source' => 'manual',
        ]);

        $this->actingAs($user)
            ->get(route('events.show', $eventYear))
            ->assertOk()
            ->assertSee('Event Baptist Church');

        $this->actingAs($user)
            ->get(route('events.attendance-groups.people', [$eventYear, $church]))
            ->assertOk()
            ->assertSee('Attendee, Event');
    }
}
