<?php

namespace Tests\Feature;

use App\Jobs\RunCodaProspectImport;
use App\Models\Campaign;
use App\Models\CampaignMember;
use App\Models\CampaignStageEvent;
use App\Models\Church;
use App\Models\ExternalReference;
use App\Models\ImportReviewItem;
use App\Models\ImportRun;
use App\Models\Note;
use App\Models\Person;
use App\Models\User;
use App\Services\CampaignMemberService;
use App\Services\CodaClient;
use App\Services\CodaProspectImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CodaProspectImporterTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_admin_can_open_coda_import_and_review_drawer(): void
    {
        $campaign = $this->campaign();
        $admin = User::factory()->create();
        Role::findOrCreate('system_admin');
        $admin->assignRole('system_admin');
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'completed', 'summary' => ['campaign_id' => $campaign->id]]);
        $run->reviewItems()->create([
            'type' => ImportReviewItem::TYPE_CODA_PROSPECT,
            'source_key' => 'row:test', 'source_id' => 'test', 'status' => 'pending', 'proposed_action' => 'create_person',
            'source_payload' => ['first_name' => 'Review', 'last_name' => 'Person'], 'warnings' => ['Review required.'],
        ]);

        $this->actingAs($admin)->get(route('import.coda-prospects.index'))->assertOk()->assertSee('Coda Prospect Import');
        $this->actingAs($admin)->get(route('import.pipedrive.runs.drawer', $run))->assertOk()->assertSee('Review Person')->assertSee('Import reviewed rows');
    }

    public function test_dry_run_is_domain_read_only_and_reconciliation_is_reproducible(): void
    {
        $campaign = $this->campaign();
        Person::create(['first_name' => 'Exact', 'last_name' => 'Match', 'email' => 'exact@example.test']);
        Person::create(['first_name' => 'Ambiguous', 'last_name' => 'One', 'phone' => '8475550188']);
        Person::create(['first_name' => 'Ambiguous', 'last_name' => 'Two', 'phone' => '8475550188']);
        $rows = [
            ['id' => 'row_exact', 'values' => ['First Name' => 'Exact', 'Last Name' => 'Match', 'Email' => 'exact@example.test']],
            ['id' => 'row_new', 'values' => ['First Name' => 'New', 'Last Name' => 'Person', 'Phone' => '847-555-0199']],
            ['id' => 'row_ambiguous', 'values' => ['First Name' => 'Ambiguous', 'Last Name' => 'Person', 'Phone' => '847-555-0188']],
            ['id' => 'row_invalid', 'values' => ['First Name' => 'Invalid']],
        ];
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(CodaProspectImporter::class)->import($rows, $campaign, true, $run);
        $repeatRun = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'running']);
        $repeat = app(CodaProspectImporter::class)->import($rows, $campaign, true, $repeatRun);

        $this->assertSame(4, $summary['source_rows']);
        $this->assertSame(4, $summary['reconciled_rows']);
        $this->assertSame($summary, $repeat);
        $this->assertSame(1, $summary['exact_matches']);
        $this->assertSame(1, $summary['proposed_creates']);
        $this->assertSame(1, $summary['reviews']);
        $this->assertSame(1, $summary['invalid']);
        $this->assertDatabaseCount('campaign_members', 0);
        $this->assertDatabaseCount('activities', 0);
        $this->assertDatabaseCount('notes', 0);
    }

    public function test_import_maps_campaign_context_call_note_assignment_and_suppression_idempotently(): void
    {
        $campaign = $this->campaign();
        $person = Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test', 'phone' => '8475550100']);
        $caller = User::factory()->create(['name' => 'Caller One', 'first_name' => 'Caller', 'last_name' => 'One']);
        $campaign->callers()->attach($caller->id);
        $rows = [[
            'id' => 'row_123',
            'values' => [
                'First Name' => 'John', 'Last Name' => 'Smith', 'Email' => 'john@example.test', 'Assigned To' => 'Caller One',
                'Verbal Status' => 'Yes', 'Last Call Date' => '2026-07-20 10:00:00', 'Follow Up Date' => '2026-08-01 09:00:00',
                'Call Notes' => 'Plans to attend.', 'Notes' => 'Alumni contact.', 'Alumni Year' => 2004,
                'Prior Attendance' => '2024, 2025', 'Spouse Name' => 'Jane', 'Do Not Call' => 'Yes',
            ],
        ]];
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(CodaProspectImporter::class)->import($rows, $campaign, false, $run);
        $repeatRun = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);
        $repeat = app(CodaProspectImporter::class)->import($rows, $campaign, false, $repeatRun);

        $member = CampaignMember::firstOrFail();
        $this->assertSame(1, $summary['exact_matches']);
        $this->assertSame($person->id, $member->person_id);
        $this->assertSame(2004, $member->context['alumni_year']);
        $this->assertSame('2024, 2025', $member->context['prior_attendance']);
        $this->assertNotNull($member->suppressed_at);
        $this->assertSame($caller->id, $member->currentAssignment->user_id);
        $this->assertDatabaseCount('activities', 1);
        $this->assertDatabaseCount('notes', 1);
        $this->assertDatabaseCount('campaign_members', 1);
        $this->assertDatabaseHas('external_references', ['source' => 'coda_old_paths', 'external_id' => 'row:row_123', 'referencable_type' => CampaignMember::class]);
        $this->assertDatabaseHas('external_references', ['source' => 'coda_old_paths', 'referencable_type' => Note::class]);
        $this->assertSame(1, ExternalReference::where('external_id', 'row:row_123')->count());
        $this->assertSame(0, $repeat['assignments_applied']);
        $this->assertSame(0, $repeat['calls_created']);
        $this->assertSame(0, $repeat['notes_created']);
        $this->assertSame(0, $repeat['suppressed']);
    }

    public function test_exact_phone_match_checks_nonpreferred_typed_number_without_overwriting_numbers(): void
    {
        $campaign = $this->campaign();
        $person = Person::create([
            'first_name' => 'Typed',
            'last_name' => 'Contact',
            'mobile_phone' => '847-555-0100',
            'home_phone' => '847-555-0199',
            'preferred_phone_type' => 'mobile',
        ]);
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(CodaProspectImporter::class)->import([[
            'id' => 'typed-phone',
            'values' => ['First Name' => 'Typed', 'Last Name' => 'Contact', 'Phone' => '847-555-0199'],
        ]], $campaign, false, $run);

        $this->assertSame(1, $summary['exact_matches']);
        $this->assertSame($person->id, CampaignMember::firstOrFail()->person_id);
        $this->assertSame('8475550100', $person->refresh()->mobile_phone);
        $this->assertSame('8475550199', $person->home_phone);
        $this->assertSame('8475550100', $person->phone);
    }

    public function test_status_mapping_is_explicit_and_unknown_statuses_require_review(): void
    {
        $campaign = $this->campaign();
        $lastNames = ['Zero', 'One', 'Two', 'Three'];
        foreach (['No Answer', 'Not Contacted', 'No', 'Something New'] as $index => $status) {
            Person::create(['first_name' => 'Status', 'last_name' => $lastNames[$index], 'email' => "status{$index}@example.test"]);
        }
        $rows = collect(['No Answer', 'Not Contacted', 'No', 'Something New'])->map(fn (string $status, int $index) => [
            'id' => 'status_'.$index,
            'values' => ['First Name' => 'Status', 'Last Name' => $lastNames[$index], 'Email' => "status{$index}@example.test", 'Verbal Status' => $status],
        ])->all();
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(CodaProspectImporter::class)->import($rows, $campaign, false, $run);

        $stages = CampaignMember::query()->with('currentStage')->orderBy('person_id')->get()->pluck('currentStage.key')->all();
        $this->assertSame(['attempted', 'not_contacted', 'verbal_no'], $stages);
        $this->assertSame(1, $summary['reviews']);
        $this->assertDatabaseHas('import_review_items', ['source_id' => 'status_3', 'status' => 'pending']);
    }

    public function test_conflicting_name_and_contact_identity_requires_review(): void
    {
        $campaign = $this->campaign();
        Person::create(['first_name' => 'Actual', 'last_name' => 'Person', 'email' => 'identity@example.test']);
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(CodaProspectImporter::class)->import([[
            'id' => 'conflict',
            'values' => ['First Name' => 'Different', 'Last Name' => 'Name', 'Email' => 'identity@example.test'],
        ]], $campaign, false, $run);

        $this->assertSame(1, $summary['reviews']);
        $this->assertDatabaseCount('campaign_members', 0);
        $this->assertStringContainsString('conflicts', ImportReviewItem::firstOrFail()->warnings[0]);
    }

    public function test_conflicting_email_and_phone_signals_require_review_even_when_only_one_matches(): void
    {
        $campaign = $this->campaign();
        Person::create([
            'first_name' => 'Actual', 'last_name' => 'Person', 'email' => 'identity@example.test', 'phone' => '8475550100',
        ]);
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(CodaProspectImporter::class)->import([[
            'id' => 'contact-conflict',
            'values' => [
                'First Name' => 'Actual', 'Last Name' => 'Person', 'Email' => 'identity@example.test', 'Phone' => '847-555-0199',
            ],
        ]], $campaign, false, $run);

        $this->assertSame(1, $summary['reviews']);
        $this->assertDatabaseCount('campaign_members', 0);
        $this->assertStringContainsString('source phone', implode(' ', ImportReviewItem::firstOrFail()->warnings));
    }

    public function test_existing_campaign_member_gets_mapped_stage_and_accurate_counters(): void
    {
        $campaign = $this->campaign();
        $person = Person::create(['first_name' => 'Existing', 'last_name' => 'Member', 'email' => 'existing@example.test']);
        $member = app(CampaignMemberService::class)->addMember($campaign, $person);
        ExternalReference::create([
            'source' => 'coda_old_paths', 'external_id' => 'row:existing', 'referencable_type' => CampaignMember::class,
            'referencable_id' => $member->id,
        ]);
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(CodaProspectImporter::class)->import([[
            'id' => 'existing',
            'values' => ['First Name' => 'Existing', 'Last Name' => 'Member', 'Verbal Status' => 'Yes'],
        ]], $campaign, false, $run);

        $this->assertSame('verbal_yes', $member->fresh()->currentStage->key);
        $this->assertSame(1, $summary['external_reference_matches']);
        $this->assertSame(1, $summary['updated_members']);
        $this->assertSame(0, $summary['created_members']);
        $this->assertSame(1, CampaignStageEvent::where('campaign_member_id', $member->id)->where('to_stage_id', $member->fresh()->current_stage_id)->count());
    }

    public function test_existing_campaign_member_uses_approved_church_review_for_home_church(): void
    {
        $campaign = $this->campaign();
        $person = Person::create(['first_name' => 'Existing', 'last_name' => 'Review']);
        $member = app(CampaignMemberService::class)->addMember($campaign, $person);
        ExternalReference::create([
            'source' => 'coda_old_paths', 'external_id' => 'row:existing-review', 'referencable_type' => CampaignMember::class,
            'referencable_id' => $member->id,
        ]);
        $firstChurch = Church::create(['name' => 'Review Church', 'address_city' => 'Town', 'address_state' => 'IL']);
        Church::create(['name' => 'Review Church', 'address_city' => 'Town', 'address_state' => 'IL']);
        $row = [
            'id' => 'existing-review',
            'values' => [
                'First Name' => 'Existing', 'Last Name' => 'Review', 'Church' => 'Review Church',
                'Church City' => 'Town', 'Church State' => 'IL',
            ],
        ];
        $reviewRun = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'running']);
        app(CodaProspectImporter::class)->import([$row], $campaign, true, $reviewRun);
        $decision = ImportReviewItem::firstOrFail();
        $decision->update(['status' => 'approved', 'selected_action' => 'match_church', 'selected_church_id' => $firstChurch->id]);
        $importRun = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(CodaProspectImporter::class)->import([$row], $campaign, false, $importRun, $reviewRun);

        $this->assertSame(1, $summary['external_reference_matches']);
        $this->assertSame(0, $summary['reviews']);
        $this->assertSame($firstChurch->id, $person->fresh()->home_church_id);
        $this->assertNotNull($decision->fresh()->applied_at);
    }

    public function test_source_ids_are_validated_before_import_writes(): void
    {
        $campaign = $this->campaign();
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        try {
            app(CodaProspectImporter::class)->import([
                ['id' => 'duplicate', 'values' => ['First Name' => 'First', 'Last Name' => 'Row']],
                ['id' => 'duplicate', 'values' => ['First Name' => 'Second', 'Last Name' => 'Row']],
            ], $campaign, false, $run);
            $this->fail('Expected duplicate source rows to be rejected.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('duplicate row ID', $exception->getMessage());
        }

        $this->assertDatabaseCount('campaign_members', 0);
        $this->assertDatabaseCount('import_review_items', 0);
        $this->assertNull($run->fresh()->summary);
    }

    public function test_approved_creation_and_applied_timestamp_commit_together_and_reject_changed_replay(): void
    {
        $campaign = $this->campaign();
        $row = ['id' => 'approved', 'updatedAt' => '2026-07-20T10:00:00Z', 'values' => ['First Name' => 'Approved', 'Last Name' => 'Person']];
        $reviewRun = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'running']);
        app(CodaProspectImporter::class)->import([$row], $campaign, true, $reviewRun);
        $decision = ImportReviewItem::firstOrFail();
        $decision->update(['status' => 'approved', 'selected_action' => 'create_person']);
        $importRun = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(CodaProspectImporter::class)->import([$row], $campaign, false, $importRun, $reviewRun);

        $this->assertSame(1, $summary['created_people']);
        $this->assertNotNull($decision->fresh()->applied_at);
        $this->assertNotNull($decision->fresh()->selected_person_id);
        $changedRun = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);
        $changed = app(CodaProspectImporter::class)->import([[...$row, 'values' => ['First Name' => 'Changed', 'Last Name' => 'Person']]], $campaign, false, $changedRun, $reviewRun);
        $this->assertSame(1, $changed['reviews']);
    }

    public function test_coda_client_rejects_malformed_pages_and_repeated_tokens(): void
    {
        config()->set('services.coda', [
            'api_token' => 'token', 'old_paths_doc_id' => 'doc', 'old_paths_prospects_table_id' => 'table', 'api_url' => 'https://coda.test/apis/v1',
        ]);
        Http::fakeSequence()
            ->push(['items' => [], 'nextPageToken' => 'repeat'])
            ->push(['items' => [], 'nextPageToken' => 'repeat']);

        $this->expectExceptionMessage('repeated pagination token');
        app(CodaClient::class)->prospectRows();
    }

    public function test_coda_client_rejects_malformed_page_shape(): void
    {
        config()->set('services.coda', [
            'api_token' => 'token', 'old_paths_doc_id' => 'doc', 'old_paths_prospects_table_id' => 'table', 'api_url' => 'https://coda.test/apis/v1',
        ]);
        Http::fake(['*' => Http::response(['items' => 'not-a-list'])]);

        $this->expectExceptionMessage('malformed rows page');
        app(CodaClient::class)->prospectRows();
    }

    public function test_command_rejects_malformed_files_and_empty_ids_before_creating_a_run(): void
    {
        $campaign = $this->campaign();
        Storage::disk('local')->put('coda-invalid.json', '{not json');
        Storage::disk('local')->put('coda-invalid.csv', "Coda Row ID,First Name,Last Name\n,Missing,Identifier\n");
        Storage::disk('local')->put('coda-malformed.csv', "Coda Row ID,First Name,Last Name\nrow-1,Missing Column\n");

        try {
            $this->artisan('campaigns:import-coda-prospects', ['--campaign' => $campaign->id, '--file' => Storage::disk('local')->path('coda-invalid.json')])
                ->assertFailed();
            $this->artisan('campaigns:import-coda-prospects', ['--campaign' => $campaign->id, '--file' => Storage::disk('local')->path('coda-invalid.csv')])
                ->assertFailed();
            $this->artisan('campaigns:import-coda-prospects', ['--campaign' => $campaign->id, '--file' => Storage::disk('local')->path('coda-malformed.csv')])
                ->assertFailed();
            $this->assertDatabaseCount('import_runs', 0);
        } finally {
            Storage::disk('local')->delete(['coda-invalid.json', 'coda-invalid.csv', 'coda-malformed.csv']);
        }
    }

    public function test_approved_replay_uses_review_runs_pinned_local_source(): void
    {
        $campaign = $this->campaign();
        $row = ['id' => 'pinned', 'updatedAt' => '2026-07-20T10:00:00Z', 'values' => ['First Name' => 'Pinned', 'Last Name' => 'Person']];
        Storage::disk('local')->put('coda-pinned.json', json_encode([$row], JSON_THROW_ON_ERROR));
        $path = Storage::disk('local')->path('coda-pinned.json');
        $reviewRun = ImportRun::create([
            'type' => 'coda_prospects', 'mode' => 'dry-run', 'source' => 'file', 'status' => 'completed', 'archive_path' => $path,
            'summary' => ['campaign_id' => $campaign->id],
        ]);
        app(CodaProspectImporter::class)->import([$row], $campaign, true, $reviewRun);
        ImportReviewItem::firstOrFail()->update(['status' => 'approved', 'selected_action' => 'create_person']);
        Http::preventStrayRequests();

        try {
            $this->artisan('campaigns:import-coda-prospects', ['--campaign' => $campaign->id, '--review-run-id' => $reviewRun->id])
                ->assertSuccessful();
            $this->assertDatabaseHas('people', ['first_name' => 'Pinned', 'last_name' => 'Person']);
        } finally {
            Storage::disk('local')->delete('coda-pinned.json');
        }
    }

    public function test_job_does_not_overwrite_cancellation_after_command_returns(): void
    {
        $campaign = $this->campaign();
        $run = ImportRun::create([
            'type' => 'coda_prospects', 'mode' => 'import', 'source' => 'api', 'status' => 'queued', 'summary' => ['campaign_id' => $campaign->id],
        ]);
        Artisan::shouldReceive('call')->once()->andReturnUsing(function () use ($run): int {
            $run->update(['status' => 'canceled']);

            return 0;
        });

        (new RunCodaProspectImport($run->id))->handle();

        $this->assertSame('canceled', $run->fresh()->status);
        $this->assertNull($run->fresh()->finished_at);
    }

    public function test_canceled_run_stops_between_rows(): void
    {
        $campaign = $this->campaign();
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);
        ImportReviewItem::created(function () use ($run): void {
            $run->update(['status' => 'canceled']);
        });

        $summary = app(CodaProspectImporter::class)->import([
            ['id' => 'first', 'values' => ['First Name' => 'First', 'Last Name' => 'Person']],
            ['id' => 'second', 'values' => ['First Name' => 'Second', 'Last Name' => 'Person']],
        ], $campaign, false, $run);

        $this->assertSame(1, $summary['source_rows']);
        $this->assertSame('canceled', $run->fresh()->status);
        $this->assertDatabaseCount('import_review_items', 1);
    }

    public function test_api_dry_run_pins_source_and_unreviewed_cli_import_is_rejected(): void
    {
        $campaign = $this->campaign();
        config()->set('services.coda', [
            'api_token' => 'token', 'old_paths_doc_id' => 'doc', 'old_paths_prospects_table_id' => 'table', 'api_url' => 'https://coda.test/apis/v1',
        ]);
        Http::fake(['*' => Http::response([
            'items' => [['id' => 'api-row', 'values' => ['First Name' => 'API', 'Last Name' => 'Person']]],
            'nextPageToken' => null,
        ])]);
        $run = ImportRun::create([
            'type' => 'coda_prospects', 'mode' => 'dry-run', 'source' => 'api', 'status' => 'running',
            'summary' => ['campaign_id' => $campaign->id],
        ]);

        try {
            $this->artisan('campaigns:import-coda-prospects', [
                '--campaign' => $campaign->id, '--dry-run' => true, '--import-run-id' => $run->id,
            ])->assertSuccessful();

            $archivePath = $run->fresh()->archive_path;
            $this->assertNotNull($archivePath);
            $this->assertFileExists($archivePath);
            $this->assertSame('api-row', json_decode(file_get_contents($archivePath), true, flags: JSON_THROW_ON_ERROR)[0]['id']);
            $this->artisan('campaigns:import-coda-prospects', ['--campaign' => $campaign->id])->assertFailed();
        } finally {
            if ($run->fresh()->archive_path) {
                @unlink($run->fresh()->archive_path);
            }
        }
    }

    public function test_changed_source_can_return_to_a_prior_stage_without_replay_collision(): void
    {
        $campaign = $this->campaign();
        Person::create(['first_name' => 'Stage', 'last_name' => 'Roundtrip', 'email' => 'roundtrip@example.test']);
        $importer = app(CodaProspectImporter::class);
        foreach ([['one', 'Yes'], ['two', 'No'], ['three', 'Yes']] as [$version, $status]) {
            $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);
            $importer->import([[
                'id' => 'roundtrip', 'updatedAt' => $version,
                'values' => ['First Name' => 'Stage', 'Last Name' => 'Roundtrip', 'Email' => 'roundtrip@example.test', 'Verbal Status' => $status],
            ]], $campaign, false, $run);
        }

        $member = CampaignMember::firstOrFail();
        $this->assertSame('verbal_yes', $member->currentStage->key);
        $this->assertSame(3, $member->stageEvents()->count());
    }

    public function test_identity_approval_does_not_bypass_unknown_status_review(): void
    {
        $campaign = $this->campaign();
        $row = [
            'id' => 'unknown-status',
            'values' => ['First Name' => 'Unknown', 'Last Name' => 'Status', 'Verbal Status' => 'Needs Clarification'],
        ];
        $reviewRun = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'running']);
        app(CodaProspectImporter::class)->import([$row], $campaign, true, $reviewRun);
        $decision = ImportReviewItem::firstOrFail();
        $decision->update(['status' => 'approved', 'selected_action' => 'create_person']);
        $importRun = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(CodaProspectImporter::class)->import([$row], $campaign, false, $importRun, $reviewRun);

        $this->assertSame(1, $summary['reviews']);
        $this->assertDatabaseCount('people', 0);
        $this->assertDatabaseCount('campaign_members', 0);
        $this->assertNull($decision->fresh()->applied_at);
    }

    public function test_live_coda_column_names_map_to_campaign_fields(): void
    {
        $campaign = $this->campaign();
        $person = Person::create(['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.test']);
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        app(CodaProspectImporter::class)->import([[
            'id' => 'live-columns',
            'values' => [
                'Name' => 'Doe, Jane',
                'Email' => 'jane@example.test',
                '2025 Verbal' => 'YES!',
                'Date Last Called' => '2025-09-10',
                'Pre-conf Call Result' => 'Spoke with prospect.',
                'PBC Grad Year' => '2004',
                "Attended '23" => 'All Week',
                "Attended '24" => 'No',
                'Bio' => 'Historical campaign context.',
                "Comments from '23" => 'Prior note.',
            ],
        ]], $campaign, false, $run);

        $member = CampaignMember::firstOrFail();
        $this->assertSame($person->id, $member->person_id);
        $this->assertSame('verbal_yes', $member->currentStage->key);
        $this->assertSame(2004, $member->context['alumni_year']);
        $this->assertSame('2023: All Week', $member->context['prior_attendance']);
        $this->assertDatabaseHas('activities', ['body' => 'Spoke with prospect.']);
        $this->assertDatabaseHas('notes', ['body' => "Bio:\nHistorical campaign context.\n\n2023 comments:\nPrior note."]);
    }

    public function test_coda_church_display_and_unmatched_caller_use_safe_fallback(): void
    {
        $campaign = $this->campaign();
        $church = Church::create(['name' => 'Example Baptist Church', 'address_city' => 'Elgin', 'address_state' => 'IL']);
        Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test', 'home_church_id' => $church->id]);
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(CodaProspectImporter::class)->import([[
            'id' => 'church-display',
            'values' => [
                'Name' => 'John Smith', 'Email' => 'john@example.test',
                'Church' => 'Example BC (Elgin, IL)', 'Assigned To' => 'Missing Caller',
            ],
        ]], $campaign, false, $run);

        $member = CampaignMember::firstOrFail();
        $this->assertSame(1, $summary['exact_matches']);
        $this->assertSame(1, $summary['assignment_fallbacks']);
        $this->assertSame($church->id, $member->person->home_church_id);
        $this->assertFalse(Schema::hasColumn('campaign_members', 'church_id'));
        $this->assertSame('Missing Caller', $member->context['source_assignee']);
        $this->assertNull($member->currentAssignment);
        $this->assertDatabaseCount('import_review_items', 0);
    }

    public function test_coda_church_display_without_parentheses_matches_exact_composite(): void
    {
        $campaign = $this->campaign();
        $church = Church::create(['name' => 'Fairhaven Baptist Church', 'address_city' => 'Chesterton', 'address_state' => 'IN']);
        Person::create(['first_name' => 'Jane', 'last_name' => 'Smith', 'email' => 'jane@example.test', 'home_church_id' => $church->id]);
        $run = ImportRun::create(['type' => 'coda_prospects', 'mode' => 'import', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(CodaProspectImporter::class)->import([[
            'id' => 'church-display-no-parentheses',
            'values' => [
                'Name' => 'Jane Smith', 'Email' => 'jane@example.test',
                'Church' => 'Fairhaven Baptist Church Chesterton, IN',
            ],
        ]], $campaign, false, $run);

        $this->assertSame(1, $summary['exact_matches']);
        $this->assertSame($church->id, CampaignMember::firstOrFail()->person->home_church_id);
        $this->assertFalse(Schema::hasColumn('campaign_members', 'church_id'));
        $this->assertDatabaseCount('import_review_items', 0);
    }

    private function campaign(): Campaign
    {
        $campaign = Campaign::create(['name' => 'Old Paths 2026', 'slug' => 'old-paths-2026', 'status' => 'active']);
        foreach (Campaign::DEFAULT_STAGES as $position => $stage) {
            $campaign->stages()->create(array_merge($stage, ['position' => $position + 1, 'is_terminal' => $stage['is_terminal'] ?? false]));
        }

        return $campaign->load('stages');
    }
}
