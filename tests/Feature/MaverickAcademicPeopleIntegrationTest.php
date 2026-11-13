<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\IntegrationCredential;
use App\Models\Person;
use App\Models\PersonMerge;
use App\Services\IntegrationCredentialIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MaverickAcademicPeopleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = app(IntegrationCredentialIssuer::class)->issue('Maverick test', [
            'academic_people.read',
            'academic_people.write',
            'academic_people.transition',
        ])['token'];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_machine_authentication_is_scoped_hashed_and_request_ids_are_returned(): void
    {
        $this->withHeader('X-Request-ID', 'req-auth-001')
            ->getJson($this->basePath())
            ->assertUnauthorized()
            ->assertHeader('X-Request-ID', 'req-auth-001')
            ->assertJsonPath('contract_version', 'bridge-maverick-academic-v1')
            ->assertJsonPath('request_id', 'req-auth-001')
            ->assertJsonPath('error.code', 'unauthenticated');

        $credential = IntegrationCredential::query()->firstOrFail();
        $secret = explode('.', $this->token, 2)[1];
        $this->assertSame(hash('sha256', $secret), $credential->token_hash);
        $this->assertStringNotContainsString($secret, json_encode($credential->getAttributes(), JSON_THROW_ON_ERROR));

        $readOnly = app(IntegrationCredentialIssuer::class)->issue('Read only', ['academic_people.read'])['token'];
        $this->withHeaders($this->headers($readOnly, ['Idempotency-Key' => 'read-only-create-001']))
            ->postJson($this->basePath(), $this->createPayload())
            ->assertForbidden()
            ->assertJsonPath('error.code', 'insufficient_scope');

        $this->withHeaders(['Authorization' => 'Bearer '.$this->token, 'X-Request-ID' => 'bad request'])
            ->getJson($this->basePath())
            ->assertBadRequest()
            ->assertJsonPath('error.code', 'invalid_request_id');
    }

    public function test_list_defaults_to_all_active_academic_people_and_supports_onboarding_cursor_filtering(): void
    {
        $onboarding = $this->academicPerson('Onboard', 'One', 'application_submitted');
        $current = $this->academicPerson('Current', 'Two', 'current_student');
        $inactive = $this->academicPerson('Inactive', 'Three', 'former_student');
        $inactive->academicProfile()->update([
            'inactive_at' => now(),
            'inactive_reason' => 'other',
        ]);
        Person::query()->create(['first_name' => 'Not', 'last_name' => 'Academic']);

        $first = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $onboarding->public_uuid)
            ->assertJsonPath('meta.pagination.has_more', true);
        $this->assertSame(1, $first->json('meta.pagination.per_page'));

        $cursor = $first->json('meta.pagination.next_cursor');
        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?per_page=1&cursor='.urlencode($cursor))
            ->assertOk()
            ->assertJsonPath('data.0.id', $current->public_uuid)
            ->assertJsonPath('meta.pagination.has_more', false);

        $tamperedCursor = substr($cursor, 0, -1).(str_ends_with($cursor, '0') ? '1' : '0');
        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?per_page=1&cursor='.urlencode($tamperedCursor))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_cursor');

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?per_page=1&state=all&cursor='.urlencode($cursor))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_cursor');

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?population=onboarding')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.academic_profile.student_status', 'application_submitted');

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?state=inactive')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inactive->public_uuid)
            ->assertJsonPath('data.0.record_state', 'inactive');
    }

    public function test_show_exposes_stable_person_and_home_church_public_identity(): void
    {
        $church = Church::query()->create([
            'name' => 'Public Baptist Church',
            'address_city' => 'Elgin',
            'address_state' => 'IL',
        ]);
        $person = $this->academicPerson('Home', 'Church', 'application_submitted', $church);

        $response = $this->withHeaders($this->headers(['X-Request-ID' => 'req-show-001']))
            ->getJson($this->basePath().'/'.$person->public_uuid)
            ->assertOk()
            ->assertHeader('X-Request-ID', 'req-show-001')
            ->assertJsonPath('data.id', $person->public_uuid)
            ->assertJsonPath('data.person.home_church.id', $church->public_uuid)
            ->assertJsonPath('data.person.home_church.name', 'Public Baptist Church');

        $revision = $response->json('data.source_revision');
        $response->assertHeader('ETag', '"'.$revision.'"');
        $this->assertMatchesRegularExpression('/^sha256:[a-f0-9]{64}$/', $revision);
        $this->assertSame($person->public_uuid, $person->fresh()->public_uuid);

        $person->forceFill(['public_uuid' => (string) Str::uuid()])->save();
        $church->forceFill(['public_uuid' => (string) Str::uuid()])->save();
        $this->assertSame($response->json('data.id'), $person->fresh()->public_uuid);
        $this->assertSame($response->json('data.person.home_church.id'), $church->fresh()->public_uuid);
    }

    public function test_create_is_idempotent_audited_and_never_creates_a_bridge_user(): void
    {
        $church = Church::query()->create(['name' => 'Create Church']);
        $payload = $this->createPayload($church->public_uuid);
        $headers = $this->headers([
            'Idempotency-Key' => 'create-person-001',
            'X-Request-ID' => 'req-create-001',
        ]);

        $first = $this->withHeaders($headers)
            ->postJson($this->basePath(), $payload)
            ->assertCreated()
            ->assertJsonPath('data.record_state', 'active')
            ->assertJsonPath('data.maverick_origin_ids.0', $payload['maverick_origin_id'])
            ->assertJsonPath('data.academic_profile.student_status', 'application_submitted')
            ->assertJsonPath('data.person.home_church.id', $church->public_uuid);

        $personUuid = $first->json('data.id');
        $firstRevision = $first->json('data.source_revision');
        $first->assertHeader('ETag', '"'.$firstRevision.'"');

        $this->withHeaders($headers)
            ->postJson($this->basePath(), $payload)
            ->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'true')
            ->assertJsonPath('data.id', $personUuid);

        $this->withHeaders($this->headers([
            'Idempotency-Key' => 'create-person-002',
            'X-Request-ID' => 'req-create-recovery-001',
        ]))->postJson($this->basePath(), $payload)
            ->assertCreated()
            ->assertJsonPath('data.id', $personUuid);

        $changed = $payload;
        $changed['person']['first_name'] = 'Different';
        $this->withHeaders($headers)
            ->postJson($this->basePath(), $changed)
            ->assertConflict()
            ->assertJsonPath('error.code', 'idempotency_conflict');

        $this->assertDatabaseCount('people', 1);
        $this->assertDatabaseCount('academic_profiles', 1);
        $this->assertDatabaseCount('external_references', 1);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('integration_api_audits', 2);
        $this->assertDatabaseHas('integration_api_audits', [
            'request_id' => 'req-create-001',
            'action' => 'academic_person.created',
            'person_public_uuid' => $personUuid,
        ]);
        $this->assertDatabaseHas('integration_api_audits', [
            'request_id' => 'req-create-recovery-001',
            'action' => 'academic_person.create_recovered',
            'person_public_uuid' => $personUuid,
        ]);
    }

    public function test_patch_is_revision_guarded_and_rejects_fields_outside_the_allow_list(): void
    {
        $person = $this->academicPerson('Patch', 'Person', 'application_submitted');
        $show = $this->withHeaders($this->headers())->getJson($this->basePath().'/'.$person->public_uuid);
        $revision = $show->json('data.source_revision');

        $this->withHeaders($this->headers(['If-Match' => '"'.$revision.'"']))
            ->patchJson($this->basePath().'/'.$person->public_uuid, [
                'contract_version' => 'bridge-maverick-academic-v1',
                'academic_profile' => ['student_status' => 'current_student'],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed');

        $updated = $this->withHeaders($this->headers([
            'If-Match' => '"'.$revision.'"',
            'X-Request-ID' => 'req-patch-001',
        ]))->patchJson($this->basePath().'/'.$person->public_uuid, [
            'contract_version' => 'bridge-maverick-academic-v1',
            'person' => ['email' => 'patched@example.test'],
            'academic_profile' => ['major_studied' => 'Missions'],
        ])->assertOk()
            ->assertJsonPath('data.person.email', 'patched@example.test')
            ->assertJsonPath('data.academic_profile.major_studied', 'Missions');

        $this->assertNotSame($revision, $updated->json('data.source_revision'));
        $this->withHeaders($this->headers(['If-Match' => $revision]))
            ->patchJson($this->basePath().'/'.$person->public_uuid, [
                'contract_version' => 'bridge-maverick-academic-v1',
                'person' => ['email' => 'stale@example.test'],
            ])
            ->assertConflict()
            ->assertJsonPath('error.code', 'revision_conflict');

        $this->withHeaders($this->headers(['If-Match' => '']))
            ->patchJson($this->basePath().'/'.$person->public_uuid, [
                'contract_version' => 'bridge-maverick-academic-v1',
                'person' => ['email' => 'missing-revision@example.test'],
            ])
            ->assertStatus(428)
            ->assertJsonPath('error.code', 'revision_required');

        foreach ([['person' => []], ['academic_profile' => []]] as $emptyPatch) {
            $this->withHeaders($this->headers(['If-Match' => $updated->json('data.source_revision')]))
                ->patchJson($this->basePath().'/'.$person->public_uuid, array_merge([
                    'contract_version' => 'bridge-maverick-academic-v1',
                ], $emptyPatch))
                ->assertUnprocessable()
                ->assertJsonPath('error.code', 'validation_failed');
        }

        $this->assertDatabaseHas('integration_api_audits', [
            'request_id' => 'req-patch-001',
            'action' => 'academic_person.updated',
        ]);
    }

    public function test_lifecycle_changes_require_explicit_revision_guarded_transition_endpoints(): void
    {
        $person = $this->academicPerson('Transition', 'Person', 'application_submitted');
        $revision = $this->revisionFor($person);

        $promoted = $this->withHeaders($this->headers(['If-Match' => $revision]))
            ->postJson($this->basePath().'/'.$person->public_uuid.'/transitions/current-student', [
                'contract_version' => 'bridge-maverick-academic-v1',
            ])
            ->assertOk()
            ->assertJsonPath('data.academic_profile.student_status', 'current_student');

        $studentRevision = $promoted->json('data.source_revision');
        $this->assertContains('Student', $person->refresh()->roles);
        $this->assertNotContains('Onboarding', $person->roles);

        $alumni = $this->withHeaders($this->headers(['If-Match' => $studentRevision]))
            ->postJson($this->basePath().'/'.$person->public_uuid.'/transitions/alumni', [
                'contract_version' => 'bridge-maverick-academic-v1',
                'pbc_grad_year' => 2026,
            ])
            ->assertOk()
            ->assertJsonPath('data.academic_profile.student_status', 'alumni')
            ->assertJsonPath('data.academic_profile.completion_status', 'graduated')
            ->assertJsonPath('data.academic_profile.pbc_grad_year', 2026);

        $this->assertContains('Alumni', $person->refresh()->roles);
        $this->withHeaders($this->headers(['If-Match' => $alumni->json('data.source_revision')]))
            ->postJson($this->basePath().'/'.$person->public_uuid.'/transitions/current-student', [
                'contract_version' => 'bridge-maverick-academic-v1',
            ])
            ->assertConflict()
            ->assertJsonPath('error.code', 'invalid_academic_transition');

        $former = $this->academicPerson('Former', 'Person', 'current_student');
        $this->withHeaders($this->headers(['If-Match' => $this->revisionFor($former)]))
            ->postJson($this->basePath().'/'.$former->public_uuid.'/transitions/former-student', [
                'contract_version' => 'bridge-maverick-academic-v1',
                'completion_status' => 'withdrew',
            ])
            ->assertOk()
            ->assertJsonPath('data.academic_profile.student_status', 'former_student')
            ->assertJsonPath('data.academic_profile.completion_status', 'withdrew');
    }

    public function test_inactive_and_merged_records_have_explicit_read_only_representations(): void
    {
        $inactive = $this->academicPerson('Inactive', 'ReadOnly', 'former_student');
        $inactive->academicProfile()->update(['inactive_at' => now(), 'inactive_reason' => 'other']);
        $inactiveShow = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'/'.$inactive->public_uuid)
            ->assertOk()
            ->assertJsonPath('data.record_state', 'inactive')
            ->assertJsonPath('data.academic_profile.inactive_reason', 'other');

        $this->withHeaders($this->headers(['If-Match' => $inactiveShow->json('data.source_revision')]))
            ->patchJson($this->basePath().'/'.$inactive->public_uuid, [
                'contract_version' => 'bridge-maverick-academic-v1',
                'person' => ['email' => 'blocked@example.test'],
            ])
            ->assertConflict()
            ->assertJsonPath('error.code', 'academic_person_inactive');

        $survivor = $this->academicPerson('Merge', 'Survivor', 'current_student');
        $duplicate = $this->academicPerson('Merge', 'Duplicate', 'application_submitted');
        $duplicateId = $duplicate->id;
        $duplicateUuid = $duplicate->public_uuid;
        $snapshot = ['attributes' => $duplicate->getAttributes()];
        $duplicate->delete();
        PersonMerge::query()->create([
            'survivor_person_id' => $survivor->id,
            'duplicate_person_id' => $duplicateId,
            'merged_at' => now(),
            'duplicate_snapshot' => $snapshot,
            'related_summary' => ['academic_profiles' => 1],
        ]);

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'/'.$duplicateUuid)
            ->assertOk()
            ->assertJsonPath('data.id', $duplicateUuid)
            ->assertJsonPath('data.record_state', 'merged')
            ->assertJsonPath('data.merged_into.id', $survivor->public_uuid)
            ->assertJsonPath('data.person', null)
            ->assertJsonPath('data.academic_profile', null);

        $nonAcademic = Person::query()->create(['first_name' => 'Merge', 'last_name' => 'Non Academic']);
        $nonAcademicId = $nonAcademic->id;
        $nonAcademicUuid = $nonAcademic->public_uuid;
        $nonAcademic->delete();
        PersonMerge::query()->create([
            'survivor_person_id' => $survivor->id,
            'duplicate_person_id' => $nonAcademicId,
            'merged_at' => now(),
            'duplicate_snapshot' => ['attributes' => ['id' => $nonAcademicId, 'public_uuid' => $nonAcademicUuid]],
        ]);

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'/'.$nonAcademicUuid)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'academic_person_not_found');
    }

    public function test_unknown_academic_statuses_are_quarantined_without_aborting_the_page(): void
    {
        $missing = $this->academicPerson('Missing', 'Status', 'application_submitted');
        $whitespace = $this->academicPerson('Whitespace', 'Status', 'application_submitted');
        $invalid = $this->academicPerson('Invalid', 'Status', 'application_submitted');
        DB::table('academic_profiles')->where('person_id', $missing->id)->update(['student_status' => null]);
        DB::table('academic_profiles')->where('person_id', $whitespace->id)->update(['student_status' => '   ']);
        DB::table('academic_profiles')->where('person_id', $invalid->id)->update(['student_status' => 'legacy_student']);

        $response = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?student_status=unknown')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $records = collect($response->json('data'))->keyBy('id');
        $this->assertSame('unknown', $records[$missing->public_uuid]['academic_profile']['student_status']);
        $this->assertSame('missing', $records[$missing->public_uuid]['academic_profile']['student_status_issue']['code']);
        $this->assertNull($records[$missing->public_uuid]['academic_profile']['student_status_issue']['source_value']);
        $this->assertSame('unknown', $records[$whitespace->public_uuid]['academic_profile']['student_status']);
        $this->assertSame('missing', $records[$whitespace->public_uuid]['academic_profile']['student_status_issue']['code']);
        $this->assertNull($records[$whitespace->public_uuid]['academic_profile']['student_status_issue']['source_value']);
        $this->assertSame('unknown', $records[$invalid->public_uuid]['academic_profile']['student_status']);
        $this->assertSame('unsupported', $records[$invalid->public_uuid]['academic_profile']['student_status_issue']['code']);
        $this->assertSame('legacy_student', $records[$invalid->public_uuid]['academic_profile']['student_status_issue']['source_value']);
    }

    public function test_incremental_sync_includes_exact_utc_boundary_and_post_sync_merge_tombstones(): void
    {
        Carbon::setTestNow('2026-08-05 12:00:00 UTC');
        $survivor = $this->academicPerson('Merge', 'Survivor', 'current_student');
        $duplicate = $this->academicPerson('Merge', 'Duplicate', 'application_submitted');

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?state=all')
            ->assertOk()
            ->assertJsonFragment(['id' => $duplicate->public_uuid, 'record_state' => 'active']);

        Carbon::setTestNow('2026-08-05 13:00:00 UTC');
        DB::table('academic_profiles')->where('person_id', $survivor->id)->update(['updated_at' => now()]);
        $duplicateId = $duplicate->id;
        $duplicateUuid = $duplicate->public_uuid;
        $duplicate->delete();
        $firstMerge = PersonMerge::query()->create([
            'survivor_person_id' => $survivor->id,
            'duplicate_person_id' => $duplicateId,
            'merged_at' => now(),
            'duplicate_snapshot' => [
                'attributes' => ['id' => $duplicateId, 'public_uuid' => $duplicateUuid],
                'profile_summaries' => [['label' => 'Academic']],
            ],
            'survivor_snapshot' => ['attributes' => ['id' => $survivor->id, 'public_uuid' => $survivor->public_uuid]],
            'related_summary' => ['academic_profiles' => 1],
        ]);

        $incremental = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?state=all&updated_after=2026-08-05T08%3A00%3A00-05%3A00')
            ->assertOk();

        $incremental->assertJsonFragment(['id' => $survivor->public_uuid, 'record_state' => 'active']);
        $incremental->assertJsonFragment(['id' => $duplicateUuid, 'record_state' => 'merged']);

        Carbon::setTestNow('2026-08-05 14:00:00 UTC');
        $final = $this->academicPerson('Merge', 'Final', 'current_student');
        $survivorId = $survivor->id;
        $survivorUuid = $survivor->public_uuid;
        $survivor->delete();
        PersonMerge::query()->create([
            'survivor_person_id' => $final->id,
            'duplicate_person_id' => $survivorId,
            'merged_at' => now(),
            'duplicate_snapshot' => [
                'attributes' => ['id' => $survivorId, 'public_uuid' => $survivorUuid],
                'profile_summaries' => [['label' => 'Academic']],
            ],
            'survivor_snapshot' => ['attributes' => ['id' => $final->id, 'public_uuid' => $final->public_uuid]],
            'related_summary' => ['academic_profiles' => 1],
        ]);

        $this->assertSame($final->public_uuid, $firstMerge->fresh()->survivor_public_uuid);
        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?state=merged&updated_after=2026-08-05T09%3A00%3A00-05%3A00')
            ->assertOk()
            ->assertJsonFragment(['id' => $duplicateUuid, 'merged_into' => ['id' => $final->public_uuid]]);
        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'/'.$duplicateUuid)
            ->assertOk()
            ->assertJsonPath('data.merged_into.id', $final->public_uuid);

        $mergedPage = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?state=merged&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $duplicateUuid)
            ->assertJsonPath('meta.pagination.has_more', true);
        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?state=merged&per_page=1&cursor='.urlencode($mergedPage->json('meta.pagination.next_cursor')))
            ->assertOk()
            ->assertJsonPath('data.0.id', $survivorUuid)
            ->assertJsonPath('data.0.merged_into.id', $final->public_uuid);
    }

    public function test_merge_hook_assigns_a_uuid_when_a_legacy_snapshot_has_none(): void
    {
        $survivor = $this->academicPerson('Legacy', 'Survivor', 'current_student');
        $merge = PersonMerge::query()->create([
            'survivor_person_id' => $survivor->id,
            'duplicate_person_id' => 999999,
            'merged_at' => now(),
            'duplicate_snapshot' => ['attributes' => ['id' => 999999]],
            'related_summary' => ['academic_profiles_merged' => 1],
        ]);

        $this->assertTrue(Str::isUuid($merge->duplicate_public_uuid));
        $this->assertSame($survivor->public_uuid, $merge->survivor_public_uuid);
        $this->assertTrue($merge->duplicate_was_academic);
    }

    public function test_migration_backfills_historical_and_chained_merge_public_uuids(): void
    {
        $migration = require database_path('migrations/2026_08_05_000000_create_maverick_academic_people_integration.php');
        $migration->down();

        DB::table('people')->insert([
            'id' => 300,
            'first_name' => 'Historical',
            'last_name' => 'Final',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('person_merges')->insert([
            [
                'survivor_person_id' => null,
                'duplicate_person_id' => 100,
                'merged_at' => now()->subDays(2),
                'duplicate_snapshot' => json_encode([
                    'attributes' => ['id' => 100],
                ], JSON_THROW_ON_ERROR),
                'survivor_snapshot' => json_encode(['attributes' => ['id' => 200]], JSON_THROW_ON_ERROR),
                'related_summary' => json_encode(['academic_profiles_merged' => 1], JSON_THROW_ON_ERROR),
                'created_at' => now()->subDays(2),
                'updated_at' => now()->subDays(2),
            ],
            [
                'survivor_person_id' => 300,
                'duplicate_person_id' => 200,
                'merged_at' => now()->subDay(),
                'duplicate_snapshot' => json_encode([
                    'attributes' => ['id' => 200],
                    'profile_summaries' => [['label' => 'Academic']],
                ], JSON_THROW_ON_ERROR),
                'survivor_snapshot' => json_encode(['attributes' => ['id' => 300]], JSON_THROW_ON_ERROR),
                'related_summary' => json_encode(['academic_profiles' => 1], JSON_THROW_ON_ERROR),
                'created_at' => now()->subDay(),
                'updated_at' => now()->subDay(),
            ],
        ]);

        $migration->up();

        $finalUuid = DB::table('people')->where('id', 300)->value('public_uuid');
        $merges = DB::table('person_merges')->orderBy('id')->get();
        $this->assertTrue(Str::isUuid($finalUuid));
        $this->assertTrue(Str::isUuid($merges[0]->duplicate_public_uuid));
        $this->assertTrue(Str::isUuid($merges[1]->duplicate_public_uuid));
        $this->assertSame($finalUuid, $merges[0]->survivor_public_uuid);
        $this->assertSame($finalUuid, $merges[1]->survivor_public_uuid);
        $this->assertTrue((bool) $merges[0]->duplicate_was_academic);
        $this->assertTrue((bool) $merges[1]->duplicate_was_academic);
    }

    public function test_maverick_reference_timestamp_drives_incremental_discovery_updated_at_and_revision(): void
    {
        Carbon::setTestNow('2026-08-05 12:00:00 UTC');
        $person = $this->academicPerson('Origin', 'Timestamp', 'application_submitted');
        $reference = $person->externalReferences()->create([
            'source' => 'maverick_academic_person',
            'external_id' => (string) Str::uuid(),
        ]);

        $before = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'/'.$person->public_uuid)
            ->assertOk();

        Carbon::setTestNow('2026-08-05 13:00:00 UTC');
        $reference->touch();

        $incremental = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?updated_after=2026-08-05T12%3A30%3A00Z')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $person->public_uuid)
            ->assertJsonPath('data.0.updated_at', '2026-08-05T13:00:00+00:00');

        $this->assertNotSame(
            $before->json('data.source_revision'),
            $incremental->json('data.0.source_revision')
        );
    }

    public function test_legal_first_name_is_sent_only_when_set_and_patchable(): void
    {
        $person = $this->academicPerson('Max', 'Prodehl', 'current_student');
        $show = $this->withHeaders($this->headers())->getJson($this->basePath().'/'.$person->public_uuid)->assertOk();
        $this->assertArrayNotHasKey('legal_first_name', $show->json('data.person'));
        $revision = $show->json('data.source_revision');

        $updated = $this->withHeaders($this->headers(['If-Match' => '"'.$revision.'"']))
            ->patchJson($this->basePath().'/'.$person->public_uuid, [
                'contract_version' => 'bridge-maverick-academic-v1',
                'person' => ['legal_first_name' => 'Raymond'],
            ])
            ->assertOk()
            ->assertJsonPath('data.person.first_name', 'Max')
            ->assertJsonPath('data.person.legal_first_name', 'Raymond');
        $this->assertSame('Raymond Prodehl', $person->fresh()->legal_full_name);

        $this->withHeaders($this->headers(['If-Match' => '"'.$updated->json('data.source_revision').'"']))
            ->patchJson($this->basePath().'/'.$person->public_uuid, [
                'contract_version' => 'bridge-maverick-academic-v1',
                'person' => ['legal_first_name' => null],
            ])
            ->assertOk();
        $this->assertNull($person->fresh()->legal_first_name);
        $this->assertSame($revision, $this->revisionFor($person));
    }

    public function test_create_stores_a_legal_first_name_and_drops_one_equal_to_first_name(): void
    {
        $payload = $this->createPayload();
        $payload['person']['first_name'] = 'Max';
        $payload['person']['legal_first_name'] = 'Raymond';
        $this->withHeaders($this->headers(['Idempotency-Key' => 'legal-name-create-1']))
            ->postJson($this->basePath(), $payload)
            ->assertCreated()
            ->assertJsonPath('data.person.legal_first_name', 'Raymond');

        $same = $this->createPayload();
        $same['person']['email'] = 'same@example.test';
        $same['person']['legal_first_name'] = 'jane';
        $response = $this->withHeaders($this->headers(['Idempotency-Key' => 'legal-name-create-2']))
            ->postJson($this->basePath(), $same)
            ->assertCreated();
        $this->assertArrayNotHasKey('legal_first_name', $response->json('data.person'));
    }

    public function test_mirrored_fixture_declares_the_supported_contract_shape(): void
    {
        $fixture = json_decode(
            file_get_contents(base_path('tests/Fixtures/bridge-maverick-academic-v1/academic-person.json')),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        $this->assertSame('bridge-maverick-academic-v1', $fixture['contract_version']);
        $this->assertSame('academic_person', $fixture['data']['type']);
        $this->assertTrue(str_starts_with($fixture['data']['source_revision'], 'sha256:'));
        $this->assertArrayHasKey('maverick_origin_ids', $fixture['data']);
        $this->assertArrayHasKey('home_church', $fixture['data']['person']);
        $this->assertArrayHasKey('student_status', $fixture['data']['academic_profile']);
        $this->assertArrayHasKey('student_status_issue', $fixture['data']['academic_profile']);
    }

    private function academicPerson(string $firstName, string $lastName, string $status, ?Church $church = null): Person
    {
        $person = Person::query()->create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'home_church_id' => $church?->id,
        ]);
        $person->academicProfile()->create(['student_status' => $status]);

        return $person->fresh(['academicProfile', 'homeChurch']);
    }

    private function revisionFor(Person $person): string
    {
        return $this->withHeaders($this->headers())
            ->getJson($this->basePath().'/'.$person->public_uuid)
            ->json('data.source_revision');
    }

    private function createPayload(?string $churchUuid = null): array
    {
        return [
            'contract_version' => 'bridge-maverick-academic-v1',
            'maverick_origin_id' => (string) Str::uuid(),
            'person' => [
                'first_name' => 'Jane',
                'last_name' => 'Student',
                'email' => 'jane@example.test',
                'phone' => '+18475550100',
                'gender' => 'female',
                'birthday' => '2007-04-12',
                'address_street' => '100 College Drive',
                'address_city' => 'Elgin',
                'address_state' => 'IL',
                'address_zip' => '60120',
                'home_church_public_uuid' => $churchUuid,
            ],
            'academic_profile' => [
                'pbc_grad_year' => 2030,
                'major_studied' => 'Missions',
            ],
        ];
    }

    private function headers(array|string|null $tokenOrExtra = null, array $extra = []): array
    {
        $token = $this->token;
        if (is_string($tokenOrExtra)) {
            $token = $tokenOrExtra;
        } elseif (is_array($tokenOrExtra)) {
            $extra = $tokenOrExtra;
        }

        return array_merge([
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ], $extra);
    }

    private function basePath(): string
    {
        return '/api/integrations/maverick/v1/academic-people';
    }
}
