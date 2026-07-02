<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventSpeaker;
use App\Models\EventYear;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GuestSpeakerSegmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_speakers_segment_lists_only_people_with_guest_speaker_profiles(): void
    {
        $speaker = Person::create(['first_name' => 'Evan', 'last_name' => 'Evangelist', 'email' => 'evan@example.com']);
        $speaker->guestSpeakerProfile()->create(['snack_preferences' => 'Trail mix']);
        $speaker->ministryProfile()->create(['primary_role' => 'evangelist']);
        $nonSpeaker = Person::create(['first_name' => 'Andy', 'last_name' => 'Attendee']);
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);

        EventSpeaker::create([
            'event_id' => $event->id,
            'event_year_id' => $eventYear->id,
            'person_id' => $speaker->id,
            'status' => 'confirmed',
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('segments.guest-speakers.index'))
            ->assertOk()
            ->assertSee('Evan Evangelist')
            ->assertSee('Youth Conference 2026')
            ->assertSee('Evangelist')
            ->assertDontSee('Andy Attendee');

        $this->actingAs($user)
            ->get(route('segments.guest-speakers.filters'))
            ->assertOk()
            ->assertSee('Guest speaker history')
            ->assertSee('Event series')
            ->assertSee('Under-used window');
    }

    public function test_guest_speakers_can_be_filtered_by_year_and_event_series(): void
    {
        $youth = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $camp = Event::create(['name' => 'Family Camp', 'type' => 'camp']);
        $youth2026 = EventYear::create(['event_id' => $youth->id, 'year' => 2026, 'status' => 'planned']);
        $camp2026 = EventYear::create(['event_id' => $camp->id, 'year' => 2026, 'status' => 'planned']);
        $youthSpeaker = $this->speaker('Youth', 'Speaker');
        $campSpeaker = $this->speaker('Camp', 'Speaker');

        EventSpeaker::create(['event_id' => $youth->id, 'event_year_id' => $youth2026->id, 'person_id' => $youthSpeaker->id, 'status' => 'confirmed']);
        EventSpeaker::create(['event_id' => $camp->id, 'event_year_id' => $camp2026->id, 'person_id' => $campSpeaker->id, 'status' => 'confirmed']);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.guest-speakers.index', ['event_id' => $youth->id, 'year' => 2026]))
            ->assertOk()
            ->assertSee('Youth Speaker')
            ->assertDontSee('Camp Speaker');
    }

    public function test_under_used_filter_counts_future_pending_and_confirmed_assignments_as_used(): void
    {
        Carbon::setTestNow('2026-07-02 12:00:00');

        $event = Event::create(['name' => 'Teen Retreat', 'type' => 'conference']);
        $oldYear = EventYear::create(['event_id' => $event->id, 'year' => 2023, 'status' => 'completed']);
        $futureYear = EventYear::create(['event_id' => $event->id, 'year' => 2027, 'status' => 'planned']);
        $oldOnly = $this->speaker('Old', 'Only');
        $futurePending = $this->speaker('Future', 'Pending');

        EventSpeaker::create(['event_id' => $event->id, 'event_year_id' => $oldYear->id, 'person_id' => $oldOnly->id, 'status' => 'confirmed']);
        EventSpeaker::create(['event_id' => $event->id, 'event_year_id' => $oldYear->id, 'person_id' => $futurePending->id, 'status' => 'confirmed']);
        EventSpeaker::create(['event_id' => $event->id, 'event_year_id' => $futureYear->id, 'person_id' => $futurePending->id, 'status' => 'pending']);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.guest-speakers.index', ['not_spoken_in_last' => '3']))
            ->assertOk()
            ->assertSee('Old Only')
            ->assertDontSee('Future Pending');

        Carbon::setTestNow();
    }

    public function test_max_used_count_can_be_scoped_to_an_event_series(): void
    {
        $event = Event::create(['name' => 'Old Paths', 'type' => 'conference']);
        $otherEvent = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $year2024 = EventYear::create(['event_id' => $event->id, 'year' => 2024, 'status' => 'completed']);
        $year2025 = EventYear::create(['event_id' => $event->id, 'year' => 2025, 'status' => 'completed']);
        $year2026 = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);
        $otherYear = EventYear::create(['event_id' => $otherEvent->id, 'year' => 2026, 'status' => 'planned']);
        $frequent = $this->speaker('Frequent', 'Speaker');
        $light = $this->speaker('Light', 'Speaker');

        foreach ([$year2024, $year2025, $year2026] as $eventYear) {
            EventSpeaker::create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'person_id' => $frequent->id, 'status' => 'confirmed']);
        }

        EventSpeaker::create(['event_id' => $event->id, 'event_year_id' => $year2026->id, 'person_id' => $light->id, 'status' => 'confirmed']);
        EventSpeaker::create(['event_id' => $otherEvent->id, 'event_year_id' => $otherYear->id, 'person_id' => $light->id, 'status' => 'confirmed']);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.guest-speakers.index', ['event_id' => $event->id, 'max_used_count' => '1']))
            ->assertOk()
            ->assertSee('Light Speaker')
            ->assertDontSee('Frequent Speaker');
    }

    public function test_guest_speaker_saved_views_can_be_saved_and_applied(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post(route('saved-views.store'), [
                'resource' => 'guest-speakers',
                'name' => 'Unused speakers',
                'visibility' => 'private',
                'filters' => ['not_spoken_in_last' => '3'],
                'columns' => ['name', 'event_count', 'most_recent_year'],
                'sort' => ['column' => 'most_recent_year', 'direction' => 'asc'],
                'per_page' => 50,
            ]);

        $response->assertRedirect(route('segments.guest-speakers.index', [
            'not_spoken_in_last' => '3',
            'view' => 1,
            'columns' => ['name', 'event_count', 'most_recent_year'],
            'sort' => 'most_recent_year',
            'direction' => 'asc',
        ]));
    }

    private function speaker(string $firstName, string $lastName): Person
    {
        $person = Person::create(['first_name' => $firstName, 'last_name' => $lastName]);
        $person->guestSpeakerProfile()->create([]);

        return $person;
    }
}
