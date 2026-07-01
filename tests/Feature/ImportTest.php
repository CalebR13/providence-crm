<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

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
        config(['services.pipedrive.api_key' => 'test-key']);
        $this->fakePipedrive([
            'organizations' => [
                ['id' => 101, 'name' => 'First Baptist Church (Chattanooga, TN)'],
            ],
            'persons' => [
                ['id' => 201, 'name' => 'John Prospect', 'org_id' => 101, 'PBC: Lead Type' => 'A'],
            ],
        ]);

        $response = $this->actingAs($this->systemAdmin())
            ->post(route('import.pipedrive.dry-run'));

        $response->assertRedirect(route('import.index'));
        $response->assertSessionHas('import.result', fn (array $result) => $result['tab'] === 'pipedrive'
            && $result['mode'] === 'dry-run'
            && $result['status'] === 'success'
            && str_contains($result['output'], 'Dry run mode enabled'));

        $this->assertDatabaseCount('churches', 0);
        $this->assertDatabaseCount('people', 0);
    }

    public function test_pipedrive_import_uses_configured_key_and_displays_result(): void
    {
        config(['services.pipedrive.api_key' => 'test-key']);
        $this->fakePipedrive([
            'organizations' => [
                ['id' => 101, 'name' => 'First Baptist Church (Chattanooga, TN)'],
            ],
            'persons' => [
                ['id' => 201, 'name' => 'John Prospect', 'org_id' => 101, 'PBC: Lead Type' => 'A'],
            ],
        ]);

        $response = $this->actingAs($this->systemAdmin())
            ->post(route('import.pipedrive.process'));

        $response->assertRedirect(route('import.index'));
        $response->assertSessionHas('import.result', fn (array $result) => $result['tab'] === 'pipedrive'
            && $result['mode'] === 'import'
            && $result['status'] === 'success'
            && str_contains($result['output'], 'Migration summary'));

        $this->assertDatabaseHas('churches', [
            'pipedrive_id' => 101,
            'name' => 'First Baptist Church',
            'address_city' => 'Chattanooga',
            'address_state' => 'TN',
        ]);
        $this->assertDatabaseHas('people', [
            'pipedrive_id' => 201,
            'first_name' => 'John',
            'last_name' => 'Prospect',
            'relationship_status' => 'prospect',
        ]);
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
}
