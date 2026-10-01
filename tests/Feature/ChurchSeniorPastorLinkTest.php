<?php

namespace Tests\Feature;

use App\Exceptions\SeniorPastorAssignmentException;
use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use App\Services\SeniorPastorAssignmentService;
use App\Services\SeniorPastorMatcher;
use App\Support\PermissionCatalog;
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
        $user = $this->churchViewer();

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

    public function test_person_profile_church_card_shows_the_linked_pastor(): void
    {
        $church = Church::create(['name' => 'Grace Baptist Church']);
        $pastor = Person::create([
            'first_name' => 'Andrew',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);
        $member = Person::create([
            'first_name' => 'Church',
            'last_name' => 'Member',
            'home_church_id' => $church->id,
        ]);
        app(SeniorPastorAssignmentService::class)->assign($church, $pastor);

        $this->actingAs($this->churchViewer())
            ->get(route('people.show', $member))
            ->assertOk()
            ->assertSee('Pastor:')
            ->assertSee('Andrew Pastor')
            ->assertSee(route('people.drawer', $pastor), false);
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
        $user = $this->peopleEditor();

        $this->actingAs($user)
            ->patch(route('people.drawer.fields.update', [$person, 'church']), [
                'home_church_id' => $newChurch->id,
                'affiliation_change_mode' => 'correction',
            ])
            ->assertOk();

        $this->assertDatabaseHas('people', ['id' => $person->id, 'home_church_id' => $newChurch->id]);
        $this->assertDatabaseHas('churches', ['id' => $oldChurch->id, 'senior_pastor_id' => null]);
    }

    public function test_church_update_transfers_a_new_senior_pastor_and_records_shared_transition_date(): void
    {
        $previousChurch = Church::create(['name' => 'Previous Baptist Church']);
        $newChurch = Church::create(['name' => 'New Baptist Church']);
        $outgoingPastor = Person::create([
            'first_name' => 'Outgoing',
            'last_name' => 'Pastor',
            'home_church_id' => $newChurch->id,
        ]);
        $incomingPastor = Person::create([
            'first_name' => 'Incoming',
            'last_name' => 'Pastor',
            'home_church_id' => $previousChurch->id,
        ]);
        $outgoingPastor->ministryProfile()->create(['primary_role' => 'pastor']);
        $outgoingPastor->syncChurchAffiliationFromLegacy('pastor');
        $incomingPastor->ministryProfile()->create(['primary_role' => 'associate_pastor']);
        $incomingPastor->syncChurchAffiliationFromLegacy('associate_pastor');
        $assignments = app(SeniorPastorAssignmentService::class);
        $assignments->assign($newChurch, $outgoingPastor);
        $assignments->assign($previousChurch, $incomingPastor);

        $this->actingAs($this->churchAndPeopleEditor())
            ->put(route('churches.update', $newChurch), [
                'name' => $newChurch->name,
                'senior_pastor_id' => $incomingPastor->id,
                'senior_pastor_transition_confirmed' => '1',
                'senior_pastor_ministry_role' => 'pastor',
                'previous_senior_pastor_ministry_role' => 'member',
                'senior_pastor_started_year' => 2026,
                'senior_pastor_started_month' => 8,
            ])
            ->assertRedirect(route('churches.show', $newChurch));

        $this->assertDatabaseHas('people', [
            'id' => $incomingPastor->id,
            'home_church_id' => $newChurch->id,
        ]);
        $this->assertDatabaseHas('ministry_profiles', [
            'person_id' => $incomingPastor->id,
            'primary_role' => 'pastor',
        ]);
        $this->assertDatabaseHas('churches', [
            'id' => $previousChurch->id,
            'senior_pastor_id' => null,
        ]);
        $this->assertDatabaseHas('churches', [
            'id' => $newChurch->id,
            'senior_pastor_id' => $incomingPastor->id,
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $incomingPastor->id,
            'church_id' => $previousChurch->id,
            'role' => 'associate_pastor',
            'ended_at' => '2026-08-01 00:00:00',
            'ended_at_precision' => 'month',
            'is_current' => false,
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $incomingPastor->id,
            'church_id' => $newChurch->id,
            'role' => 'pastor',
            'started_at' => '2026-08-01 00:00:00',
            'started_at_precision' => 'month',
            'is_current' => true,
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $outgoingPastor->id,
            'church_id' => $newChurch->id,
            'role' => 'pastor',
            'ended_at' => '2026-08-01 00:00:00',
            'ended_at_precision' => 'month',
            'is_current' => false,
        ]);
        $this->assertDatabaseMissing('ministry_profiles', [
            'person_id' => $outgoingPastor->id,
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $outgoingPastor->id,
            'church_id' => $newChurch->id,
            'role' => 'member',
            'started_at' => '2026-08-01 00:00:00',
            'started_at_precision' => 'month',
            'is_current' => true,
            'is_primary' => true,
        ]);
    }

    public function test_church_update_uses_the_confirmed_editable_ministry_role(): void
    {
        $church = Church::create(['name' => 'Role Choice Baptist Church']);
        $person = Person::create([
            'first_name' => 'Role',
            'last_name' => 'Choice',
            'home_church_id' => $church->id,
        ]);
        $person->ministryProfile()->create(['primary_role' => 'associate_pastor']);
        $person->syncChurchAffiliationFromLegacy('associate_pastor');

        $this->actingAs($this->churchAndPeopleEditor())
            ->put(route('churches.update', $church), [
                'name' => $church->name,
                'senior_pastor_id' => $person->id,
                'senior_pastor_transition_confirmed' => '1',
                'senior_pastor_ministry_role' => 'director',
                'senior_pastor_started_year' => 2025,
            ])
            ->assertRedirect(route('churches.show', $church));

        $this->assertDatabaseHas('ministry_profiles', [
            'person_id' => $person->id,
            'primary_role' => 'director',
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $person->id,
            'church_id' => $church->id,
            'role' => 'director',
            'started_at' => '2025-01-01 00:00:00',
            'started_at_precision' => 'year',
            'is_current' => true,
            'is_primary' => true,
        ]);
    }

    public function test_church_update_can_move_the_outgoing_pastor_to_a_new_home_church(): void
    {
        $incomingChurch = Church::create(['name' => 'Incoming Pastor Church']);
        $targetChurch = Church::create(['name' => 'Transition Target Church']);
        $outgoingChurch = Church::create(['name' => 'Outgoing Pastor Church']);
        $outgoingPastor = Person::create([
            'first_name' => 'Moving',
            'last_name' => 'Pastor',
            'home_church_id' => $targetChurch->id,
        ]);
        $incomingPastor = Person::create([
            'first_name' => 'New',
            'last_name' => 'Pastor',
            'home_church_id' => $incomingChurch->id,
        ]);
        $outgoingPastor->ministryProfile()->create(['primary_role' => 'pastor']);
        $outgoingPastor->syncChurchAffiliationFromLegacy('pastor');
        $incomingPastor->ministryProfile()->create(['primary_role' => 'pastor']);
        $incomingPastor->syncChurchAffiliationFromLegacy('pastor');
        $assignments = app(SeniorPastorAssignmentService::class);
        $assignments->assign($targetChurch, $outgoingPastor);

        $this->actingAs($this->churchAndPeopleEditor())
            ->put(route('churches.update', $targetChurch), [
                'name' => $targetChurch->name,
                'senior_pastor_id' => $incomingPastor->id,
                'senior_pastor_transition_confirmed' => '1',
                'senior_pastor_ministry_role' => 'pastor',
                'previous_senior_pastor_ministry_role' => 'pastor',
                'previous_senior_pastor_changes_church' => '1',
                'previous_senior_pastor_home_church_id' => $outgoingChurch->id,
                'senior_pastor_started_year' => 2026,
                'senior_pastor_started_month' => 9,
                'senior_pastor_started_day' => 1,
            ])
            ->assertRedirect(route('churches.show', $targetChurch));

        $this->assertDatabaseHas('churches', [
            'id' => $targetChurch->id,
            'senior_pastor_id' => $incomingPastor->id,
        ]);
        $this->assertDatabaseHas('people', [
            'id' => $outgoingPastor->id,
            'home_church_id' => $outgoingChurch->id,
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $outgoingPastor->id,
            'church_id' => $targetChurch->id,
            'role' => 'pastor',
            'ended_at' => '2026-09-01 00:00:00',
            'ended_at_precision' => 'day',
            'is_current' => false,
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $outgoingPastor->id,
            'church_id' => $outgoingChurch->id,
            'role' => 'pastor',
            'started_at' => '2026-09-01 00:00:00',
            'started_at_precision' => 'day',
            'is_current' => true,
            'is_primary' => true,
        ]);
    }

    public function test_church_update_allows_an_unknown_transition_date(): void
    {
        $previousChurch = Church::create(['name' => 'Unknown Date Previous Church']);
        $newChurch = Church::create(['name' => 'Unknown Date New Church']);
        $outgoingPastor = Person::create([
            'first_name' => 'Unknown Date Outgoing',
            'last_name' => 'Pastor',
            'home_church_id' => $newChurch->id,
        ]);
        $incomingPastor = Person::create([
            'first_name' => 'Unknown Date Incoming',
            'last_name' => 'Pastor',
            'home_church_id' => $previousChurch->id,
        ]);
        $outgoingPastor->ministryProfile()->create(['primary_role' => 'pastor']);
        $outgoingPastor->syncChurchAffiliationFromLegacy('pastor');
        $incomingPastor->ministryProfile()->create(['primary_role' => 'associate_pastor']);
        $incomingPastor->syncChurchAffiliationFromLegacy('associate_pastor');
        $assignments = app(SeniorPastorAssignmentService::class);
        $assignments->assign($newChurch, $outgoingPastor);
        $assignments->assign($previousChurch, $incomingPastor);

        $this->actingAs($this->churchAndPeopleEditor())
            ->put(route('churches.update', $newChurch), [
                'name' => $newChurch->name,
                'senior_pastor_id' => $incomingPastor->id,
                'senior_pastor_transition_confirmed' => '1',
                'senior_pastor_ministry_role' => 'pastor',
                'previous_senior_pastor_ministry_role' => 'pastor_emeritus',
                'senior_pastor_started_unknown' => '1',
                'senior_pastor_started_year' => 1999,
            ])
            ->assertRedirect(route('churches.show', $newChurch));

        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $incomingPastor->id,
            'church_id' => $previousChurch->id,
            'ended_at' => null,
            'ended_at_precision' => null,
            'is_current' => false,
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $incomingPastor->id,
            'church_id' => $newChurch->id,
            'role' => 'pastor',
            'started_at' => null,
            'started_at_precision' => null,
            'is_current' => true,
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $outgoingPastor->id,
            'church_id' => $newChurch->id,
            'ended_at' => null,
            'ended_at_precision' => null,
            'is_current' => false,
        ]);
        $this->assertDatabaseHas('ministry_profiles', [
            'person_id' => $outgoingPastor->id,
            'primary_role' => 'pastor_emeritus',
        ]);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => $outgoingPastor->id,
            'church_id' => $newChurch->id,
            'role' => 'pastor_emeritus',
            'started_at' => null,
            'started_at_precision' => null,
            'is_current' => true,
            'is_primary' => true,
        ]);
    }

    public function test_church_update_requires_transition_confirmation_and_date(): void
    {
        $oldChurch = Church::create(['name' => 'Unchanged Home Church']);
        $newChurch = Church::create(['name' => 'Unchanged Target Church']);
        $person = Person::create([
            'first_name' => 'Not',
            'last_name' => 'Moved',
            'home_church_id' => $oldChurch->id,
        ]);
        $outgoingPastor = Person::create([
            'first_name' => 'Still',
            'last_name' => 'Assigned',
            'home_church_id' => $newChurch->id,
        ]);
        app(SeniorPastorAssignmentService::class)->assign($newChurch, $outgoingPastor);

        $this->actingAs($this->churchAndPeopleEditor())
            ->from(route('churches.edit', $newChurch))
            ->put(route('churches.update', $newChurch), [
                'name' => $newChurch->name,
                'senior_pastor_id' => $person->id,
                'senior_pastor_ministry_role' => 'pastor',
                'previous_senior_pastor_changes_church' => '1',
            ])
            ->assertRedirect(route('churches.edit', $newChurch))
            ->assertSessionHasErrors([
                'senior_pastor_transition_confirmed',
                'previous_senior_pastor_ministry_role',
                'previous_senior_pastor_home_church_id',
                'senior_pastor_started_year',
            ]);

        $this->withHeader('HX-Request', 'true')
            ->put(route('churches.update', $newChurch), [
                'name' => $newChurch->name,
                'senior_pastor_id' => $person->id,
                'senior_pastor_ministry_role' => 'pastor',
            ])
            ->assertUnprocessable()
            ->assertSee('Confirm the senior pastor transition before saving.');

        $this->assertDatabaseHas('people', [
            'id' => $person->id,
            'home_church_id' => $oldChurch->id,
        ]);
        $this->assertDatabaseHas('churches', [
            'id' => $newChurch->id,
            'senior_pastor_id' => $outgoingPastor->id,
        ]);
    }

    public function test_church_edit_and_person_search_expose_transition_context(): void
    {
        $homeChurch = Church::create(['name' => 'Context Home Church']);
        $targetChurch = Church::create(['name' => 'Context Target Church']);
        $person = Person::create([
            'first_name' => 'Context',
            'last_name' => 'Pastor',
            'home_church_id' => $homeChurch->id,
        ]);
        $person->ministryProfile()->create(['primary_role' => 'associate_pastor']);
        $outgoingPastor = Person::create([
            'first_name' => 'Current',
            'last_name' => 'Pastor',
            'home_church_id' => $targetChurch->id,
        ]);
        $outgoingPastor->ministryProfile()->create(['primary_role' => 'pastor']);
        $outgoingPastor->syncChurchAffiliationFromLegacy('pastor');
        app(SeniorPastorAssignmentService::class)->assign($targetChurch, $outgoingPastor);
        $user = User::factory()->withPermissions(PermissionCatalog::CHURCHES_EDIT)->create();

        $this->actingAs($user)
            ->get(route('churches.edit', $targetChurch))
            ->assertOk()
            ->assertSee('<template x-teleport="body">', false)
            ->assertSee('form="church-edit-form"', false)
            ->assertSee('Confirm Transition')
            ->assertSee('Became senior pastor')
            ->assertSee('Date unknown')
            ->assertSee('New role for Current Pastor')
            ->assertSee('Defaults to Member')
            ->assertSee("Also change Current's home church", false)
            ->assertSee('New home church')
            ->assertSee('seniorPastorTransition', false);

        $this->actingAs($user)
            ->get(route('search.people.options', ['q' => 'Context Pastor']))
            ->assertOk()
            ->assertSee('data-home-church-name="Context Home Church"', false)
            ->assertSee('data-ministry-role="associate_pastor"', false)
            ->assertSee('data-ministry-role-label="Associate Pastor"', false);
    }

    private function churchViewer(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::CHURCHES_VIEW)->create();
    }

    private function peopleEditor(): User
    {
        return User::factory()->withPermissions(PermissionCatalog::PEOPLE_EDIT)->create();
    }

    private function churchAndPeopleEditor(): User
    {
        return User::factory()->withPermissions([
            PermissionCatalog::CHURCHES_EDIT,
            PermissionCatalog::PEOPLE_EDIT,
        ])->create();
    }
}
