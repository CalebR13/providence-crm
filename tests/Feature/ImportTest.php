<?php

namespace Tests\Feature;

use App\Jobs\RunEventsNwbbcImport;
use App\Jobs\RunPipedriveImport;
use App\Models\ImportRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_page_shows_pipedrive_section(): void
    {
        config(['services.pipedrive.api_key' => 'test-key']);

        $this->actingAs($this->systemAdmin())
            ->get(route('import.pipedrive.index'))
            ->assertOk()
            ->assertSee('Pipedrive Import')
            ->assertSee('Configured')
            ->assertSee('Dry run')
            ->assertSee('Import from Pipedrive');
    }

    public function test_import_page_shows_pipedrive_event_attendance_section(): void
    {
        config(['services.pipedrive.api_key' => 'test-key']);

        $this->actingAs($this->systemAdmin())
            ->get(route('import.pipedrive.event-attendance.index'))
            ->assertOk()
            ->assertSee('Pipedrive Event Attendance')
            ->assertSee('Dry run')
            ->assertSee('Import attendance');
    }

    public function test_import_page_shows_events_site_sync_section(): void
    {
        config([
            'services.events_nwbbc.url' => 'https://events.test',
            'services.events_nwbbc.api_key' => 'test-key',
        ]);

        $this->actingAs($this->systemAdmin())
            ->get('/import')
            ->assertOk()
            ->assertSee('events.nwbbc.com Sync')
            ->assertSee('Load production events')
            ->assertSee('Configured');
    }

    public function test_events_nwbbc_page_uses_partial_status_refresh_instead_of_full_page_reload(): void
    {
        config([
            'services.events_nwbbc.url' => 'https://events.test',
            'services.events_nwbbc.api_key' => 'test-key',
        ]);
        ImportRun::create([
            'type' => 'events_nwbbc',
            'mode' => 'sync',
            'source' => 'api',
            'status' => 'running',
            'progress_step' => 'events',
            'progress_current' => 1,
            'progress_total' => 2,
            'progress_message' => 'Syncing selected events.',
            'summary' => ['event_ids' => [501, 502]],
        ]);

        $this->actingAs($this->systemAdmin())
            ->get('/import')
            ->assertOk()
            ->assertSee(route('import.events-nwbbc.runs.status'), false)
            ->assertSee('hx-trigger="every 6s"', false)
            ->assertDontSee('window.location.reload', false);
    }

    public function test_events_nwbbc_status_partial_shows_active_run_progress(): void
    {
        $run = ImportRun::create([
            'type' => 'events_nwbbc',
            'mode' => 'sync',
            'source' => 'api',
            'status' => 'running',
            'progress_step' => 'events',
            'progress_current' => 1,
            'progress_total' => 2,
            'progress_message' => 'Syncing selected events.',
            'summary' => ['event_ids' => [501, 502]],
        ]);

        $this->actingAs($this->systemAdmin())
            ->get(route('import.events-nwbbc.runs.status'))
            ->assertOk()
            ->assertSee('Run #'.$run->id.' is Running')
            ->assertSee('Syncing selected events.')
            ->assertSee('1 / 2');
    }

    public function test_import_page_shows_missing_pipedrive_key_state(): void
    {
        config(['services.pipedrive.api_key' => null]);

        $this->actingAs($this->systemAdmin())
            ->get(route('import.pipedrive.index'))
            ->assertOk()
            ->assertSee('Missing API Key')
            ->assertSee('PIPEDRIVE_API_KEY is not configured');
    }

    public function test_import_page_shows_cancel_button_for_active_pipedrive_runs(): void
    {
        config(['services.pipedrive.api_key' => 'test-key']);

        $activeRun = ImportRun::create([
            'type' => 'pipedrive',
            'mode' => 'import',
            'source' => 'api',
            'status' => 'running',
        ]);
        $completedRun = ImportRun::create([
            'type' => 'pipedrive',
            'mode' => 'dry-run',
            'source' => 'api',
            'status' => 'completed',
        ]);

        $this->actingAs($this->systemAdmin())
            ->get(route('import.pipedrive.index'))
            ->assertOk()
            ->assertSee(route('import.pipedrive.runs.cancel', $activeRun), false)
            ->assertDontSee(route('import.pipedrive.runs.cancel', $completedRun), false);
    }

    public function test_import_page_collapses_pipedrive_run_details(): void
    {
        config(['services.pipedrive.api_key' => 'test-key']);

        $run = ImportRun::create([
            'type' => 'pipedrive',
            'mode' => 'import',
            'source' => 'api',
            'status' => 'canceled',
            'progress_message' => 'Canceled manually.',
            'output' => 'Inline log should be hidden.',
        ]);

        $this->actingAs($this->systemAdmin())
            ->get(route('import.pipedrive.index'))
            ->assertOk()
            ->assertSee(route('import.pipedrive.runs.drawer', $run), false)
            ->assertSee('View details')
            ->assertDontSee('Inline log should be hidden.')
            ->assertDontSee('Canceled manually.');
    }

    public function test_pipedrive_run_drawer_shows_progress_and_output(): void
    {
        $run = ImportRun::create([
            'type' => 'pipedrive',
            'mode' => 'import',
            'source' => 'api',
            'status' => 'canceled',
            'progress_step' => 'metadata',
            'progress_current' => 1,
            'progress_total' => 2,
            'progress_message' => 'Canceled manually.',
            'output' => 'Drawer log should be visible.',
            'error' => 'Canceled manually.',
        ]);

        $this->actingAs($this->systemAdmin())
            ->get(route('import.pipedrive.runs.drawer', $run))
            ->assertOk()
            ->assertSee('Run #'.$run->id)
            ->assertSee('Canceled manually.')
            ->assertSee('Drawer log should be visible.')
            ->assertSee('1 / 2');
    }

    public function test_import_run_timestamps_display_in_chicago_time(): void
    {
        config(['services.pipedrive.api_key' => 'test-key']);
        config(['app.display_timezone' => 'America/Chicago']);
        $run = ImportRun::create([
            'type' => 'pipedrive',
            'mode' => 'import',
            'source' => 'api',
            'status' => 'completed',
            'started_at' => '2026-07-08 14:30:00',
            'finished_at' => '2026-07-08 15:45:00',
        ]);

        $this->actingAs($this->systemAdmin())
            ->get(route('import.pipedrive.index'))
            ->assertOk()
            ->assertSee('Jul 8, 9:30 AM')
            ->assertSee('Jul 8, 10:45 AM');

        $this->actingAs($this->systemAdmin())
            ->get(route('import.pipedrive.runs.drawer', $run))
            ->assertOk()
            ->assertSee('Jul 8, 9:30 AM')
            ->assertSee('Jul 8, 10:45 AM');
    }

    public function test_import_run_output_prefix_uses_chicago_time(): void
    {
        config(['app.display_timezone' => 'America/Chicago']);
        Carbon::setTestNow(Carbon::parse('2026-07-08 14:30:00', 'UTC'));

        try {
            $run = ImportRun::create([
                'type' => 'pipedrive',
                'mode' => 'import',
                'source' => 'api',
                'status' => 'running',
            ]);

            $run->appendOutput('Local log line.');

            $this->assertSame('[09:30:00] Local log line.', $run->refresh()->output);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_cancel_pipedrive_run_marks_it_canceled_and_deletes_matching_queued_job(): void
    {
        $run = ImportRun::create([
            'type' => 'pipedrive',
            'mode' => 'import',
            'source' => 'api',
            'status' => 'queued',
        ]);
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => 'RunPipedriveImport importRunId";i:'.$run->id.';',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->timestamp,
            'created_at' => now()->timestamp,
        ]);

        $response = $this->actingAs($this->systemAdmin())
            ->post(route('import.pipedrive.runs.cancel', $run));

        $response->assertRedirect(route('import.pipedrive.index'));
        $response->assertSessionHas('import.result', fn (array $result) => $result['tab'] === 'pipedrive'
            && $result['status'] === 'canceled'
            && str_contains($result['output'], 'was canceled'));

        $this->assertDatabaseHas('import_runs', [
            'id' => $run->id,
            'status' => 'canceled',
            'exit_code' => 130,
            'error' => 'Canceled manually.',
            'progress_message' => 'Canceled manually.',
        ]);
        $this->assertDatabaseMissing('jobs', [
            'payload' => 'RunPipedriveImport importRunId";i:'.$run->id.';',
        ]);
    }

    public function test_cancel_pipedrive_run_rejects_finished_runs(): void
    {
        $run = ImportRun::create([
            'type' => 'pipedrive',
            'mode' => 'import',
            'source' => 'api',
            'status' => 'completed',
        ]);

        $this->actingAs($this->systemAdmin())
            ->post(route('import.pipedrive.runs.cancel', $run))
            ->assertRedirect(route('import.pipedrive.index'))
            ->assertSessionHas('import.result', fn (array $result) => $result['status'] === 'error'
                && str_contains($result['output'], 'already Completed'));

        $this->assertDatabaseHas('import_runs', [
            'id' => $run->id,
            'status' => 'completed',
        ]);
    }

    public function test_canceled_pipedrive_job_does_not_start_import(): void
    {
        $run = ImportRun::create([
            'type' => 'pipedrive',
            'mode' => 'import',
            'source' => 'api',
            'status' => 'canceled',
        ]);

        (new RunPipedriveImport($run->id))->handle();

        $this->assertDatabaseHas('import_runs', [
            'id' => $run->id,
            'status' => 'canceled',
            'started_at' => null,
        ]);
    }

    public function test_pipedrive_dry_run_uses_configured_key_without_writing_records(): void
    {
        Queue::fake();
        config(['services.pipedrive.api_key' => 'test-key']);

        $response = $this->actingAs($this->systemAdmin())
            ->post(route('import.pipedrive.dry-run'));

        $response->assertRedirect(route('import.pipedrive.index'));
        $response->assertSessionHas('import.result', fn (array $result) => $result['tab'] === 'pipedrive'
            && $result['mode'] === 'dry-run'
            && $result['status'] === 'queued'
            && str_contains($result['output'], 'queued as run'));

        Queue::assertPushed(RunPipedriveImport::class);
        $this->assertDatabaseHas('import_runs', [
            'type' => 'pipedrive',
            'mode' => 'dry-run',
            'source' => 'api',
            'status' => 'queued',
            'progress_step' => 'queued',
            'progress_current' => 0,
            'progress_message' => 'Waiting for queue worker.',
        ]);

        $this->assertDatabaseCount('churches', 0);
        $this->assertDatabaseCount('people', 0);
    }

    public function test_pipedrive_import_uses_configured_key_and_displays_result(): void
    {
        Queue::fake();
        config(['services.pipedrive.api_key' => 'test-key']);

        $response = $this->actingAs($this->systemAdmin())
            ->post(route('import.pipedrive.process'));

        $response->assertRedirect(route('import.pipedrive.index'));
        $response->assertSessionHas('import.result', fn (array $result) => $result['tab'] === 'pipedrive'
            && $result['mode'] === 'import'
            && $result['status'] === 'queued'
            && str_contains($result['output'], 'queued as run'));

        Queue::assertPushed(RunPipedriveImport::class);
        $this->assertDatabaseHas('import_runs', [
            'type' => 'pipedrive',
            'mode' => 'import',
            'source' => 'api',
            'status' => 'queued',
            'progress_step' => 'queued',
            'progress_message' => 'Waiting for queue worker.',
        ]);
    }

    public function test_pipedrive_event_attendance_dry_run_queues_separate_run_type(): void
    {
        Queue::fake();
        config(['services.pipedrive.api_key' => 'test-key']);

        $response = $this->actingAs($this->systemAdmin())
            ->post(route('import.pipedrive.event-attendance.dry-run'));

        $response->assertRedirect(route('import.pipedrive.event-attendance.index'));
        $response->assertSessionHas('import.result', fn (array $result) => $result['tab'] === 'pipedrive-event-attendance'
            && $result['mode'] === 'dry-run'
            && $result['status'] === 'queued'
            && str_contains($result['output'], 'event attendance dry run'));

        Queue::assertPushed(RunPipedriveImport::class);
        $this->assertDatabaseHas('import_runs', [
            'type' => 'pipedrive_event_attendance',
            'mode' => 'dry-run',
            'source' => 'api',
            'status' => 'queued',
            'progress_step' => 'queued',
        ]);
    }

    public function test_pipedrive_event_attendance_missing_key_reports_event_attendance_tab(): void
    {
        config(['services.pipedrive.api_key' => null]);

        $response = $this->actingAs($this->systemAdmin())
            ->post(route('import.pipedrive.event-attendance.dry-run'));

        $response->assertRedirect(route('import.pipedrive.event-attendance.index'));
        $response->assertSessionHas('import.result', fn (array $result) => $result['tab'] === 'pipedrive-event-attendance'
            && $result['status'] === 'error'
            && str_contains($result['output'], 'PIPEDRIVE_API_KEY is not configured'));
    }

    public function test_events_nwbbc_load_fetches_events_for_selection(): void
    {
        config([
            'services.events_nwbbc.url' => 'https://events.test',
            'services.events_nwbbc.api_key' => 'test-key',
            'services.events_nwbbc.contract_version' => 'legacy',
        ]);
        Http::fake([
            'https://events.test/api/nw-bridge/events' => Http::response([
                'events' => [[
                    'id' => 501,
                    'title' => 'Youth Conference 2024',
                    'starts_at' => '2024-06-17T14:00:00+00:00',
                    'registree_count' => 120,
                    'checkin_count' => 100,
                ]],
            ]),
        ]);

        $response = $this->actingAs($this->systemAdmin())
            ->post(route('import.events-nwbbc.load'));

        $response->assertRedirect(route('import.index'));
        $response->assertSessionHas('import.events_nwbbc.events.0.title', 'Youth Conference 2024');
        $response->assertSessionHas('import.result', fn (array $result) => $result['tab'] === 'events-nwbbc'
            && $result['status'] === 'success'
            && str_contains($result['output'], 'Loaded 1 event'));
    }

    public function test_events_nwbbc_process_queues_selected_events(): void
    {
        Queue::fake();
        config([
            'services.events_nwbbc.url' => 'https://events.test',
            'services.events_nwbbc.api_key' => 'test-key',
            'services.events_nwbbc.contract_version' => 'legacy',
        ]);

        $response = $this->actingAs($this->systemAdmin())
            ->post(route('import.events-nwbbc.process'), [
                'event_ids' => [501, 502],
            ]);

        $response->assertRedirect(route('import.index'));
        $response->assertSessionHas('import.result', fn (array $result) => $result['tab'] === 'events-nwbbc'
            && $result['mode'] === 'sync'
            && $result['status'] === 'queued'
            && str_contains($result['output'], 'queued as run'));

        Queue::assertPushed(RunEventsNwbbcImport::class);
        $this->assertDatabaseHas('import_runs', [
            'type' => 'events_nwbbc',
            'mode' => 'sync',
            'source' => 'api',
            'status' => 'queued',
            'progress_total' => 2,
        ]);
        $this->assertSame(['501', '502'], ImportRun::where('type', 'events_nwbbc')->firstOrFail()->summary['event_ids']);
        $this->assertSame('legacy', ImportRun::where('type', 'events_nwbbc')->firstOrFail()->summary['contract_version']);
    }

    public function test_events_v2_dry_run_and_approved_sync_are_pinned_to_reviewed_contract_digest(): void
    {
        Queue::fake();
        config([
            'services.events_nwbbc.url' => 'https://events.test',
            'services.events_nwbbc.api_key' => 'test-key',
            'services.events_nwbbc.contract_version' => 'v2',
        ]);

        $this->actingAs($this->systemAdmin())
            ->post(route('import.events-nwbbc.dry-run'), ['event_ids' => ['opaque/event']])
            ->assertRedirect(route('import.index'));

        $queuedDryRun = ImportRun::where('type', 'events_nwbbc')->firstOrFail();
        $this->assertSame('events-bridge-v2', $queuedDryRun->summary['contract_version']);

        $hashes = ['opaque/event' => str_repeat('a', 64)];
        $digest = hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR));
        $queuedDryRun->update([
            'status' => 'completed',
            'summary' => [
                'event_ids' => ['opaque/event'],
                'contract_version' => 'events-bridge-v2',
                'review_snapshot_hashes' => $hashes,
                'review_snapshot_digest' => $digest,
            ],
        ]);

        $this->post(route('import.events-nwbbc.runs.sync-approved', $queuedDryRun))->assertRedirect(route('import.index'));

        $sync = ImportRun::where('type', 'events_nwbbc')->where('mode', 'sync')->firstOrFail();
        $this->assertSame('events-bridge-v2', $sync->summary['contract_version']);
        $this->assertSame($digest, $sync->summary['review_snapshot_digest']);
        $this->assertSame($queuedDryRun->id, $sync->summary['review_run_id']);
    }

    public function test_events_selection_safely_encodes_opaque_ids_for_alpine_and_enforces_schema_limit(): void
    {
        config([
            'services.events_nwbbc.url' => 'https://events.test',
            'services.events_nwbbc.api_key' => 'test-key',
            'services.events_nwbbc.contract_version' => 'v2',
        ]);
        $opaqueId = "opaque'\"<tag>/event";

        $response = $this->actingAs($this->systemAdmin())
            ->withSession(['import.events_nwbbc.events' => [['id' => $opaqueId, 'name' => 'Opaque event']]])
            ->get(route('import.index'));

        $response->assertOk();
        $response->assertDontSee("selected.includes('{$opaqueId}')", false);
        $response->assertSee('\\u0027', false);
        $response->assertSee('id="events-nwbbc-event-0"', false);

        $this->post(route('import.events-nwbbc.dry-run'), ['event_ids' => [str_repeat('a', 250)]])
            ->assertSessionHasErrors('event_ids.0');
    }

    public function test_pipedrive_import_can_queue_uploaded_archive_zip_without_api_key(): void
    {
        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('PHP zip extension is not available.');
        }

        Queue::fake();
        config(['services.pipedrive.api_key' => null]);

        $zipPath = $this->makePipedriveArchiveZip();

        $response = $this->actingAs($this->systemAdmin())
            ->post(route('import.pipedrive.process'), [
                'archive_zip' => new UploadedFile($zipPath, 'pipedrive-archive.zip', 'application/zip', null, true),
            ]);

        $response->assertRedirect(route('import.pipedrive.index'));
        $response->assertSessionHas('import.result', fn (array $result) => $result['tab'] === 'pipedrive'
            && $result['mode'] === 'import'
            && $result['status'] === 'queued'
            && str_contains($result['output'], 'queued as run'));

        Queue::assertPushed(RunPipedriveImport::class);
        $this->assertDatabaseHas('import_runs', [
            'type' => 'pipedrive',
            'mode' => 'import',
            'source' => 'archive',
            'status' => 'queued',
        ]);

        $archivePath = ImportRun::query()->where('source', 'archive')->value('archive_path');
        $this->assertNotNull($archivePath);
        $this->assertFileExists($archivePath.'/records/persons.jsonl');
    }

    public function test_pipedrive_routes_report_missing_key(): void
    {
        config(['services.pipedrive.api_key' => null]);

        $response = $this->actingAs($this->systemAdmin())
            ->post(route('import.pipedrive.dry-run'));

        $response->assertRedirect(route('import.pipedrive.index'));
        $response->assertSessionHas('import.result', fn (array $result) => $result['tab'] === 'pipedrive'
            && $result['status'] === 'error'
            && str_contains($result['output'], 'PIPEDRIVE_API_KEY is not configured'));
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

    protected function systemAdmin(): User
    {
        Role::findOrCreate('system_admin');

        $user = User::factory()->create();
        $user->assignRole('system_admin');

        return $user;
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

    protected function makePipedriveArchiveZip(): string
    {
        $root = storage_path('framework/testing/pipedrive-upload-archive');
        File::deleteDirectory($root);
        File::ensureDirectoryExists($root);

        $zipPath = $root.'/pipedrive-archive.zip';
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('metadata/organizationFields.jsonl', "\n");
        $zip->addFromString('metadata/personFields.jsonl', "\n");
        $zip->addFromString('records/organizations.jsonl', json_encode(['id' => 101, 'name' => 'Archive Church'])."\n");
        $zip->addFromString('records/persons.jsonl', json_encode(['id' => 201, 'name' => 'Archive Person'])."\n");
        $zip->close();

        return $zipPath;
    }
}
