<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Church;
use App\Models\ImportRun;
use App\Models\Note;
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
            'deals' => [],
            'notes' => [],
            'activities' => [],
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
                ['id' => 101, 'name' => 'First Baptist Church (Chattanooga, TN)', 'Pastor' => ['name' => 'Source Pastor Label', 'value' => 204], 'phone' => [['value' => '(423) 555-0101']]],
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
                    'PBC: HS Grad Year' => '2027',
                    'PBC: Spouse' => 202,
                    'Labels' => ['Prime'],
                    'Mailing List' => ['Ministry Mailout'],
                    'Supporter' => ['PBC'],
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
            'deals' => [
                ['id' => 301, 'title' => 'John Lead', 'person_id' => 201, 'org_id' => 101, 'Lead Source' => 'Youth Conference'],
            ],
            'notes' => [
                ['id' => 401, 'person_id' => 201, 'content' => '<div>Talked <b>today</b>.</div>', 'add_time' => '2026-01-02 10:00:00', 'update_time' => '2026-01-02 10:30:00'],
            ],
            'activities' => [
                ['id' => 501, 'type' => 'call', 'subject' => 'Follow-up call', 'due_date' => '2026-01-03', 'due_time' => '14:15', 'person_id' => 201, 'org_id' => 101, 'note' => 'Call note'],
            ],
        ]);

        $this->artisan('pipedrive:migrate', ['--api-key' => 'test-key'])
            ->assertSuccessful();

        $this->assertDatabaseCount('churches', 2);

        $chattanooga = $this->churchByPipedriveId(101);
        $birmingham = $this->churchByPipedriveId(102);

        $this->assertSame('First Baptist Church', $chattanooga->name);
        $this->assertSame('Chattanooga', $chattanooga->address_city);
        $this->assertSame('TN', $chattanooga->address_state);
        $this->assertSame('4235550101', $chattanooga->phone);
        $this->assertSame('First Baptist Church (Chattanooga, TN)', $chattanooga->display_name);

        $this->assertSame('First Baptist Church', $birmingham->name);
        $this->assertSame('Birmingham', $birmingham->address_city);
        $this->assertSame('AL', $birmingham->address_state);

        $john = $this->personByPipedriveId(201)->load(['personRoles', 'spouse', 'recruitingProfile', 'externalReferences', 'tags']);
        $mary = $this->personByPipedriveId(202);
        $sarah = $this->personByPipedriveId(203)->load(['personRoles', 'academicProfile', 'churchAffiliations', 'externalReferences']);
        $peter = $this->personByPipedriveId(204)->load(['personRoles', 'recruitingProfile', 'ministryProfile', 'churchAffiliations']);

        $this->assertSame($chattanooga->id, $john->home_church_id);
        $this->assertSame($peter->id, $chattanooga->senior_pastor_id);
        $this->assertNull($chattanooga->pastor);
        $this->assertSame('5035551212', $john->phone);
        $this->assertSame($chattanooga->id, $john->recruitingProfile->recruited_church_id);
        $this->assertSame(2027, $john->recruitingProfile->hs_grad_year);
        $this->assertSame('prospect', $john->effectiveProfileStatus());
        $this->assertSame('Aware', $john->effectiveInterestLevel());
        $this->assertSame('aware', $john->recruitingProfile->engagement_stage);
        $this->assertSame('Youth Conference', $john->recruitingProfile->origin);
        $this->assertSame('201', $john->externalReferences->first()->external_id);
        $this->assertSame(['Prospect'], $john->personRoles->pluck('role')->all());
        $this->assertSame(['Ministry Mailout', 'PBC Supporter', 'Prime'], $john->tags->pluck('name')->sort()->values()->all());
        $this->assertTrue($john->spouse->is($mary));
        $this->assertSame('+442079460958', $mary->phone);
        $this->assertDatabaseHas('person_relationships', [
            'person_id' => min($john->id, $mary->id),
            'related_person_id' => max($john->id, $mary->id),
            'type' => 'spouse',
        ]);

        $this->assertSame($birmingham->id, $sarah->home_church_id);
        $this->assertNull($sarah->effectiveRecruitedChurchId());
        $this->assertSame('current_student', $sarah->effectiveProfileStatus());
        $this->assertSame('current_student', $sarah->academicProfile->student_status);
        $this->assertTrue($sarah->churchAffiliations->first()->church->is($birmingham));
        $this->assertSame(['Student'], $sarah->personRoles->pluck('role')->all());

        $this->assertNull($peter->recruitingProfile);
        $this->assertSame('pastor', $peter->ministryProfile->primary_role);
        $this->assertSame('pastor', $peter->churchAffiliations->first()->role);
        $this->assertSame(['Pastor'], $peter->personRoles->pluck('role')->all());

        $note = Note::with('externalReferences')->firstOrFail();
        $this->assertTrue($note->notable->is($john));
        $this->assertSame('Talked today.', $note->body);
        $this->assertSame('markdown', $note->format);
        $this->assertSame('401', $note->externalReferences->first()->external_id);

        $activity = Activity::with(['targets', 'externalReferences'])->firstOrFail();
        $this->assertSame('Follow-up call', $activity->title);
        $this->assertSame('communication', $activity->category);
        $this->assertSame('2026-01-03 20:15:00', $activity->occurred_at->utc()->toDateTimeString());
        $this->assertSame('501', $activity->externalReferences->first()->external_id);
        $this->assertTrue($activity->targets->contains(fn ($target) => $target->target_type === Person::class && $target->target_id === $john->id));
        $this->assertTrue($activity->targets->contains(fn ($target) => $target->target_type === Church::class && $target->target_id === $chattanooga->id));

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
            'name' => 'Archive Baptist Church',
            'address_city' => 'Knoxville',
            'address_state' => 'TN',
        ]);
        $this->assertDatabaseHas('people', [
            'first_name' => 'Archive',
            'last_name' => 'Prospect',
        ]);
        $this->assertSame('prospect', $this->personByPipedriveId(201)->effectiveProfileStatus());

        File::deleteDirectory($archivePath);
    }

    public function test_import_resolves_comma_separated_set_field_option_ids(): void
    {
        $archivePath = storage_path('framework/testing/pipedrive-migrate-set-fields');
        File::deleteDirectory($archivePath);
        File::ensureDirectoryExists($archivePath.'/metadata');
        File::ensureDirectoryExists($archivePath.'/records');

        $this->writeJsonLines($archivePath.'/metadata/organizationFields.jsonl', []);
        $this->writeJsonLines($archivePath.'/metadata/personFields.jsonl', [
            ['key' => 'unsubscribe_key', 'name' => 'Unsubscribe', 'field_type' => 'set', 'options' => [
                ['id' => 63, 'label' => 'Email'],
                ['id' => 64, 'label' => 'Mail'],
            ]],
            ['key' => 'supporter_key', 'name' => 'Supporter', 'field_type' => 'set', 'options' => [
                ['id' => 253, 'label' => 'PBC'],
                ['id' => 254, 'label' => 'NBBM'],
            ]],
        ]);
        $this->writeJsonLines($archivePath.'/records/organizations.jsonl', []);
        $this->writeJsonLines($archivePath.'/records/persons.jsonl', [
            ['id' => 201, 'first_name' => 'Multi', 'last_name' => 'Select', 'unsubscribe_key' => '63,64', 'supporter_key' => '253,254'],
            ['id' => 202, 'first_name' => 'Single', 'last_name' => 'Select', 'unsubscribe_key' => '63', 'supporter_key' => '254'],
            ['id' => 203, 'first_name' => 'Unknown', 'last_name' => 'Option', 'unsubscribe_key' => '63,99'],
        ]);

        $this->artisan('pipedrive:migrate', ['--archive' => $archivePath])
            ->assertSuccessful();

        $multi = $this->personByPipedriveId(201)->load('tags');
        $this->assertSame(['Email', 'Mail'], $multi->unsubscribe);
        $this->assertSame(['NBBM Supporter', 'PBC Supporter'], $multi->tags->pluck('name')->sort()->values()->all());

        $single = $this->personByPipedriveId(202)->load('tags');
        $this->assertSame(['Email'], $single->unsubscribe);
        $this->assertSame(['NBBM Supporter'], $single->tags->pluck('name')->all());

        $this->assertSame(['63', '99'], $this->personByPipedriveId(203)->unsubscribe);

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
            'mobile_phone' => '503-555-0100',
            'home_phone' => '360-555-0199',
            'preferred_phone_type' => 'mobile',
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
                ['id' => 401, 'first_name' => 'Updated', 'last_name' => 'Reference', 'org_id' => 301, 'phone' => [['value' => '503-555-0111']], 'PBC: Lead Type' => 'A'],
            ],
        ]);

        $this->artisan('pipedrive:migrate', ['--api-key' => 'test-key'])
            ->assertSuccessful();

        $this->assertDatabaseCount('churches', 1);
        $this->assertDatabaseCount('people', 1);
        $this->assertDatabaseHas('churches', [
            'id' => $church->id,
            'name' => 'Reference Baptist Church',
        ]);
        $this->assertDatabaseHas('people', [
            'id' => $person->id,
            'first_name' => 'Updated',
            'phone' => '5035550111',
            'mobile_phone' => '5035550111',
            'home_phone' => '3605550199',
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
            'deals' => [],
            'notes' => [],
            'activities' => [],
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
            'https://api.pipedrive.com/v1/dealFields*' => Http::response($this->pipedrivePage([])),
            'https://api.pipedrive.com/v1/activityFields*' => Http::response($this->pipedrivePage([])),
            'https://api.pipedrive.com/v1/organizations*' => Http::response($this->pipedrivePage($payload['organizations'] ?? [])),
            'https://api.pipedrive.com/v1/persons*' => Http::response($this->pipedrivePage($payload['persons'] ?? [])),
            'https://api.pipedrive.com/v1/deals*' => Http::response($this->pipedrivePage($payload['deals'] ?? [])),
            'https://api.pipedrive.com/v1/notes*' => Http::response($this->pipedrivePage($payload['notes'] ?? [])),
            'https://api.pipedrive.com/v1/activities*' => Http::response($this->pipedrivePage($payload['activities'] ?? [])),
        ]);
    }

    protected function personByPipedriveId(int $pipedriveId): Person
    {
        return Person::query()
            ->whereHas('externalReferences', fn ($query) => $query
                ->where('source', 'pipedrive')
                ->where('external_id', (string) $pipedriveId))
            ->firstOrFail();
    }

    protected function churchByPipedriveId(int $pipedriveId): Church
    {
        return Church::query()
            ->whereHas('externalReferences', fn ($query) => $query
                ->where('source', 'pipedrive')
                ->where('external_id', (string) $pipedriveId))
            ->firstOrFail();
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
