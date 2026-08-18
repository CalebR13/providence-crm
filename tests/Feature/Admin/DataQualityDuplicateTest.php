<?php

namespace Tests\Feature\Admin;

use App\Models\Activity;
use App\Models\Church;
use App\Models\ChurchDataQualityReview;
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
use App\Services\PersonMergeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DataQualityDuplicateTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_admin_can_review_and_link_a_church_senior_pastor_candidate(): void
    {
        $admin = $this->systemAdmin();
        $church = Church::create([
            'name' => 'Grace Baptist Church',
            'address_city' => 'Nashville',
            'address_state' => 'TN',
        ]);
        $person = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'email' => 'andrew@example.com',
            'home_church_id' => $church->id,
        ]);
        $person->syncChurchAffiliationFromLegacy('pastor');

        $this->actingAs($admin)
            ->get(route('admin.data-quality.index'))
            ->assertOk()
            ->assertSee('Churches with no linked senior pastor')
            ->assertSee(route('admin.data-quality.show', 'churches-without-pastor'), false);

        $this->actingAs($admin)
            ->get(route('admin.data-quality.show', 'churches-without-pastor'))
            ->assertOk()
            ->assertSee('Grace Baptist Church')
            ->assertSee('Andrew Pastor')
            ->assertSee('Current Pastor affiliation')
            ->assertSee('Link as pastor');

        $this->actingAs($admin)
            ->post(route('admin.data-quality.churches.link', $church), ['person_id' => $person->id])
            ->assertRedirect();

        $this->assertDatabaseHas('churches', [
            'id' => $church->id,
            'senior_pastor_id' => $person->id,
            'pastor' => null,
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $church->id,
            'source' => 'legacy_people',
            'is_current' => true,
        ]);
        $this->assertDatabaseMissing('church_data_quality_reviews', [
            'church_id' => $church->id,
            'issue_key' => ChurchDataQualityReview::ISSUE_MISSING_SENIOR_PASTOR,
        ]);
    }

    public function test_system_admin_can_review_and_reopen_a_church_without_a_current_pastor(): void
    {
        $admin = $this->systemAdmin();
        $church = Church::create(['name' => 'No Pastor Baptist Church']);

        $this->actingAs($admin)
            ->post(route('admin.data-quality.churches.review', $church), [
                'decision' => ChurchDataQualityReview::DECISION_NO_CURRENT_PASTOR,
                'notes' => 'Church is between pastors.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('church_data_quality_reviews', [
            'church_id' => $church->id,
            'issue_key' => ChurchDataQualityReview::ISSUE_MISSING_SENIOR_PASTOR,
            'decision' => ChurchDataQualityReview::DECISION_NO_CURRENT_PASTOR,
            'notes' => 'Church is between pastors.',
            'decided_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.data-quality.show', 'churches-without-pastor'))
            ->assertOk()
            ->assertDontSee('No Pastor Baptist Church');

        $this->actingAs($admin)
            ->get(route('admin.data-quality.show', ['churches-without-pastor', 'review' => 'reviewed']))
            ->assertOk()
            ->assertSee('No Pastor Baptist Church')
            ->assertSee('Church is between pastors.');

        $this->actingAs($admin)
            ->delete(route('admin.data-quality.churches.review.reopen', $church))
            ->assertRedirect();

        $this->assertDatabaseMissing('church_data_quality_reviews', [
            'church_id' => $church->id,
            'issue_key' => ChurchDataQualityReview::ISSUE_MISSING_SENIOR_PASTOR,
        ]);
    }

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
            ->assertSee('Merge')
            ->assertSee(route('admin.data-quality.duplicates.compare', $group['key']), false);

        $this->actingAs($admin)
            ->get(route('admin.data-quality.duplicates.compare', $group['key']))
            ->assertOk()
            ->assertSee('Field-Level Merge Choices')
            ->assertSee('Merge')
            ->assertSee('Merge and Show Next');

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

    public function test_duplicate_groups_are_paginated_at_ten_per_page(): void
    {
        $admin = $this->systemAdmin();

        foreach (range(1, 11) as $index) {
            Person::create([
                'first_name' => 'Duplicate',
                'last_name' => str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'email' => "duplicate-{$index}@example.com",
            ]);
            Person::create([
                'first_name' => 'Duplicate',
                'last_name' => str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'email' => "duplicate-{$index}@example.com",
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.data-quality.duplicates.index'))
            ->assertOk()
            ->assertSee('Duplicate 11')
            ->assertDontSee('Duplicate 01');

        $this->actingAs($admin)
            ->get(route('admin.data-quality.duplicates.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Duplicate 01');
    }

    public function test_duplicate_list_can_merge_two_record_group_without_compare_screen(): void
    {
        $admin = $this->systemAdmin();
        $survivor = Person::create([
            'first_name' => 'Quick',
            'last_name' => 'Merge',
            'phone' => '555-111-2222',
        ]);
        $duplicate = Person::create([
            'first_name' => 'Quick',
            'last_name' => 'Merge',
            'email' => 'quick.merge@example.com',
            'phone' => '555-111-2222',
        ]);
        $group = app(PersonDuplicateFinder::class)->groups()->first();

        $this->actingAs($admin)
            ->post(route('admin.data-quality.duplicates.merge', $group['key']), [
                'survivor_id' => $survivor->id,
                'duplicate_id' => $duplicate->id,
                'confirm_merge' => '1',
            ])
            ->assertRedirect(route('admin.data-quality.duplicates.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('people', ['id' => $duplicate->id]);
        $this->assertSame('quick.merge@example.com', $survivor->fresh()->email);
    }

    public function test_duplicate_pages_only_show_conflicting_fields(): void
    {
        $admin = $this->systemAdmin();
        Person::create([
            'first_name' => 'Conflict',
            'last_name' => 'Fields',
            'email' => 'left@example.com',
            'phone' => '555-111-2222',
        ]);
        $duplicate = Person::create([
            'first_name' => 'Conflict',
            'last_name' => 'Fields',
            'email' => 'right@example.com',
            'phone' => '555-111-2222',
        ]);
        $duplicate->notes()->create(['body' => 'Only on one record.', 'format' => 'plain']);
        $group = app(PersonDuplicateFinder::class)->groups()->first();

        $this->actingAs($admin)
            ->get(route('admin.data-quality.duplicates.index'))
            ->assertOk()
            ->assertSee('>Email</dt>', false)
            ->assertSee('>Related: Notes</dt>', false)
            ->assertDontSee('>Phone</dt>', false);

        $this->actingAs($admin)
            ->get(route('admin.data-quality.duplicates.compare', $group['key']))
            ->assertOk()
            ->assertSee('x-data="{ confirmed: false }"', false)
            ->assertSee(':disabled="!confirmed"', false)
            ->assertSee('Merge and Show Next')
            ->assertSee('>Email</td>', false)
            ->assertDontSee('>Phone</td>', false)
            ->assertDontSee('>First name</td>', false);
    }

    public function test_compare_merge_can_redirect_to_next_duplicate_group(): void
    {
        $admin = $this->systemAdmin();
        Person::create(['first_name' => 'Alpha', 'last_name' => 'Duplicate', 'email' => 'alpha@example.com']);
        Person::create(['first_name' => 'Alpha', 'last_name' => 'Duplicate', 'email' => 'alpha@example.com']);
        Person::create(['first_name' => 'Beta', 'last_name' => 'Duplicate', 'email' => 'beta@example.com']);
        Person::create(['first_name' => 'Beta', 'last_name' => 'Duplicate', 'email' => 'beta@example.com']);
        $groups = app(PersonDuplicateFinder::class)->groups();
        $firstGroup = $groups->first();
        $nextGroup = $groups->skip(1)->first();

        $this->actingAs($admin)
            ->post(route('admin.data-quality.duplicates.merge', $firstGroup['key']), [
                'survivor_id' => $firstGroup['people']->first()->id,
                'duplicate_id' => $firstGroup['people']->last()->id,
                'confirm_merge' => '1',
                'merge_next' => '1',
            ])
            ->assertRedirect(route('admin.data-quality.duplicates.compare', $nextGroup['key']))
            ->assertSessionHasNoErrors();
    }

    public function test_data_quality_tracks_active_recruiting_profiles_with_missing_stage(): void
    {
        $admin = $this->systemAdmin();
        $missing = Person::create(['first_name' => 'Missing', 'last_name' => 'Stage']);
        $missing->recruitingProfile()->create(['engagement_stage' => 'aware']);
        $inactive = Person::create(['first_name' => 'Inactive', 'last_name' => 'Missingstage']);
        $inactive->recruitingProfile()->create(['engagement_stage' => 'aware', 'inactive_at' => now(), 'inactive_reason' => 'no_response']);

        DB::table('recruiting_profiles')
            ->whereIn('person_id', [$missing->id, $inactive->id])
            ->update(['engagement_stage' => null]);

        $this->actingAs($admin)
            ->get(route('admin.data-quality.index'))
            ->assertOk()
            ->assertSee('Recruiting profiles with missing stage')
            ->assertSee(route('recruiting.index', ['interest_levels' => ['__missing_stage']]), false);

        $this->actingAs($admin)
            ->get(route('admin.data-quality.show', 'recruiting-missing-stage'))
            ->assertNotFound();
    }

    public function test_placeholder_email_and_shared_family_phone_do_not_chain_duplicate_groups(): void
    {
        $church = Church::create(['name' => 'Valley Baptist Church']);

        $joshua = Person::create([
            'first_name' => 'Joshua',
            'last_name' => 'Burke',
            'birthday' => '2009-03-03',
            'home_church_id' => $church->id,
        ]);
        $joshuaImport = Person::create([
            'first_name' => 'Joshua',
            'last_name' => 'Burke',
            'email' => 'n/a',
            'birthday' => '2009-03-03',
        ]);

        Person::create([
            'first_name' => 'Abigail',
            'last_name' => 'Medianick',
            'email' => 'abigail@example.com',
            'phone' => '484-657-3570',
            'home_church_id' => $church->id,
        ]);
        Person::create([
            'first_name' => 'Rachel',
            'last_name' => 'Medianick',
            'birthday' => '2012-08-23',
            'home_church_id' => $church->id,
        ]);
        Person::create([
            'first_name' => 'Rachel',
            'last_name' => 'Medianick',
            'email' => 'n/a',
            'phone' => '484-657-3570',
            'birthday' => '2012-08-23',
        ]);
        Person::create([
            'first_name' => 'Elijah',
            'last_name' => 'Medianick',
            'phone' => '215-584-0829',
            'home_church_id' => $church->id,
        ]);
        Person::create([
            'first_name' => 'Elijah',
            'last_name' => 'Medianick',
            'email' => 'n/a',
            'phone' => '215-584-0829',
        ]);

        $groups = app(PersonDuplicateFinder::class)->groups();
        $joshuaGroup = $groups->first(fn (array $group) => in_array($joshua->id, $group['person_ids'], true));

        $this->assertNotNull($joshuaGroup);
        $this->assertEqualsCanonicalizing([$joshua->id, $joshuaImport->id], $joshuaGroup['person_ids']);
        $this->assertSame('High', $joshuaGroup['confidence']);
        $this->assertSame(2, count($joshuaGroup['person_ids']));
    }

    public function test_shared_contact_details_without_matching_names_are_ignored(): void
    {
        Person::create([
            'first_name' => 'John',
            'last_name' => 'Family',
            'email' => 'family@example.com',
            'phone' => '555-111-2222',
        ]);
        Person::create([
            'first_name' => 'Jane',
            'last_name' => 'Family',
            'email' => 'family@example.com',
            'phone' => '555-111-2222',
        ]);

        $this->assertCount(0, app(PersonDuplicateFinder::class)->groups());
    }

    public function test_similar_name_with_matching_birthday_and_phone_is_detected(): void
    {
        $person = Person::create([
            'first_name' => 'Emma',
            'last_name' => 'Petersen',
            'phone' => '269-213-9717',
            'birthday' => '2015-05-02',
        ]);
        $typo = Person::create([
            'first_name' => 'Emma',
            'last_name' => 'Petersom',
            'phone' => '269-213-9717',
            'birthday' => '2015-05-02',
        ]);

        $group = app(PersonDuplicateFinder::class)->groups()->first();

        $this->assertNotNull($group);
        $this->assertEqualsCanonicalizing([$person->id, $typo->id], $group['person_ids']);
        $this->assertSame('High', $group['confidence']);
        $this->assertContains('similar normalized name', collect($group['signals'])->pluck('label')->all());
    }

    public function test_typed_phone_matches_are_classified_and_available_to_comparison(): void
    {
        $admin = $this->systemAdmin();
        $person = Person::create([
            'first_name' => 'Typed',
            'last_name' => 'Duplicate',
            'mobile_phone' => '503-555-1212',
            'home_phone' => '360-555-1212',
            'preferred_phone_type' => 'mobile',
        ]);
        $duplicate = Person::create([
            'first_name' => 'Typed',
            'last_name' => 'Duplicate',
            'mobile_phone' => '503-555-1212',
            'home_phone' => '360-555-9999',
            'preferred_phone_type' => 'home',
        ]);

        $group = app(PersonDuplicateFinder::class)->groups()->first();

        $this->assertEqualsCanonicalizing([$person->id, $duplicate->id], $group['person_ids']);
        $this->assertContains('same mobile phone', collect($group['signals'])->pluck('label')->all());

        $this->actingAs($admin)
            ->get(route('admin.data-quality.duplicates.compare', $group['key']))
            ->assertOk()
            ->assertSee('Home phone')
            ->assertSee('Preferred phone type');
    }

    public function test_shared_typed_home_phone_does_not_bypass_name_compatibility(): void
    {
        Person::create(['first_name' => 'Alice', 'last_name' => 'Household', 'home_phone' => '360-555-1212']);
        Person::create(['first_name' => 'Robert', 'last_name' => 'Household', 'home_phone' => '360-555-1212']);

        $this->assertCount(0, app(PersonDuplicateFinder::class)->groups());
    }

    public function test_cross_type_phone_match_is_not_labeled_as_mobile(): void
    {
        Person::create(['first_name' => 'Cross', 'last_name' => 'Type', 'mobile_phone' => '360-555-1212']);
        Person::create(['first_name' => 'Cross', 'last_name' => 'Type', 'home_phone' => '360-555-1212']);

        $group = app(PersonDuplicateFinder::class)->groups()->first();

        $this->assertNotNull($group);
        $labels = collect($group['signals'])->pluck('label')->all();
        $this->assertContains('same number with different phone types', $labels);
        $this->assertNotContains('same mobile phone', $labels);
    }

    public function test_merge_derives_preferred_phone_without_overwriting_selected_typed_number(): void
    {
        $survivor = Person::create([
            'first_name' => 'Phone',
            'last_name' => 'Merge',
            'mobile_phone' => '5035551212',
        ]);
        $duplicate = Person::create([
            'first_name' => 'Phone',
            'last_name' => 'Merge',
            'phone' => '3605551212',
        ]);

        app(PersonMergeService::class)->merge($survivor, $duplicate, [
            'phone' => 'duplicate',
            'mobile_phone' => 'survivor',
        ]);

        $survivor->refresh();
        $this->assertSame('5035551212', $survivor->mobile_phone);
        $this->assertSame('5035551212', $survivor->phone);
        $this->assertSame('mobile', $survivor->preferred_phone_type);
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
        $church = Church::create(['name' => 'Protected Baptist Church']);

        $this->actingAs($user)
            ->get(route('admin.data-quality.duplicates.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.data-quality.duplicates.dismiss', 'missing-group'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.data-quality.churches.review', $church), [
                'decision' => ChurchDataQualityReview::DECISION_DEFERRED,
            ])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.data-quality.churches.link', $church), ['person_id' => 1])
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
