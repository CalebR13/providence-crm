<?php

namespace Tests\Feature\Admin;

use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventYear;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertSee('Youth Conference')
            ->assertSee('Teen');

        $this->actingAs($admin)
            ->patch(route('admin.settings.events.status.update', $event), ['active' => '0'])
            ->assertRedirect();

        $this->assertFalse($event->refresh()->active);
    }

    public function test_events_index_lists_occurrences_and_drawer_creates_occurrence(): void
    {
        $user = User::factory()->create();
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
                'starts_at' => '2026-06-22 09:00:00',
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

    public function test_event_show_marks_occurrence_fields_as_inline_editable(): void
    {
        $user = User::factory()->create();
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);

        $this->actingAs($user)
            ->get(route('events.show', $eventYear))
            ->assertOk()
            ->assertSee(route('events.fields.edit', [$eventYear, 'year']), false)
            ->assertSee(route('events.fields.edit', [$eventYear, 'status']), false)
            ->assertSee('Click to edit');
    }

    public function test_htmx_event_field_edit_returns_single_field_form(): void
    {
        $user = User::factory()->create();
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->get(route('events.fields.edit', [$eventYear, 'year']))
            ->assertOk()
            ->assertSee('id="event-field-year"', false)
            ->assertSee('name="year"', false)
            ->assertSee('Auto-saves as you edit.');
    }

    public function test_htmx_event_field_update_returns_refreshed_field(): void
    {
        $user = User::factory()->create();
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->patch(route('events.update', $eventYear), [
                'field' => 'status',
                'status' => 'open',
            ])
            ->assertOk()
            ->assertSee('id="event-field-status"', false)
            ->assertSee('Open')
            ->assertSee('Click to edit');

        $this->assertSame('open', $eventYear->refresh()->status);
    }

    public function test_htmx_event_field_validation_stays_inline(): void
    {
        $user = User::factory()->create();
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->patch(route('events.update', $eventYear), [
                'field' => 'year',
                'year' => 1800,
            ])
            ->assertUnprocessable()
            ->assertSee('id="event-field-year"', false)
            ->assertSee('name="year"', false)
            ->assertSee('1900');

        $this->assertSame(2026, $eventYear->refresh()->year);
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
            'role' => 'church',
            'church_id' => null,
            'source' => 'manual',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.settings.events.destroy', $event))
            ->assertRedirect()
            ->assertSessionHasErrors('event');

        $this->assertDatabaseHas('events', ['id' => $event->id]);
    }

    private function systemAdmin(): User
    {
        Role::findOrCreate('system_admin');

        $admin = User::factory()->create();
        $admin->assignRole('system_admin');

        return $admin;
    }
}
