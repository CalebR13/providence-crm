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

    public function test_recruit_intake_updates_blank_fields_when_existing_person_is_selected(): void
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

        $this->assertSame('Existing', $person->first_name);
        $this->assertSame('Recruit', $person->last_name);
        $this->assertSame('existing@example.com', $person->email);
        $this->assertSame('5035553434', $person->phone);
        $this->assertSame($church->id, $person->home_church_id);
        $this->assertSame('engaged', $person->recruitingProfile->engagement_stage);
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
            ->assertDontSee('Strong duplicate signals');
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
        Role::findOrCreate('recruiting');

        $user = User::factory()->create($attributes);
        $user->assignRole('recruiting');

        return $user;
    }
}
