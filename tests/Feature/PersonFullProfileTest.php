<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersonFullProfileTest extends TestCase
{
    use RefreshDatabase;

    private function peopleEditor(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create();
    }

    public function test_full_profile_renders_power_user_sections_and_advanced_fields(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Full',
            'last_name' => 'Profile',
            'email' => null,
            'phone' => '5035551212',
            'mailing_list' => true,
            'unsubscribe' => ['email'],
            'card_photo_url' => 'https://example.com/photo.jpg',
            'submitted_by' => 'Interest Card',
            'nationality' => 'Canadian',
            'visibility' => 'hidden',
            'is_minor' => true,
            'searchable' => false,
            'notes' => 'Legacy note context.',
        ]);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'aware',
            'hs_grad_year' => 2030,
        ]);
        $person->syncRoles($person->derivedRoles());

        $this->actingAs($user)
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('Person Profile')
            ->assertSee('Missing email')
            ->assertSee('Recruiting Profile')
            ->assertSee('Academic Profile')
            ->assertSee('Guest Speaker Profile')
            ->assertSee('Advanced Details')
            ->assertSee('Interest Card')
            ->assertSee('Canadian')
            ->assertSee('Unsubscribed: email')
            ->assertSee('Legacy note context.')
            ->assertSee(route('people.profile.fields.edit', [$person, 'record_flags']), false)
            ->assertSee(route('people.profile.profiles.store', [$person, 'academic']), false);
    }

    public function test_full_profile_inline_updates_advanced_and_identity_fields(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Before',
            'last_name' => 'Flags',
            'visibility' => 'normal',
            'searchable' => true,
        ]);

        $this->actingAs($user)
            ->patch(route('people.profile.fields.update', [$person, 'first_name']), [
                'first_name' => 'After',
            ])
            ->assertOk()
            ->assertSee('After')
            ->assertDontSee('Before');

        $this->actingAs($user)
            ->patch(route('people.profile.fields.update', [$person, 'record_flags']), [
                'mailing_list' => '1',
                'is_minor' => '1',
                'searchable' => '0',
                'visibility' => 'private',
                'unsubscribe_flags' => "Email\nSMS",
            ])
            ->assertOk()
            ->assertSee('Mailing list')
            ->assertSee('Minor')
            ->assertSee('Not searchable')
            ->assertSee('Unsubscribed: email, sms');

        $this->actingAs($user)
            ->patch(route('people.profile.fields.update', [$person, 'source_details']), [
                'card_photo_url' => 'https://example.com/new-photo.jpg',
                'submitted_by' => 'Manual import',
                'nationality' => 'American',
            ])
            ->assertOk()
            ->assertSee('Manual import')
            ->assertSee('American');

        $person->refresh();

        $this->assertSame('After', $person->first_name);
        $this->assertTrue($person->mailing_list);
        $this->assertTrue($person->is_minor);
        $this->assertFalse($person->searchable);
        $this->assertSame('private', $person->visibility);
        $this->assertSame(['email', 'sms'], $person->unsubscribe);
        $this->assertSame('Manual import', $person->submitted_by);
        $this->assertSame('American', $person->nationality);
    }

    public function test_full_profile_can_create_missing_profiles_inline(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Missing',
            'last_name' => 'Profiles',
        ]);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post(route('people.profile.profiles.store', [$person, 'academic']), [
                'student_status' => 'current_student',
            ])
            ->assertOk()
            ->assertSee('Academic Profile')
            ->assertSee('Current Student');

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post(route('people.profile.profiles.store', [$person, 'guest_speaker']))
            ->assertOk()
            ->assertSee('Guest Speaker Profile');

        $this->assertDatabaseHas('academic_profiles', [
            'person_id' => $person->id,
            'student_status' => 'current_student',
        ]);
        $this->assertDatabaseHas('guest_speaker_profiles', [
            'person_id' => $person->id,
        ]);
    }

    public function test_segment_create_context_creates_academic_profile(): void
    {
        $user = $this->peopleEditor();

        $this->actingAs($user)
            ->get(route('people.drawer.create', ['profile' => 'academic']))
            ->assertOk()
            ->assertSee('New Student')
            ->assertSee('profile_context', false);

        $this->actingAs($user)
            ->post(route('people.store'), [
                'first_name' => 'New',
                'last_name' => 'Student',
                'profile_context' => 'academic',
                'profile_selection' => 'application_submitted',
                'pbc_grad_year' => 2030,
                'major_studied' => 'Missions',
            ])
            ->assertRedirect();

        $person = Person::query()->where('first_name', 'New')->where('last_name', 'Student')->firstOrFail();

        $this->assertDatabaseHas('academic_profiles', [
            'person_id' => $person->id,
            'student_status' => 'application_submitted',
            'pbc_grad_year' => 2030,
            'major_studied' => 'Missions',
        ]);
    }

    public function test_segment_create_context_creates_ministry_profile(): void
    {
        $user = $this->peopleEditor();
        $church = Church::create(['name' => 'Segment Church']);

        $this->actingAs($user)
            ->get(route('people.drawer.create', ['profile' => 'ministry']))
            ->assertOk()
            ->assertSee('New Ministry Leader');

        $this->actingAs($user)
            ->post(route('people.store'), [
                'first_name' => 'New',
                'last_name' => 'Pastor',
                'profile_context' => 'ministry',
                'profile_selection' => 'none',
                'ministry_role' => 'pastor',
                'home_church_id' => $church->id,
            ])
            ->assertRedirect();

        $person = Person::query()->where('first_name', 'New')->where('last_name', 'Pastor')->firstOrFail();

        $this->assertDatabaseHas('ministry_profiles', [
            'person_id' => $person->id,
            'primary_role' => 'pastor',
        ]);
        $this->assertSame($church->id, $person->refresh()->home_church_id);
    }

    public function test_segment_create_context_creates_guest_speaker_profile(): void
    {
        $user = $this->peopleEditor();

        $this->actingAs($user)
            ->get(route('people.drawer.create', ['profile' => 'guest_speaker']))
            ->assertOk()
            ->assertSee('New Guest Speaker')
            ->assertSee('Guest Speaker Profile');

        $this->actingAs($user)
            ->post(route('people.store'), [
                'first_name' => 'Guest',
                'last_name' => 'Speaker',
                'profile_context' => 'guest_speaker',
                'profile_selection' => 'none',
                'shirt_size' => 'L',
                'snack_preferences' => 'Trail mix',
                'bio' => 'Conference speaker.',
            ])
            ->assertRedirect();

        $person = Person::query()->where('first_name', 'Guest')->where('last_name', 'Speaker')->firstOrFail();

        $this->assertDatabaseHas('guest_speaker_profiles', [
            'person_id' => $person->id,
            'shirt_size' => 'L',
            'snack_preferences' => 'Trail mix',
            'bio' => 'Conference speaker.',
        ]);
    }

    public function test_full_profile_treats_blank_ministry_role_as_missing_profile(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Blank',
            'last_name' => 'Ministry',
        ]);
        $person->ministryProfile()->create(['primary_role' => null]);

        $this->actingAs($user)
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('No ministry profile yet.')
            ->assertDontSee('Member / no ministry role');

        $this->assertFalse($person->fresh('ministryProfile')->showsMinistryProfile());
    }

    public function test_full_profile_profile_creation_modal_accepts_starting_fields(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Modal',
            'last_name' => 'Recruit',
        ]);

        $this->actingAs($user)
            ->get(route('people.profile.profiles.modal.create', [$person, 'recruiting']))
            ->assertOk()
            ->assertSee('Create Recruiting Profile')
            ->assertSee('HS grad year')
            ->assertSee(route('people.profile.profiles.store', [$person, 'recruiting']), false);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->post(route('people.profile.profiles.store', [$person, 'recruiting']), [
                'engagement_stage' => 'engaged',
                'hs_grad_year' => 2032,
                'origin' => 'referral',
                'majors_of_interest' => ['Pastoral Theology'],
            ])
            ->assertOk()
            ->assertSee('Recruiting Profile')
            ->assertSee('2032')
            ->assertSee('person-drawer-modal', false);

        $this->assertDatabaseHas('recruiting_profiles', [
            'person_id' => $person->id,
            'engagement_stage' => 'engaged',
            'hs_grad_year' => 2032,
            'origin' => 'referral',
        ]);
    }

    public function test_full_profile_inactive_recruiting_profile_can_open_reactivation_modal(): void
    {
        $user = $this->peopleEditor();
        $person = Person::create([
            'first_name' => 'Inactive',
            'last_name' => 'Recruit',
        ]);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'committed',
            'inactive_at' => now(),
            'inactive_reason' => 'no_response',
        ]);

        $this->actingAs($user)
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('Reactivate profile')
            ->assertSee(route('people.profile.recruiting.modal.reactivate', $person), false)
            ->assertSee('Inactive')
            ->assertSee('No response');

        $this->actingAs($user)
            ->get(route('people.profile.recruiting.modal.reactivate', $person))
            ->assertOk()
            ->assertSee('Reactivate Recruiting Profile')
            ->assertSee(route('people.profile.recruiting.reactivate', $person), false)
            ->assertSee('value="committed" selected', false);
    }

    public function test_full_profile_church_change_uses_modal_and_oob_refresh(): void
    {
        $user = $this->peopleEditor();
        $oldChurch = Church::create(['name' => 'Old Church']);
        $newChurch = Church::create(['name' => 'New Church', 'address_city' => 'Salem', 'address_state' => 'OR']);
        $person = Person::create([
            'first_name' => 'Modal',
            'last_name' => 'Church',
            'home_church_id' => $oldChurch->id,
        ]);

        $this->actingAs($user)
            ->get(route('people.profile.church.modal.edit', $person))
            ->assertOk()
            ->assertSee('Change Church')
            ->assertSee('relative mt-2 max-h-72 w-full overflow-y-auto', false)
            ->assertSee(route('people.profile.fields.update', [$person, 'church']), false);

        $this->actingAs($user)
            ->withHeader('HX-Request', 'true')
            ->patch(route('people.profile.fields.update', [$person, 'church']), [
                'home_church_id' => $newChurch->id,
            ])
            ->assertOk()
            ->assertSee('hx-swap-oob', false)
            ->assertSee('person-profile-field-church', false)
            ->assertSee('New Church');

        $this->assertSame($newChurch->id, $person->refresh()->home_church_id);
    }
}
