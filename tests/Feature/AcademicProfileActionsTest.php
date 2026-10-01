<?php

namespace Tests\Feature;

use App\Models\AcademicProfile;
use App\Models\Person;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicProfileActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_academic_profile_can_be_deactivated_with_reason_and_note(): void
    {
        $person = Person::create(['first_name' => 'Accepted', 'last_name' => 'Applicant']);
        $person->academicProfile()->create(['student_status' => 'application_submitted']);
        $person->syncRoles($person->derivedRoles());

        $this->assertContains('Onboarding', $person->refresh()->roles);

        $this->actingAs(User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create())
            ->post(route('people.drawer.academic.deactivate', $person), [
                'inactive_reason' => 'chose_other_college',
                'note' => 'Accepted, then chose another college.',
            ])
            ->assertRedirect(route('people.show', $person))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Academic profile deactivated.');

        $profile = $person->academicProfile()->firstOrFail();

        $this->assertNotNull($profile->inactive_at);
        $this->assertSame('chose_other_college', $profile->inactive_reason);
        $this->assertNotContains('Onboarding', $person->refresh()->roles);
        $this->assertDatabaseHas('notes', [
            'notable_type' => Person::class,
            'notable_id' => $person->id,
            'body' => 'Accepted, then chose another college.',
        ]);
        $this->assertDatabaseHas('person_change_events', [
            'person_id' => $person->id,
            'event_type' => 'academic_profile_deactivated',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('segments.academic.index'))
            ->assertOk()
            ->assertDontSee('Accepted Applicant');

        $this->actingAs(User::factory()->create())
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('Academic Profile')
            ->assertSee('Inactive')
            ->assertSee(AcademicProfile::INACTIVE_REASONS['chose_other_college'])
            ->assertSee('No active recruiting or academic profile');
    }

    public function test_application_submitted_displays_as_onboarding(): void
    {
        $person = Person::create(['first_name' => 'Onboarding', 'last_name' => 'Student']);
        $person->academicProfile()->create(['student_status' => 'application_submitted']);

        $this->actingAs(User::factory()->create())
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('Academic: Onboarding')
            ->assertSee('Onboarding')
            ->assertDontSee('Application Submitted');

        $this->actingAs(User::factory()->create())
            ->get(route('segments.academic.index'))
            ->assertOk()
            ->assertSee('Onboarding Student')
            ->assertSee('Onboarding')
            ->assertDontSee('Application Submitted');
    }

    public function test_profile_sync_retains_an_active_academic_profile_as_inactive(): void
    {
        $person = Person::create(['first_name' => 'Historical', 'last_name' => 'Student']);
        $profile = $person->academicProfile()->create(['student_status' => 'current_student']);

        $person->syncProfileData(['profile_selection' => 'none']);

        $retained = $person->academicProfile()->firstOrFail();
        $this->assertTrue($retained->is($profile));
        $this->assertNotNull($retained->inactive_at);
        $this->assertSame('other', $retained->inactive_reason);
    }

    public function test_quick_selection_to_recruiting_retains_an_active_academic_profile_as_inactive(): void
    {
        $person = Person::create(['first_name' => 'Quick', 'last_name' => 'Recruiting']);
        $profile = $person->academicProfile()->create(['student_status' => 'current_student']);

        $this->actingAs(User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create())
            ->patch(route('people.profile.fields.update', [$person, 'profile_selection']), [
                'profile_selection' => 'recruiting',
            ])
            ->assertOk();

        $retained = $person->academicProfile()->firstOrFail();
        $this->assertTrue($retained->is($profile));
        $this->assertNotNull($retained->inactive_at);
        $this->assertSame('other', $retained->inactive_reason);
        $this->assertTrue($person->recruitingProfile()->whereNull('inactive_at')->exists());
    }

    public function test_quick_selection_to_none_retains_an_active_academic_profile_as_inactive(): void
    {
        $person = Person::create(['first_name' => 'Quick', 'last_name' => 'None']);
        $profile = $person->academicProfile()->create(['student_status' => 'current_student']);

        $this->actingAs(User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create())
            ->patch(route('people.profile.fields.update', [$person, 'profile_selection']), [
                'profile_selection' => 'none',
            ])
            ->assertOk();

        $retained = $person->academicProfile()->firstOrFail();
        $this->assertTrue($retained->is($profile));
        $this->assertNotNull($retained->inactive_at);
        $this->assertSame('other', $retained->inactive_reason);
    }
}
