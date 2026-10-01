<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChurchAffiliationHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_church_correction_replaces_current_affiliation_without_history(): void
    {
        $user = $this->peopleEditor();
        $oldChurch = Church::create(['name' => 'Old Baptist Church']);
        $newChurch = Church::create(['name' => 'New Baptist Church']);
        $person = Person::create(['first_name' => 'Corrected', 'last_name' => 'Church', 'home_church_id' => $oldChurch->id]);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);
        $person->syncChurchAffiliationFromLegacy('pastor');

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'church']), [
                'home_church_id' => $newChurch->id,
                'affiliation_change_mode' => 'correction',
            ])
            ->assertOk();

        $this->assertDatabaseMissing('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $oldChurch->id,
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $newChurch->id,
            'role' => 'pastor',
            'is_current' => true,
            'is_primary' => true,
            'source' => 'manual_correction',
        ]);
    }

    public function test_church_history_change_ends_old_affiliation_and_starts_new_one(): void
    {
        $user = $this->peopleEditor();
        $oldChurch = Church::create(['name' => 'Old History Church']);
        $newChurch = Church::create(['name' => 'New History Church']);
        $person = Person::create(['first_name' => 'Historical', 'last_name' => 'Church', 'home_church_id' => $oldChurch->id]);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);
        $person->syncChurchAffiliationFromLegacy('pastor');

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'church']), [
                'home_church_id' => $newChurch->id,
                'affiliation_change_mode' => 'history',
                'affiliation_started_year' => 2022,
                'affiliation_started_month' => 7,
            ])
            ->assertOk();

        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $oldChurch->id,
            'role' => 'pastor',
            'ended_at' => '2022-07-01 00:00:00',
            'ended_at_precision' => 'month',
            'is_current' => false,
            'is_primary' => false,
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $newChurch->id,
            'role' => 'pastor',
            'started_at' => '2022-07-01 00:00:00',
            'started_at_precision' => 'month',
            'is_current' => true,
            'is_primary' => true,
            'source' => 'manual_history',
        ]);
    }

    public function test_role_change_at_same_church_can_be_preserved_as_history(): void
    {
        $user = $this->peopleEditor();
        $church = Church::create(['name' => 'Role Baptist Church']);
        $person = Person::create(['first_name' => 'Role', 'last_name' => 'Change', 'home_church_id' => $church->id]);
        $person->ministryProfile()->create(['primary_role' => 'associate_pastor']);
        $person->syncChurchAffiliationFromLegacy('associate_pastor');

        $this->actingAs($user)
            ->put(route('people.update', $person), [
                'first_name' => 'Role',
                'last_name' => 'Change',
                'home_church_id' => $church->id,
                'ministry_role' => 'pastor',
                'profile_selection' => 'none',
                'affiliation_change_mode' => 'history',
                'affiliation_started_year' => 2024,
            ])
            ->assertRedirect(route('people.show', $person));

        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $church->id,
            'role' => 'associate_pastor',
            'ended_at' => '2024-01-01 00:00:00',
            'ended_at_precision' => 'year',
            'is_current' => false,
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $church->id,
            'role' => 'pastor',
            'started_at' => '2024-01-01 00:00:00',
            'started_at_precision' => 'year',
            'is_current' => true,
        ]);
    }

    public function test_previous_affiliation_end_date_can_be_left_unknown(): void
    {
        $user = $this->peopleEditor();
        $oldChurch = Church::create(['name' => 'Unknown End Old Church']);
        $newChurch = Church::create(['name' => 'Unknown End New Church']);
        $person = Person::create(['first_name' => 'Unknown', 'last_name' => 'End', 'home_church_id' => $oldChurch->id]);
        $person->syncChurchAffiliationFromLegacy('member');

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'church']), [
                'home_church_id' => $newChurch->id,
                'affiliation_change_mode' => 'history',
                'affiliation_started_year' => 2023,
                'previous_affiliation_ended_unknown' => '1',
            ])
            ->assertOk();

        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $oldChurch->id,
            'ended_at' => null,
            'ended_at_precision' => null,
            'is_current' => false,
        ]);
    }

    public function test_profile_displays_ministry_history_and_drawer_displays_current_tenure(): void
    {
        $user = User::factory()->create();
        $church = Church::create(['name' => 'Tenure Baptist Church', 'address_city' => 'Elgin', 'address_state' => 'IL']);
        $person = Person::create(['first_name' => 'Phil', 'last_name' => 'Cavanaugh', 'home_church_id' => $church->id]);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);
        $person->churchAffiliations()->create([
            'church_id' => $church->id,
            'role' => 'pastor',
            'title' => 'Pastor',
            'started_at' => now()->subYears(4)->startOfYear()->toDateString(),
            'started_at_precision' => 'year',
            'is_current' => true,
            'is_primary' => true,
            'source' => 'manual_history',
        ]);

        $this->actingAs($user)
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertSee('Ministry History')
            ->assertSee('Pastor')
            ->assertSee('Tenure Baptist Church')
            ->assertSee('about 4 years');

        $this->actingAs($user)
            ->get(route('people.drawer', ['person' => $person, 'snapshot' => 'ministry']))
            ->assertOk()
            ->assertSee('Since')
            ->assertSee('about 4 years');
    }

    public function test_inactive_recruiting_church_does_not_mirror_home_church_changes(): void
    {
        $oldChurch = Church::create(['name' => 'Original Recruiting Church']);
        $newChurch = Church::create(['name' => 'Later Recruiting Church']);
        $person = Person::create(['first_name' => 'Frozen', 'last_name' => 'Recruit', 'home_church_id' => $oldChurch->id]);
        $person->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $person->syncRecruitedChurchFromChurchForRecruitingOnly();

        $person->recruitingProfile()->update(['inactive_at' => now(), 'inactive_reason' => 'aged_out']);
        $person->update(['home_church_id' => $newChurch->id]);
        $person->syncRecruitedChurchFromChurchForRecruitingOnly();

        $this->assertSame($oldChurch->id, $person->recruitingProfile()->firstOrFail()->recruited_church_id);
    }

    private function peopleEditor(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create();
    }
}
