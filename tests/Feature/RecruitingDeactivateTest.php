<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\RecruitingProfile;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RecruitingDeactivateTest extends TestCase
{
    use RefreshDatabase;

    private function peopleEditor(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create();
    }

    public function test_applied_stage_filters_and_legacy_declined_filters_map_to_not_interested(): void
    {
        $applied = Person::create(['first_name' => 'Applied', 'last_name' => 'Recruit']);
        $applied->recruitingProfile()->create(['engagement_stage' => 'applied']);

        $notInterested = Person::create(['first_name' => 'Nora', 'last_name' => 'Ignore']);
        $notInterested->recruitingProfile()->create(['engagement_stage' => 'not_interested']);

        $committed = Person::create(['first_name' => 'Committed', 'last_name' => 'Recruit']);
        $committed->recruitingProfile()->create(['engagement_stage' => 'committed']);

        $this->assertSame('not_interested', Person::stageFromInterestLevel('Declined'));
        $this->assertSame('Not Interested', Person::interestLevelFromStage('declined'));

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['interest_level' => 'Applied']))
            ->assertOk()
            ->assertSee('Applied Recruit')
            ->assertDontSee('Nora Ignore')
            ->assertDontSee('Committed Recruit')
            ->assertDontSee('Declined');

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['interest_level' => 'Declined']))
            ->assertOk()
            ->assertSee('Nora Ignore')
            ->assertDontSee('Applied Recruit')
            ->assertDontSee('Committed Recruit');
    }

    public function test_recruiting_stages_display_and_sort_in_funnel_order(): void
    {
        $this->assertSame([
            'Not Interested',
            'Aware',
            'Engaged',
            'Committed',
            'Applied',
        ], Person::INTEREST_LEVELS);

        collect([
            ['first_name' => 'April', 'last_name' => 'Applied', 'stage' => 'applied'],
            ['first_name' => 'Cora', 'last_name' => 'Committed', 'stage' => 'committed'],
            ['first_name' => 'Evan', 'last_name' => 'Engaged', 'stage' => 'engaged'],
            ['first_name' => 'Ava', 'last_name' => 'Aware', 'stage' => 'aware'],
            ['first_name' => 'Nora', 'last_name' => 'Notinterested', 'stage' => 'not_interested'],
        ])->each(function (array $personData): void {
            $person = Person::create([
                'first_name' => $personData['first_name'],
                'last_name' => $personData['last_name'],
            ]);

            $person->recruitingProfile()->create([
                'engagement_stage' => $personData['stage'],
            ]);
        });

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['sort' => 'stage', 'direction' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder(['Not Interested', 'Aware', 'Engaged', 'Committed', 'Applied'])
            ->assertSeeInOrder(['Nora Notinterested', 'Ava Aware', 'Evan Engaged', 'Cora Committed', 'April Applied']);
    }

    public function test_recruiting_church_column_sorts_by_person_home_church(): void
    {
        $zebraChurch = Church::create(['name' => 'Zebra Baptist Church']);
        $alphaChurch = Church::create(['name' => 'Alpha Baptist Church']);

        $zebra = Person::create([
            'first_name' => 'Zane',
            'last_name' => 'Recruit',
            'home_church_id' => $zebraChurch->id,
        ]);
        $zebra->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $alpha = Person::create([
            'first_name' => 'Annie',
            'last_name' => 'Recruit',
            'home_church_id' => $alphaChurch->id,
        ]);
        $alpha->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['sort' => 'home_church', 'direction' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder(['Annie Recruit', 'Zane Recruit']);
    }

    public function test_recruiting_grade_filter_supports_older_and_missing_grad_years(): void
    {
        $older = Person::create(['first_name' => 'Older', 'last_name' => 'Recruit']);
        $older->recruitingProfile()->create(['engagement_stage' => 'engaged', 'hs_grad_year' => 2019]);

        $recent = Person::create(['first_name' => 'Recent', 'last_name' => 'Recruit']);
        $recent->recruitingProfile()->create(['engagement_stage' => 'engaged', 'hs_grad_year' => 2020]);

        $missing = Person::create(['first_name' => 'Missing', 'last_name' => 'Recruit']);
        $missing->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['hs_grad_year_groups' => ['older']]))
            ->assertOk()
            ->assertSee('Older Recruit')
            ->assertDontSee('Recent Recruit')
            ->assertDontSee('Missing Recruit');

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['hs_grad_year_groups' => ['missing']]))
            ->assertOk()
            ->assertSee('Missing Recruit')
            ->assertDontSee('Older Recruit')
            ->assertDontSee('Recent Recruit');
    }

    public function test_bulk_deactivate_preserves_profile_and_hides_recruit_from_recruiting(): void
    {
        $active = Person::create(['first_name' => 'Active', 'last_name' => 'Recruit']);
        $active->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $inactive = Person::create(['first_name' => 'Inactive', 'last_name' => 'Recruit']);
        $inactive->recruitingProfile()->create(['engagement_stage' => 'engaged', 'hs_grad_year' => 2020]);

        $this->actingAs(User::factory()->create())
            ->post(route('recruiting.bulk-deactivate'), [
                'selection_mode' => 'explicit',
                'ids' => [$inactive->id],
                'inactive_reason' => 'aged_out',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Deactivated 1 recruits.');

        $inactiveProfile = $inactive->recruitingProfile()->firstOrFail();

        $this->assertNotNull($inactiveProfile->inactive_at);
        $this->assertSame('aged_out', $inactiveProfile->inactive_reason);
        $this->assertSame('engaged', $inactiveProfile->engagement_stage);

        $inactive->syncProfileData(['profile_selection' => 'none']);
        $this->assertNotNull($inactive->recruitingProfile()->first());
        $this->assertNotNull($inactive->recruitingProfile()->first()?->inactive_at);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertSee('Active Recruit')
            ->assertDontSee('Inactive Recruit');

        $this->actingAs(User::factory()->create())
            ->get(route('people.show', $inactive))
            ->assertOk()
            ->assertSee('Recruiting Profile')
            ->assertSee('Inactive')
            ->assertSee(RecruitingProfile::INACTIVE_REASONS['aged_out'])
            ->assertSee('Engaged')
            ->assertSee('2020')
            ->assertDontSee('Profile status');
    }

    public function test_bulk_delete_recruiting_profile_reason_hard_deletes_profile_and_syncs_roles(): void
    {
        $person = Person::create(['first_name' => 'Wrong', 'last_name' => 'Segment']);
        $profile = $person->recruitingProfile()->create(['engagement_stage' => 'engaged', 'origin' => '2019 Attender']);
        $person->syncRoles($person->derivedRoles());

        $this->assertContains('Prospect', $person->refresh()->roles);

        $this->actingAs(User::factory()->create())
            ->post(route('recruiting.bulk-deactivate'), [
                'selection_mode' => 'explicit',
                'ids' => [$person->id],
                'inactive_reason' => RecruitingProfile::DELETE_PROFILE_REASON,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Deleted 1 recruiting profiles.');

        $this->assertDatabaseMissing('recruiting_profiles', ['id' => $profile->id]);
        $this->assertNotContains('Prospect', $person->refresh()->roles);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertDontSee('Wrong Segment');

        $this->actingAs(User::factory()->create())
            ->get(route('people.show', $person))
            ->assertOk()
            ->assertDontSee('Recruiting Profile');
    }

    public function test_drawer_deactivate_preserves_profile_hides_recruit_and_syncs_roles(): void
    {
        $person = Person::create(['first_name' => 'Drawer', 'last_name' => 'Deactivate']);
        $person->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $person->syncRoles($person->derivedRoles());

        $this->assertContains('Prospect', $person->refresh()->roles);

        $this->actingAs($this->peopleEditor())
            ->post(route('people.drawer.recruiting.deactivate', $person), [
                'inactive_reason' => 'no_response',
            ])
            ->assertRedirect(route('people.show', $person))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Recruit deactivated.');

        $profile = $person->recruitingProfile()->firstOrFail();

        $this->assertNotNull($profile->inactive_at);
        $this->assertSame('no_response', $profile->inactive_reason);
        $this->assertNotContains('Prospect', $person->refresh()->roles);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertDontSee('Drawer Deactivate');
    }

    public function test_drawer_delete_recruiting_profile_reason_hard_deletes_profile_and_syncs_roles(): void
    {
        $person = Person::create(['first_name' => 'Drawer', 'last_name' => 'Delete']);
        $profile = $person->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $person->syncRoles($person->derivedRoles());

        $this->assertContains('Prospect', $person->refresh()->roles);

        $this->actingAs($this->peopleEditor())
            ->post(route('people.drawer.recruiting.deactivate', $person), [
                'inactive_reason' => RecruitingProfile::DELETE_PROFILE_REASON,
            ])
            ->assertRedirect(route('people.show', $person))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Recruiting profile deleted.');

        $this->assertDatabaseMissing('recruiting_profiles', ['id' => $profile->id]);
        $this->assertNotContains('Prospect', $person->refresh()->roles);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertDontSee('Drawer Delete');
    }

    public function test_drawer_accept_application_creates_onboarding_academic_profile_and_deactivates_recruiting(): void
    {
        $person = Person::create(['first_name' => 'Accepted', 'last_name' => 'Applicant']);
        $person->recruitingProfile()->create(['engagement_stage' => 'applied', 'hs_grad_year' => 2026]);
        $person->syncRoles($person->derivedRoles());

        $this->assertContains('Prospect', $person->refresh()->roles);

        $this->actingAs($this->peopleEditor())
            ->post(route('people.drawer.recruiting.accept-application', $person))
            ->assertRedirect(route('people.show', $person))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Application accepted.');

        $profile = $person->recruitingProfile()->firstOrFail();

        $this->assertNotNull($profile->inactive_at);
        $this->assertSame('converted_to_academic', $profile->inactive_reason);
        $this->assertDatabaseHas('academic_profiles', [
            'person_id' => $person->id,
            'student_status' => 'application_submitted',
        ]);
        $this->assertContains('Onboarding', $person->refresh()->roles);
        $this->assertNotContains('Prospect', $person->roles);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertDontSee('Accepted Applicant');
    }

    public function test_full_profile_reactivates_inactive_recruiting_profile_with_selected_stage(): void
    {
        $person = Person::create(['first_name' => 'Reactivate', 'last_name' => 'Recruit']);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'inactive_at' => now(),
            'inactive_reason' => 'no_response',
        ]);
        $person->academicProfile()->create(['student_status' => 'current_student']);
        $person->syncRoles($person->derivedRoles());

        $this->assertNotContains('Prospect', $person->refresh()->roles);
        $this->assertContains('Student', $person->roles);

        $this->actingAs($this->peopleEditor())
            ->withHeader('HX-Request', 'true')
            ->post(route('people.profile.recruiting.reactivate', $person), [
                'engagement_stage' => 'committed',
            ])
            ->assertOk()
            ->assertSessionHasNoErrors()
            ->assertSee('Recruiting Profile')
            ->assertSee('Active')
            ->assertSee('Committed')
            ->assertSee('person-drawer-modal', false);

        $profile = $person->recruitingProfile()->firstOrFail();

        $this->assertNull($profile->inactive_at);
        $this->assertNull($profile->inactive_reason);
        $this->assertSame('committed', $profile->engagement_stage);
        $this->assertDatabaseHas('academic_profiles', [
            'person_id' => $person->id,
            'student_status' => 'current_student',
        ]);

        $roles = $person->refresh()->roles;
        $this->assertContains('Prospect', $roles);
        $this->assertContains('Student', $roles);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertSee('Reactivate Recruit');
    }

    public function test_full_profile_reactivation_requires_inactive_recruiting_profile(): void
    {
        $active = Person::create(['first_name' => 'Active', 'last_name' => 'Reactivate Guard']);
        $active->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $missing = Person::create(['first_name' => 'Missing', 'last_name' => 'Reactivate Guard']);

        $this->actingAs($this->peopleEditor())
            ->get(route('people.profile.recruiting.modal.reactivate', $active))
            ->assertNotFound();

        $this->actingAs($this->peopleEditor())
            ->post(route('people.profile.recruiting.reactivate', $active), [
                'engagement_stage' => 'aware',
            ])
            ->assertNotFound();

        $this->actingAs($this->peopleEditor())
            ->get(route('people.profile.recruiting.modal.reactivate', $missing))
            ->assertNotFound();

        $this->actingAs($this->peopleEditor())
            ->post(route('people.profile.recruiting.reactivate', $missing), [
                'engagement_stage' => 'aware',
            ])
            ->assertNotFound();
    }

    public function test_drawer_recruiting_actions_require_active_recruiting_profile(): void
    {
        $person = Person::create(['first_name' => 'Inactive', 'last_name' => 'Guard']);
        $person->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'inactive_at' => now(),
            'inactive_reason' => 'no_response',
        ]);

        $this->actingAs($this->peopleEditor())
            ->post(route('people.drawer.recruiting.deactivate', $person), [
                'inactive_reason' => 'other',
            ])
            ->assertNotFound();

        $this->actingAs($this->peopleEditor())
            ->post(route('people.drawer.recruiting.accept-application', $person))
            ->assertNotFound();
    }

    public function test_inactive_recruits_are_excluded_from_dashboard_data_quality_and_bulk_all_deactivate(): void
    {
        $active = Person::create(['first_name' => 'Visible', 'last_name' => 'Recruit']);
        $active->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $excluded = Person::create(['first_name' => 'Excluded', 'last_name' => 'Recruit']);
        $excluded->recruitingProfile()->create(['engagement_stage' => 'engaged']);

        $inactive = Person::create(['first_name' => 'Hidden', 'last_name' => 'Recruit']);
        $inactive->recruitingProfile()->create(['engagement_stage' => 'engaged', 'inactive_at' => now(), 'inactive_reason' => 'no_response']);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Visible Recruit')
            ->assertDontSee('Hidden Recruit');

        $admin = $this->systemAdmin();

        $this->actingAs($admin)
            ->get(route('admin.data-quality.show', 'recruiting-without-hs-grad-year'))
            ->assertOk()
            ->assertSee('Visible Recruit')
            ->assertDontSee('Hidden Recruit');

        $this->actingAs(User::factory()->create())
            ->post(route('recruiting.bulk-deactivate'), [
                'selection_mode' => 'all',
                'interest_levels' => ['Engaged'],
                'exclude_ids' => [$excluded->id],
                'inactive_reason' => 'not_pursuing',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Deactivated 1 recruits.');

        $this->assertNotNull($active->recruitingProfile()->firstOrFail()->inactive_at);
        $this->assertSame('not_pursuing', $active->recruitingProfile()->firstOrFail()->inactive_reason);
        $this->assertNull($excluded->recruitingProfile()->firstOrFail()->inactive_at);
        $this->assertNotNull($inactive->recruitingProfile()->firstOrFail()->inactive_at);
    }

    public function test_recruiting_church_filter_options_are_lazy_loaded_active_home_churches_with_counts(): void
    {
        $activeChurch = Church::create(['name' => 'Active Filter Church']);
        $inactiveOnlyChurch = Church::create(['name' => 'Inactive Only Church']);
        $emptyChurch = Church::create(['name' => 'Empty Filter Church']);

        collect(['Alpha', 'Beta'])->each(function (string $firstName) use ($activeChurch): void {
            $person = Person::create([
                'first_name' => $firstName,
                'last_name' => 'Recruit',
                'home_church_id' => $activeChurch->id,
            ]);

            $person->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        });

        $inactiveAtActiveChurch = Person::create([
            'first_name' => 'Inactive',
            'last_name' => 'Same Church',
            'home_church_id' => $activeChurch->id,
        ]);
        $inactiveAtActiveChurch->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'inactive_at' => now(),
            'inactive_reason' => 'no_response',
        ]);

        $inactiveOnly = Person::create([
            'first_name' => 'Inactive',
            'last_name' => 'Only',
            'home_church_id' => $inactiveOnlyChurch->id,
        ]);
        $inactiveOnly->recruitingProfile()->create([
            'engagement_stage' => 'engaged',
            'inactive_at' => now(),
            'inactive_reason' => 'no_response',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertSee('load-recruiting-church-options', false)
            ->assertDontSee('name="home_church_ids[]"', false);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['home_church_ids' => [$activeChurch->id]]))
            ->assertOk()
            ->assertSee('name="home_church_ids[]"', false)
            ->assertSee('value="'.$activeChurch->id.'"', false);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.church-options', ['home_church_ids' => [$activeChurch->id]]))
            ->assertOk()
            ->assertSee('Active Filter Church')
            ->assertSee('2 prospects')
            ->assertSee('value="'.$activeChurch->id.'"', false)
            ->assertSee('checked', false)
            ->assertDontSee('Inactive Only Church')
            ->assertDontSee('Empty Filter Church');
    }

    public function test_academic_profile_activation_deactivates_active_recruiting_profile(): void
    {
        $person = Person::create(['first_name' => 'Academic', 'last_name' => 'Convert']);
        $person->recruitingProfile()->create(['engagement_stage' => 'applied', 'hs_grad_year' => 2026]);

        $person->syncProfileData([
            'profile_selection' => 'current_student',
            'pbc_grad_year' => 2030,
            'major_studied' => 'Missions',
        ]);

        $profile = $person->recruitingProfile()->firstOrFail();

        $this->assertNotNull($profile->inactive_at);
        $this->assertSame('converted_to_academic', $profile->inactive_reason);
        $this->assertDatabaseHas('academic_profiles', [
            'person_id' => $person->id,
            'student_status' => 'current_student',
            'pbc_grad_year' => 2030,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index'))
            ->assertOk()
            ->assertDontSee('Academic Convert');
    }

    protected function systemAdmin(): User
    {
        Role::findOrCreate('system_admin');

        $user = User::factory()->create();
        $user->assignRole('system_admin');

        return $user;
    }
}
