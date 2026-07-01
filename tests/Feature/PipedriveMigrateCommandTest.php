<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PipedriveMigrateCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_does_not_write_imported_records(): void
    {
        $this->fakePipedrive([
            'organizations' => [
                ['id' => 101, 'name' => 'First Baptist Church (Chattanooga, TN)'],
            ],
            'persons' => [
                ['id' => 201, 'name' => 'John Prospect', 'org_id' => 101, 'PBC: Lead Type' => 'A'],
            ],
        ]);

        $this->artisan('pipedrive:migrate', ['--api-key' => 'test-key', '--dry-run' => true])
            ->assertSuccessful();

        $this->assertDatabaseCount('churches', 0);
        $this->assertDatabaseCount('people', 0);
        $this->assertDatabaseCount('people_roles', 0);
    }

    public function test_import_stores_persistent_ids_and_parses_church_display_names(): void
    {
        Church::create([
            'name' => 'First Baptist Church',
            'address_city' => 'Birmingham',
            'address_state' => 'AL',
        ]);

        $this->fakePipedrive([
            'organizations' => [
                ['id' => 101, 'name' => 'First Baptist Church (Chattanooga, TN)', 'Pastor' => 'Andrew Collins'],
                ['id' => 102, 'name' => 'First Baptist Church (Birmingham, AL)', 'Pastor' => 'Caleb Morton'],
            ],
            'persons' => [
                [
                    'id' => 201,
                    'first_name' => 'John',
                    'last_name' => 'Prospect',
                    'org_id' => 101,
                    'email' => [['value' => 'john@example.com']],
                    'PBC: Lead Type' => 'A',
                    'HS Grad Year' => '2027',
                    'Spouse' => 202,
                ],
                [
                    'id' => 202,
                    'first_name' => 'Mary',
                    'last_name' => 'Prospect',
                    'org_id' => 101,
                    'PBC: Lead Type' => 'W',
                ],
                [
                    'id' => 203,
                    'first_name' => 'Sarah',
                    'last_name' => 'Student',
                    'org_id' => 102,
                    'Title' => 'Member',
                    'PBC Student Status' => 'Active',
                ],
            ],
        ]);

        $this->artisan('pipedrive:migrate', ['--api-key' => 'test-key'])
            ->assertSuccessful();

        $this->assertDatabaseCount('churches', 2);

        $chattanooga = Church::where('pipedrive_id', 101)->firstOrFail();
        $birmingham = Church::where('pipedrive_id', 102)->firstOrFail();

        $this->assertSame('First Baptist Church', $chattanooga->name);
        $this->assertSame('Chattanooga', $chattanooga->address_city);
        $this->assertSame('TN', $chattanooga->address_state);
        $this->assertSame('First Baptist Church (Chattanooga, TN)', $chattanooga->display_name);

        $this->assertSame('First Baptist Church', $birmingham->name);
        $this->assertSame('Birmingham', $birmingham->address_city);
        $this->assertSame('AL', $birmingham->address_state);

        $john = Person::with(['personRoles', 'spouse'])->where('pipedrive_id', 201)->firstOrFail();
        $mary = Person::where('pipedrive_id', 202)->firstOrFail();
        $sarah = Person::with('personRoles')->where('pipedrive_id', 203)->firstOrFail();

        $this->assertSame($chattanooga->id, $john->home_church_id);
        $this->assertSame($chattanooga->id, $john->recruited_church_id);
        $this->assertTrue($john->has_providence_profile);
        $this->assertSame('prospect', $john->relationship_status);
        $this->assertSame('Aware', $john->interest_level);
        $this->assertSame(['Prospect'], $john->personRoles->pluck('role')->all());
        $this->assertTrue($john->spouse->is($mary));

        $this->assertSame($birmingham->id, $sarah->home_church_id);
        $this->assertNull($sarah->recruited_church_id);
        $this->assertTrue($sarah->has_providence_profile);
        $this->assertSame('current_student', $sarah->relationship_status);
        $this->assertSame(['Student'], $sarah->personRoles->pluck('role')->all());
    }

    protected function fakePipedrive(array $payload): void
    {
        Http::fake([
            'https://api.pipedrive.com/v1/organizationFields*' => Http::response($this->pipedrivePage([])),
            'https://api.pipedrive.com/v1/personFields*' => Http::response($this->pipedrivePage([])),
            'https://api.pipedrive.com/v1/organizations*' => Http::response($this->pipedrivePage($payload['organizations'] ?? [])),
            'https://api.pipedrive.com/v1/persons*' => Http::response($this->pipedrivePage($payload['persons'] ?? [])),
        ]);
    }

    protected function pipedrivePage(array $data): array
    {
        return [
            'data' => $data,
            'additional_data' => [
                'pagination' => [
                    'more_items_in_collection' => false,
                    'next_start' => null,
                ],
            ],
        ];
    }
}
