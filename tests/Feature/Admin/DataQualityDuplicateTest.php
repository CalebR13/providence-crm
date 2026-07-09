<?php

namespace Tests\Feature\Admin;

use App\Models\Activity;
use App\Models\Church;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventSpeaker;
use App\Models\EventYear;
use App\Models\Household;
use App\Models\Person;
use App\Models\PersonMerge;
use App\Models\Tag;
use App\Models\User;
use App\Services\PersonDuplicateFinder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DataQualityDuplicateTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_admin_can_review_and_dismiss_duplicate_groups(): void
    {
        $admin = $this->systemAdmin();

        Person::create([
            'first_name' => 'John',
            'last_name' => 'Smith',
            'email' => 'john@example.com',
        ]);
        Person::create([
            'first_name' => 'John',
            'last_name' => 'Smith',
            'email' => 'john@example.com',
        ]);

        $group = app(PersonDuplicateFinder::class)->groups()->first();

        $this->actingAs($admin)
            ->get(route('admin.data-quality.index'))
            ->assertOk()
            ->assertSee('Overview')
            ->assertSee('Duplicates')
            ->assertSee('No Church')
            ->assertSee('People with no roles assigned')
            ->assertSee('Possible duplicates')
            ->assertSee(route('admin.data-quality.duplicates.index'), false)
            ->assertSee(route('admin.data-quality.no-church'), false);

        $this->actingAs($admin)
            ->get(route('admin.data-quality.duplicates.index'))
            ->assertOk()
            ->assertSee('Overview')
            ->assertSee('Duplicates')
            ->assertSee('No Church')
            ->assertSee('John Smith')
            ->assertSee('High confidence')
            ->assertSee(route('admin.data-quality.duplicates.compare', $group['key']), false);

        $this->actingAs($admin)
            ->get(route('admin.data-quality.duplicates.compare', $group['key']))
            ->assertOk()
            ->assertSee('Field-Level Merge Choices')
            ->assertSee('Merge duplicate');

        $this->actingAs($admin)
            ->post(route('admin.data-quality.duplicates.dismiss', $group['key']))
            ->assertRedirect(route('admin.data-quality.duplicates.index'));

        $this->assertDatabaseHas('person_duplicate_decisions', [
            'group_key' => $group['key'],
            'decision' => 'dismissed',
            'decided_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.data-quality.duplicates.index'))
            ->assertOk()
            ->assertSee('No open duplicate groups')
            ->assertDontSee('John Smith');
    }

    public function test_merge_moves_related_data_dedupes_collisions_and_records_audit_snapshot(): void
    {
        $admin = $this->systemAdmin();
        $church = Church::create(['name' => 'Merge Baptist Church']);
        $survivor = Person::create([
            'first_name' => 'Jane',
            'last_name' => 'Merge',
            'home_church_id' => $church->id,
        ]);
        $duplicate = Person::create([
            'first_name' => 'Jane',
            'last_name' => 'Merge',
            'email' => 'jane.merge@example.com',
            'phone' => '5555551212',
        ]);

        $survivor->personRoles()->create(['role' => 'Member']);
        $duplicate->personRoles()->create(['role' => 'Prospect']);
        $duplicate->recruitingProfile()->create([
            'profile_status' => 'prospect',
            'engagement_stage' => 'engaged',
            'majors_of_interest' => ['Missions'],
        ]);
        $duplicate->notes()->create(['body' => 'Duplicate note.', 'format' => 'plain']);

        $tag = Tag::create(['name' => 'Merge Tag', 'slug' => 'merge-tag', 'status' => Tag::STATUS_ACTIVE]);
        $duplicate->tags()->attach($tag);

        $household = Household::create(['name' => 'Merge Household']);
        $household->members()->create(['person_id' => $survivor->id, 'role' => 'adult']);
        $household->members()->create(['person_id' => $duplicate->id, 'role' => 'adult', 'is_primary_contact' => true]);

        $activity = Activity::create([
            'type' => 'call',
            'category' => 'communication',
            'title' => 'Duplicate activity',
            'occurred_at' => now(),
            'source' => 'manual',
        ]);
        $activity->targets()->create(['target_type' => Person::class, 'target_id' => $duplicate->id, 'role' => 'person']);

        $event = Event::create(['name' => 'Merge Event', 'type' => 'conference', 'source' => 'manual']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'source' => 'manual']);
        EventAttendance::create([
            'event_id' => $event->id,
            'event_year_id' => $eventYear->id,
            'person_id' => $duplicate->id,
            'status' => 'attended',
            'source' => 'manual',
        ]);
        EventSpeaker::create([
            'event_id' => $event->id,
            'event_year_id' => $eventYear->id,
            'person_id' => $duplicate->id,
            'status' => 'confirmed',
            'source' => 'manual',
        ]);

        $group = app(PersonDuplicateFinder::class)->groups()->first();

        $this->actingAs($admin)
            ->post(route('admin.data-quality.duplicates.merge', $group['key']), [
                'survivor_id' => $survivor->id,
                'duplicate_id' => $duplicate->id,
                'field_sources' => [
                    'email' => 'duplicate',
                    'phone' => 'duplicate',
                ],
                'confirm_merge' => '1',
            ])
            ->assertRedirect(route('admin.data-quality.duplicates.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('people', ['id' => $duplicate->id]);
        $this->assertSame('jane.merge@example.com', $survivor->fresh()->email);
        $this->assertSame('5555551212', $survivor->fresh()->phone);
        $this->assertEqualsCanonicalizing(['Member', 'Prospect'], $survivor->fresh()->roles);
        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $survivor->id, 'engagement_stage' => 'engaged']);
        $this->assertDatabaseHas('notes', ['notable_type' => Person::class, 'notable_id' => $survivor->id, 'body' => 'Duplicate note.']);
        $this->assertDatabaseHas('taggables', ['tag_id' => $tag->id, 'taggable_type' => Person::class, 'taggable_id' => $survivor->id]);
        $this->assertDatabaseHas('activity_targets', ['activity_id' => $activity->id, 'target_type' => Person::class, 'target_id' => $survivor->id]);
        $this->assertDatabaseHas('event_attendances', ['event_year_id' => $eventYear->id, 'person_id' => $survivor->id]);
        $this->assertDatabaseHas('event_speakers', ['event_year_id' => $eventYear->id, 'person_id' => $survivor->id]);
        $this->assertSame(1, $household->members()->where('person_id', $survivor->id)->count());
        $this->assertTrue((bool) $household->members()->where('person_id', $survivor->id)->first()->is_primary_contact);

        $merge = PersonMerge::firstOrFail();
        $this->assertSame($survivor->id, $merge->survivor_person_id);
        $this->assertSame($duplicate->id, $merge->duplicate_person_id);
        $this->assertSame($admin->id, $merge->merged_by);
        $this->assertSame('Jane', $merge->duplicate_snapshot['attributes']['first_name']);
    }

    public function test_data_quality_duplicate_routes_require_system_admin(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.data-quality.duplicates.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.data-quality.duplicates.dismiss', 'missing-group'))
            ->assertForbidden();
    }

    protected function systemAdmin(): User
    {
        Role::findOrCreate('system_admin');

        $user = User::factory()->create();
        $user->assignRole('system_admin');

        return $user;
    }
}
