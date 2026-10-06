<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventSpeaker;
use App\Models\EventYear;
use App\Models\GuestSpeakerProfile;
use App\Models\IntegrationApiAudit;
use App\Models\OldPathsProfileCorrectionProposal;
use App\Models\OldPathsProfileCorrectionReceipt;
use App\Models\Person;
use App\Models\SegmentScope;
use App\Models\User;
use App\Services\IntegrationCredentialIssuer;
use App\Support\PermissionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OldPathsProfileCorrectionIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private EventYear $occurrence;

    private Person $person;

    private string $writeToken;

    private string $readToken;

    private array $fixture;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = json_decode(file_get_contents(base_path('tests/Fixtures/old-paths-bridge-profile-correction-v1/profile-corrections.json')), true, flags: JSON_THROW_ON_ERROR);

        $event = Event::query()->create(['name' => 'Correction Event', 'type' => 'conference', 'active' => true]);
        $this->occurrence = EventYear::query()->create([
            'event_id' => $event->id, 'year' => 2027, 'name' => 'Correction Occurrence',
            'starts_at' => '2027-07-01', 'ends_at' => '2027-07-04', 'status' => 'open', 'old_paths_exposed' => true,
        ]);
        $this->person = Person::query()->create(['first_name' => 'Original', 'last_name' => 'Speaker', 'email' => 'speaker@example.test']);
        GuestSpeakerProfile::query()->create(['person_id' => $this->person->id, 'bio' => 'Original biography']);
        EventSpeaker::query()->create([
            'event_id' => $event->id, 'event_year_id' => $this->occurrence->id,
            'person_id' => $this->person->id, 'status' => 'confirmed', 'source' => 'test',
        ]);
        $this->writeToken = $this->token(['old-paths:profile-corrections:write']);
        $this->readToken = $this->token(['old-paths:receipts:read']);
    }

    public function test_intake_is_strict_evidence_only_and_exact_replay_returns_the_stable_current_outcome(): void
    {
        $payload = $this->payload();
        $response = $this->withToken($this->writeToken)->postJson($this->path(), $payload)
            ->assertAccepted()
            ->assertJsonPath('data.result', 'review_required')
            ->assertJsonPath('data.status', 'pending');
        $proposalId = $response->json('data.proposal_id');
        $submissionKeys = array_keys($response->json('data'));
        sort($submissionKeys);
        $expectedSubmissionKeys = [...$this->outcomeKeys(), 'receipt_id'];
        sort($expectedSubmissionKeys);
        $this->assertSame($expectedSubmissionKeys, $submissionKeys);

        $this->assertSame('Original', $this->person->fresh()->first_name);
        $this->assertSame(2, $this->person->fresh()->profile_revision);
        $this->assertDatabaseCount('old_paths_profile_correction_proposals', 1);
        $receipt = OldPathsProfileCorrectionReceipt::query()->firstOrFail();
        $this->assertSame(hash('sha256', $receipt->canonical_body), $receipt->body_digest);
        $this->assertEquals($payload, json_decode($receipt->canonical_body, true, flags: JSON_THROW_ON_ERROR));

        $this->withToken($this->writeToken)->postJson($this->path(), $payload)
            ->assertOk()
            ->assertJsonPath('data.result', 'duplicate')
            ->assertJsonPath('data.proposal_id', $proposalId)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.current_profile_revision', 2);

        $poll = $this->withToken($this->readToken)->getJson($this->path().'/'.$proposalId)
            ->assertOk()
            ->assertJsonPath('data.proposal_id', $proposalId)
            ->assertJsonPath('data.message_id', $payload['message_id'])
            ->assertJsonPath('data.source_record_id', $payload['data']['source_record_id'])
            ->assertJsonPath('data.bridge_person_id', $this->person->public_uuid)
            ->assertJsonPath('data.integrated_occurrence_id', $this->occurrence->public_uuid)
            ->assertJsonPath('data.field', 'first_name')
            ->assertJsonPath('data.observed_profile_revision', 2)
            ->assertJsonPath('data.current_profile_revision', 2)
            ->assertJsonPath('data.prior_profile_revision', null)
            ->assertJsonPath('data.resulting_profile_revision', null)
            ->assertJsonPath('data.field_decision', null)
            ->assertJsonPath('data.reviewed_at', null)
            ->assertJsonPath('data.reviewer_id', null)
            ->assertJsonPath('data.review_reason', null)
            ->assertJsonMissingPath('data.from')
            ->assertJsonMissingPath('data.to')
            ->assertJsonMissingPath('data.reason');
        $pollKeys = array_keys($poll->json('data'));
        sort($pollKeys);
        $expectedOutcomeKeys = $this->outcomeKeys();
        sort($expectedOutcomeKeys);
        $this->assertSame($expectedOutcomeKeys, $pollKeys);

        $auditJson = json_encode(IntegrationApiAudit::query()->get()->map->getAttributes(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Corrected', $auditJson);
        $this->assertStringNotContainsString($payload['data']['reason'], $auditJson);
        $audit = IntegrationApiAudit::query()->where('action', 'old_paths.profile_corrections.review_required')->firstOrFail();
        $this->assertSame($payload['message_id'], $audit->message_id);
        $this->assertSame($payload['aggregate_id'], $audit->aggregate_id);
        $this->assertSame([$this->occurrence->public_uuid], $audit->occurrence_public_uuids);
        $this->assertContains($proposalId, $audit->resource_public_uuids);
        $this->assertContains($payload['data']['source_record_id'], $audit->resource_public_uuids);
        $this->assertContains($this->person->public_uuid, $audit->resource_public_uuids);
        $this->assertSame('2', $audit->before_revision);
        $this->assertSame('2', $audit->after_revision);
    }

    public function test_scope_schema_actor_change_and_exact_confirmed_assignment_are_enforced(): void
    {
        $this->withToken($this->readToken)->postJson($this->path(), $this->payload())->assertForbidden();

        $bad = $this->payload();
        $bad['data']['changes']['field'] = 'notes';
        $this->withToken($this->writeToken)->postJson($this->path(), $bad)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonPath('error.details.detail_code', 'forbidden_field');
        $this->assertDatabaseCount('old_paths_profile_correction_receipts', 0);

        EventSpeaker::query()->where('person_id', $this->person->id)->update(['status' => 'pending']);
        $this->withToken($this->writeToken)->postJson($this->path(), $this->payload())
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonPath('error.details.detail_code', 'unknown_person');
        $this->assertSame('Original', $this->person->fresh()->first_name);
    }

    public function test_revoked_and_expired_credentials_hide_dedup_while_active_rotation_replays_same_proposal(): void
    {
        $payload = $this->payload();
        $first = $this->withToken($this->writeToken)->postJson($this->path(), $payload)->assertAccepted();
        $proposalId = $first->json('data.proposal_id');

        $rotated = app(IntegrationCredentialIssuer::class)->issue(
            'Rotated profile correction writer',
            ['old-paths:profile-corrections:write'],
        );
        $this->withToken($rotated['token'])->postJson($this->path(), $payload)
            ->assertOk()
            ->assertJsonPath('data.result', 'duplicate')
            ->assertJsonPath('data.proposal_id', $proposalId);

        $revoked = app(IntegrationCredentialIssuer::class)->issue(
            'Revoked profile correction writer',
            ['old-paths:profile-corrections:write'],
        );
        $revoked['credential']->update(['revoked_at' => now()]);
        $this->withToken($revoked['token'])->postJson($this->path(), $payload)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        $expired = app(IntegrationCredentialIssuer::class)->issue(
            'Expired profile correction writer',
            ['old-paths:profile-corrections:write'],
            now()->subMinute(),
        );
        $this->withToken($expired['token'])->postJson($this->path(), $payload)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        $this->assertDatabaseCount('old_paths_profile_correction_proposals', 1);
        $this->assertDatabaseCount('old_paths_profile_correction_receipts', 1);
    }

    public function test_terminal_mapping_retry_updates_one_receipt_and_appends_attempt(): void
    {
        $payload = $this->payload();
        $payload['message_id'] = (string) Str::uuid();
        $payload['aggregate_id'] = (string) Str::uuid();
        $payload['integrated_occurrence_id'] = (string) Str::uuid();

        $first = $this->withToken($this->writeToken)->postJson($this->path(), $payload)
            ->assertConflict()
            ->assertJsonPath('error.code', 'occurrence_required');
        $event = Event::query()->firstOrFail();
        $fixed = EventYear::query()->forceCreate([
            'public_uuid' => $payload['integrated_occurrence_id'], 'event_id' => $event->id, 'year' => 2028,
            'name' => 'Repaired Occurrence', 'starts_at' => '2028-07-01', 'ends_at' => '2028-07-04',
            'status' => 'open', 'old_paths_exposed' => true,
        ]);
        EventSpeaker::query()->create([
            'event_id' => $event->id, 'event_year_id' => $fixed->id, 'person_id' => $this->person->id,
            'status' => 'confirmed', 'source' => 'repair',
        ]);

        $this->withToken($this->writeToken)->postJson($this->path(), $payload)
            ->assertAccepted()
            ->assertJsonPath('data.receipt_id', $first->json('error.details.receipt_id'));
        $this->assertDatabaseCount('old_paths_profile_correction_receipts', 1);
        $this->assertDatabaseCount('old_paths_profile_correction_receipt_attempts', 2);
        $this->assertSame('review_required', OldPathsProfileCorrectionReceipt::query()->firstOrFail()->processing_result);
    }

    public function test_aggregate_revision_conflicts_and_stale_messages_have_no_effect(): void
    {
        $original = $this->payload();
        $this->withToken($this->writeToken)->postJson($this->path(), $original)->assertAccepted();

        $conflict = $original;
        $conflict['message_id'] = (string) Str::uuid();
        $conflict['data']['changes']['to'] = 'Different';
        $this->withToken($this->writeToken)->postJson($this->path(), $conflict)
            ->assertConflict()->assertJsonPath('error.code', 'revision_conflict');

        $newer = $original;
        $newer['message_id'] = (string) Str::uuid();
        $newer['aggregate_revision'] = 2;
        $newer['data']['changes']['to'] = 'Newest';
        $this->withToken($this->writeToken)->postJson($this->path(), $newer)->assertAccepted();

        $stale = $original;
        $stale['message_id'] = (string) Str::uuid();
        $this->withToken($this->writeToken)->postJson($this->path(), $stale)
            ->assertConflict()->assertJsonPath('error.code', 'stale_revision');
        $this->assertSame('Original', $this->person->fresh()->first_name);
    }

    public function test_rejected_and_superseded_reviews_preserve_profile_and_append_terminal_evidence(): void
    {
        $reviewer = User::factory()->withPermissions([
            PermissionCatalog::DATA_QUALITY_VIEW, PermissionCatalog::DATA_QUALITY_REVIEW, PermissionCatalog::PEOPLE_EDIT,
        ])->withSegmentEdit(SegmentScope::GUEST_SPEAKERS)->create();

        foreach (['rejected', 'superseded'] as $index => $decision) {
            $payload = $this->payload();
            $payload['message_id'] = (string) Str::uuid();
            $payload['aggregate_id'] = (string) Str::uuid();
            $proposal = OldPathsProfileCorrectionProposal::query()->where('public_uuid',
                $this->withToken($this->writeToken)->postJson($this->path(), $payload)->assertAccepted()->json('data.proposal_id')
            )->firstOrFail();
            $this->actingAs($reviewer)->post(route('admin.data-quality.profile-corrections.review', $proposal), [
                'decision' => $decision, 'reason' => 'Reviewed without mutation '.($index + 1),
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($decision, $proposal->fresh()->status);
            $this->assertDatabaseHas('old_paths_profile_correction_review_actions', [
                'proposal_id' => $proposal->id,
                'decision' => $decision,
                'prior_profile_revision' => null,
                'current_profile_revision' => 2,
                'resulting_profile_revision' => null,
            ]);
        }

        $this->assertSame('Original', $this->person->fresh()->first_name);
        $this->assertSame(2, $this->person->fresh()->profile_revision);
        $this->assertDatabaseCount('old_paths_profile_correction_review_actions', 2);
    }

    public function test_staff_review_requires_both_permissions_and_access_and_acceptance_is_atomic(): void
    {
        $proposal = $this->createProposal();
        $reviewOnly = User::factory()->withPermissions([PermissionCatalog::DATA_QUALITY_VIEW, PermissionCatalog::DATA_QUALITY_REVIEW])->create();
        $this->actingAs($reviewOnly)->post(route('admin.data-quality.profile-corrections.review', $proposal), [
            'decision' => 'accepted', 'reason' => 'Verified.',
        ])->assertForbidden();

        $reviewer = User::factory()->withPermissions([
            PermissionCatalog::DATA_QUALITY_VIEW, PermissionCatalog::DATA_QUALITY_REVIEW, PermissionCatalog::PEOPLE_EDIT,
        ])->withSegmentEdit(SegmentScope::GUEST_SPEAKERS)->create();
        $reviewerId = $reviewer->public_uuid;
        $this->actingAs($reviewer)->post(route('admin.data-quality.profile-corrections.review', $proposal), [
            'decision' => 'accepted', 'reason' => '<b>Verified correction.</b>',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Corrected', $this->person->fresh()->first_name);
        $this->assertSame(3, $this->person->fresh()->profile_revision);
        $this->assertDatabaseHas('old_paths_profile_correction_proposals', ['id' => $proposal->id, 'status' => 'accepted']);
        $this->assertDatabaseHas('old_paths_profile_correction_review_actions', [
            'proposal_id' => $proposal->id, 'reviewer_public_uuid' => $reviewerId, 'decision' => 'accepted',
            'reason' => 'Verified correction.', 'prior_profile_revision' => 2, 'current_profile_revision' => 2,
            'resulting_profile_revision' => 3,
        ]);

        $this->withToken($this->writeToken)->postJson($this->path(), $this->payload())
            ->assertOk()
            ->assertJsonPath('data.result', 'duplicate')
            ->assertJsonPath('data.proposal_id', $proposal->public_uuid)
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.field_decision', 'accepted')
            ->assertJsonPath('data.prior_profile_revision', 2)
            ->assertJsonPath('data.current_profile_revision', 2)
            ->assertJsonPath('data.resulting_profile_revision', 3)
            ->assertJsonPath('data.reviewer_id', $reviewerId)
            ->assertJsonPath('data.review_reason', 'Verified correction.');

        $this->actingAs($reviewer)->post(route('admin.data-quality.profile-corrections.review', $proposal), [
            'decision' => 'rejected', 'reason' => 'Try again.',
        ])->assertConflict()->assertSee('already_reviewed');
        $this->assertDatabaseCount('old_paths_profile_correction_review_actions', 1);
    }

    public function test_acceptance_conflict_returns_409_without_mutation_or_terminal_decision(): void
    {
        $proposal = $this->createProposal();
        $this->person->update(['last_name' => 'Changed elsewhere']);
        $this->assertSame(3, $this->person->fresh()->profile_revision);
        $reviewer = User::factory()->withPermissions([
            PermissionCatalog::DATA_QUALITY_VIEW, PermissionCatalog::DATA_QUALITY_REVIEW, PermissionCatalog::PEOPLE_EDIT,
        ])->withSegmentEdit(SegmentScope::GUEST_SPEAKERS)->create();

        $this->actingAs($reviewer)->post(route('admin.data-quality.profile-corrections.review', $proposal), [
            'decision' => 'accepted', 'reason' => 'Verified.',
        ])->assertConflict()->assertSee('No mutation was applied');

        $this->assertSame('Original', $this->person->fresh()->first_name);
        $this->assertSame('pending', $proposal->fresh()->status);
        $this->assertDatabaseCount('old_paths_profile_correction_review_actions', 0);
    }

    public function test_accepted_biography_correction_increments_profile_revision_exactly_once(): void
    {
        $payload = $this->payload();
        $payload['message_id'] = (string) Str::uuid();
        $payload['aggregate_id'] = (string) Str::uuid();
        $payload['data']['changes'] = [
            'field' => 'biography',
            'from' => 'Original biography',
            'to' => 'Accepted biography correction',
        ];
        $response = $this->withToken($this->writeToken)->postJson($this->path(), $payload)->assertAccepted();
        $proposal = OldPathsProfileCorrectionProposal::query()->where('public_uuid', $response->json('data.proposal_id'))->firstOrFail();
        $reviewer = User::factory()->withPermissions([
            PermissionCatalog::DATA_QUALITY_VIEW, PermissionCatalog::DATA_QUALITY_REVIEW, PermissionCatalog::PEOPLE_EDIT,
        ])->withSegmentEdit(SegmentScope::GUEST_SPEAKERS)->create();

        $this->actingAs($reviewer)->post(route('admin.data-quality.profile-corrections.review', $proposal), [
            'decision' => 'accepted',
            'reason' => 'Verified biography correction.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Accepted biography correction', $this->person->guestSpeakerProfile()->firstOrFail()->bio);
        $this->assertSame(3, $this->person->fresh()->profile_revision);
        $this->assertDatabaseHas('old_paths_profile_correction_review_actions', [
            'proposal_id' => $proposal->id,
            'prior_profile_revision' => 2,
            'current_profile_revision' => 2,
            'resulting_profile_revision' => 3,
        ]);
    }

    public function test_canonical_fixture_shape_and_contract_detail_codes_are_supported(): void
    {
        DB::table('event_years')->where('id', $this->occurrence->id)->update(['public_uuid' => $this->fixture['ids']['integrated_occurrence_id']]);
        DB::table('people')->where('id', $this->person->id)->update([
            'public_uuid' => $this->fixture['ids']['bridge_person_id'],
            'profile_revision' => 5,
            'email' => 'before@example.invalid',
        ]);
        $this->occurrence->refresh();
        $this->person->refresh();

        $pending = $this->fixture['bodies']['pending'];
        $pending['data']['changes']['from'] = ' BEFORE@example.invalid ';
        $pending['data']['reason'] = '<b>Synthetic correction submitted for review</b>';
        $response = $this->withToken($this->writeToken)->postJson($this->path(), $pending)
            ->assertAccepted()
            ->assertJsonPath('data.field', 'email')
            ->assertJsonPath('data.current_profile_revision', 5);
        $receipt = OldPathsProfileCorrectionReceipt::query()->where('message_id', $pending['message_id'])->firstOrFail();
        $canonical = json_decode($receipt->canonical_body, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('before@example.invalid', $canonical['data']['changes']['from']);
        $this->assertSame('Synthetic correction submitted for review', $canonical['data']['reason']);
        $this->assertSame(hash('sha256', $receipt->canonical_body), $receipt->body_digest);
        $this->assertNotNull($response->json('data.proposal_id'));

        $this->withToken($this->writeToken)->postJson($this->path(), $this->fixture['bodies']['unknown_person'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', $this->fixture['scenarios']['unknown_person']['code'])
            ->assertJsonPath('error.details.detail_code', $this->fixture['scenarios']['unknown_person']['detail_code']);
        $this->withToken($this->writeToken)->postJson($this->path(), $this->fixture['bodies']['forbidden_field'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', $this->fixture['scenarios']['forbidden_field']['code'])
            ->assertJsonPath('error.details.detail_code', $this->fixture['scenarios']['forbidden_field']['detail_code']);
    }

    public function test_message_ids_conflict_globally_across_registration_and_profile_capabilities(): void
    {
        $profile = $this->payload();
        $this->withToken($this->writeToken)->postJson($this->path(), $profile)->assertAccepted();
        $registrationToken = $this->token(['old-paths:registrations:write']);
        $registration = $this->registrationPayload($profile['message_id'], (string) Str::uuid());
        $this->withToken($registrationToken)->postJson('/api/integrations/old-paths/v1/registration-projections', $registration)
            ->assertConflict()->assertJsonPath('error.code', 'message_conflict');

        $registration['message_id'] = (string) Str::uuid();
        $registration['aggregate_id'] = (string) Str::uuid();
        $this->withToken($registrationToken)->postJson('/api/integrations/old-paths/v1/registration-projections', $registration)->assertCreated();
        $otherProfile = $this->payload();
        $otherProfile['message_id'] = $registration['message_id'];
        $otherProfile['aggregate_id'] = (string) Str::uuid();
        $this->withToken($this->writeToken)->postJson($this->path(), $otherProfile)
            ->assertConflict()->assertJsonPath('error.code', 'message_conflict');
        $this->assertDatabaseCount('old_paths_profile_correction_proposals', 1);
    }

    private function createProposal(): OldPathsProfileCorrectionProposal
    {
        $response = $this->withToken($this->writeToken)->postJson($this->path(), $this->payload())->assertAccepted();

        return OldPathsProfileCorrectionProposal::query()->where('public_uuid', $response->json('data.proposal_id'))->firstOrFail();
    }

    private function payload(): array
    {
        return [
            'schema' => 'old-paths-bridge.profile-correction.v1',
            'message_id' => 'cb313c6d-f7e9-4f24-8a98-f98f7224d9be',
            'aggregate_id' => 'ab313c6d-f7e9-4f24-8a98-f98f7224d9be',
            'aggregate_revision' => 1,
            'occurred_at' => '2027-07-03T16:00:00Z',
            'old_paths_event_id' => 'db313c6d-f7e9-4f24-8a98-f98f7224d9be',
            'integrated_occurrence_id' => $this->occurrence->public_uuid,
            'type' => 'profile-correction.proposed',
            'data' => [
                'bridge_person_id' => $this->person->public_uuid,
                'observed_profile_revision' => 2,
                'source_record_id' => 'eb313c6d-f7e9-4f24-8a98-f98f7224d9be',
                'actor' => ['type' => 'guest_capability', 'reference_id' => 'fb313c6d-f7e9-4f24-8a98-f98f7224d9be'],
                'changes' => ['field' => 'first_name', 'from' => 'Original', 'to' => 'Corrected'],
                'reason' => 'Guest supplied a corrected reusable name',
            ],
        ];
    }

    private function path(): string
    {
        return '/api/integrations/old-paths/v1/profile-correction-proposals';
    }

    private function registrationPayload(string $messageId, string $aggregateId): array
    {
        return [
            'schema' => 'old-paths-bridge.registration.v1',
            'message_id' => $messageId,
            'aggregate_id' => $aggregateId,
            'aggregate_revision' => 1,
            'occurred_at' => '2027-07-03T16:00:00Z',
            'old_paths_event_id' => (string) Str::uuid(),
            'integrated_occurrence_id' => $this->occurrence->public_uuid,
            'type' => 'registration.projected',
            'data' => [
                'status' => 'active',
                'counts' => [
                    'adult_total' => 0, 'men' => 0, 'ladies' => 0, 'unspecified_adults' => 0,
                    'teens' => 0, 'children' => 0, 'nursery' => 0, 'unknown_age' => 0,
                    'attending_total' => 0, 'member_total' => 0,
                ],
                'linked_members' => [],
            ],
        ];
    }

    private function outcomeKeys(): array
    {
        return [
            'result', 'proposal_id', 'message_id', 'source_record_id', 'bridge_person_id',
            'integrated_occurrence_id', 'aggregate_revision', 'field', 'observed_profile_revision',
            'current_profile_revision', 'prior_profile_revision', 'resulting_profile_revision',
            'status', 'field_decision', 'reviewed_at', 'reviewer_id', 'review_reason',
        ];
    }

    private function token(array $scopes): string
    {
        return app(IntegrationCredentialIssuer::class)->issue('Profile correction test', $scopes)['token'];
    }
}
