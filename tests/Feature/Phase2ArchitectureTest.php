<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase2ArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_person_create_dual_writes_profiles_spouse_relationship_and_church_affiliation(): void
    {
        $church = Church::create(['name' => 'Foundation Baptist Church']);
        $spouse = Person::create(['first_name' => 'Mary', 'last_name' => 'Example', 'relationship_status' => 'never_attended']);

        $response = $this->actingAs(User::factory()->create())
            ->post(route('people.store'), [
                'first_name' => 'John',
                'last_name' => 'Example',
                'home_church_id' => $church->id,
                'spouse_id' => $spouse->id,
                'has_providence_profile' => '1',
                'relationship_status' => 'prospect',
                'interest_level' => 'Engaged',
                'hs_grad_year' => 2027,
                'origin' => 'referral',
                'majors_of_interest' => ['Pastoral Theology'],
                'ministry_role' => 'pastor',
            ]);

        $person = Person::where('email', null)->where('first_name', 'John')->firstOrFail();

        $response->assertRedirect(route('people.show', $person));
        $this->assertDatabaseHas('providence_profiles', ['person_id' => $person->id, 'status' => 'active']);
        $this->assertDatabaseHas('prospect_profiles', ['person_id' => $person->id, 'engagement_stage' => 'engaged', 'hs_grad_year' => 2027]);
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
            'relationship_status' => 'never_attended',
            'has_providence_profile' => false,
        ]);
        $person->providenceProfile()->create(['status' => 'active']);
        $person->prospectProfile()->create([
            'engagement_stage' => 'engaged',
            'hs_grad_year' => 2028,
            'origin' => 'website',
            'majors_of_interest' => ['Missions'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('people.index', ['has_providence_profile' => 'yes', 'interest_level' => 'Engaged']))
            ->assertOk()
            ->assertSee('Profile Prospect');

        $this->actingAs(User::factory()->create())
            ->get(route('recruiting.index', ['interest_level' => 'Engaged', 'major' => 'Missions']))
            ->assertOk()
            ->assertSee('Profile Prospect');
    }

    public function test_interest_card_import_dual_writes_prospect_profile(): void
    {
        $csv = UploadedFile::fake()->createWithContent('interest-cards.csv', implode("\n", [
            'First Name,Last Name,Email,Phone,Gender,Date of Birth,HS Grad Year,City,State,Zip,Church Name / City / State,Pastor Name,Tour Group,Majors of Interest,Interest Form Photo Link,Submitted By',
            'Jane,Prospect,jane@example.com,555-0100,female,2008-01-01,2027,Knoxville,TN,37920,Test Baptist / Knoxville / TN,Pastor Smith,Mens,Missions,,Worker',
        ]));

        $admin = $this->systemAdmin();

        $this->actingAs($admin)
            ->post(route('import.preview'), ['tab' => 'interest-cards', 'csv_file' => $csv])
            ->assertRedirect(route('import.index'));

        $this->actingAs($admin)
            ->post(route('import.process'), ['tab' => 'interest-cards'])
            ->assertRedirect(route('import.index'));

        $person = Person::where('email', 'jane@example.com')->firstOrFail();

        $this->assertDatabaseHas('prospect_profiles', [
            'person_id' => $person->id,
            'engagement_stage' => null,
            'hs_grad_year' => 2027,
            'origin' => 'mens_tour',
        ]);
        $this->assertDatabaseHas('providence_profiles', ['person_id' => $person->id]);
    }

    protected function systemAdmin(): User
    {
        Role::findOrCreate('system_admin');

        $user = User::factory()->create();
        $user->assignRole('system_admin');

        return $user;
    }
}
