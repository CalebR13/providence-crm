<?php

namespace Tests\Feature;

use App\Exceptions\SeniorPastorAssignmentException;
use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use App\Services\SeniorPastorAssignmentService;
use App\Services\SeniorPastorMatcher;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ChurchSeniorPastorLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_assignment_requires_the_person_home_church_and_is_one_to_one(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $otherChurch = Church::create(['name' => 'Other Baptist Church']);
        $person = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);

        $service = app(SeniorPastorAssignmentService::class);
        $service->assign($church, $person);

        $this->assertTrue($church->refresh()->seniorPastor->is($person));
        $this->assertTrue($person->refresh()->seniorPastorChurch->is($church));
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $church->id,
            'role' => 'pastor',
            'is_current' => true,
        ]);

        $this->expectException(SeniorPastorAssignmentException::class);
        $service->assign($otherChurch, $person);
    }

    public function test_database_rejects_a_home_church_mismatch_even_without_the_service(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $otherChurch = Church::create(['name' => 'Other Baptist Church']);
        $person = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $otherChurch->id,
        ]);

        $church->senior_pastor_id = $person->id;

        $this->expectException(QueryException::class);
        $church->save();
    }

    public function test_replacing_a_senior_pastor_ends_the_previous_pastor_affiliation(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $previousPastor = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);
        $newPastor = Person::create([
            'first_name' => 'Jonathan',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);
        $service = app(SeniorPastorAssignmentService::class);

        $service->assign($church, $previousPastor);
        $service->assign($church, $newPastor);

        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $previousPastor->id,
            'church_id' => $church->id,
            'role' => 'pastor',
            'is_current' => false,
            'ended_at' => now()->toDateString(),
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $newPastor->id,
            'church_id' => $church->id,
            'role' => 'pastor',
            'is_current' => true,
        ]);
    }

    public function test_backfill_links_exact_normalized_names_and_is_idempotent(): void
    {
        $church = Church::create([
            'name' => 'Grace Baptist Church',
            'pastor' => 'Rev. Andrew Pastor',
        ]);
        $person = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);
        $person->ministryProfile()->create(['primary_role' => 'pastor']);
        $person->syncChurchAffiliationFromLegacy('pastor');

        $this->artisan('churches:backfill-senior-pastors', ['--dry-run' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('churches', [
            'id' => $church->id,
            'senior_pastor_id' => null,
            'pastor' => 'Rev. Andrew Pastor',
        ]);

        $this->artisan('churches:backfill-senior-pastors', ['--apply' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('churches', [
            'id' => $church->id,
            'senior_pastor_id' => $person->id,
            'pastor' => null,
        ]);

        $this->artisan('churches:backfill-senior-pastors', ['--apply' => true])
            ->assertSuccessful();

        $this->assertSame(1, Church::query()->where('senior_pastor_id', $person->id)->count());
    }

    public function test_backfill_promotes_a_unique_current_pastor_affiliation_to_canonical_link(): void
    {
        $church = Church::create(['name' => 'Affiliation Baptist Church']);
        $person = Person::create([
            'first_name' => 'Keith',
            'last_name' => 'McIntyre',
            'home_church_id' => $church->id,
        ]);
        $person->syncChurchAffiliationFromLegacy('pastor');

        $report = app(SeniorPastorMatcher::class)->analyze($church->refresh());

        $this->assertSame($person->id, $report['selected_person_id']);
        $this->assertSame('unique_current_pastor_affiliation', $report['match_reason']);
        $this->assertSame('high', $report['confidence']);

        $this->artisan('churches:backfill-senior-pastors', ['--dry-run' => true])
            ->expectsOutputToContain('"match_reason":"unique_current_pastor_affiliation"')
            ->assertSuccessful();

        $this->assertDatabaseHas('churches', [
            'id' => $church->id,
            'senior_pastor_id' => null,
        ]);

        $this->artisan('churches:backfill-senior-pastors', ['--apply' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('churches', [
            'id' => $church->id,
            'senior_pastor_id' => $person->id,
            'pastor' => null,
        ]);
    }

    public function test_pipedrive_archive_uses_external_person_ids_and_leaves_mismatches_for_review(): void
    {
        $archivePath = storage_path('framework/testing/pipedrive-senior-pastor-archive');
        File::deleteDirectory($archivePath);
        File::ensureDirectoryExists($archivePath.'/metadata');
        File::ensureDirectoryExists($archivePath.'/records');

        $church = Church::create([
            'name' => 'Archive Baptist Church',
            'pastor' => 'Legacy Source Name',
        ]);
        $mismatchChurch = Church::create(['name' => 'Mismatch Baptist Church']);
        $missingPersonChurch = Church::create(['name' => 'Missing Person Baptist Church']);
        $otherChurch = Church::create(['name' => 'Other Baptist Church']);
        $pastor = Person::create([
            'first_name' => 'Archive',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);
        $mismatchPerson = Person::create([
            'first_name' => 'Mismatch',
            'last_name' => 'Pastor',
            'home_church_id' => $otherChurch->id,
        ]);

        $church->externalReferences()->create(['source' => 'pipedrive', 'external_id' => '1001']);
        $mismatchChurch->externalReferences()->create(['source' => 'pipedrive', 'external_id' => '1002']);
        $missingPersonChurch->externalReferences()->create(['source' => 'pipedrive', 'external_id' => '1003']);
        $pastor->externalReferences()->create(['source' => 'pipedrive', 'external_id' => '2001']);
        $mismatchPerson->externalReferences()->create(['source' => 'pipedrive', 'external_id' => '2002']);

        File::put($archivePath.'/metadata/organizationFields.jsonl', json_encode([
            'name' => 'Pastor',
            'key' => 'pastor_source_key',
            'field_type' => 'people',
        ]).PHP_EOL);
        File::put($archivePath.'/records/organizations.jsonl', collect([
            ['id' => 1001, 'name' => 'Archive Baptist Church', 'pastor_source_key' => ['name' => 'Unrelated Source Label', 'value' => 2001]],
            ['id' => 1002, 'name' => 'Mismatch Baptist Church', 'pastor_source_key' => ['name' => 'Mismatch Pastor', 'value' => 2002]],
            ['id' => 1003, 'name' => 'Missing Person Baptist Church', 'pastor_source_key' => ['name' => 'Missing Pastor', 'value' => 2003]],
        ])->map(fn (array $row) => json_encode($row))->implode(PHP_EOL).PHP_EOL);
        File::put($archivePath.'/records/persons.jsonl', PHP_EOL);

        $this->artisan('churches:backfill-senior-pastors', [
            '--pipedrive-archive' => $archivePath,
            '--dry-run' => true,
        ])
            ->expectsOutputToContain('"match_reason":"pipedrive_external_person_id"')
            ->expectsOutputToContain('"review_reason":"pipedrive_person_home_church_mismatch"')
            ->expectsOutputToContain('"review_reason":"pipedrive_person_not_imported"')
            ->assertSuccessful();

        $this->assertDatabaseHas('churches', [
            'id' => $church->id,
            'senior_pastor_id' => null,
            'pastor' => 'Legacy Source Name',
        ]);

        $this->artisan('churches:backfill-senior-pastors', [
            '--pipedrive-archive' => $archivePath,
            '--apply' => true,
        ])->assertSuccessful();

        $this->assertDatabaseHas('churches', [
            'id' => $church->id,
            'senior_pastor_id' => $pastor->id,
            'pastor' => null,
        ]);
        $this->assertDatabaseHas('churches', [
            'id' => $mismatchChurch->id,
            'senior_pastor_id' => null,
        ]);
        $this->assertDatabaseHas('import_runs', [
            'type' => 'churches_senior_pastor_backfill',
            'source' => 'pipedrive_archive',
            'status' => 'completed',
        ]);

        File::deleteDirectory($archivePath);
    }

    public function test_church_views_link_to_the_current_person_record_and_search_uses_current_name(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $person = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);
        app(SeniorPastorAssignmentService::class)->assign($church, $person);
        $user = User::factory()->create();

        $this->assertSame([$church->id], Church::query()->search('Andrew Pastor')->pluck('id')->all());

        $this->actingAs($user)
            ->get(route('churches.show', $church))
            ->assertOk()
            ->assertSee('Andrew Pastor')
            ->assertSee(route('people.drawer', $person), false);

        $person->update(['first_name' => 'Jonathan']);

        $this->assertSame([], Church::query()->search('Andrew Pastor')->pluck('id')->all());
        $this->assertSame([$church->id], Church::query()->search('Jonathan Pastor')->pluck('id')->all());
    }

    public function test_home_church_transfer_clears_the_old_senior_pastor_assignment(): void
    {
        $oldChurch = Church::create(['name' => 'Old Baptist Church']);
        $newChurch = Church::create(['name' => 'New Baptist Church']);
        $person = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $oldChurch->id,
        ]);
        app(SeniorPastorAssignmentService::class)->assign($oldChurch, $person);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'church']), [
                'home_church_id' => $newChurch->id,
                'affiliation_change_mode' => 'correction',
            ])
            ->assertOk();

        $this->assertDatabaseHas('people', ['id' => $person->id, 'home_church_id' => $newChurch->id]);
        $this->assertDatabaseHas('churches', ['id' => $oldChurch->id, 'senior_pastor_id' => null]);
    }
}
