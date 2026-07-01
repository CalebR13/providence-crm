<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PipedriveArchiveTargetedRelatedCommandTest extends TestCase
{
    protected string $archivePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->archivePath = storage_path('framework/testing/pipedrive-targeted-archive-test');
        File::deleteDirectory($this->archivePath);
        File::ensureDirectoryExists($this->archivePath.'/metadata');
        File::ensureDirectoryExists($this->archivePath.'/records');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->archivePath);

        parent::tearDown();
    }

    public function test_targeted_related_command_preserves_prime_selection_and_fetches_requested_data(): void
    {
        config(['services.pipedrive.api_key' => 'test-key']);
        $this->writeJsonLines('metadata/personFields.jsonl', [[
            'key' => 'label_ids',
            'name' => 'Labels',
            'options' => [
                ['id' => 274, 'label' => 'Prime'],
                ['id' => 276, 'label' => 'Pre-Prime (Christmas Card, not Prime)'],
                ['id' => 283, 'label' => 'Not Prime'],
            ],
        ]]);
        $this->writeJsonLines('records/persons.jsonl', [
            ['id' => 201, 'name' => 'Prime Person', 'label_ids' => [274], 'org_id' => ['value' => 101], 'activities_count' => 4],
            ['id' => 202, 'name' => 'Not Prime Person', 'label_ids' => [283], 'org_id' => ['value' => 102], 'activities_count' => 20],
        ]);
        $this->writeJsonLines('records/organizations.jsonl', [
            ['id' => 101, 'name' => 'Prime Church'],
            ['id' => 102, 'name' => 'Other Church'],
        ]);
        $this->writeJsonLines('records/deals.jsonl', [
            ['id' => 301, 'title' => 'Prime Deal', 'person_id' => ['value' => 201], 'org_id' => ['value' => 101], 'participants_count' => 2],
            ['id' => 302, 'title' => 'Other Deal', 'person_id' => ['value' => 202], 'org_id' => ['value' => 102], 'participants_count' => 3],
        ]);

        Http::fake([
            'https://api.pipedrive.com/v1/persons/201/changelog*' => Http::response($this->pipedrivePage([['field_key' => 'label', 'new_value' => 274]])),
            'https://api.pipedrive.com/v1/organizations/101/changelog*' => Http::response($this->pipedrivePage([['field_key' => 'name', 'new_value' => 'Prime Church']])),
            'https://api.pipedrive.com/v1/deals/301/changelog*' => Http::response($this->pipedrivePage([['field_key' => 'stage_id', 'new_value' => 2]])),
            'https://api.pipedrive.com/v1/deals/301/participants*' => Http::response($this->pipedrivePage([['person_id' => 201], ['person_id' => 203]])),
        ]);

        $this->artisan('pipedrive:archive:targeted-related', [
            'archive' => $this->archivePath,
            '--include-changelog' => true,
            '--include-deal-participants' => true,
            '--yes' => true,
        ])->assertSuccessful();

        $this->assertFileExists($this->archivePath.'/selections/prime_preprime_people.jsonl');
        $this->assertStringContainsString('Prime Person', File::get($this->archivePath.'/selections/prime_preprime_people.jsonl'));
        $this->assertStringNotContainsString('Not Prime Person', File::get($this->archivePath.'/selections/prime_preprime_people.jsonl'));
        $this->assertStringContainsString('Prime Deal', File::get($this->archivePath.'/selections/prime_preprime_deals.jsonl'));
        $this->assertStringNotContainsString('Other Deal', File::get($this->archivePath.'/selections/prime_preprime_deals.jsonl'));

        $runPath = collect(File::directories($this->archivePath.'/targeted'))->first();

        $this->assertNotNull($runPath);
        $this->assertFileExists($runPath.'/person_changelog.jsonl');
        $this->assertFileExists($runPath.'/organization_changelog.jsonl');
        $this->assertFileExists($runPath.'/deal_changelog.jsonl');
        $this->assertFileExists($runPath.'/deal_participants.jsonl');
        $this->assertStringContainsString('stage_id', File::get($runPath.'/deal_changelog.jsonl'));
        $this->assertStringContainsString('203', File::get($runPath.'/deal_participants.jsonl'));
    }

    protected function writeJsonLines(string $relativePath, array $rows): void
    {
        $contents = collect($rows)
            ->map(fn (array $row) => json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            ->implode("\n");

        File::put($this->archivePath.'/'.$relativePath, $contents."\n");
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
