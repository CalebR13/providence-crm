<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PipedriveArchiveCommandTest extends TestCase
{
    protected string $archivePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->archivePath = storage_path('framework/testing/pipedrive-archive-test');
        File::deleteDirectory($this->archivePath);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->archivePath);

        parent::tearDown();
    }

    public function test_archive_command_writes_raw_jsonl_manifest_and_checksums(): void
    {
        config(['services.pipedrive.api_key' => 'test-key']);
        $this->fakePipedrive([
            'organizations' => [['id' => 101, 'name' => 'First Baptist Church']],
            'persons' => [['id' => 201, 'name' => 'John Prospect', 'org_id' => 101]],
            'deals' => [['id' => 301, 'title' => 'Application', 'person_id' => 201, 'org_id' => 101]],
            'activities' => [['id' => 401, 'subject' => 'Call', 'type' => 'call']],
            'notes' => [['id' => 501, 'content' => 'Important note', 'person_id' => 201]],
            'files' => [['id' => 601, 'file_name' => 'brochure.pdf', 'person_id' => 201]],
            'products' => [['id' => 701, 'name' => 'Scholarship']],
            'personFields' => [['id' => 1, 'key' => 'custom_key', 'name' => 'PBC: Lead Type', 'field_type' => 'enum']],
        ]);

        $this->artisan('pipedrive:archive', [
            '--output' => $this->archivePath,
            '--skip-file-downloads' => true,
            '--skip-related' => true,
        ])->assertSuccessful();

        $this->assertFileExists($this->archivePath.'/manifest.json');
        $this->assertFileExists($this->archivePath.'/checksums.sha256');
        $this->assertFileExists($this->archivePath.'/records/persons.jsonl');
        $this->assertStringContainsString('John Prospect', File::get($this->archivePath.'/records/persons.jsonl'));
        $this->assertStringNotContainsString('test-key', File::get($this->archivePath.'/manifest.json'));

        $manifest = json_decode(File::get($this->archivePath.'/manifest.json'), true);

        $this->assertSame(1, $manifest['counts']['records/organizations']);
        $this->assertSame(1, $manifest['counts']['records/persons']);
        $this->assertSame(1, $manifest['counts']['records/deals']);
        $this->assertSame(0, $manifest['counts']['records/leads']);
        $this->assertSame([], $manifest['failures']);

        $this->artisan('pipedrive:archive:verify', [
            'path' => $this->archivePath,
        ])->assertSuccessful();
    }

    public function test_archive_verify_fails_when_jsonl_is_tampered(): void
    {
        config(['services.pipedrive.api_key' => 'test-key']);
        $this->fakePipedrive(['persons' => [['id' => 201, 'name' => 'John Prospect']]]);

        $this->artisan('pipedrive:archive', [
            '--output' => $this->archivePath,
            '--skip-file-downloads' => true,
            '--skip-related' => true,
        ])->assertSuccessful();

        File::append($this->archivePath.'/records/persons.jsonl', "not-json\n");

        $this->artisan('pipedrive:archive:verify', [
            'path' => $this->archivePath,
        ])->assertFailed();
    }

    protected function fakePipedrive(array $payload): void
    {
        $endpoints = [
            'users',
            'pipelines',
            'stages',
            'currencies',
            'organizationFields',
            'personFields',
            'dealFields',
            'activityFields',
            'productFields',
            'activityTypes',
            'leadLabels',
            'organizations',
            'persons',
            'deals',
            'leads',
            'activities',
            'notes',
            'files',
            'products',
        ];

        $fakes = [];

        foreach ($endpoints as $endpoint) {
            $fakes['https://api.pipedrive.com/v1/'.$endpoint.'*'] = Http::response($this->pipedrivePage($payload[$endpoint] ?? []));
        }

        Http::fake($fakes);
    }

    protected function pipedrivePage(array $data): array
    {
        return [
            'success' => true,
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
