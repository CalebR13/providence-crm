<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventYear;
use App\Models\IntegrationApiAudit;
use App\Models\IntegrationCredential;
use App\Services\IntegrationCredentialIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OldPathsOccurrenceIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'America/Chicago']);
        $this->token = app(IntegrationCredentialIssuer::class)->issue(
            'Old Paths test',
            ['old-paths:occurrences:read'],
        )['token'];
    }

    public function test_authentication_and_exact_scope_are_required(): void
    {
        $this->withHeader('X-Request-ID', 'req-occurrence-auth-001')
            ->getJson($this->basePath())
            ->assertUnauthorized()
            ->assertHeader('X-Request-ID', 'req-occurrence-auth-001')
            ->assertJsonPath('contract_version', 'bridge-old-paths-v1')
            ->assertJsonPath('request_id', 'req-occurrence-auth-001')
            ->assertJsonPath('error.code', 'unauthenticated');

        $otherToken = app(IntegrationCredentialIssuer::class)->issue(
            'Other integration',
            ['academic_people.read'],
        )['token'];

        $this->withHeaders($this->headers($otherToken))
            ->getJson($this->basePath())
            ->assertForbidden()
            ->assertJsonPath('error.code', 'insufficient_scope');
    }

    public function test_revoked_and_expired_credentials_are_rejected(): void
    {
        $revoked = app(IntegrationCredentialIssuer::class)->issue(
            'Revoked Old Paths test',
            ['old-paths:occurrences:read'],
        );
        $revoked['credential']->update(['revoked_at' => now()]);

        $this->withHeaders($this->headers($revoked['token']))
            ->getJson($this->basePath())
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        $expired = app(IntegrationCredentialIssuer::class)->issue(
            'Expired Old Paths test',
            ['old-paths:occurrences:read'],
            now()->subMinute(),
        );

        $this->withHeaders($this->headers($expired['token']))
            ->getJson($this->basePath())
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_list_and_show_return_only_explicitly_exposed_occurrences(): void
    {
        $exposed = $this->occurrence(true, [
            'name' => 'National Old Paths Conference 2027',
            'starts_at' => '2027-09-20',
            'ends_at' => '2027-09-23',
        ]);
        $this->occurrence(false, ['name' => 'Internal Conference 2028']);

        $this->withHeaders($this->headers())
            ->getJson($this->basePath())
            ->assertOk()
            ->assertJsonPath('contract_version', 'bridge-old-paths-v1')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.schema', 'bridge-old-paths.occurrence.v1')
            ->assertJsonPath('data.0.id', $exposed->public_uuid)
            ->assertJsonPath('data.0.series.id', $exposed->event->public_uuid)
            ->assertJsonPath('data.0.starts_on', '2027-09-20')
            ->assertJsonPath('data.0.ends_on', '2027-09-23')
            ->assertJsonPath('data.0.timezone', 'America/Chicago')
            ->assertJsonPath('data.0.location', 'Northwest Bible Baptist Church');

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'/'.$exposed->public_uuid)
            ->assertOk()
            ->assertJsonPath('data.id', $exposed->public_uuid)
            ->assertJsonPath('data.name', 'National Old Paths Conference 2027');
    }

    public function test_occurrence_and_series_ids_are_immutable_and_revisions_track_represented_fields(): void
    {
        $occurrence = $this->occurrence(true);
        $occurrenceId = $occurrence->public_uuid;
        $seriesId = $occurrence->event->public_uuid;

        $occurrence->forceFill(['public_uuid' => (string) Str::uuid(), 'status' => 'open'])->save();
        $this->assertSame($occurrenceId, $occurrence->fresh()->public_uuid);
        $this->assertSame(1, $occurrence->fresh()->revision);

        $occurrence->update(['location' => 'Updated Conference Location']);
        $this->assertSame(2, $occurrence->fresh()->revision);

        $occurrence->event->forceFill(['public_uuid' => (string) Str::uuid(), 'name' => 'Renamed Conference'])->save();
        $this->assertSame($seriesId, $occurrence->event->fresh()->public_uuid);
        $this->assertSame(3, $occurrence->fresh()->revision);

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'/'.$occurrenceId)
            ->assertOk()
            ->assertJsonPath('data.revision', 3)
            ->assertJsonPath('data.series.name', 'Renamed Conference')
            ->assertJsonPath('data.location', 'Updated Conference Location');
    }

    public function test_not_found_response_and_successful_requests_are_safely_audited(): void
    {
        $occurrence = $this->occurrence(true);
        $missingId = (string) Str::uuid();

        $this->withHeaders($this->headers(extra: ['X-Request-ID' => 'req-occurrence-show-001']))
            ->getJson($this->basePath().'/'.$occurrence->public_uuid)
            ->assertOk()
            ->assertHeader('X-Request-ID', 'req-occurrence-show-001');

        $this->withHeaders($this->headers(extra: ['X-Request-ID' => 'req-occurrence-missing-001']))
            ->getJson($this->basePath().'/'.$missingId)
            ->assertNotFound()
            ->assertHeader('X-Request-ID', 'req-occurrence-missing-001')
            ->assertJsonPath('contract_version', 'bridge-old-paths-v1')
            ->assertJsonPath('request_id', 'req-occurrence-missing-001')
            ->assertJsonPath('error.code', 'occurrence_not_found');

        $audit = IntegrationApiAudit::query()
            ->where('request_id', 'req-occurrence-show-001')
            ->firstOrFail();
        $credential = IntegrationCredential::query()->where('name', 'Old Paths test')->firstOrFail();
        $secret = explode('.', $this->token, 2)[1];

        $this->assertSame($credential->id, $audit->integration_credential_id);
        $this->assertSame('old-paths:occurrences:read', $audit->scope);
        $this->assertSame([$occurrence->public_uuid], $audit->occurrence_public_uuids);
        $this->assertSame([$occurrence->event->public_uuid], $audit->resource_public_uuids);
        $this->assertNull($audit->changes);
        $this->assertStringNotContainsString($secret, json_encode($audit->getAttributes(), JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Northwest Bible Baptist Church', json_encode($audit->getAttributes(), JSON_THROW_ON_ERROR));

        $this->assertDatabaseHas('integration_api_audits', [
            'request_id' => 'req-occurrence-missing-001',
            'action' => 'old_paths.occurrences.not_found',
            'scope' => 'old-paths:occurrences:read',
        ]);
    }

    public function test_unknown_query_parameters_are_rejected(): void
    {
        $this->withHeaders($this->headers(extra: ['X-Request-ID' => 'req-occurrence-invalid-001']))
            ->getJson($this->basePath().'?name=mutable-label')
            ->assertUnprocessable()
            ->assertJsonPath('request_id', 'req-occurrence-invalid-001')
            ->assertJsonPath('error.code', 'validation_failed');

        $this->assertDatabaseHas('integration_api_audits', [
            'request_id' => 'req-occurrence-invalid-001',
            'action' => 'old_paths.occurrences.validation_failed',
            'scope' => 'old-paths:occurrences:read',
        ]);
    }

    public function test_synthetic_contract_fixture_matches_the_provider_projection(): void
    {
        $fixture = json_decode(
            file_get_contents(base_path('tests/Fixtures/bridge-old-paths-occurrence-v1/occurrence.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $event = Event::query()->forceCreate([
            'public_uuid' => $fixture['data']['series']['id'],
            'name' => $fixture['data']['series']['name'],
            'type' => 'conference',
            'default_location' => $fixture['data']['location'],
            'active' => true,
        ]);
        $occurrence = EventYear::query()->forceCreate([
            'public_uuid' => $fixture['data']['id'],
            'revision' => $fixture['data']['revision'],
            'old_paths_exposed' => true,
            'event_id' => $event->id,
            'year' => 2027,
            'name' => $fixture['data']['name'],
            'starts_at' => $fixture['data']['starts_on'],
            'ends_at' => $fixture['data']['ends_on'],
            'status' => 'planned',
        ]);

        $this->withHeaders($this->headers(extra: ['X-Request-ID' => $fixture['request_id']]))
            ->getJson($this->basePath().'/'.$occurrence->public_uuid)
            ->assertExactJson($fixture);
    }

    private function occurrence(bool $exposed, array $attributes = []): EventYear
    {
        $event = Event::query()->create([
            'name' => 'National Old Paths Conference',
            'type' => 'conference',
            'default_location' => 'Northwest Bible Baptist Church',
            'active' => true,
        ]);

        return EventYear::query()->create(array_merge([
            'event_id' => $event->id,
            'year' => 2027,
            'name' => 'National Old Paths Conference 2027',
            'starts_at' => '2027-09-20',
            'ends_at' => '2027-09-23',
            'status' => 'planned',
            'old_paths_exposed' => $exposed,
        ], $attributes))->load('event');
    }

    private function headers(?string $token = null, array $extra = []): array
    {
        return array_merge([
            'Authorization' => 'Bearer '.($token ?? $this->token),
            'Accept' => 'application/json',
        ], $extra);
    }

    private function basePath(): string
    {
        return '/api/integrations/old-paths/v1/occurrences';
    }
}
