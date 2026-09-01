<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\RecruitingProfile;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RecruitIntakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_recruit_intake_create_page_renders(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.intake.create'))
            ->assertOk()
            ->assertSee('New recruit')
            ->assertSee('<template x-teleport="body">', false)
            ->assertSee('<select id="recruit-intake-form-church_address_state"', false);
    }

    public function test_recruit_intake_creates_person_recruiting_profile_and_profile_interest_tags(): void
    {
        $recruiter = $this->recruitingUser(['name' => 'Ruth Recruiter']);
        $church = Church::create(['name' => 'Grace Baptist Church', 'pastor' => 'Pastor Grace']);

        $response = $this->actingAs($recruiter)->post(route('recruiting.intake.store'), [
            'first_name' => 'Hannah',
            'last_name' => 'Prospect',
            'gender' => 'female',
            'birthday' => '2010-04-12',
            'email' => 'hannah@example.com',
            'phone' => '503-555-1212',
            'home_church_id' => $church->id,
            'hs_grad_year' => 2028,
            'interest_level' => 'Aware',
            'origin' => 'mens_tour',
            'recruiter_id' => $recruiter->id,
            'majors_of_interest' => ['Missions', 'Graphic Design'],
            'visit_interest' => '1',
            'application_interest' => '1',
            'notes' => 'Met at the tour table.',
            'after_submit' => 'show',
        ]);

        $person = Person::query()->where('email', 'hannah@example.com')->firstOrFail();

        $response->assertRedirect(route('people.show', $person));
        $this->assertSame('5035551212', $person->phone);
        $this->assertSame($church->id, $person->home_church_id);
        $this->assertSame('Ruth Recruiter', $person->submitted_by);

        $profile = $person->recruitingProfile()->firstOrFail();
        $this->assertSame('aware', $profile->engagement_stage);
        $this->assertSame(2028, $profile->hs_grad_year);
        $this->assertSame(['Missions', 'Graphic Design'], $profile->majors_of_interest);
        $this->assertSame('mens_tour', $profile->origin);
        $this->assertSame($church->id, $profile->recruited_church_id);
        $this->assertSame($recruiter->id, $profile->recruiter_id);

        $this->assertDatabaseHas('notes', [
            'notable_type' => Person::class,
            'notable_id' => $person->id,
            'body' => 'Met at the tour table.',
        ]);

        $interestTags = Tag::query()->forScope(Tag::SCOPE_RECRUITING)->whereIn('slug', [
            'recruiting-interested-in-visiting-campus',
            'recruiting-interested-in-applying-to-providence',
        ])->pluck('id');

        $this->assertCount(2, $interestTags);

        foreach ($interestTags as $tagId) {
            $this->assertDatabaseHas('taggables', [
                'tag_id' => $tagId,
                'taggable_type' => RecruitingProfile::class,
                'taggable_id' => $profile->id,
                'source' => 'recruit_intake',
            ]);
        }
    }

    public function test_assignable_recruiters_require_recruiter_role(): void
    {
        Role::findOrCreate('recruiter');
        Role::findOrCreate('recruiting');
        Role::findOrCreate('system_admin');

        $recruiter = User::factory()->create(['name' => 'Role Recruiter']);
        $recruiter->assignRole('recruiter');

        $recruitingScopeOnly = User::factory()->create(['name' => 'Scope Only']);

        $legacyRecruitingRoleOnly = User::factory()->create(['name' => 'Legacy Recruiting']);
        $legacyRecruitingRoleOnly->assignRole('recruiting');

        $systemAdminOnly = User::factory()->create(['name' => 'Admin Only']);
        $systemAdminOnly->assignRole('system_admin');

        $disabledRecruiter = User::factory()->create(['name' => 'Disabled Recruiter', 'disabled_at' => now()]);
        $disabledRecruiter->assignRole('recruiter');

        $this->assertSame([$recruiter->id], User::query()->assignableRecruiters()->pluck('id')->all());
    }

    public function test_recruit_intake_updates_selected_existing_person_from_submitted_fields(): void
    {
        $user = User::factory()->create();
        $church = Church::create(['name' => 'Calvary Baptist Church']);
        $person = Person::create([
            'first_name' => 'Existing',
            'last_name' => 'Recruit',
            'email' => 'existing@example.com',
        ]);

        $this->actingAs($user)->post(route('recruiting.intake.store'), [
            'existing_person_id' => $person->id,
            'first_name' => 'Changed',
            'last_name' => 'Name',
            'email' => 'new@example.com',
            'phone' => '503-555-3434',
            'home_church_id' => $church->id,
            'hs_grad_year' => 2027,
            'interest_level' => 'Engaged',
            'after_submit' => 'show',
        ])->assertRedirect(route('people.show', $person));

        $person->refresh();

        $this->assertSame('Changed', $person->first_name);
        $this->assertSame('Name', $person->last_name);
        $this->assertSame('new@example.com', $person->email);
        $this->assertSame('5035553434', $person->phone);
        $this->assertSame($church->id, $person->home_church_id);
        $this->assertSame('engaged', $person->recruitingProfile->engagement_stage);
    }

    public function test_recruit_intake_updates_existing_recruiting_profile_without_creating_another(): void
    {
        $user = User::factory()->create();
        $recruiter = $this->recruitingUser(['name' => 'Assigned Recruiter']);
        $person = Person::create([
            'first_name' => 'Profile',
            'last_name' => 'Recruit',
        ]);
        $profile = $person->recruitingProfile()->create([
            'engagement_stage' => 'aware',
            'hs_grad_year' => 2026,
            'origin' => 'mens_tour',
            'majors_of_interest' => ['Missions'],
        ]);

        $this->actingAs($user)->post(route('recruiting.intake.store'), [
            'existing_person_id' => $person->id,
            'first_name' => 'Profile',
            'last_name' => 'Recruit',
            'hs_grad_year' => 2028,
            'interest_level' => 'Engaged',
            'origin' => 'website',
            'recruiter_id' => $recruiter->id,
            'majors_of_interest' => ['Graphic Design'],
            'after_submit' => 'show',
        ])->assertRedirect(route('people.show', $person));

        $this->assertSame(1, $person->recruitingProfile()->count());

        $profile->refresh();

        $this->assertSame('engaged', $profile->engagement_stage);
        $this->assertSame(2028, $profile->hs_grad_year);
        $this->assertSame('website', $profile->origin);
        $this->assertSame($recruiter->id, $profile->recruiter_id);
        $this->assertSame(['Graphic Design'], $profile->majors_of_interest);
    }

    public function test_save_and_add_another_carries_selected_church_forward(): void
    {
        $user = User::factory()->create();
        $church = Church::create(['name' => 'Northwest Bible Baptist Church']);

        $this->actingAs($user)->post(route('recruiting.intake.store'), [
            'first_name' => 'Next',
            'last_name' => 'Recruit',
            'home_church_id' => $church->id,
            'interest_level' => 'Aware',
            'after_submit' => 'another',
        ])->assertRedirect(route('recruiting.intake.create'));

        $this->assertSame($church->id, session()->getOldInput('home_church_id'));
        $this->assertTrue(session('recruit_intake_continue'));
    }

    public function test_new_church_requires_name_city_and_state(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('recruiting.intake.store'), [
            'first_name' => 'Missing',
            'last_name' => 'Churchfields',
            'church_pastor' => 'Pastor Draft',
            'interest_level' => 'Aware',
            'after_submit' => 'show',
        ])->assertSessionHasErrors([
            'church_name',
            'church_address_city',
            'church_address_state',
        ]);
    }

    public function test_new_church_is_blocked_when_same_name_city_and_state_exists(): void
    {
        $user = User::factory()->create();

        Church::create([
            'name' => 'Grace Baptist Church',
            'address_city' => 'Portland',
            'address_state' => 'OR',
        ]);

        $this->actingAs($user)->post(route('recruiting.intake.store'), [
            'first_name' => 'Duplicate',
            'last_name' => 'Church',
            'church_name' => ' grace baptist  church ',
            'church_address_city' => 'portland',
            'church_address_state' => 'OR',
            'interest_level' => 'Aware',
            'after_submit' => 'show',
        ])->assertSessionHasErrors('church_name');

        $this->assertSame(1, Church::query()->count());
    }

    public function test_new_church_with_name_city_and_state_is_created(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('recruiting.intake.store'), [
            'first_name' => 'New',
            'last_name' => 'Church',
            'church_name' => 'Harvest Baptist Church',
            'church_address_city' => 'Salem',
            'church_address_state' => 'OR',
            'interest_level' => 'Aware',
            'after_submit' => 'show',
        ])->assertRedirect();

        $this->assertDatabaseHas('churches', [
            'name' => 'Harvest Baptist Church',
            'address_city' => 'Salem',
            'address_state' => 'OR',
        ]);
    }

    public function test_new_church_can_assign_an_existing_unassigned_senior_pastor(): void
    {
        $user = User::factory()->create();
        $pastor = Person::create([
            'first_name' => 'Known',
            'last_name' => 'Pastor',
        ]);

        $this->actingAs($user)->post(route('recruiting.intake.store'), [
            'first_name' => 'New',
            'last_name' => 'Recruit',
            'church_name' => 'Harvest Baptist Church',
            'church_senior_pastor_id' => $pastor->id,
            'church_address_city' => 'Salem',
            'church_address_state' => 'OR',
            'interest_level' => 'Aware',
            'after_submit' => 'show',
        ])->assertRedirect();

        $church = Church::query()->where('name', 'Harvest Baptist Church')->firstOrFail();

        $this->assertDatabaseHas('people', [
            'id' => $pastor->id,
            'home_church_id' => $church->id,
        ]);
        $this->assertDatabaseHas('churches', [
            'id' => $church->id,
            'senior_pastor_id' => $pastor->id,
        ]);
    }

    public function test_exact_name_duplicate_candidate_is_a_possible_match(): void
    {
        $user = User::factory()->create();

        Person::create([
            'first_name' => 'Delaney',
            'last_name' => 'Szwarga',
        ]);

        $this->actingAs($user)->get(route('recruiting.intake.duplicate-candidates', [
            'first_name' => 'Delaney',
            'last_name' => 'Szwarga',
        ]))
            ->assertOk()
            ->assertSee('Possible matches')
            ->assertSee('Exact first and last name')
            ->assertDontSee('Related records');
    }

    public function test_duplicate_candidate_with_recruiting_profile_renders_prefill_payload(): void
    {
        $user = User::factory()->create();
        $person = Person::create([
            'first_name' => 'Payload',
            'last_name' => 'Recruit',
            'email' => 'payload@example.com',
            'address_city' => 'Salem',
            'address_state' => 'OR',
        ]);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'hs_grad_year' => 2028,
            'origin' => 'website',
            'majors_of_interest' => ['Graphic Design'],
        ]);

        $this->actingAs($user)->get(route('recruiting.intake.duplicate-candidates', [
            'first_name' => 'Payload',
            'last_name' => 'Recruit',
        ]))
            ->assertOk()
            ->assertSee('payload@example.com')
            ->assertSee('has_recruiting_profile');
    }

    public function test_phone_only_duplicate_candidate_is_related_not_strong(): void
    {
        $user = User::factory()->create();
        Person::create([
            'first_name' => 'Sibling',
            'last_name' => 'Sharedphone',
            'phone' => '503-555-7777',
        ]);

        $this->actingAs($user)->get(route('recruiting.intake.duplicate-candidates', [
            'first_name' => 'Different',
            'last_name' => 'Student',
            'phone' => '503-555-7777',
        ]))
            ->assertOk()
            ->assertSee('Related records')
            ->assertSee('Same phone, different name')
            ->assertDontSee('Best matches')
            ->assertDontSee('Possible matches');
    }

    public function test_recruit_intake_normalizes_existing_interest_tag_slug_to_recruiting_scope(): void
    {
        $user = User::factory()->create();
        $tag = Tag::create([
            'name' => 'Interested in visiting campus',
            'slug' => 'recruiting-interested-in-visiting-campus',
            'type' => Tag::SCOPE_PERSON,
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $this->actingAs($user)->post(route('recruiting.intake.store'), [
            'first_name' => 'Scope',
            'last_name' => 'Recruit',
            'interest_level' => 'Aware',
            'visit_interest' => '1',
            'after_submit' => 'show',
        ])->assertRedirect();

        $profile = Person::query()->where('first_name', 'Scope')->firstOrFail()->recruitingProfile()->firstOrFail();

        $this->assertSame(Tag::SCOPE_RECRUITING, $tag->fresh()->type);
        $this->assertTrue($profile->tags()->whereKey($tag->id)->exists());
    }

    protected function recruitingUser(array $attributes = []): User
    {
        Role::findOrCreate('recruiter');

        $user = User::factory()->create($attributes);
        $user->assignRole('recruiter');

        return $user;
    }
}
