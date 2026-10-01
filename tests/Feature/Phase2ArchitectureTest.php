<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Church;
use App\Models\Event;
use App\Models\EventYear;
use App\Models\Person;
use App\Models\SavedView;
use App\Models\SegmentScope;
use App\Models\Tag;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase2ArchitectureTest extends TestCase
{
    use RefreshDatabase;

    private function peopleEditor(array $attributes = []): User
    {
        return User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create($attributes);
    }

    public function test_person_create_dual_writes_profiles_spouse_relationship_and_church_affiliation(): void
    {
        $church = Church::create(['name' => 'Foundation Baptist Church']);
        $spouse = Person::create(['first_name' => 'Mary', 'last_name' => 'Example', 'profile_selection' => 'none']);

        $response = $this->actingAs($this->peopleEditor())
            ->post(route('people.store'), [
                'first_name' => 'John',
                'last_name' => 'Example',
                'home_church_id' => $church->id,
                'spouse_id' => $spouse->id,
                'profile_selection' => 'recruiting',
                'interest_level' => 'Engaged',
                'hs_grad_year' => 2027,
                'origin' => 'referral',
                'majors_of_interest' => ['Pastoral Theology'],
                'ministry_role' => 'pastor',
            ]);

        $person = Person::where('email', null)->where('first_name', 'John')->firstOrFail();

        $response->assertRedirect(route('people.show', $person));
        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $person->id, 'engagement_stage' => 'engaged', 'hs_grad_year' => 2027]);
        $this->assertDatabaseHas('ministry_profiles', ['person_id' => $person->id, 'primary_role' => 'pastor']);
        $this->assertDatabaseHas('church_affiliations', ['person_id' => $person->id, 'church_id' => $church->id, 'role' => 'pastor', 'is_primary' => true]);
        $this->assertDatabaseHas('person_relationships', ['person_id' => min($person->id, $spouse->id), 'related_person_id' => max($person->id, $spouse->id), 'type' => 'spouse']);
        $this->assertEqualsCanonicalizing(['Prospect', 'Pastor'], $person->fresh()->roles);
    }

    public function test_people_and_recruiting_indexes_query_profile_tables(): void
    {
        $person = Person::create([
            'first_name' => 'Profile',
            'last_name' => 'Prospect',
            'profile_selection' => 'none',
            'has_providence_profile' => false,
        ]);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'hs_grad_year' => 2028,
            'origin' => 'website',
            'majors_of_interest' => ['Missions'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('people.index', ['profiles' => ['recruiting']]))
            ->assertOk()
            ->assertSee('Profile Prospect');

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['interest_level' => 'Engaged', 'major' => 'Missions']))
            ->assertOk()
            ->assertSee('Profile Prospect');
    }

    public function test_ministry_index_filters_by_tags(): void
    {
        $tag = Tag::create(['name' => 'Ministry Mailout', 'slug' => 'ministry-mailout', 'type' => Tag::SCOPE_MINISTRY, 'status' => Tag::STATUS_ACTIVE]);

        $tagged = Person::create(['first_name' => 'Tagged', 'last_name' => 'Minister']);
        $taggedProfile = $tagged->ministryProfile()->create(['primary_role' => 'pastor']);
        $taggedProfile->tags()->attach($tag);

        $untagged = Person::create(['first_name' => 'Untagged', 'last_name' => 'Minister']);
        $untagged->ministryProfile()->create(['primary_role' => 'pastor']);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.ministry.index', ['tag_ids' => [$tag->id]]))
            ->assertOk()
            ->assertSee('Tagged Minister')
            ->assertDontSee('Untagged Minister')
            ->assertSee('Tags: Ministry Mailout');
    }

    public function test_recruiting_and_ministry_segments_can_show_selected_address_columns(): void
    {
        $church = Church::create([
            'name' => 'Address Column Baptist Church',
            'address_street' => '111 Church Ave',
            'address_city' => 'Greenville',
            'address_state' => 'SC',
            'address_zip' => '29601',
        ]);

        $person = Person::create([
            'first_name' => 'Address',
            'last_name' => 'Columns',
            'home_church_id' => $church->id,
            'address_street' => '222 Personal Rd',
            'address_city' => 'Travelers Rest',
            'address_state' => 'SC',
            'address_zip' => '29690',
        ]);
        $person->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertDontSee('111 Church Ave, Greenville, SC 29601')
            ->assertDontSee('222 Personal Rd, Travelers Rest, SC 29690');

        $this->actingAs($user)
            ->get(route('recruiting.index', ['columns' => ['name', 'church_address', 'personal_address']]))
            ->assertOk()
            ->assertSee('Church Address')
            ->assertSee('Personal Address')
            ->assertSee('111 Church Ave, Greenville, SC 29601')
            ->assertSee('222 Personal Rd, Travelers Rest, SC 29690');

        $this->actingAs($user)
            ->get(route('segments.ministry.index'))
            ->assertOk()
            ->assertDontSee('111 Church Ave, Greenville, SC 29601')
            ->assertDontSee('222 Personal Rd, Travelers Rest, SC 29690');

        $this->actingAs($user)
            ->get(route('segments.ministry.index', ['columns' => ['name', 'church_address', 'personal_address']]))
            ->assertOk()
            ->assertSee('Church Address')
            ->assertSee('Personal Address')
            ->assertSee('111 Church Ave, Greenville, SC 29601')
            ->assertSee('222 Personal Rd, Travelers Rest, SC 29690');
    }

    public function test_recruiting_profile_can_store_optional_recruiter(): void
    {
        $recruiter = $this->recruitingUser(['name' => 'Rachel Recruiter']);
        $actor = $this->peopleEditor();

        $response = $this->actingAs($actor)
            ->post(route('people.store'), [
                'first_name' => 'Assigned',
                'last_name' => 'Recruit',
                'profile_selection' => 'recruiting',
                'interest_level' => 'Aware',
                'recruiter_id' => $recruiter->id,
            ]);

        $person = Person::where('first_name', 'Assigned')->where('last_name', 'Recruit')->firstOrFail();

        $response->assertRedirect(route('people.show', $person));
        $this->assertDatabaseHas('recruiting_profiles', [
            'person_id' => $person->id,
            'recruiter_id' => $recruiter->id,
        ]);

        $this->actingAs($actor)
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('Rachel Recruiter');
    }

    public function test_recruiting_only_church_changes_sync_recruited_church(): void
    {
        $oldChurch = Church::create(['name' => 'Old Recruit Church']);
        $newChurch = Church::create(['name' => 'New Recruit Church']);
        $actor = $this->peopleEditor();

        $this->actingAs($actor)
            ->post(route('people.store'), [
                'first_name' => 'New',
                'last_name' => 'Recruit',
                'home_church_id' => $oldChurch->id,
                'profile_selection' => 'recruiting',
            ])
            ->assertRedirect();

        $createdRecruit = Person::where('first_name', 'New')->where('last_name', 'Recruit')->firstOrFail();
        $this->assertSame('aware', $createdRecruit->fresh('recruitingProfile')->recruitingProfile->engagement_stage);
        $this->assertSame($oldChurch->id, $createdRecruit->fresh('recruitingProfile')->recruitingProfile->recruited_church_id);

        $this->actingAs($actor)
            ->patch(route('people.update', $createdRecruit), [
                'first_name' => 'New',
                'last_name' => 'Recruit',
                'home_church_id' => $newChurch->id,
                'profile_selection' => 'recruiting',
            ])
            ->assertRedirect();

        $this->assertSame($newChurch->id, $createdRecruit->fresh('recruitingProfile')->recruitingProfile->recruited_church_id);
    }

    public function test_academic_or_ministry_people_keep_historical_recruited_church_when_church_changes(): void
    {
        $historicalChurch = Church::create(['name' => 'Historical Church']);
        $currentChurch = Church::create(['name' => 'Current Church']);
        $actor = $this->peopleEditor();

        $student = Person::create([
            'first_name' => 'Academic',
            'last_name' => 'Person',
            'home_church_id' => $historicalChurch->id,
        ]);
        $student->recruitingProfile()->create(['recruited_church_id' => $historicalChurch->id]);
        $student->academicProfile()->create(['student_status' => 'current_student']);

        $this->actingAs($actor)
            ->patch(route('people.update', $student), [
                'first_name' => 'Academic',
                'last_name' => 'Person',
                'home_church_id' => $currentChurch->id,
                'profile_selection' => 'current_student',
            ])
            ->assertRedirect();

        $this->assertSame($currentChurch->id, $student->fresh()->home_church_id);
        $this->assertSame($historicalChurch->id, $student->fresh('recruitingProfile')->recruitingProfile->recruited_church_id);

        $minister = Person::create([
            'first_name' => 'Ministry',
            'last_name' => 'Person',
            'home_church_id' => $historicalChurch->id,
        ]);
        $minister->recruitingProfile()->create(['recruited_church_id' => $historicalChurch->id]);
        $minister->ministryProfile()->create(['primary_role' => 'pastor']);

        $this->actingAs($actor)
            ->patch(route('people.update', $minister), [
                'first_name' => 'Ministry',
                'last_name' => 'Person',
                'home_church_id' => $currentChurch->id,
                'profile_selection' => 'recruiting',
                'ministry_role' => 'pastor',
            ])
            ->assertRedirect();

        $this->assertSame($currentChurch->id, $minister->fresh()->home_church_id);
        $this->assertSame($historicalChurch->id, $minister->fresh('recruitingProfile')->recruitingProfile->recruited_church_id);
    }

    public function test_recruiting_index_filters_by_recruiter_and_unassigned_status(): void
    {
        $recruiter = $this->recruitingUser(['name' => 'Renee Recruiter']);

        $assigned = Person::create(['first_name' => 'Assigned', 'last_name' => 'Prospect']);
        $assigned->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'recruiter_id' => $recruiter->id,
        ]);

        $unassigned = Person::create(['first_name' => 'Unassigned', 'last_name' => 'Prospect']);
        $unassigned->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['recruiter_ids' => [$recruiter->id]]))
            ->assertOk()
            ->assertSee('Assigned Prospect')
            ->assertDontSee('Unassigned Prospect');

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['recruiter_ids' => ['__unassigned']]))
            ->assertOk()
            ->assertSee('Unassigned Prospect')
            ->assertDontSee('Assigned Prospect')
            ->assertSee('Unassigned');

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['recruiter_ids' => ['__unassigned', $recruiter->id]]))
            ->assertOk()
            ->assertSee('Assigned Prospect')
            ->assertSee('Unassigned Prospect');

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.filters', ['recruiter_ids' => ['__unassigned', $recruiter->id]]))
            ->assertOk()
            ->assertSee('value="__unassigned"', false)
            ->assertSee('value="'.$recruiter->id.'"', false)
            ->assertDontSee('Recruiter assignment')
            ->assertDontSee('Any assignment');
    }

    public function test_assigned_to_me_cards_link_to_filtered_recruiting_segment(): void
    {
        $actor = $this->recruitingUser(['name' => 'Assigned Recruiter']);
        $otherRecruiter = $this->recruitingUser(['name' => 'Other Recruiter']);

        $mine = Person::create(['first_name' => 'Mine', 'last_name' => 'Prospect']);
        $mine->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'recruiter_id' => $actor->id,
        ]);

        $other = Person::create(['first_name' => 'Other', 'last_name' => 'Prospect']);
        $other->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'recruiter_id' => $otherRecruiter->id,
        ]);

        $unassigned = Person::create(['first_name' => 'Open', 'last_name' => 'Prospect']);
        $unassigned->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
        ]);

        $assignedToMeUrl = route('recruiting.index', ['recruiter_ids' => [$actor->id]]);

        $this->actingAs($actor)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Assigned to Me')
            ->assertDontSee('Recruiting People')
            ->assertSee($assignedToMeUrl, false);

        $this->actingAs($actor)
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertSee('Assigned to Me')
            ->assertSee($assignedToMeUrl, false);

        $this->actingAs($actor)
            ->get($assignedToMeUrl)
            ->assertOk()
            ->assertSee('Mine Prospect')
            ->assertDontSee('Other Prospect')
            ->assertDontSee('Open Prospect');
    }

    public function test_recruiting_bulk_action_assigns_and_clears_recruiter(): void
    {
        $recruiter = $this->recruitingUser(['name' => 'Bulk Recruiter']);
        $actor = User::factory()->create();

        $first = Person::create(['first_name' => 'Bulk', 'last_name' => 'One']);
        $first->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $second = Person::create(['first_name' => 'Bulk', 'last_name' => 'Two']);
        $second->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $excluded = Person::create(['first_name' => 'Bulk', 'last_name' => 'Excluded']);
        $excluded->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $otherStage = Person::create(['first_name' => 'Bulk', 'last_name' => 'Aware']);
        $otherStage->recruitingProfile()->create(['engagement_stage' => 'aware']);

        $this->assertSame(4, Person::query()->whereHas('recruitingProfile')->count());

        $this->actingAs($actor)
            ->post(route('recruiting.bulk-recruiter'), [
                'selection_mode' => 'all',
                'interest_levels' => ['Engaged'],
                'exclude_ids' => [$excluded->id],
                'bulk_recruiter_id' => $recruiter->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Recruiter assigned for 2 recruits.');

        $this->actingAs($actor)
            ->withSession(['status' => 'Recruiter assigned for 2 recruits.'])
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertSee('Recruiter assigned for 2 recruits.')
            ->assertSee('role="status"', false)
            ->assertSee('fixed inset-x-3 top-4', false)
            ->assertDontSee('mb-6 rounded-2xl border border-emerald-200', false);

        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $first->id, 'recruiter_id' => $recruiter->id]);
        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $second->id, 'recruiter_id' => $recruiter->id]);
        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $excluded->id, 'recruiter_id' => null]);
        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $otherStage->id, 'recruiter_id' => null]);

        $this->actingAs($actor)
            ->post(route('recruiting.bulk-recruiter'), [
                'selection_mode' => 'explicit',
                'ids' => [$first->id],
                'bulk_recruiter_id' => '',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Recruiter cleared for 1 recruits.');

        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $first->id, 'recruiter_id' => null]);
        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $second->id, 'recruiter_id' => $recruiter->id]);
    }

    public function test_recruiting_bulk_action_changes_stage_for_explicit_and_filtered_selections(): void
    {
        $actor = User::factory()->create();

        $first = Person::create(['first_name' => 'Stage', 'last_name' => 'One']);
        $first->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $second = Person::create(['first_name' => 'Stage', 'last_name' => 'Two']);
        $second->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $excluded = Person::create(['first_name' => 'Stage', 'last_name' => 'Excluded']);
        $excluded->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $otherStage = Person::create(['first_name' => 'Stage', 'last_name' => 'Aware']);
        $otherStage->recruitingProfile()->create(['engagement_stage' => 'aware']);

        $this->actingAs($actor)
            ->post(route('recruiting.bulk-stage'), [
                'selection_mode' => 'explicit',
                'ids' => [$first->id],
                'bulk_stage' => 'Committed',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Changed stage to Committed for 1 recruits.');

        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $first->id, 'engagement_stage' => 'committed']);
        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $second->id, 'engagement_stage' => 'engaged']);

        $this->actingAs($actor)
            ->post(route('recruiting.bulk-stage'), [
                'selection_mode' => 'all',
                'interest_levels' => ['Engaged'],
                'exclude_ids' => [$excluded->id],
                'bulk_stage' => 'Applied',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Changed stage to Applied for 1 recruits.');

        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $first->id, 'engagement_stage' => 'committed']);
        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $second->id, 'engagement_stage' => 'applied']);
        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $excluded->id, 'engagement_stage' => 'engaged']);
        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $otherStage->id, 'engagement_stage' => 'aware']);

        $this->actingAs($actor)
            ->post(route('recruiting.bulk-stage'), [
                'selection_mode' => 'explicit',
                'ids' => [$otherStage->id],
                'bulk_stage' => 'Invalid Stage',
            ])
            ->assertSessionHasErrors('bulk_stage');

        $this->assertDatabaseHas('recruiting_profiles', ['person_id' => $otherStage->id, 'engagement_stage' => 'aware']);
    }

    public function test_recruiting_index_filters_by_contact_demographics_tags_grad_year_age_and_majors(): void
    {
        Carbon::setTestNow('2026-09-01 12:00:00');

        try {
            $tag = Tag::create(['name' => 'Tour Lead', 'slug' => 'tour-lead', 'type' => Tag::SCOPE_RECRUITING, 'status' => Tag::STATUS_ACTIVE]);
            $church = Church::create(['name' => 'Filter Baptist Church']);
            $otherChurch = Church::create(['name' => 'Other Baptist Church']);

            $match = Person::create([
                'first_name' => 'Filtered',
                'last_name' => 'Prospect',
                'email' => null,
                'phone' => null,
                'gender' => 'female',
                'birthday' => '2009-09-01',
                'home_church_id' => $church->id,
            ]);
            $matchProfile = $match->recruitingProfile()->create([
                'engagement_stage' => 'engaged',
                'hs_grad_year' => 2027,
                'origin' => 'website',
                'recruited_church_id' => $otherChurch->id,
                'majors_of_interest' => ['Missions'],
            ]);
            $matchProfile->tags()->attach($tag);

            $missingEmailOnly = Person::create([
                'first_name' => 'Phone',
                'last_name' => 'Present',
                'email' => null,
                'phone' => '5555551212',
                'gender' => 'female',
                'birthday' => '2009-09-01',
                'home_church_id' => $church->id,
            ]);
            $missingEmailOnlyProfile = $missingEmailOnly->recruitingProfile()->create([
                'engagement_stage' => 'engaged',
                'hs_grad_year' => 2027,
                'origin' => 'website',
                'recruited_church_id' => $otherChurch->id,
                'majors_of_interest' => ['Missions'],
            ]);
            $missingEmailOnlyProfile->tags()->attach($tag);

            $otherChurchMatch = Person::create([
                'first_name' => 'Second',
                'last_name' => 'Church',
                'email' => null,
                'phone' => null,
                'gender' => 'female',
                'birthday' => '2009-09-01',
                'home_church_id' => $otherChurch->id,
            ]);
            $otherChurchMatchProfile = $otherChurchMatch->recruitingProfile()->create([
                'engagement_stage' => 'engaged',
                'hs_grad_year' => 2027,
                'origin' => 'website',
                'recruited_church_id' => $otherChurch->id,
                'majors_of_interest' => ['Missions'],
            ]);
            $otherChurchMatchProfile->tags()->attach($tag);

            $otherMajor = Person::create([
                'first_name' => 'Other',
                'last_name' => 'Major',
                'email' => null,
                'phone' => null,
                'gender' => 'female',
                'birthday' => '2009-09-01',
                'home_church_id' => $church->id,
            ]);
            $otherMajorProfile = $otherMajor->recruitingProfile()->create([
                'engagement_stage' => 'engaged',
                'hs_grad_year' => 2027,
                'origin' => 'website',
                'recruited_church_id' => $church->id,
                'majors_of_interest' => ['Graphic Design'],
            ]);
            $otherMajorProfile->tags()->attach($tag);

            $arrayFilterMiss = Person::create([
                'first_name' => 'Array',
                'last_name' => 'Miss',
                'email' => null,
                'phone' => null,
                'gender' => 'female',
                'birthday' => '2009-09-01',
                'home_church_id' => $otherChurch->id,
            ]);
            $arrayFilterMissProfile = $arrayFilterMiss->recruitingProfile()->create([
                'engagement_stage' => 'aware',
                'hs_grad_year' => 2028,
                'origin' => 'referral',
                'recruited_church_id' => $otherChurch->id,
                'majors_of_interest' => ['Missions'],
            ]);
            $arrayFilterMissProfile->tags()->attach($tag);

            $response = $this->actingAs(User::factory()->create())
                ->get(route('recruiting.index', [
                    'interest_level' => 'Engaged',
                    'has_email' => 'no',
                    'has_phone' => 'no',
                    'gender' => 'female',
                    'tag_ids' => [$tag->id],
                    'hs_grad_years' => [2027],
                    'age_min' => 17,
                    'age_max' => 17,
                    'origin' => 'website',
                    'majors' => ['Missions'],
                ]));

            $response->assertOk()
                ->assertSee('Filtered Prospect')
                ->assertDontSee('Phone Present')
                ->assertDontSee('Other Major')
                ->assertSee('Missing contact')
                ->assertSee('has_email=no')
                ->assertSee('has_phone=no');

            $this->actingAs(User::factory()->create())
                ->get(route('recruiting.index', [
                    'interest_levels' => ['Engaged'],
                    'recruited_church_id' => $church->id,
                    'hs_grad_years' => [2027],
                    'origins' => ['website'],
                    'majors' => ['Missions'],
                ]))
                ->assertOk()
                ->assertSee('Filtered Prospect')
                ->assertSee('Phone Present')
                ->assertDontSee('Second Church')
                ->assertDontSee('Other Major')
                ->assertDontSee('Array Miss');

            $this->actingAs(User::factory()->create())
                ->get(route('recruiting.index', [
                    'interest_levels' => ['Engaged'],
                    'recruited_church_ids' => [$church->id, $otherChurch->id],
                    'hs_grad_years' => [2027],
                    'origins' => ['website'],
                    'majors' => ['Missions'],
                ]))
                ->assertOk()
                ->assertSee('Filtered Prospect')
                ->assertSee('Phone Present')
                ->assertSee('Second Church')
                ->assertDontSee('Other Major')
                ->assertDontSee('Array Miss');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_people_profile_summary_lists_segment_profiles(): void
    {
        $person = Person::create([
            'first_name' => 'Lifecycle',
            'last_name' => 'Person',
            'profile_selection' => 'none',
        ]);

        $person->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'hs_grad_year' => 2028,
        ]);

        $this->assertSame([
            ['label' => 'Recruiting', 'detail' => "Engaged / '28 Grad", 'tone' => 'recruiting'],
        ], $person->fresh(['recruitingProfile'])->profileSummaries());

        $person->academicProfile()->create([
            'student_status' => 'former_student',
            'pbc_grad_year' => 2026,
        ]);

        $this->assertSame([
            ['label' => 'Academic', 'detail' => 'Former Student / PBC 2026', 'tone' => 'academic'],
            ['label' => 'Recruiting', 'detail' => "Engaged / '28 Grad", 'tone' => 'recruiting'],
        ], $person->fresh(['recruitingProfile', 'academicProfile'])->profileSummaries());

        $person->ministryProfile()->create(['primary_role' => 'pastor']);

        $this->assertSame([
            ['label' => 'Ministry', 'detail' => 'Pastor', 'tone' => 'ministry'],
            ['label' => 'Academic', 'detail' => 'Former Student / PBC 2026', 'tone' => 'academic'],
            ['label' => 'Recruiting', 'detail' => "Engaged / '28 Grad", 'tone' => 'recruiting'],
        ], $person->fresh(['recruitingProfile', 'academicProfile', 'ministryProfile'])->profileSummaries());

        $person->recruitingProfile->update(['inactive_at' => now(), 'inactive_reason' => 'converted_to_academic']);

        $this->assertSame([
            ['label' => 'Ministry', 'detail' => 'Pastor', 'tone' => 'ministry'],
            ['label' => 'Academic', 'detail' => 'Former Student / PBC 2026', 'tone' => 'academic'],
        ], $person->fresh(['recruitingProfile', 'academicProfile', 'ministryProfile'])->profileSummaries());

        $person->academicProfile->update(['student_status' => 'application_submitted', 'pbc_grad_year' => null]);

        $this->assertSame([
            ['label' => 'Ministry', 'detail' => 'Pastor', 'tone' => 'ministry'],
            ['label' => 'Academic', 'detail' => 'Onboarding', 'tone' => 'academic'],
        ], $person->fresh(['recruitingProfile', 'academicProfile', 'ministryProfile'])->profileSummaries());

        $person->academicProfile->update(['student_status' => 'current_student']);

        $this->assertSame([
            ['label' => 'Ministry', 'detail' => 'Pastor', 'tone' => 'ministry'],
            ['label' => 'Academic', 'detail' => 'Enrolled', 'tone' => 'academic'],
        ], $person->fresh(['recruitingProfile', 'academicProfile', 'ministryProfile'])->profileSummaries());

        $person->academicProfile->update(['student_status' => 'alumni', 'completion_status' => 'graduated', 'pbc_grad_year' => 2012]);

        $this->assertSame([
            ['label' => 'Ministry', 'detail' => 'Pastor', 'tone' => 'ministry'],
            ['label' => 'Academic', 'detail' => '2012 Grad', 'tone' => 'academic'],
        ], $person->fresh(['recruitingProfile', 'academicProfile', 'ministryProfile'])->profileSummaries());

        $church = Church::create(['name' => 'Fallback Baptist']);
        $affiliationOnly = Person::create([
            'first_name' => 'Affiliation',
            'last_name' => 'Only',
            'home_church_id' => $church->id,
            'profile_selection' => 'none',
        ]);
        $affiliationOnly->churchAffiliations()->create([
            'church_id' => $church->id,
            'role' => 'pastor',
            'is_current' => true,
            'is_primary' => true,
        ]);

        $this->assertSame([], $affiliationOnly->fresh(['churchAffiliations'])->profileSummaries());

        $speaker = Person::create([
            'first_name' => 'Guest',
            'last_name' => 'Speaker',
            'profile_selection' => 'none',
        ]);
        $speaker->guestSpeakerProfile()->create(['bio' => 'Guest speaker']);
        $event = Event::create(['name' => 'Youth Conference', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'status' => 'planned']);
        $speaker->eventSpeakers()->create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'status' => 'confirmed']);

        $this->assertSame([
            ['label' => 'Guest Speaker', 'detail' => '1 event', 'tone' => 'speaker'],
        ], $speaker->fresh(['guestSpeakerProfile', 'eventSpeakers'])->profileSummaries());
    }

    public function test_people_index_filters_by_new_multi_select_directory_filters(): void
    {
        $washingtonChurch = Church::create(['name' => 'Washington Baptist', 'address_state' => 'WA']);
        $oregonChurch = Church::create(['name' => 'Oregon Baptist', 'address_state' => 'OR']);
        $idahoChurch = Church::create(['name' => 'Idaho Baptist', 'address_state' => 'ID']);
        $tag = Tag::create(['name' => 'Camp Worker', 'slug' => 'camp-worker', 'status' => Tag::STATUS_ACTIVE]);

        $recruit = Person::create(['first_name' => 'Recruiting', 'last_name' => 'Match', 'home_church_id' => $washingtonChurch->id, 'address_state' => 'OR']);
        $recruit->recruitingProfile()->create();

        $speaker = Person::create(['first_name' => 'Speaker', 'last_name' => 'Match', 'home_church_id' => $oregonChurch->id]);
        $speaker->guestSpeakerProfile()->create(['bio' => 'Speaker']);

        $tagged = Person::create(['first_name' => 'Tagged', 'last_name' => 'Match', 'home_church_id' => $idahoChurch->id]);
        $tagged->tags()->attach($tag);

        Person::create(['first_name' => 'Outside', 'last_name' => 'Person', 'home_church_id' => $idahoChurch->id]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('people.index', ['tag_ids' => [$tag->id]]))
            ->assertOk()
            ->assertSee('Tagged Match')
            ->assertDontSee('Recruiting Match');

        $this->actingAs($user)
            ->get(route('people.index', ['profiles' => ['recruiting', 'guest_speaker']]))
            ->assertOk()
            ->assertSee('Recruiting Match')
            ->assertSee('Speaker Match')
            ->assertDontSee('Tagged Match');

        $this->actingAs($user)
            ->get(route('people.index', ['profiles' => ['none']]))
            ->assertOk()
            ->assertSee('Tagged Match')
            ->assertSee('Outside Person')
            ->assertDontSee('Recruiting Match')
            ->assertDontSee('Speaker Match');

        $this->actingAs($user)
            ->get(route('people.index', ['home_church_ids' => [$washingtonChurch->id, $oregonChurch->id]]))
            ->assertOk()
            ->assertSee('Recruiting Match')
            ->assertSee('Speaker Match')
            ->assertDontSee('Tagged Match');

        $this->actingAs($user)
            ->get(route('people.index', ['states' => ['WA']]))
            ->assertOk()
            ->assertSee('Recruiting Match')
            ->assertDontSee('Speaker Match')
            ->assertDontSee('Tagged Match');
    }

    public function test_people_index_role_filter_matches_any_selected_role(): void
    {
        $pastor = Person::create(['first_name' => 'Role', 'last_name' => 'Pastor']);
        $pastor->ministryProfile()->create(['primary_role' => 'pastor']);

        $teacher = Person::create(['first_name' => 'Role', 'last_name' => 'Teacher']);
        $teacher->ministryProfile()->create(['primary_role' => 'teacher']);

        $director = Person::create(['first_name' => 'Role', 'last_name' => 'Director']);
        $director->ministryProfile()->create(['primary_role' => 'director']);

        $this->actingAs(User::factory()->create())
            ->get(route('people.index', ['ministry_role' => ['pastor', 'teacher']]))
            ->assertOk()
            ->assertSee('Role Pastor')
            ->assertSee('Role Teacher')
            ->assertDontSee('Role Director')
            ->assertSee('Role: Pastor +1')
            ->assertSee('Role: Pastor, Teacher');
    }

    public function test_people_index_role_filter_ignores_invalid_and_member_options(): void
    {
        $pastor = Person::create(['first_name' => 'Allowed', 'last_name' => 'Pastor']);
        $pastor->ministryProfile()->create(['primary_role' => 'pastor']);

        $member = Person::create(['first_name' => 'Dead', 'last_name' => 'Member']);
        $member->ministryProfile()->create(['primary_role' => 'member']);

        $this->actingAs(User::factory()->create())
            ->get(route('people.index', ['ministry_role' => ['invalid', 'member', 'pastor']]))
            ->assertOk()
            ->assertSee('Allowed Pastor')
            ->assertDontSee('Dead Member')
            ->assertSee('name="ministry_role[]" value="pastor"', false)
            ->assertDontSee('name="ministry_role[]" value="member"', false)
            ->assertSee('id="people-role-filter-label"', false)
            ->assertSee('>Role: Pastor</button>', false)
            ->assertSee('>Clear</button>', false)
            ->assertSee('>Apply</button>', false)
            ->assertDontSee('<select name="ministry_role"', false);
    }

    public function test_people_index_role_filter_accepts_legacy_scalar_request(): void
    {
        $pastor = Person::create(['first_name' => 'Legacy', 'last_name' => 'Pastor']);
        $pastor->ministryProfile()->create(['primary_role' => 'pastor']);

        $teacher = Person::create(['first_name' => 'Legacy', 'last_name' => 'Teacher']);
        $teacher->ministryProfile()->create(['primary_role' => 'teacher']);

        $this->actingAs(User::factory()->create())
            ->get(route('people.index', ['ministry_role' => 'pastor']))
            ->assertOk()
            ->assertSee('Legacy Pastor')
            ->assertDontSee('Legacy Teacher')
            ->assertSee('name="ministry_role[]" value="pastor"', false)
            ->assertSee('value="pastor" x-model="selectedRoles" checked', false);
    }

    public function test_people_index_role_filter_accepts_legacy_scalar_saved_view(): void
    {
        $pastor = Person::create(['first_name' => 'Saved', 'last_name' => 'Pastor']);
        $pastor->ministryProfile()->create(['primary_role' => 'pastor']);
        $teacher = Person::create(['first_name' => 'Saved', 'last_name' => 'Teacher']);
        $teacher->ministryProfile()->create(['primary_role' => 'teacher']);
        $user = User::factory()->create();
        $user->syncSegmentScopes([SegmentScope::MINISTRY]);
        $view = SavedView::create([
            'user_id' => $user->id,
            'resource' => 'people',
            'name' => 'Legacy pastor view',
            'visibility' => 'private',
            'filters' => ['ministry_role' => 'pastor'],
        ]);

        $this->actingAs($user)->get(route('people.index', ['view' => $view->id]))
            ->assertOk()
            ->assertViewHas('currentView', fn (SavedView $current) => $current->is($view))
            ->assertViewHas('filters', fn (array $filters) => $filters['ministry_role'] === ['pastor'])
            ->assertSee('Saved Pastor')
            ->assertDontSee('Saved Teacher')
            ->assertSee('value="pastor" x-model="selectedRoles" checked', false);
    }

    public function test_people_index_event_filter_matches_attendees_for_any_selected_event(): void
    {
        $olderEvent = Event::create(['name' => 'Older Conference', 'type' => 'conference']);
        $olderYear = EventYear::create([
            'event_id' => $olderEvent->id,
            'year' => 2025,
            'name' => 'Older Conference 2025',
            'starts_at' => '2025-09-01',
            'status' => 'completed',
        ]);
        $newerEvent = Event::create(['name' => 'Newer Conference', 'type' => 'conference']);
        $newerYear = EventYear::create([
            'event_id' => $newerEvent->id,
            'year' => 2026,
            'name' => 'Newer Conference 2026',
            'starts_at' => '2026-09-01',
            'status' => 'completed',
        ]);

        $olderAttendee = Person::create(['first_name' => 'Older', 'last_name' => 'Attendee']);
        $olderAttendee->eventAttendances()->create(['event_id' => $olderEvent->id, 'event_year_id' => $olderYear->id, 'status' => 'attended']);
        $newerAttendee = Person::create(['first_name' => 'Newer', 'last_name' => 'Attendee']);
        $newerAttendee->eventAttendances()->create(['event_id' => $newerEvent->id, 'event_year_id' => $newerYear->id, 'status' => 'attended']);
        $registered = Person::create(['first_name' => 'Only', 'last_name' => 'Registered']);
        $registered->eventAttendances()->create(['event_id' => $newerEvent->id, 'event_year_id' => $newerYear->id, 'status' => 'registered']);
        $cancelled = Person::create(['first_name' => 'Later', 'last_name' => 'Cancelled']);
        $cancelled->eventAttendances()->create(['event_id' => $olderEvent->id, 'event_year_id' => $olderYear->id, 'status' => 'cancelled']);

        $this->actingAs(User::factory()->create())
            ->get(route('people.index', ['event_year_ids' => [$olderYear->id, $newerYear->id]]))
            ->assertOk()
            ->assertSee('Older Attendee')
            ->assertSee('Newer Attendee')
            ->assertDontSee('Only Registered')
            ->assertDontSee('Later Cancelled')
            ->assertSee('Event: Newer Conference 2026 +1')
            ->assertSee('Event: Newer Conference 2026, Older Conference 2025')
            ->assertSeeInOrder(['Newer Conference 2026', 'Older Conference 2025'])
            ->assertSee('name="event_year_ids[]" value="'.$newerYear->id.'"', false)
            ->assertDontSee('<select name="event_year_ids', false);
    }

    public function test_people_index_campaign_filter_matches_active_members_of_any_selected_campaign(): void
    {
        $firstCampaign = Campaign::create(['name' => 'First Campaign', 'slug' => 'first-campaign', 'status' => 'active']);
        $secondCampaign = Campaign::create(['name' => 'Second Campaign', 'slug' => 'second-campaign', 'status' => 'active']);
        $firstMember = Person::create(['first_name' => 'First', 'last_name' => 'Member']);
        $firstCampaign->members()->create(['person_id' => $firstMember->id]);
        $secondMember = Person::create(['first_name' => 'Second', 'last_name' => 'Member']);
        $secondCampaign->members()->create(['person_id' => $secondMember->id]);
        $inactiveMember = Person::create(['first_name' => 'Inactive', 'last_name' => 'Member']);
        $firstCampaign->members()->create(['person_id' => $inactiveMember->id, 'inactive_at' => now()]);

        $this->actingAs(User::factory()->create())
            ->get(route('people.index', ['campaign_ids' => [$firstCampaign->id, $secondCampaign->id]]))
            ->assertOk()
            ->assertSee('First Member')
            ->assertSee('Second Member')
            ->assertDontSee('Inactive Member')
            ->assertSee('Campaign: First Campaign +1')
            ->assertSee('Campaign: First Campaign, Second Campaign')
            ->assertSee('name="campaign_ids[]" value="'.$firstCampaign->id.'"', false)
            ->assertDontSee('<select name="campaign_ids', false);
    }

    public function test_people_index_combines_event_and_campaign_filters(): void
    {
        $event = Event::create(['name' => 'Combined Event', 'type' => 'conference']);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'name' => 'Combined Event 2026', 'status' => 'completed']);
        $campaign = Campaign::create(['name' => 'Combined Campaign', 'slug' => 'combined-campaign', 'status' => 'active']);

        $both = Person::create(['first_name' => 'Matches', 'last_name' => 'Both']);
        $both->eventAttendances()->create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'status' => 'attended']);
        $campaign->members()->create(['person_id' => $both->id]);
        $eventOnly = Person::create(['first_name' => 'Matches', 'last_name' => 'Event Only']);
        $eventOnly->eventAttendances()->create(['event_id' => $event->id, 'event_year_id' => $eventYear->id, 'status' => 'attended']);
        $campaignOnly = Person::create(['first_name' => 'Matches', 'last_name' => 'Campaign Only']);
        $campaign->members()->create(['person_id' => $campaignOnly->id]);

        $this->actingAs(User::factory()->create())
            ->get(route('people.index', ['event_year_ids' => [$eventYear->id], 'campaign_ids' => [$campaign->id]]))
            ->assertOk()
            ->assertSee('Matches Both')
            ->assertDontSee('Matches Event Only')
            ->assertDontSee('Matches Campaign Only');
    }

    public function test_people_index_sorts_by_age_gender_and_church(): void
    {
        $zebraChurch = Church::create(['name' => 'Zebra Baptist Church']);
        $alphaChurch = Church::create(['name' => 'Alpha Baptist Church']);

        Person::create([
            'first_name' => 'Zane',
            'last_name' => 'Churchsort',
            'home_church_id' => $zebraChurch->id,
        ]);
        Person::create([
            'first_name' => 'Annie',
            'last_name' => 'Churchsort',
            'home_church_id' => $alphaChurch->id,
        ]);
        Person::create([
            'first_name' => 'Morgan',
            'last_name' => 'Gendersort',
            'gender' => 'Male',
        ]);
        Person::create([
            'first_name' => 'Fiona',
            'last_name' => 'Gendersort',
            'gender' => 'Female',
        ]);
        Person::create([
            'first_name' => 'Younger',
            'last_name' => 'Agesort',
            'birthday' => Carbon::parse('2015-01-01'),
        ]);
        Person::create([
            'first_name' => 'Older',
            'last_name' => 'Agesort',
            'birthday' => Carbon::parse('2010-01-01'),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('people.index', ['sort' => 'home_church', 'direction' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder(['Annie Churchsort', 'Zane Churchsort']);

        $this->actingAs($user)
            ->get(route('people.index', ['sort' => 'gender', 'direction' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder(['Fiona Gendersort', 'Morgan Gendersort']);

        $this->actingAs($user)
            ->get(route('people.index', ['sort' => 'age', 'direction' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder(['Younger Agesort', 'Older Agesort']);
    }

    public function test_people_bulk_emails_uses_filtered_query_with_exclusions(): void
    {
        $included = Person::create([
            'first_name' => 'Filtered',
            'last_name' => 'Included',
            'email' => 'included@example.com',
            'profile_selection' => 'none',
        ]);
        $excluded = Person::create([
            'first_name' => 'Filtered',
            'last_name' => 'Excluded',
            'email' => 'excluded@example.com',
            'profile_selection' => 'none',
        ]);
        Person::create([
            'first_name' => 'Filtered',
            'last_name' => 'NoEmail',
            'email' => null,
            'profile_selection' => 'none',
        ]);
        Person::create([
            'first_name' => 'Other',
            'last_name' => 'Person',
            'email' => 'other@example.com',
            'profile_selection' => 'none',
        ]);

        $this->actingAs(User::factory()->withPermissions(PermissionCatalog::DATA_EXPORT)->create())
            ->getJson(route('people.bulk-emails', [
                'search' => 'Filtered',
                'exclude_ids' => [$excluded->id],
            ]))
            ->assertOk()
            ->assertJson([
                'count' => 1,
                'emails' => [$included->email],
            ]);
    }

    public function test_person_screens_read_profile_values_before_legacy_columns(): void
    {
        $person = Person::create([
            'first_name' => 'Profile',
            'last_name' => 'Only',
            'profile_selection' => 'none',
            'interest_level' => null,
            'hs_grad_year' => null,
            'origin' => null,
            'majors_of_interest' => null,
        ]);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'hs_grad_year' => 2029,
            'origin' => 'website',
            'majors_of_interest' => ['Missions'],
        ]);

        $user = $this->peopleEditor();

        $this->actingAs($user)
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('Engaged')
            ->assertSee('2029')
            ->assertSee('Website')
            ->assertSee('Missions');

        $this->actingAs($user)
            ->get(route('people.edit', $person))
            ->assertOk()
            ->assertDontSee('recruited_church_id', false)
            ->assertDontSee('Recruited Church')
            ->assertDontSee('No interest level')
            ->assertSee('value="2029"', false)
            ->assertSee('<option value="Engaged" selected>Engaged</option>', false)
            ->assertSee('<option value="website" selected>Website</option>', false)
            ->assertSee('value="Missions" class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500" checked', false);
    }

    public function test_interest_card_import_dual_writes_recruiting_profile(): void
    {
        Person::create([
            'first_name' => 'Jane',
            'last_name' => 'Prospect',
            'email' => 'jane@example.com',
            'mobile_phone' => '555-111-2222',
            'home_phone' => '555-333-4444',
            'preferred_phone_type' => 'mobile',
        ]);
        $csv = UploadedFile::fake()->createWithContent('interest-cards.csv', implode("\n", [
            'First Name,Last Name,Email,Phone,Gender,Date of Birth,HS Grad Year,City,State,Zip,Church Name / City / State,Pastor Name,Tour Group,Majors of Interest,Interest Form Photo Link,Submitted By',
            'Jane,Prospect,jane@example.com,555-111-0000,female,2008-01-01,2027,Knoxville,TN,37920,Test Baptist / Knoxville / TN,Pastor Smith,Mens,Missions,,Worker',
        ]));

        $admin = $this->systemAdmin();

        $this->actingAs($admin)
            ->post(route('import.preview'), ['tab' => 'interest-cards', 'csv_file' => $csv])
            ->assertRedirect(route('import.interest-cards.index'));

        $this->actingAs($admin)
            ->post(route('import.process'), ['tab' => 'interest-cards'])
            ->assertRedirect(route('import.interest-cards.index'));

        $person = Person::where('email', 'jane@example.com')->firstOrFail();

        $this->assertSame('5551110000', $person->mobile_phone);
        $this->assertSame('5553334444', $person->home_phone);
        $this->assertSame('5551110000', $person->phone);
        $this->assertDatabaseHas('recruiting_profiles', [
            'person_id' => $person->id,
            'engagement_stage' => 'aware',
            'hs_grad_year' => 2027,
            'origin' => 'mens_tour',
            'recruiter_id' => null,
        ]);
    }

    protected function systemAdmin(): User
    {
        Role::findOrCreate('system_admin');

        $user = User::factory()->create();
        $user->assignRole('system_admin');

        return $user;
    }

    protected function recruitingUser(array $attributes = []): User
    {
        Role::findOrCreate('recruiter');

        $user = User::factory()->create($attributes);
        $user->assignRole('recruiter');

        return $user;
    }
}
