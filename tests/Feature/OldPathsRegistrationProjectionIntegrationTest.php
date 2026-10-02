<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventYear;
use App\Models\IntegrationApiAudit;
use App\Models\OldPathsRegistrationProjection;
use App\Models\OldPathsRegistrationReceipt;
use App\Models\Person;
use App\Services\IntegrationCredentialIssuer;
use App\Services\OldPathsRegistrationProjectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class OldPathsRegistrationProjectionIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private array $fixture;

    private string $writeToken;

    private string $readToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = json_decode(
            file_get_contents(base_path('tests/Fixtures/old-paths-bridge-registration-v1/registration-projections.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $this->writeToken = $this->token('Registration writer', ['old-paths:registrations:write']);
        $this->readToken = $this->token('Receipt reader', ['old-paths:receipts:read']);
        $this->createIntegratedRecords();
    }

    public function test_exact_scopes_active_credentials_and_rotation_are_enforced(): void
    {
        $active = $this->scenario('active');

        $this->postJson($this->writePath(), $active)->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $this->withToken($this->readToken)->postJson($this->writePath(), $active)
            ->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
        $this->withToken($this->writeToken)->getJson($this->receiptPath($active['message_id']))
            ->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');

        $revoked = app(IntegrationCredentialIssuer::class)->issue('Revoked writer', ['old-paths:registrations:write']);
        $revoked['credential']->update(['revoked_at' => now()]);
        $this->withToken($revoked['token'])->postJson($this->writePath(), $active)
            ->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');

        $first = $this->deliver($active)->assertCreated();
        $rotatedToken = $this->token('Rotated writer', ['old-paths:registrations:write']);
        $this->deliver($active, $rotatedToken)
            ->assertOk()
            ->assertJsonPath('data.result', 'duplicate')
            ->assertJsonPath('data.receipt_id', $first->json('data.receipt_id'))
            ->assertJsonPath('data.original_result', 'applied')
            ->assertJsonPath('data.original_http_status', 201);

        $this->assertDatabaseCount('old_paths_registration_receipts', 1);
        $this->assertDatabaseCount('old_paths_registration_projection_history', 1);
    }

    public function test_fixture_lifecycle_replaces_links_records_gaps_rejects_stale_and_retains_cancellation(): void
    {
        $peopleBefore = Person::query()->count();

        $this->deliver($this->scenario('active'))->assertCreated()->assertJsonPath('data.highest_applied_revision', 1);
        $this->deliver($this->scenario('changed'))->assertCreated()->assertJsonPath('data.highest_applied_revision', 2);
        $this->assertDatabaseCount('old_paths_registration_linked_members', 2);

        $this->deliver($this->scenario('empty_linked_members'))->assertCreated();
        $this->assertDatabaseCount('old_paths_registration_linked_members', 0);

        $this->deliver($this->scenario('revision_gap'))
            ->assertCreated()
            ->assertJsonPath('data.revision_gap.from_revision', 4)
            ->assertJsonPath('data.revision_gap.to_revision', 4);
        $this->deliver($this->scenario('stale'))
            ->assertConflict()
            ->assertJsonPath('error.code', 'stale_revision');
        $this->assertSame(5, OldPathsRegistrationProjection::query()->firstOrFail()->highest_applied_revision);

        $this->deliver($this->scenario('cancelled'))->assertCreated();
        $projection = OldPathsRegistrationProjection::query()->with('linkedMembers')->firstOrFail();
        $this->assertSame('cancelled', $projection->status);
        $this->assertSame(6, $projection->highest_applied_revision);
        $this->assertCount(1, $projection->linkedMembers);
        $this->assertSame($peopleBefore, Person::query()->count());
        $this->assertSame(0, EventAttendance::query()->count());
        $this->assertDatabaseCount('old_paths_registration_projection_history', 5);
    }

    public function test_message_and_revision_conflicts_have_no_projection_effects(): void
    {
        $active = $this->scenario('active');
        $active['data']['linked_members'][] = [
            'member_id' => '66666666-6666-4666-8666-666666666666',
            'bridge_person_id' => '33333333-3333-4333-8333-333333333333',
            'roles' => ['featured_guest'],
        ];
        $this->deliver($active)->assertCreated();

        $messageConflict = $active;
        $messageConflict['data']['status'] = 'cancelled';
        $this->deliver($messageConflict)
            ->assertConflict()
            ->assertJsonPath('error.code', 'message_conflict');
        $this->assertDatabaseCount('old_paths_registration_receipts', 1);

        $sameProjection = $active;
        $sameProjection['message_id'] = 'dddddddd-0001-4000-8000-000000000001';
        $sameProjection['occurred_at'] = '2027-08-14T21:01:44Z';
        $this->deliver($sameProjection)
            ->assertOk()
            ->assertJsonPath('data.result', 'duplicate');

        $reordered = $sameProjection;
        $reordered['message_id'] = 'dddddddd-0003-4000-8000-000000000003';
        $reordered['data']['linked_members'] = array_reverse($reordered['data']['linked_members']);
        $this->deliver($reordered)
            ->assertOk()
            ->assertJsonPath('data.result', 'duplicate');

        $revisionConflict = $sameProjection;
        $revisionConflict['message_id'] = 'dddddddd-0002-4000-8000-000000000002';
        $revisionConflict['data']['status'] = 'cancelled';
        $this->deliver($revisionConflict)
            ->assertConflict()
            ->assertJsonPath('error.code', 'revision_conflict');

        $projection = OldPathsRegistrationProjection::query()->firstOrFail();
        $this->assertSame('active', $projection->status);
        $this->assertSame(2, $projection->counts['member_total']);
        $this->assertDatabaseCount('old_paths_registration_projection_history', 1);
        $this->assertDatabaseCount('old_paths_registration_receipts', 4);
    }

    public function test_schema_semantics_occurrence_and_linked_people_are_strictly_validated(): void
    {
        $cases = [];
        $cases['unknown field'] = tap($this->scenario('active'), fn (&$message) => $message['data']['contact_email'] = 'private@example.test');
        $cases['bad totals'] = tap($this->scenario('active'), fn (&$message) => $message['data']['counts']['adult_total'] = 3);
        $cases['unsorted roles'] = tap($this->scenario('active'), fn (&$message) => $message['data']['linked_members'][0]['roles'] = ['featured_guest', 'delegate']);
        $cases['uppercase UUID'] = tap($this->scenario('active'), fn (&$message) => $message['aggregate_id'] = strtoupper($message['aggregate_id']));
        $cases['unsafe ID evidence'] = tap($this->scenario('active'), fn (&$message) => $message['aggregate_id'] = 'private@example.test');

        foreach ($cases as $message) {
            $this->deliver($message)->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
        }
        $this->assertDatabaseCount('old_paths_registration_receipts', 0);
        $this->assertStringNotContainsString(
            'private@example.test',
            json_encode(IntegrationApiAudit::query()->get()->map->getAttributes(), JSON_THROW_ON_ERROR),
        );

        $unknownOccurrence = $this->scenario('terminal_error');
        $this->deliver($unknownOccurrence)
            ->assertConflict()
            ->assertJsonPath('error.code', 'occurrence_required')
            ->assertJsonPath('error.details.retryable', false);
        $this->assertDatabaseHas('old_paths_registration_receipts', [
            'message_id' => $unknownOccurrence['message_id'],
            'failure_code' => 'occurrence_required',
            'retryable' => false,
        ]);

        $unknownPerson = $this->scenario('active');
        $unknownPerson['message_id'] = 'eeeeeeee-0001-4000-8000-000000000001';
        $unknownPerson['data']['linked_members'][0]['bridge_person_id'] = '77777777-7777-4777-8777-777777777777';
        $response = $this->deliver($unknownPerson)->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
        $this->assertStringNotContainsString('first_name', $response->getContent());
        $this->assertDatabaseHas('old_paths_registration_receipts', [
            'message_id' => $unknownPerson['message_id'],
            'failure_code' => 'unknown_linked_people',
        ]);
    }

    public function test_receipt_and_projection_reads_are_minimized_and_audits_are_safe(): void
    {
        $active = $this->scenario('active');
        $this->withHeader('X-Request-ID', 'registration-write-001');
        $write = $this->deliver($active)->assertCreated();

        $this->withToken($this->readToken)
            ->withHeader('X-Request-ID', 'registration-receipt-001')
            ->getJson($this->receiptPath($active['message_id']))
            ->assertOk()
            ->assertJsonPath('data.receipt_id', $write->json('data.receipt_id'))
            ->assertJsonPath('data.processing_result', 'applied')
            ->assertJsonPath('data.first_request_id', 'registration-write-001')
            ->assertJsonMissingPath('data.canonical_body');

        $projectionResponse = $this->withToken($this->readToken)
            ->getJson($this->projectionPath($active['aggregate_id']))
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.linked_members.0.bridge_person_id', $this->fixture['bridge_people'][0]);
        $this->assertStringNotContainsString('Fixture Person', $projectionResponse->getContent());

        $audit = IntegrationApiAudit::query()->where('request_id', 'registration-write-001')->firstOrFail();
        $encoded = json_encode($audit->getAttributes(), JSON_THROW_ON_ERROR);
        $this->assertSame('old-paths:registrations:write', $audit->scope);
        $this->assertSame($active['message_id'], $audit->message_id);
        $this->assertSame($active['aggregate_id'], $audit->aggregate_id);
        $this->assertSame([$active['integrated_occurrence_id']], $audit->occurrence_public_uuids);
        $this->assertContains($active['data']['linked_members'][0]['bridge_person_id'], $audit->resource_public_uuids);
        $this->assertNull($audit->changes);
        $this->assertStringNotContainsString('Fixture Person', $encoded);
        $this->assertStringNotContainsString(explode('.', $this->writeToken, 2)[1], $encoded);
    }

    public function test_same_terminal_message_can_apply_after_the_stable_occurrence_mapping_is_fixed(): void
    {
        $message = $this->scenario('terminal_error');
        $first = $this->deliver($message)
            ->assertConflict()
            ->assertJsonPath('error.code', 'occurrence_required');

        EventYear::query()->forceCreate([
            'public_uuid' => $message['integrated_occurrence_id'],
            'event_id' => Event::query()->firstOrFail()->id,
            'year' => 2028,
            'name' => 'Corrected Fixture Occurrence',
            'starts_at' => '2028-09-20',
            'ends_at' => '2028-09-23',
            'status' => 'open',
            'old_paths_exposed' => true,
        ]);

        $this->deliver($message)
            ->assertCreated()
            ->assertJsonPath('data.result', 'applied')
            ->assertJsonPath('data.receipt_id', $first->json('error.details.receipt_id'));

        $this->assertDatabaseCount('old_paths_registration_receipts', 1);
        $this->assertDatabaseCount('old_paths_registration_receipt_attempts', 2);
        $this->assertDatabaseCount('old_paths_registration_projection_history', 1);
        $this->assertDatabaseHas('old_paths_registration_receipt_attempts', ['processing_result' => 'occurrence_required']);
        $this->assertDatabaseHas('old_paths_registration_receipt_attempts', ['processing_result' => 'applied']);
    }

    public function test_canonical_body_and_digest_are_durable_and_minimized(): void
    {
        $active = $this->scenario('active');
        $this->deliver($active)->assertCreated();

        $receipt = OldPathsRegistrationReceipt::query()->firstOrFail();
        $this->assertSame(hash('sha256', $receipt->canonical_body), $receipt->body_digest);
        $this->assertStringNotContainsString(' ', $receipt->canonical_body);
        $this->assertEquals($active, json_decode($receipt->canonical_body, true, flags: JSON_THROW_ON_ERROR));
        $this->assertNotNull($receipt->integration_credential_id);
        $this->assertDatabaseCount('old_paths_registration_projection_history', 1);
    }

    public function test_transient_processing_failures_return_a_sanitized_retryable_transport_response(): void
    {
        $this->partialMock(OldPathsRegistrationProjectionService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('process')->once()->andThrow(new RuntimeException('database password private-value'));
        });

        $message = $this->scenario('transient_retry');
        $response = $this->withHeader('X-Request-ID', 'registration-transient-001')
            ->withToken($this->writeToken)
            ->postJson($this->writePath(), $message)
            ->assertServiceUnavailable()
            ->assertJsonPath('request_id', 'registration-transient-001')
            ->assertJsonPath('error.code', 'temporarily_unavailable');

        $this->assertStringNotContainsString('database password', $response->getContent());
        $this->assertDatabaseHas('integration_api_audits', [
            'request_id' => 'registration-transient-001',
            'message_id' => $message['message_id'],
            'aggregate_id' => $message['aggregate_id'],
            'scope' => 'old-paths:registrations:write',
        ]);
        $this->assertDatabaseCount('old_paths_registration_receipts', 0);
    }

    private function createIntegratedRecords(): void
    {
        $event = Event::query()->create([
            'name' => 'Fixture Event',
            'type' => 'conference',
            'active' => true,
        ]);
        EventYear::query()->forceCreate([
            'public_uuid' => $this->fixture['integrated_occurrence_id'],
            'event_id' => $event->id,
            'year' => 2027,
            'name' => 'Fixture Occurrence',
            'starts_at' => '2027-09-20',
            'ends_at' => '2027-09-23',
            'status' => 'open',
            'old_paths_exposed' => true,
        ]);
        foreach ($this->fixture['bridge_people'] as $index => $publicUuid) {
            Person::query()->forceCreate([
                'public_uuid' => $publicUuid,
                'first_name' => 'Fixture Person '.($index + 1),
                'last_name' => 'Private',
            ]);
        }
    }

    private function scenario(string $name): array
    {
        return $this->fixture['scenarios'][$name];
    }

    private function deliver(array $message, ?string $token = null): TestResponse
    {
        return $this->withToken($token ?? $this->writeToken)->postJson($this->writePath(), $message);
    }

    private function token(string $name, array $scopes): string
    {
        return app(IntegrationCredentialIssuer::class)->issue($name, $scopes)['token'];
    }

    private function writePath(): string
    {
        return '/api/integrations/old-paths/v1/registration-projections';
    }

    private function receiptPath(string $messageId): string
    {
        return '/api/integrations/old-paths/v1/receipts/'.$messageId;
    }

    private function projectionPath(string $aggregateId): string
    {
        return $this->writePath().'/'.$aggregateId;
    }
}
