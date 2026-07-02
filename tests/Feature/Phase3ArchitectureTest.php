<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Church;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\Person;
use App\Models\RecruitingActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase3ArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_person_notes_are_authored_records_and_legacy_notes_are_not_overwritten(): void
    {
        $user = User::factory()->create(['name' => 'Note Writer']);
        $person = Person::create([
            'first_name' => 'Timeline',
            'last_name' => 'Person',
            'relationship_status' => 'never_attended',
            'notes' => 'Legacy note body.',
        ]);

        $this->actingAs($user)
            ->post(route('people.notes.store', $person), ['body' => 'First-class note body.'])
            ->assertRedirect(route('people.show', $person));

        $this->assertDatabaseHas('notes', [
            'notable_type' => Person::class,
            'notable_id' => $person->id,
            'body' => 'First-class note body.',
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->put(route('people.update', $person), [
                'first_name' => 'Timeline',
                'last_name' => 'Person',
                'relationship_status' => 'never_attended',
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
            'relationship_status' => 'never_attended',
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
            'starts_at' => now(),
            'source' => 'manual',
        ]);
        EventAttendance::create([
            'event_id' => $event->id,
            'person_id' => $person->id,
            'church_id' => $church->id,
            'status' => 'attended',
            'role' => 'attendee',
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

    public function test_recruiting_activities_bridge_to_generic_activities_and_targets(): void
    {
        $user = User::factory()->create();
        $church = Church::create(['name' => 'Bridge Baptist Church']);

        $this->actingAs($user)
            ->post(route('recruiting-activities.store'), [
                'name' => 'Campus Visit',
                'type' => 'Campus Visit',
                'date' => '2026-07-02',
                'church_id' => $church->id,
                'location' => 'Knoxville',
                'attendee_count' => 12,
                'notes' => 'Met several prospects.',
            ])
            ->assertRedirect();

        $recruitingActivity = RecruitingActivity::firstOrFail();
        $genericActivity = $recruitingActivity->genericActivity()->firstOrFail();

        $this->assertSame('campus_visit', $genericActivity->type);
        $this->assertSame('recruiting', $genericActivity->category);
        $this->assertSame('Met several prospects.', $genericActivity->body);
        $this->assertDatabaseHas('activity_targets', [
            'activity_id' => $genericActivity->id,
            'target_type' => Church::class,
            'target_id' => $church->id,
            'role' => 'church',
        ]);

        $this->actingAs($user)
            ->put(route('recruiting-activities.update', $recruitingActivity), [
                'name' => 'Updated Visit',
                'type' => 'Info Session',
                'date' => '2026-07-03',
                'church_id' => null,
                'location' => 'Knoxville',
                'attendee_count' => 8,
                'notes' => 'Updated notes.',
            ])
            ->assertRedirect(route('recruiting-activities.show', $recruitingActivity));

        $genericActivity->refresh();
        $this->assertSame('info_session', $genericActivity->type);
        $this->assertSame('Updated Visit', $genericActivity->title);
        $this->assertSame(0, $genericActivity->targets()->count());
    }

    public function test_event_attendance_can_target_person_and_church(): void
    {
        $user = User::factory()->create();
        $church = Church::create(['name' => 'Event Baptist Church']);
        $person = Person::create([
            'first_name' => 'Event',
            'last_name' => 'Attendee',
            'relationship_status' => 'never_attended',
        ]);
        $event = Event::create([
            'name' => 'College Days',
            'type' => 'college_event',
            'starts_at' => '2026-07-02 10:00:00',
            'source' => 'manual',
        ]);

        $this->actingAs($user)
            ->post(route('events.attendances.store', $event), [
                'person_id' => $person->id,
                'church_id' => $church->id,
                'status' => 'attended',
                'role' => 'student',
                'occurred_at' => '2026-07-02 10:30:00',
            ])
            ->assertRedirect(route('events.show', $event));

        $this->assertDatabaseHas('event_attendances', [
            'event_id' => $event->id,
            'person_id' => $person->id,
            'church_id' => $church->id,
            'status' => 'attended',
            'role' => 'student',
            'source' => 'manual',
        ]);

        $this->actingAs($user)
            ->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('Event Attendee')
            ->assertSee('Event Baptist Church');
    }
}
