<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ImportRun;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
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
                ['id' => 101, 'name' => 'First Baptist Church (Chattanooga, TN)', 'Pastor' => 'Andrew Collins', 'phone' => [['value' => '(423) 555-0101']]],
                ['id' => 102, 'name' => 'First Baptist Church (Birmingham, AL)', 'Pastor' => 'Caleb Morton'],
            ],
            'persons' => [
                [
                    'id' => 201,
                    'first_name' => 'John',
                    'last_name' => 'Prospect',
                    'org_id' => 101,
                    'email' => [['value' => 'john@example.com']],
                    'phone' => [['value' => '+1 503 555 1212']],
                    'PBC: Lead Type' => 'A',
                    'HS Grad Year' => '2027',
                    'Spouse' => 202,
                ],
                [
                    'id' => 202,
                    'first_name' => 'Mary',
                    'last_name' => 'Prospect',
                    'org_id' => 101,
                    'phone' => [['value' => '+44 20 7946 0958']],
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
                [
                    'id' => 204,
                    'first_name' => 'Peter',
                    'last_name' => 'Pastor',
                    'org_id' => 101,
                    'Title' => 'Pastor',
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
        $this->assertSame('4235550101', $chattanooga->phone);
        $this->assertSame('First Baptist Church (Chattanooga, TN)', $chattanooga->display_name);

        $this->assertSame('First Baptist Church', $birmingham->name);
        $this->assertSame('Birmingham', $birmingham->address_city);
        $this->assertSame('AL', $birmingham->address_state);

        $john = Person::with(['personRoles', 'spouse', 'recruitingProfile', 'externalReferences'])->where('pipedrive_id', 201)->firstOrFail();
        $mary = Person::where('pipedrive_id', 202)->firstOrFail();
        $sarah = Person::with(['personRoles', 'academicProfile', 'churchAffiliations', 'externalReferences'])->where('pipedrive_id', 203)->firstOrFail();
        $peter = Person::with(['personRoles', 'ministryProfile', 'churchAffiliations'])->where('pipedrive_id', 204)->firstOrFail();

        $this->assertSame($chattanooga->id, $john->home_church_id);
        $this->assertSame('5035551212', $john->phone);
        $this->assertSame($chattanooga->id, $john->recruited_church_id);
        $this->assertTrue($john->has_providence_profile);
        $this->assertSame('prospect', $john->relationship_status);
        $this->assertSame('Aware', $john->interest_level);
        $this->assertSame('aware', $john->recruitingProfile->engagement_stage);
        $this->assertSame('201', $john->externalReferences->first()->external_id);
        $this->assertSame(['Prospect'], $john->personRoles->pluck('role')->all());
        $this->assertTrue($john->spouse->is($mary));
        $this->assertSame('+442079460958', $mary->phone);
        $this->assertDatabaseHas('person_relationships', [
            'person_id' => min($john->id, $mary->id),
            'related_person_id' => max($john->id, $mary->id),
            'type' => 'spouse',
        ]);

        $this->assertSame($birmingham->id, $sarah->home_church_id);
        $this->assertNull($sarah->recruited_church_id);
        $this->assertTrue($sarah->has_providence_profile);
        $this->assertSame('current_student', $sarah->relationship_status);
        $this->assertSame('current_student', $sarah->academicProfile->student_status);
        $this->assertTrue($sarah->churchAffiliations->first()->church->is($birmingham));
        $this->assertSame(['Student'], $sarah->personRoles->pluck('role')->all());

        $this->assertFalse($peter->has_providence_profile);
        $this->assertSame('pastor', $peter->ministryProfile->primary_role);
        $this->assertSame('pastor', $peter->churchAffiliations->first()->role);
        $this->assertSame(['Pastor'], $peter->personRoles->pluck('role')->all());

        $this->assertDatabaseHas('external_references', [
            'referencable_type' => Church::class,
            'referencable_id' => $chattanooga->id,
            'source' => 'pipedrive',
            'external_id' => '101',
        ]);
    }

    public function test_import_can_read_from_pipedrive_archive_jsonl_files(): void
    {
        $archivePath = storage_path('framework/testing/pipedrive-migrate-archive');
        File::deleteDirectory($archivePath);
        File::ensureDirectoryExists($archivePath.'/metadata');
        File::ensureDirectoryExists($archivePath.'/records');

        $this->writeJsonLines($archivePath.'/metadata/organizationFields.jsonl', []);
        $this->writeJsonLines($archivePath.'/metadata/personFields.jsonl', []);
        $this->writeJsonLines($archivePath.'/records/organizations.jsonl', [
            ['id' => 101, 'name' => 'Archive Baptist Church (Knoxville, TN)'],
        ]);
        $this->writeJsonLines($archivePath.'/records/persons.jsonl', [
            ['id' => 201, 'name' => 'Archive Prospect', 'org_id' => 101, 'PBC: Lead Type' => 'A'],
        ]);

        $this->artisan('pipedrive:migrate', ['--archive' => $archivePath])
            ->assertSuccessful();

        $this->assertDatabaseHas('churches', [
            'pipedrive_id' => 101,
            'name' => 'Archive Baptist Church',
            'address_city' => 'Knoxville',
            'address_state' => 'TN',
        ]);
        $this->assertDatabaseHas('people', [
            'pipedrive_id' => 201,
            'first_name' => 'Archive',
            'last_name' => 'Prospect',
            'relationship_status' => 'prospect',
        ]);

        File::deleteDirectory($archivePath);
    }

    public function test_import_matches_existing_records_by_external_references(): void
    {
        $church = Church::create([
            'name' => 'Reference Baptist Church',
            'address_city' => 'Knoxville',
            'address_state' => 'TN',
        ]);
        $church->externalReferences()->create([
            'source' => 'pipedrive',
            'external_id' => '301',
        ]);

        $person = Person::create([
            'first_name' => 'Existing',
            'last_name' => 'Reference',
            'relationship_status' => 'never_attended',
        ]);
        $person->externalReferences()->create([
            'source' => 'pipedrive',
            'external_id' => '401',
        ]);

        $this->fakePipedrive([
            'organizations' => [
                ['id' => 301, 'name' => 'Reference Baptist Church (Knoxville, TN)'],
            ],
            'persons' => [
                ['id' => 401, 'first_name' => 'Updated', 'last_name' => 'Reference', 'org_id' => 301, 'PBC: Lead Type' => 'A'],
            ],
        ]);

        $this->artisan('pipedrive:migrate', ['--api-key' => 'test-key'])
            ->assertSuccessful();

        $this->assertDatabaseCount('churches', 1);
        $this->assertDatabaseCount('people', 1);
        $this->assertDatabaseHas('churches', [
            'id' => $church->id,
            'pipedrive_id' => 301,
        ]);
        $this->assertDatabaseHas('people', [
            'id' => $person->id,
            'first_name' => 'Updated',
            'pipedrive_id' => 401,
        ]);
    }

    public function test_import_updates_progress_on_import_run(): void
    {
        $this->fakePipedrive([
            'organizations' => [
                ['id' => 101, 'name' => 'Progress Baptist Church (Knoxville, TN)'],
            ],
            'persons' => [
                ['id' => 201, 'name' => 'Progress Prospect', 'org_id' => 101, 'PBC: Lead Type' => 'A'],
            ],
        ]);

        $run = ImportRun::create([
            'type' => 'pipedrive',
            'mode' => 'import',
            'source' => 'api',
            'status' => 'running',
        ]);

        $this->artisan('pipedrive:migrate', ['--api-key' => 'test-key', '--import-run-id' => $run->id])
            ->assertSuccessful();

        $run->refresh();

        $this->assertSame('complete', $run->progress_step);
        $this->assertSame(1, $run->progress_current);
        $this->assertSame(1, $run->progress_total);
        $this->assertSame('Pipedrive import complete.', $run->progress_message);
        $this->assertStringContainsString('Processed 1 people.', $run->output);
        $this->assertSame(100, $run->progressPercentage());
    }

    public function test_canceled_import_run_stops_before_migration(): void
    {
        $run = ImportRun::create([
            'type' => 'pipedrive',
            'mode' => 'import',
            'source' => 'api',
            'status' => 'canceled',
        ]);

        $this->artisan('pipedrive:migrate', ['--api-key' => 'test-key', '--import-run-id' => $run->id])
            ->assertFailed();

        $run->refresh();

        $this->assertSame('canceled', $run->status);
        $this->assertStringContainsString('Pipedrive import canceled.', $run->output);
        $this->assertDatabaseCount('churches', 0);
        $this->assertDatabaseCount('people', 0);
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

    protected function writeJsonLines(string $path, array $rows): void
    {
        File::put($path, collect($rows)->map(fn (array $row) => json_encode($row))->implode("\n")."\n");
    }
}
