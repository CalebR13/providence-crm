<?php

namespace Tests\Feature;

use App\Jobs\RunPipedriveImport;
use App\Models\ImportRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
            ->get('/import')
            ->assertOk()
            ->assertSee('Pipedrive Import')
            ->assertSee('Configured')
            ->assertSee('Run dry run')
            ->assertSee('Import from Pipedrive');
    }

    public function test_import_page_shows_missing_pipedrive_key_state(): void
    {
        config(['services.pipedrive.api_key' => null]);

        $this->actingAs($this->systemAdmin())
            ->get('/import')
            ->assertOk()
            ->assertSee('Missing API Key')
            ->assertSee('PIPEDRIVE_API_KEY is not configured');
    }

    public function test_pipedrive_dry_run_uses_configured_key_without_writing_records(): void
    {
        Queue::fake();
        config(['services.pipedrive.api_key' => 'test-key']);

        $response = $this->actingAs($this->systemAdmin())
            ->post(route('import.pipedrive.dry-run'));

        $response->assertRedirect(route('import.index'));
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

        $response->assertRedirect(route('import.index'));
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

        $response->assertRedirect(route('import.index'));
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

        $response->assertRedirect(route('import.index'));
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
