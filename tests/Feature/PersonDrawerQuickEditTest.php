<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\RecruitingProfile;
use App\Models\Tag;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PersonDrawerQuickEditTest extends TestCase
{
    use RefreshDatabase;

    private function peopleEditor(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create();
    }

    public function test_person_drawer_uses_inline_field_edits_instead_of_full_edit_button(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Inline',
            'last_name' => 'Editor',
            'profile_selection' => 'none',
            'email' => 'inline@example.com',
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee(route('people.drawer.fields.edit', [$person, 'email']), false)
            ->assertSee(route('people.drawer.church.modal.edit', $person), false)
            ->assertDontSee(route('people.drawer.edit', $person), false);
    }

    public function test_person_drawer_places_phone_type_after_number_and_omits_unclassified_label(): void
    {
        $user = $this->peopleEditor();
        $typedPerson = Person::create([
            'first_name' => 'Typed',
            'last_name' => 'Phone',
            'mobile_phone' => '5035551212',
        ]);
        $untypedPerson = Person::create([
            'first_name' => 'Untyped',
            'last_name' => 'Phone',
            'phone' => '3605551212',
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer', $typedPerson))
            ->assertOk()
            ->assertSeeInOrder(['503-555-1212', 'Cell'])
            ->assertDontSee('Cell:');

        $this->actingAs($user)
            ->get(route('people.drawer', $untypedPerson))
            ->assertOk()
            ->assertSee('360-555-1212')
            ->assertDontSee('Unclassified');
    }

    public function test_person_drawer_surfaces_active_tags_in_header(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Tagged',
            'last_name' => 'Header',
        ]);
        $tag = Tag::create([
            'name' => 'Ministry Mailout',
            'slug' => 'ministry-mailout',
            'type' => 'person',
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $person->tags()->attach($tag);

        $this->actingAs($user)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee('Ministry Mailout')
            ->assertDontSee('Additional Tags');
    }

    public function test_person_drawer_tag_field_update_syncs_tags_inline(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Tagged',
            'last_name' => 'Editor',
        ]);
        $oldTag = Tag::create([
            'name' => 'Old Tag',
            'slug' => 'old-tag',
            'type' => 'person',
            'status' => Tag::STATUS_ACTIVE,
        ]);
        $newTag = Tag::create([
            'name' => 'New Tag',
            'slug' => 'new-tag',
            'type' => 'person',
            'status' => Tag::STATUS_ACTIVE,
        ]);
        $person->tags()->attach($oldTag);

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'tags']), [
                'tag_ids' => [$newTag->id],
            ])
            ->assertOk()
            ->assertSee('New Tag')
            ->assertDontSee('Old Tag');

        $this->assertTrue($person->fresh()->tags->contains($newTag));
        $this->assertFalse($person->fresh()->tags->contains($oldTag));
    }

    public function test_person_drawer_recruiting_tag_field_updates_recruiting_profile_tags(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Recruiting',
            'last_name' => 'Tagged',
        ]);
        $profile = $person->recruitingProfile()->create([
            'engagement_stage' => 'aware',
        ]);
        $recruitingTag = Tag::create([
            'name' => 'Needs Call',
            'slug' => 'needs-call',
            'type' => Tag::SCOPE_RECRUITING,
            'status' => Tag::STATUS_ACTIVE,
        ]);
        $personTag = Tag::create([
            'name' => 'Person Only',
            'slug' => 'person-only',
            'type' => Tag::SCOPE_PERSON,
            'status' => Tag::STATUS_ACTIVE,
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer.fields.edit', [$person, 'recruiting_tags']))
            ->assertOk()
            ->assertSee('Needs Call')
            ->assertDontSee('Person Only');

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'recruiting_tags']), [
                'tag_ids' => [$recruitingTag->id],
            ])
            ->assertOk()
            ->assertSee('Needs Call');

        $this->assertDatabaseHas('taggables', [
            'tag_id' => $recruitingTag->id,
            'taggable_type' => RecruitingProfile::class,
            'taggable_id' => $profile->id,
        ]);
        $this->assertDatabaseMissing('taggables', [
            'tag_id' => $personTag->id,
            'taggable_type' => RecruitingProfile::class,
            'taggable_id' => $profile->id,
        ]);
    }

    public function test_person_drawer_recruiting_stage_update_changes_active_profile_inline(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Stage',
            'last_name' => 'Editor',
        ]);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'aware',
        ]);

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'recruiting_stage']), [
                'engagement_stage' => 'engaged',
            ])
            ->assertOk()
            ->assertSee('Engaged')
            ->assertDontSee('quick-recruiting-stage');

        $this->assertSame('engaged', $person->fresh()->recruitingProfile->engagement_stage);
    }

    public function test_person_drawer_recruiting_stage_cannot_be_cleared(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Stage',
            'last_name' => 'Required',
        ]);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'aware',
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer.fields.edit', [$person, 'recruiting_stage']))
            ->assertOk()
            ->assertDontSee('No stage');

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'recruiting_stage']), [
                'engagement_stage' => '',
            ])
            ->assertStatus(422);

        $this->assertSame('aware', $person->fresh()->recruitingProfile->engagement_stage);
    }

    public function test_person_drawer_recruiter_update_changes_active_profile_inline(): void
    {
        Role::findOrCreate('recruiter');

        $user = $this->peopleEditor();
        $recruiter = User::factory()->create(['name' => 'Recruiting User']);
        $recruiter->assignRole('recruiter');
        $person = Person::create([
            'first_name' => 'Recruiter',
            'last_name' => 'Editor',
        ]);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'aware',
        ]);

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'recruiter']), [
                'recruiter_id' => $recruiter->id,
            ])
            ->assertOk()
            ->assertSee('Recruiting User')
            ->assertDontSee('quick-recruiter');

        $this->assertSame($recruiter->id, $person->fresh()->recruitingProfile->recruiter_id);
    }

    public function test_person_drawer_recruiting_fields_require_active_profile(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Inactive',
            'last_name' => 'Recruiting',
        ]);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'aware',
            'inactive_at' => now(),
        ]);
        $person->academicProfile()->create([
            'student_status' => 'current_student',
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer.fields.edit', [$person, 'recruiting_stage']))
            ->assertNotFound();

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'recruiting_stage']), [
                'engagement_stage' => 'engaged',
            ])
            ->assertNotFound();
    }

    public function test_person_drawer_recruiting_pill_does_not_repeat_recruiting(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Pill',
            'last_name' => 'Text',
        ]);
        $person->recruitingProfile()->create([
            'hs_grad_year' => 2030,
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer', $person))
            ->assertOk()
            ->assertSee("Recruiting: Aware / '30 Grad")
            ->assertDontSee('Recruiting: Recruiting');
    }

    public function test_person_drawer_field_edit_returns_compact_editor(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Inline',
            'last_name' => 'Editor',
            'profile_selection' => 'none',
            'email' => 'old@example.com',
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer.fields.edit', [$person, 'email']))
            ->assertOk()
            ->assertSee('quick-email')
            ->assertSee('old@example.com')
            ->assertSee(route('people.drawer.fields.update', [$person, 'email']), false);
    }

    public function test_person_drawer_field_update_updates_only_requested_field(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Inline',
            'last_name' => 'Editor',
            'profile_selection' => 'none',
            'email' => 'old@example.com',
            'phone' => '5035551212',
        ]);

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'email']), [
                'email' => 'new@example.com',
            ])
            ->assertOk()
            ->assertSee('new@example.com')
            ->assertDontSee('quick-email');

        $person->refresh();

        $this->assertSame('new@example.com', $person->email);
        $this->assertSame('5035551212', $person->phone);
    }

    public function test_person_drawer_church_field_update_changes_primary_church_inline(): void
    {
        $user = $this->peopleEditor();
        $oldChurch = Church::create(['name' => 'Old Baptist Church']);
        $newChurch = Church::create([
            'name' => 'New Baptist Church',
            'address_city' => 'Salem',
            'address_state' => 'OR',
        ]);
        $person = Person::create([
            'first_name' => 'Inline',
            'last_name' => 'Church',
            'home_church_id' => $oldChurch->id,
        ]);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'church']), [
                'home_church_id' => $newChurch->id,
            ])
            ->assertOk()
            ->assertSee('New Baptist Church')
            ->assertSee('Salem, OR')
            ->assertDontSee('Old Baptist Church');

        $person->refresh();

        $this->assertSame($newChurch->id, $person->home_church_id);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $newChurch->id,
            'is_primary' => true,
            'is_current' => true,
        ]);
    }

    public function test_person_drawer_church_edit_opens_modal_and_updates_card_oob(): void
    {
        $user = $this->peopleEditor();
        $oldChurch = Church::create(['name' => 'Drawer Old Church']);
        $newChurch = Church::create([
            'name' => 'Drawer New Church',
            'address_city' => 'Salem',
            'address_state' => 'OR',
        ]);
        $person = Person::create([
            'first_name' => 'Drawer',
            'last_name' => 'Church',
            'profile_selection' => 'none',
            'home_church_id' => $oldChurch->id,
        ]);

        $this->actingAs($user)
            ->get(route('people.drawer.church.modal.edit', $person))
            ->assertOk()
            ->assertSee('Change Church')
            ->assertSee(route('people.drawer.fields.update', [$person, 'church']), false);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->patch(route('people.drawer.fields.update', [$person, 'church']), [
                'home_church_id' => $newChurch->id,
            ])
            ->assertOk()
            ->assertSee('hx-swap-oob', false)
            ->assertSee('person-field-church', false)
            ->assertSee('Drawer New Church');

        $this->assertSame($newChurch->id, $person->refresh()->home_church_id);
    }

    public function test_person_drawer_field_validation_stays_inline(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Inline',
            'last_name' => 'Editor',
            'profile_selection' => 'none',
            'email' => 'old@example.com',
        ]);

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'email']), [
                'email' => 'not-an-email',
            ])
            ->assertStatus(422)
            ->assertSee('quick-email')
            ->assertSee('The email field must be a valid email address.');

        $this->assertSame('old@example.com', $person->refresh()->email);
    }
}
