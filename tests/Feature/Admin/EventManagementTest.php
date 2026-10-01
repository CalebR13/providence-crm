<?php

namespace Tests\Feature\Admin;

use App\Models\Church;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventSpeaker;
use App\Models\EventYear;
use App\Models\Person;
use App\Models\SegmentScope;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EventManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_user_cannot_access_event_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.settings.events.index'))
            ->assertForbidden();
    }

    public function test_system_admin_can_manage_base_events(): void
    {
        $admin = $this->systemAdmin();

        $this->actingAs($admin)
            ->post(route('admin.settings.events.store'), [
                'name' => 'Youth Conference',
                'type' => 'conference',
                'target_audience' => 'teens',
                'default_location' => 'NWBBC',
                'active' => '1',
            ])
            ->assertRedirect();

        $event = Event::firstOrFail();

        $this->assertSame('Youth Conference', $event->name);
        $this->assertSame('teens', $event->target_audience);

        $this->actingAs($admin)
            ->get(route('admin.settings.events.index'))
            ->assertOk()
            ->assertSee('hx-post="'.route('admin.settings.events.store').'"', false)
            ->assertSee('hx-target="#event-settings-rows"', false)
            ->assertSee('Youth Conference')
            ->assertSee('Teen');

        $this->actingAs($admin)
            ->patch(route('admin.settings.events.status.update', $event), ['active' => '0'])
            ->assertRedirect();

        $this->assertFalse($event->refresh()->active);
    }

    public function test_htmx_base_event_create_returns_new_row_without_flash(): void
    {
        $admin = $this->systemAdmin();

        $this->actingAs($admin)
            ->withHeader('HX-Request', 'true')
            ->post(route('admin.settings.events.store'), [
                'name' => 'Old Paths Conference',
                'type' => 'conference',
                'target_audience' => 'pastors',
                'default_location' => 'NWBBC',
                'active' => '1',
            ])
            ->assertOk()
            ->assertSessionMissing('status')
            ->assertSee('id="event-row-'.Event::firstOrFail()->id.'"', false)
            ->assertSee('Old Paths Conference')
            ->assertDontSee('Event created.');

        $this->assertDatabaseHas('events', [
            'name' => 'Old Paths Conference',
            'type' => 'conference',
            'target_audience' => 'pastors',
        ]);
    }

    public function test_events_index_lists_occurrences_and_drawer_creates_occurrence(): void
    {
        $user = $this->eventManager();
        $event = Event::create([
            'name' => 'Youth Conference',
            'type' => 'conference',
            'target_audience' => 'teens',
            'active' => true,
            'source' => 'manual',
        ]);

        $this->actingAs($user)
            ->get(route('events.drawer.create'))
            ->assertOk()
            ->assertSee('Create event occurrence')
            ->assertSee('Youth Conference');

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post(route('events.store'), [
                'event_id' => $event->id,
                'year' => 2026,
                'status' => 'planned',
                'starts_at' => '2026-06-22',
            ])
            ->assertNoContent()
            ->assertHeader('HX-Redirect', route('events.show', EventYear::firstOrFail()));

        $this->assertDatabaseHas('event_years', [
            'event_id' => $event->id,
            'year' => 2026,
            'status' => 'planned',
        ]);

        $this->actingAs($user)
            ->get(route('events.index'))
            ->assertOk()
            ->assertSee('Youth Conference 2026')
            ->assertSee('Planned');
    }

    public function test_event_timing_filter_uses_chicago_calendar_date(): void
    {
        config(['app.display_timezone' => 'America/Chicago']);
        Carbon::setTestNow(Carbon::parse('2026-07-08 02:00:00', 'UTC'));

        try {
            $user = $this->eventManager();
            $event = Event::create(['name' => 'Timing Conference', 'type' => 'conference']);
            EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'completed', 'starts_at' => '2026-07-06']);
            EventYear::create(['event_id' => $event->id, 'year' => 2027, 'status' => 'open', 'starts_at' => '2026-07-07']);

            $this->actingAs($user)
                ->get(route('events.index', ['timing' => 'upcoming']))
                ->assertOk()
                ->assertSee('Timing Conference 2027')
                ->assertDontSee('Timing Conference 2026');

            $this->actingAs($user)
                ->get(route('events.index', ['timing' => 'past']))
                ->assertOk()
                ->assertSee('Timing Conference 2026')
                ->assertDontSee('Timing Conference 2027');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_events_index_shows_attendance_counts_and_active_speakers(): void
    {
        $user = $this->eventManager();
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'open', 'starts_at' => '2026-06-22']);
        $confirmedSpeaker = Person::create(['first_name' => 'Conrad', 'last_name' => 'Confirmed']);
        $pendingSpeaker = Person::create(['first_name' => 'Peter', 'last_name' => 'Pending']);
        $potentialSpeaker = Person::create(['first_name' => 'Paul', 'last_name' => 'Potential']);
        $declinedSpeaker = Person::create(['first_name' => 'Dan', 'last_name' => 'Declined']);
        $cancelledSpeaker = Person::create(['first_name' => 'Carl', 'last_name' => 'Cancelled']);
        $registeredOne = Person::create(['first_name' => 'Rita', 'last_name' => 'Registered']);
        $registeredTwo = Person::create(['first_name' => 'Rick', 'last_name' => 'Registered']);
        $attended = Person::create(['first_name' => 'Ada', 'last_name' => 'Attended']);

        EventAttendance::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'person_id' => $registeredOne->id, 'status' => 'registered', 'source' => 'manual']);
        EventAttendance::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'person_id' => $registeredTwo->id, 'status' => 'registered', 'source' => 'manual']);
        EventAttendance::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'person_id' => $attended->id, 'status' => 'attended', 'source' => 'manual']);
        EventSpeaker::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'person_id' => $confirmedSpeaker->id, 'status' => 'confirmed']);
        EventSpeaker::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'person_id' => $pendingSpeaker->id, 'status' => 'pending']);
        EventSpeaker::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'person_id' => $potentialSpeaker->id, 'status' => 'potential']);
        EventSpeaker::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'person_id' => $declinedSpeaker->id, 'status' => 'declined']);
        EventSpeaker::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'person_id' => $cancelledSpeaker->id, 'status' => 'cancelled']);

        $this->actingAs($user)
            ->get(route('events.index'))
            ->assertOk()
            ->assertSee('Youth Conference 2026')
            ->assertSee('Conrad Confirmed')
            ->assertSee('Peter Pending')
            ->assertSee('Paul Potential')
            ->assertSee('Confirmed')
            ->assertSee('Pending')
            ->assertSee('Potential')
            ->assertSee('>2<', false)
            ->assertSee('>1<', false)
            ->assertDontSee('Dan Declined')
            ->assertDontSee('Carl Cancelled');
    }

    public function test_event_show_uses_compact_details_with_edit_drawer_link(): void
    {
        $user = $this->eventManager();
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned', 'starts_at' => '2026-06-22']);

        $this->actingAs($user)
            ->get(route('events.show', $eventYear))
            ->assertOk()
            ->assertSee('Event Details')
            ->assertSee(route('events.drawer.edit', $eventYear), false)
            ->assertSee('Edit details')
            ->assertSee('Planned')
            ->assertSee('Jun 22, 2026')
            ->assertDontSee('9:00 AM')
            ->assertDontSee('hx-trigger="change from:select"', false);
    }

    public function test_htmx_event_drawer_edit_returns_occurrence_form_with_date_inputs(): void
    {
        $user = $this->eventManager();
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned', 'starts_at' => '2026-06-22']);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->get(route('events.drawer.edit', $eventYear))
            ->assertOk()
            ->assertSee('Edit event occurrence')
            ->assertSee('name="year"', false)
            ->assertSee('name="status"', false)
            ->assertSee('type="date"', false)
            ->assertSee('Save event')
            ->assertDontSee('Auto-saves as you edit.');
    }

    public function test_htmx_event_drawer_update_saves_occurrence_and_redirects(): void
    {
        $user = $this->eventManager();
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->patch(route('events.update', $eventYear), [
                'event_id' => $event->id,
                'year' => 2027,
                'status' => 'open',
                'name' => 'Youth Rally',
                'starts_at' => '2027-06-22',
                'ends_at' => '2027-06-25',
                'location' => 'NWBBC',
            ])
            ->assertNoContent()
            ->assertHeader('HX-Redirect', route('events.show', $eventYear));

        $eventYear->refresh();

        $this->assertSame(2027, $eventYear->year);
        $this->assertSame('open', $eventYear->status);
        $this->assertSame('Youth Rally', $eventYear->name);
        $this->assertSame('2027-06-22', $eventYear->starts_at->toDateString());
    }

    public function test_base_events_with_occurrences_cannot_be_deleted(): void
    {
        $admin = $this->systemAdmin();
        $event = Event::create(['name' => 'Old Paths', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);
        EventAttendance::create([
            'event_id' => $event->id,
            'event_year_id' => $eventYear->id,
            'status' => 'registered',
            'church_id' => null,
            'source' => 'manual',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.settings.events.destroy', $event))
            ->assertRedirect()
            ->assertSessionHasErrors('event');

        $this->assertDatabaseHas('events', ['id' => $event->id]);
    }

    public function test_event_attendance_prevents_duplicate_people_and_churches(): void
    {
        $user = $this->eventManager();
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $person = Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'home_church_id' => $church->id]);
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);

        $this->actingAs($user)
            ->post(route('events.attendances.store', $eventYear), [
                'person_id' => $person->id,
                'church_id' => $church->id,
                'status' => 'attended',
            ])
            ->assertRedirect(route('events.show', $eventYear));

        $this->actingAs($user)
            ->from(route('events.show', $eventYear))
            ->post(route('events.attendances.store', $eventYear), [
                'person_id' => $person->id,
                'church_id' => $church->id,
                'status' => 'registered',
            ])
            ->assertRedirect(route('events.show', $eventYear))
            ->assertSessionHasErrors(['person_id', 'church_id']);

        $this->assertSame(1, EventAttendance::query()->where('event_year_id', $eventYear->id)->count());

        $this->actingAs($user)
            ->post(route('events.attendances.store', $eventYear), [
                'church_id' => $church->id,
                'status' => 'attended',
            ])
            ->assertRedirect(route('events.show', $eventYear));

        $this->actingAs($user)
            ->from(route('events.show', $eventYear))
            ->post(route('events.attendances.store', $eventYear), [
                'church_id' => $church->id,
                'status' => 'registered',
            ])
            ->assertRedirect(route('events.show', $eventYear))
            ->assertSessionHasErrors(['person_id', 'church_id']);

        $this->assertSame(2, EventAttendance::query()->where('event_year_id', $eventYear->id)->count());
    }

    public function test_multiple_people_can_be_added_to_event_attendance_while_existing_people_are_skipped(): void
    {
        $user = $this->eventManager();
        $people = collect(range(1, 7))->map(fn ($number) => Person::create([
            'first_name' => 'Person',
            'last_name' => 'Number '.$number,
        ]));
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);
        $existingAttendance = EventAttendance::create([
            'event_id' => $event->id,
            'event_year_id' => $eventYear->id,
            'person_id' => $people->first()->id,
            'status' => 'registered',
            'occurred_at' => '2026-09-21',
            'source' => 'manual',
        ]);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post(route('events.attendances.store', $eventYear), [
                'person_ids' => [...$people->pluck('id')->all(), $people->get(1)->id],
                'status' => 'attended',
                'occurred_at' => '2026-09-22',
            ])
            ->assertOk()
            ->assertSee('id="event-metrics"', false)
            ->assertSee('id="event-attendance-section"', false)
            ->assertSee('id="record-drawer" hx-swap-oob="innerHTML"', false);

        $this->assertSame(7, EventAttendance::query()->where('event_year_id', $eventYear->id)->count());
        $this->assertSame('registered', $existingAttendance->fresh()->status);
        $this->assertSame('2026-09-21', $existingAttendance->fresh()->occurred_at->toDateString());

        foreach ($people->skip(1) as $person) {
            $attendance = EventAttendance::query()
                ->where('event_year_id', $eventYear->id)
                ->where('person_id', $person->id)
                ->sole();

            $this->assertSame('attended', $attendance->status);
            $this->assertSame('2026-09-22', $attendance->occurred_at->toDateString());
            $this->assertNull($attendance->church_id);
            $this->assertSame('manual', $attendance->source);
            $this->assertDatabaseHas('event_attendance_status_events', [
                'event_attendance_id' => $attendance->id,
                'person_id' => $person->id,
                'status' => 'attended',
                'created_by' => $user->id,
            ]);
        }

        $this->assertSame(6, $eventYear->attendanceStatusEvents()->count());
    }

    public function test_church_group_attendance_bulk_adds_selected_people_and_official_church_row(): void
    {
        Carbon::setTestNow('2026-08-01 12:00:00');

        $user = $this->eventManager();
        $church = Church::create(['name' => 'Heritage Baptist Church']);
        $otherChurch = Church::create(['name' => 'Other Baptist Church']);
        $alice = Person::create(['first_name' => 'Alice', 'last_name' => 'Zeal', 'birthday' => '2008-07-01', 'home_church_id' => $church->id]);
        $alice->recruitingProfile()->create(['hs_grad_year' => 2027]);
        $bob = Person::create(['first_name' => 'Bob', 'last_name' => 'Young', 'birthday' => '2009-07-01', 'home_church_id' => $church->id]);
        $bob->recruitingProfile()->create(['hs_grad_year' => 2028]);
        $outsider = Person::create(['first_name' => 'Carl', 'last_name' => 'Away', 'home_church_id' => $otherChurch->id]);
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);

        $this->actingAs($user)
            ->get(route('events.attendances.drawer.church.group', [$eventYear, 'attendance_church_id' => $church->id]))
            ->assertOk()
            ->assertSeeInOrder(['Young, Bob', 'Age 17', 'Grade 11th', 'Zeal, Alice', 'Age 18', 'Grade 12th'])
            ->assertSee('Mark Heritage Baptist Church as officially represented');

        $this->actingAs($user)
            ->post(route('events.attendances.bulk-store', $eventYear), [
                'church_id' => $church->id,
                'person_ids' => [$alice->id, $bob->id],
                'include_church' => '1',
                'status' => 'attended',
            ])
            ->assertRedirect(route('events.show', $eventYear));

        $this->assertDatabaseHas('event_attendances', [
            'event_year_id' => $eventYear->id,
            'person_id' => null,
            'church_id' => $church->id,
            'status' => 'attended',
        ]);
        $this->assertDatabaseHas('event_attendances', ['event_year_id' => $eventYear->id, 'person_id' => $alice->id, 'church_id' => $church->id]);
        $this->assertDatabaseHas('event_attendances', ['event_year_id' => $eventYear->id, 'person_id' => $bob->id, 'church_id' => $church->id]);

        $this->actingAs($user)
            ->from(route('events.attendances.drawer.church.group', [$eventYear, 'attendance_church_id' => $church->id]))
            ->post(route('events.attendances.bulk-store', $eventYear), [
                'church_id' => $church->id,
                'person_ids' => [$outsider->id],
                'status' => 'attended',
            ])
            ->assertRedirect(route('events.attendances.drawer.church.group', [$eventYear, 'attendance_church_id' => $church->id]))
            ->assertSessionHasErrors('person_ids');

        $this->assertSame(3, EventAttendance::query()->where('event_year_id', $eventYear->id)->count());

        Carbon::setTestNow();
    }

    public function test_event_attendance_groups_churches_and_keeps_person_only_rows_separate(): void
    {
        Carbon::setTestNow('2026-08-01 12:00:00');

        $user = $this->eventManager();
        $church = Church::create(['name' => 'Heritage Baptist Church']);
        $alice = Person::create(['first_name' => 'Alice', 'last_name' => 'Zeal', 'birthday' => '2008-07-01', 'home_church_id' => $church->id]);
        $alice->recruitingProfile()->create(['hs_grad_year' => 2027]);
        $bob = Person::create(['first_name' => 'Bob', 'last_name' => 'Andrews', 'birthday' => '2009-07-01', 'home_church_id' => $church->id]);
        $bob->recruitingProfile()->create(['hs_grad_year' => 2028]);
        $visitor = Person::create(['first_name' => 'Jane', 'last_name' => 'Visitor', 'birthday' => '2010-07-01', 'home_church_id' => $church->id]);
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);

        EventAttendance::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'church_id' => $church->id, 'person_id' => null, 'status' => 'attended']);
        EventAttendance::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'church_id' => $church->id, 'person_id' => $alice->id, 'status' => 'attended']);
        EventAttendance::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'church_id' => $church->id, 'person_id' => $bob->id, 'status' => 'attended']);
        $visitor->ministryProfile()->create(['primary_role' => 'evangelist']);
        EventSpeaker::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'person_id' => $visitor->id, 'status' => 'confirmed']);

        $this->actingAs($user)
            ->get(route('events.show', $eventYear))
            ->assertOk()
            ->assertSee('Add Church')
            ->assertSee('Add Person')
            ->assertSee('Add Speaker')
            ->assertSee('hx-get="'.route('events.attendances.drawer.church', $eventYear).'"', false)
            ->assertSee('hx-get="'.route('events.attendances.drawer.person', $eventYear).'"', false)
            ->assertSee('hx-get="'.route('events.speakers.drawer', $eventYear).'"', false)
            ->assertDontSee('Church group entry')
            ->assertDontSee('Quick add attendance')
            ->assertSee('Heritage BC')
            ->assertDontSee('Expand people')
            ->assertSee('hx-delete', false)
            ->assertSee('hx-target="#event-attendance-section"', false)
            ->assertDontSee('Remove this attendance record?')
            ->assertDontSee('text-red-600')
            ->assertSee('Jane Visitor')
            ->assertSee('hx-get="'.route('event-speakers.drawer', EventSpeaker::query()->where('person_id', $visitor->id)->first()).'"', false)
            ->assertDontSee('href="'.route('people.show', $visitor).'"', false)
            ->assertSee('hx-get="'.route('events.attendance-groups.people', [$eventYear, $church]).'"', false)
            ->assertSee('hx-get="'.route('events.attendances.drawer.church', [$eventYear, 'attendance_church_id' => $church->id]).'"', false)
            ->assertDontSee('Andrews, Bob')
            ->assertDontSee('Zeal, Alice')
            ->assertDontSee('data-inline-person-checkbox', false);

        $this->actingAs($user)
            ->get(route('events.attendance-groups.people', [$eventYear, $church]))
            ->assertOk()
            ->assertSeeInOrder(['Andrews, Bob', '17', '11th', 'Zeal, Alice', '18', '12th']);

        $this->actingAs($user)
            ->get(route('events.attendances.drawer.church', $eventYear))
            ->assertOk()
            ->assertSee('Add Church')
            ->assertSee('Search churches...')
            ->assertSee('data-search-select-hx-get="'.route('events.attendances.drawer.church.group', $eventYear).'"', false)
            ->assertSee('id="attendance-church-drawer-group"', false)
            ->assertDontSee('Load church group');

        $this->actingAs($user)
            ->get(route('events.attendances.drawer.church', [$eventYear, 'attendance_church_id' => $church->id]))
            ->assertOk()
            ->assertSee('Manage Church Attendance')
            ->assertSee('Filter people by name...')
            ->assertSee('value="'.$alice->id.'" class="rounded border-slate-300 text-sky-600" data-person-checkbox checked', false)
            ->assertSee('value="'.$bob->id.'" class="rounded border-slate-300 text-sky-600" data-person-checkbox checked', false);

        $this->actingAs($user)
            ->get(route('events.attendances.drawer.person', $eventYear))
            ->assertOk()
            ->assertSee('Add Person')
            ->assertSee('Search people...')
            ->assertSee('campaignMemberPicker()', false)
            ->assertSee('name="person_ids[]"', false)
            ->assertSee('data-search-select-mode="multiple"', false)
            ->assertSee('Selected people')
            ->assertSee('selectedPeople.length === 0', false)
            ->assertDontSee('Search churches...')
            ->assertSee('hx-post="'.route('events.attendances.store', $eventYear).'"', false);

        Carbon::setTestNow();
    }

    public function test_htmx_removes_grouped_attendee_without_full_page_refresh(): void
    {
        $user = $this->eventManager();
        $church = Church::create(['name' => 'Heritage Baptist Church']);
        $alice = Person::create(['first_name' => 'Alice', 'last_name' => 'Zeal', 'home_church_id' => $church->id]);
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);
        $attendance = EventAttendance::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'church_id' => $church->id, 'person_id' => $alice->id, 'status' => 'attended']);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->delete(route('event-attendances.destroy', $attendance))
            ->assertOk()
            ->assertSee('id="event-attendance-section"', false)
            ->assertSee('No attendance recorded yet.');

        $this->assertDatabaseMissing('event_attendances', ['id' => $attendance->id]);
    }

    public function test_grouped_church_attendance_opens_drawer_and_syncs_people_with_htmx(): void
    {
        Carbon::setTestNow('2026-08-01 12:00:00');

        $user = $this->eventManager();
        $church = Church::create(['name' => 'Heritage Baptist Church']);
        $alice = Person::create(['first_name' => 'Alice', 'last_name' => 'Zeal', 'home_church_id' => $church->id]);
        $bob = Person::create(['first_name' => 'Bob', 'last_name' => 'Young', 'birthday' => '2009-07-01', 'home_church_id' => $church->id]);
        $bob->recruitingProfile()->create(['hs_grad_year' => 2028]);
        $charlie = Person::create(['first_name' => 'Charlie', 'last_name' => 'Able', 'birthday' => '2010-07-01', 'home_church_id' => $church->id]);
        $charlie->recruitingProfile()->create(['hs_grad_year' => 2029]);
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);
        EventAttendance::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'church_id' => $church->id, 'person_id' => $alice->id, 'status' => 'attended']);

        $this->actingAs($user)
            ->get(route('events.show', $eventYear))
            ->assertOk()
            ->assertSee('Add people')
            ->assertSee('hx-get="'.route('events.attendances.drawer.church', [$eventYear, 'attendance_church_id' => $church->id]).'"', false)
            ->assertDontSee('attendance-add-people-popover-'.$church->id, false)
            ->assertDontSee('data-inline-person-checkbox', false)
            ->assertDontSee('Young, Bob')
            ->assertDontSee('Able, Charlie');

        $this->actingAs($user)
            ->get(route('events.attendances.drawer.church', [$eventYear, 'attendance_church_id' => $church->id]))
            ->assertOk()
            ->assertSee('Manage Church Attendance')
            ->assertSee('Filter people by name...')
            ->assertSee('data-person-checkbox', false)
            ->assertSee('value="'.$alice->id.'" class="rounded border-slate-300 text-sky-600" data-person-checkbox checked', false)
            ->assertSee('value="'.$bob->id.'" class="rounded border-slate-300 text-sky-600" data-person-checkbox', false)
            ->assertSee('value="'.$charlie->id.'" class="rounded border-slate-300 text-sky-600" data-person-checkbox', false)
            ->assertSeeInOrder(['Able, Charlie', 'Age 16', 'Grade 10th', 'Young, Bob', 'Age 17', 'Grade 11th']);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post(route('events.attendances.bulk-store', $eventYear), [
                'church_id' => $church->id,
                'person_ids' => [$bob->id, $charlie->id],
                'status' => 'attended',
            ])
            ->assertOk()
            ->assertSee('id="event-attendance-section"', false)
            ->assertSee('hx-swap-oob="outerHTML"', false)
            ->assertSee('id="record-drawer" hx-swap-oob="innerHTML"', false)
            ->assertDontSee('Young, Bob')
            ->assertDontSee('Able, Charlie');

        $this->assertDatabaseHas('event_attendances', ['event_year_id' => $eventYear->id, 'person_id' => $bob->id, 'church_id' => $church->id]);
        $this->assertDatabaseHas('event_attendances', ['event_year_id' => $eventYear->id, 'person_id' => $charlie->id, 'church_id' => $church->id]);
        $this->assertDatabaseMissing('event_attendances', ['event_year_id' => $eventYear->id, 'person_id' => $alice->id, 'church_id' => $church->id]);

        Carbon::setTestNow();
    }

    public function test_event_speaker_drawer_adds_ministry_person_as_guest_speaker(): void
    {
        $user = $this->eventManager();
        $church = Church::create(['name' => 'Speaker Baptist Church', 'address_city' => 'Akron', 'address_state' => 'OH']);
        $speaker = Person::create(['first_name' => 'Evan', 'last_name' => 'Evangelist', 'home_church_id' => $church->id]);
        $speaker->ministryProfile()->create(['primary_role' => 'evangelist']);
        $attendee = Person::create(['first_name' => 'Andy', 'last_name' => 'Attendee', 'home_church_id' => $church->id]);
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);

        $this->actingAs($user)
            ->get(route('events.speakers.drawer', $eventYear))
            ->assertOk()
            ->assertSee('Add Speaker')
            ->assertSee('Search people...')
            ->assertSee('hx-get="'.route('search.event-speaker-people.options').'"', false)
            ->assertSee('hx-trigger="input changed delay:180ms"', false)
            ->assertSee('autofocus', false)
            ->assertDontSee('Evangelist, Evan')
            ->assertDontSee('Attendee, Andy');

        $this->actingAs($user)
            ->get(route('search.event-speaker-people.options', ['q' => 'Evan', 'allow_empty' => '0']))
            ->assertOk()
            ->assertSee('Evan Evangelist')
            ->assertDontSee('Andy Attendee')
            ->assertDontSee('Needs ministry role');

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post(route('events.speakers.store', $eventYear), [
                'person_id' => $speaker->id,
                'status' => 'pending',
                'notes' => 'Waiting on schedule.',
            ])
            ->assertOk()
            ->assertSee('id="event-speakers-card"', false)
            ->assertSee('hx-swap-oob="outerHTML"', false)
            ->assertSee('Add Speaker')
            ->assertSee('hx-post="'.route('events.speakers.store', $eventYear).'"', false)
            ->assertSee('Evan Evangelist')
            ->assertSee('Pending');

        $this->assertDatabaseHas('guest_speaker_profiles', ['person_id' => $speaker->id]);
        $this->assertDatabaseHas('event_speakers', [
            'event_year_id' => $eventYear->id,
            'person_id' => $speaker->id,
            'status' => 'pending',
            'notes' => 'Waiting on schedule.',
        ]);
        $this->assertDatabaseMissing('event_attendances', ['event_year_id' => $eventYear->id, 'person_id' => $speaker->id]);
    }

    public function test_event_speaker_search_can_add_existing_person_without_ministry_profile_after_role_is_selected(): void
    {
        $user = $this->eventManager();
        $church = Church::create(['name' => 'Speaker Baptist Church']);
        $speaker = Person::create(['first_name' => 'Trent', 'last_name' => 'Jamison', 'home_church_id' => $church->id]);
        $ministrySpeaker = Person::create(['first_name' => 'Trent', 'last_name' => 'Minister', 'home_church_id' => $church->id]);
        $ministrySpeaker->ministryProfile()->create(['primary_role' => 'pastor']);
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);

        $this->actingAs($user)
            ->get(route('search.event-speaker-people.options', ['q' => 'Trent', 'allow_empty' => '0']))
            ->assertOk()
            ->assertSee('Trent Minister')
            ->assertDontSee('Trent Jamison')
            ->assertDontSee('Needs ministry role');

        $this->actingAs($user)
            ->get(route('search.event-speaker-people.options', ['q' => 'Jamison', 'allow_empty' => '0']))
            ->assertOk()
            ->assertSee('No current ministry-profile speakers found.')
            ->assertSee('Trent Jamison')
            ->assertSee('Needs ministry role')
            ->assertSee('data-needs-ministry-profile="1"', false);

        $this->actingAs($user)
            ->post(route('events.speakers.store', $eventYear), [
                'person_id' => $speaker->id,
                'status' => 'pending',
                'notes' => 'Waiting on schedule.',
                'needs_ministry_profile' => '1',
            ])
            ->assertSessionHasErrors('ministry_role');

        $this->assertDatabaseMissing('ministry_profiles', ['person_id' => $speaker->id]);
        $this->assertDatabaseMissing('event_speakers', ['event_year_id' => $eventYear->id, 'person_id' => $speaker->id]);

        $this->actingAs($user)
            ->post(route('events.speakers.store', $eventYear), [
                'person_id' => $speaker->id,
                'status' => 'pending',
                'notes' => 'Waiting on schedule.',
                'needs_ministry_profile' => '1',
                'ministry_role' => 'evangelist',
            ])
            ->assertRedirect(route('events.show', $eventYear));

        $this->assertDatabaseHas('ministry_profiles', ['person_id' => $speaker->id, 'primary_role' => 'evangelist']);
        $this->assertDatabaseHas('guest_speaker_profiles', ['person_id' => $speaker->id]);
        $this->assertDatabaseHas('event_speakers', [
            'event_year_id' => $eventYear->id,
            'person_id' => $speaker->id,
            'status' => 'pending',
            'notes' => 'Waiting on schedule.',
        ]);
    }

    public function test_event_speakers_are_hidden_without_guest_speaker_scope(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(PermissionCatalog::EVENTS_VIEW);
        $user->syncSegmentScopes([SegmentScope::MINISTRY]);

        $speakerPerson = Person::create(['first_name' => 'Hidden', 'last_name' => 'Speaker']);
        $speakerPerson->ministryProfile()->create(['primary_role' => 'evangelist']);
        $speakerPerson->guestSpeakerProfile()->create();
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);
        EventSpeaker::create([
            'event_id' => $event->id,
            'event_year_id' => $eventYear->id,
            'person_id' => $speakerPerson->id,
            'status' => 'confirmed',
        ]);

        $this->actingAs($user)
            ->get(route('events.show', $eventYear))
            ->assertOk()
            ->assertDontSee('Hidden Speaker')
            ->assertDontSee('Add Speaker');
    }

    public function test_guest_speaker_only_user_cannot_create_ministry_profile_when_adding_speaker(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo([PermissionCatalog::EVENTS_VIEW, PermissionCatalog::EVENTS_EDIT]);
        $user->syncSegmentScopes([SegmentScope::GUEST_SPEAKERS]);

        $person = Person::create(['first_name' => 'No', 'last_name' => 'Ministry']);
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);

        $this->actingAs($user)
            ->get(route('search.event-speaker-people.options', ['q' => 'Ministry', 'allow_empty' => '0']))
            ->assertOk()
            ->assertDontSee('No Ministry')
            ->assertDontSee('Needs ministry role');

        $this->actingAs($user)
            ->post(route('events.speakers.store', $eventYear), [
                'person_id' => $person->id,
                'status' => 'pending',
                'ministry_role' => 'evangelist',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('ministry_profiles', ['person_id' => $person->id]);
        $this->assertDatabaseMissing('guest_speaker_profiles', ['person_id' => $person->id]);
        $this->assertDatabaseMissing('event_speakers', ['event_year_id' => $eventYear->id, 'person_id' => $person->id]);
    }

    public function test_event_speaker_name_opens_drawer_for_editing_and_removing(): void
    {
        $user = $this->eventManager();
        $church = Church::create(['name' => 'Speaker Baptist Church', 'address_city' => 'Akron', 'address_state' => 'OH']);
        $speakerPerson = Person::create(['first_name' => 'Evan', 'last_name' => 'Evangelist', 'home_church_id' => $church->id]);
        $speakerPerson->ministryProfile()->create(['primary_role' => 'evangelist']);
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);
        $speaker = EventSpeaker::create([
            'event_id' => $event->id,
            'event_year_id' => $eventYear->id,
            'person_id' => $speakerPerson->id,
            'status' => 'pending',
            'notes' => 'Waiting on schedule.',
        ]);

        $this->actingAs($user)
            ->get(route('events.show', $eventYear))
            ->assertOk()
            ->assertSee('hx-get="'.route('event-speakers.drawer', $speaker).'"', false)
            ->assertDontSee('href="'.route('people.show', $speakerPerson).'"', false);

        $this->actingAs($user)
            ->get(route('event-speakers.drawer', $speaker))
            ->assertOk()
            ->assertSee('Edit Speaker')
            ->assertSee('Evan Evangelist')
            ->assertSee('Speaker Baptist Church')
            ->assertSee('Akron, OH')
            ->assertSee('Waiting on schedule.')
            ->assertSee('hx-patch="'.route('event-speakers.update', $speaker).'"', false)
            ->assertSee('hx-delete="'.route('event-speakers.destroy', $speaker).'"', false)
            ->assertDontSee('autofocus', false);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->patch(route('event-speakers.update', $speaker), [
                'person_id' => $speakerPerson->id,
                'status' => 'confirmed',
                'notes' => 'Confirmed for Wednesday.',
            ])
            ->assertOk()
            ->assertSee('id="event-speakers-card"', false)
            ->assertSee('hx-swap-oob="outerHTML"', false)
            ->assertSee('id="record-drawer" hx-swap-oob="innerHTML"', false)
            ->assertDontSee('Edit Speaker')
            ->assertSee('Confirmed');

        $this->assertDatabaseHas('event_speakers', [
            'id' => $speaker->id,
            'status' => 'confirmed',
            'notes' => 'Confirmed for Wednesday.',
        ]);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->withHeader('HX-Target', 'record-drawer')
            ->delete(route('event-speakers.destroy', $speaker))
            ->assertOk()
            ->assertSee('id="event-speakers-card"', false)
            ->assertSee('Add Speaker')
            ->assertSee('No speakers added yet.');

        $this->assertDatabaseMissing('event_speakers', ['id' => $speaker->id]);
    }

    private function systemAdmin(): User
    {
        Role::findOrCreate('system_admin');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        return $admin;
    }

    private function eventManager(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo([
            PermissionCatalog::EVENTS_VIEW,
            PermissionCatalog::EVENTS_EDIT,
            PermissionCatalog::EVENTS_DELETE,
            PermissionCatalog::EVENT_ATTENDANCE_EDIT,
        ]);
        $user->syncSegmentScopes(SegmentScope::keys());

        return $user;
    }
}
