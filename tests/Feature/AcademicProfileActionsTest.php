<?php

namespace Tests\Feature;

use App\Models\AcademicProfile;
use App\Models\Person;
use App\Models\User;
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

        $this->actingAs(User::factory()->create())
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
}
