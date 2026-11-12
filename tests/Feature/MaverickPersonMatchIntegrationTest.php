<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\IntegrationApiAudit;
use App\Models\Person;
use App\Models\PersonMerge;
use App\Services\IntegrationCredentialIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MaverickPersonMatchIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = app(IntegrationCredentialIssuer::class)->issue('Maverick test', [
            'academic_people.read',
            'academic_people.write',
            'academic_people.match',
        ])['token'];
    }

    public function test_matching_and_attach_require_machine_credentials_with_their_own_scopes(): void
    {
        $person = Person::query()->create(['first_name' => 'Scope', 'last_name' => 'Person']);

        $this->withHeader('X-Request-ID', 'req-match-auth-001')
            ->postJson($this->matchPath(), $this->matchPayload())
            ->assertUnauthorized()
            ->assertHeader('X-Request-ID', 'req-match-auth-001')
            ->assertJsonPath('contract_version', 'bridge-maverick-academic-v1')
            ->assertJsonPath('error.code', 'unauthenticated');

        $readWrite = app(IntegrationCredentialIssuer::class)->issue('No match scope', [
            'academic_people.read',
            'academic_people.write',
        ])['token'];
        $this->withHeaders($this->headers($readWrite))
            ->postJson($this->matchPath(), $this->matchPayload())
            ->assertForbidden()
            ->assertJsonPath('error.code', 'insufficient_scope');

        $matchOnly = app(IntegrationCredentialIssuer::class)->issue('Match only', ['academic_people.match'])['token'];
        $this->withHeaders($this->headers($matchOnly, ['Idempotency-Key' => 'attach-scope-001']))
            ->postJson($this->attachPath($person), $this->attachPayload())
            ->assertForbidden()
            ->assertJsonPath('error.code', 'insufficient_scope');

        $this->withHeaders($this->headers($matchOnly))
            ->postJson($this->matchPath(), $this->matchPayload())
            ->assertOk();

        $this->assertDatabaseCount('academic_profiles', 0);
    }

    public function test_matches_rank_people_with_and_without_academic_profiles_using_duplicate_weights(): void
    {
        $church = Church::query()->create([
            'name' => 'Example Baptist Church',
            'address_city' => 'Elgin',
            'address_state' => 'IL',
        ]);
        $strong = Person::query()->create([
            'first_name' => 'Jane',
            'last_name' => 'Student',
            'email' => 'JANE@example.test',
            'phone' => '847-555-0100',
            'birthday' => '2007-04-12',
            'address_street' => '100 Private Lane',
            'address_city' => 'Elgin',
            'address_state' => 'IL',
            'home_church_id' => $church->id,
        ]);
        $strong->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $similar = Person::query()->create([
            'first_name' => 'Jayne',
            'last_name' => 'Student',
            'birthday' => '2007-04-12',
            'address_city' => 'Aurora',
        ]);
        $nameOnly = Person::query()->create([
            'first_name' => 'Jane',
            'last_name' => 'Student',
            'email' => 'other-jane@example.test',
            'phone' => '312-555-0199',
            'birthday' => '1970-01-01',
        ]);
        $nameOnly->academicProfile()->create(['student_status' => 'alumni']);
        $parent = Person::query()->create([
            'first_name' => 'Robert',
            'last_name' => 'Parent',
            'email' => 'jane@example.test',
            'phone' => '8475550100',
        ]);
        Person::query()->create(['first_name' => 'Unrelated', 'last_name' => 'Person', 'birthday' => '2001-02-03']);
        $peopleBefore = Person::query()->count();

        $response = $this->withHeaders($this->headers(['X-Request-ID' => 'req-match-001']))
            ->postJson($this->matchPath(), $this->matchPayload($church->public_uuid))
            ->assertOk()
            ->assertHeader('X-Request-ID', 'req-match-001')
            ->assertJsonPath('contract_version', 'bridge-maverick-academic-v1')
            ->assertJsonPath('request_id', 'req-match-001')
            ->assertJsonCount(3, 'data');

        $this->assertSame(
            [$strong->public_uuid, $similar->public_uuid, $nameOnly->public_uuid],
            array_column($response->json('data'), 'id')
        );
        $this->assertSame([100, 90, 25], array_column($response->json('data'), 'score'));
        $this->assertNotContains($parent->public_uuid, array_column($response->json('data'), 'id'));

        $response->assertJsonPath('data.0.display_name', 'Jane Student')
            ->assertJsonPath('data.0.city', 'Elgin, IL')
            ->assertJsonPath('data.0.birth_year', 2007)
            ->assertJsonPath('data.0.church.id', $church->public_uuid)
            ->assertJsonPath('data.0.church.name', 'Example Baptist Church')
            ->assertJsonPath('data.1.city', 'Aurora')
            ->assertJsonPath('data.1.church', null)
            ->assertJsonPath('data.2.birth_year', 1970);

        $strongSignals = array_column($response->json('data.0.signals'), 'type');
        foreach (['name', 'name_birthday', 'name_church', 'email', 'phone'] as $signal) {
            $this->assertContains($signal, $strongSignals);
        }
        $this->assertContains(
            ['type' => 'similar_name_birthday', 'label' => 'similar name and birthday'],
            $response->json('data.1.signals')
        );
        $this->assertSame([['type' => 'name', 'label' => 'same normalized name']], $response->json('data.2.signals'));

        foreach ($response->json('data') as $candidate) {
            $this->assertSame(['id', 'display_name', 'city', 'birth_year', 'church', 'score', 'signals'], array_keys($candidate));
            foreach ($candidate['signals'] as $signal) {
                $this->assertSame(['type', 'label'], array_keys($signal));
            }
        }

        $body = $response->getContent();
        foreach (['jane@example.test', 'other-jane@example.test', '8475550100', '3125550199', '100 Private Lane', '2007-04-12', 'Robert', 'Unrelated'] as $private) {
            $this->assertStringNotContainsStringIgnoringCase($private, $body);
        }

        $this->withHeaders($this->headers())
            ->postJson($this->matchPath(), array_merge($this->matchPayload($church->public_uuid), ['limit' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $strong->public_uuid);

        $this->assertSame($peopleBefore, Person::query()->count());
        $this->assertDatabaseCount('academic_profiles', 1);
        $this->assertDatabaseCount('integration_api_audits', 0);
        $this->assertDatabaseCount('integration_idempotency_keys', 0);
    }

    public function test_matches_normalize_names_and_contacts_and_return_nothing_without_a_compatible_name(): void
    {
        $punctuated = Person::query()->create(['first_name' => 'Mary-Kate', 'last_name' => "O'Brien"]);
        Person::query()->create([
            'first_name' => 'Someone',
            'last_name' => 'Else',
            'email' => 'shared@example.test',
            'phone' => '8475550111',
            'birthday' => '2006-06-06',
        ]);

        $this->withHeaders($this->headers())
            ->postJson($this->matchPath(), [
                'contract_version' => 'bridge-maverick-academic-v1',
                'person' => ['first_name' => 'marykate', 'last_name' => 'OBRIEN'],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $punctuated->public_uuid)
            ->assertJsonPath('data.0.score', 25);

        $this->withHeaders($this->headers())
            ->postJson($this->matchPath(), [
                'contract_version' => 'bridge-maverick-academic-v1',
                'person' => [
                    'first_name' => 'New',
                    'last_name' => 'Applicant',
                    'email' => 'Shared@Example.test',
                    'phone' => '+1 (847) 555-0111',
                    'birthday' => '2006-06-06',
                ],
            ])
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_match_validation_accepts_only_the_contract_fields(): void
    {
        $invalid = [
            'missing last name' => [['person' => ['first_name' => 'Jane']], 'person.last_name'],
            'blank first name' => [['person' => ['first_name' => '  ', 'last_name' => 'Student']], 'person.first_name'],
            'address not accepted' => [['person' => ['first_name' => 'Jane', 'last_name' => 'Student', 'address_city' => 'Elgin']], 'person'],
            'unknown root field' => [['person' => ['first_name' => 'Jane', 'last_name' => 'Student'], 'include_contacts' => true], 'include_contacts'],
            'bad email' => [['person' => ['first_name' => 'Jane', 'last_name' => 'Student', 'email' => 'not-an-email']], 'person.email'],
            'bad phone' => [['person' => ['first_name' => 'Jane', 'last_name' => 'Student', 'phone' => '555-0100']], 'person.phone'],
            'future birthday' => [['person' => ['first_name' => 'Jane', 'last_name' => 'Student', 'birthday' => now()->addDay()->toDateString()]], 'person.birthday'],
            'unknown church' => [['person' => ['first_name' => 'Jane', 'last_name' => 'Student', 'home_church_public_uuid' => (string) Str::uuid()]], 'person.home_church_public_uuid'],
            'limit too large' => [['person' => ['first_name' => 'Jane', 'last_name' => 'Student'], 'limit' => 11], 'limit'],
            'wrong contract' => [['contract_version' => 'bridge-maverick-academic-v2', 'person' => ['first_name' => 'Jane', 'last_name' => 'Student']], 'contract_version'],
        ];

        foreach ($invalid as $case => [$payload, $field]) {
            $response = $this->withHeaders($this->headers())
                ->postJson($this->matchPath(), array_merge(['contract_version' => 'bridge-maverick-academic-v1'], $payload))
                ->assertUnprocessable()
                ->assertJsonPath('error.code', 'validation_failed');

            $this->assertArrayHasKey($field, $response->json('error.details'), $case);
        }
    }

    public function test_attach_adds_an_onboarding_profile_moves_recruiting_to_applied_and_is_idempotent(): void
    {
        $person = Person::query()->create([
            'first_name' => 'Recruit',
            'last_name' => 'Applicant',
            'email' => 'recruit@example.test',
        ]);
        $person->recruitingProfile()->create(['engagement_stage' => 'engaged']);
        $person->syncRoles(['Prospect', 'Member']);
        $payload = $this->attachPayload();
        $headers = $this->headers([
            'Idempotency-Key' => 'attach-person-001',
            'X-Request-ID' => 'req-attach-001',
        ]);

        $first = $this->withHeaders($headers)
            ->postJson($this->attachPath($person), $payload)
            ->assertOk()
            ->assertJsonPath('data.type', 'academic_person')
            ->assertJsonPath('data.id', $person->public_uuid)
            ->assertJsonPath('data.record_state', 'active')
            ->assertJsonPath('data.maverick_origin_ids', [$payload['maverick_origin_id']])
            ->assertJsonPath('data.person.email', 'recruit@example.test')
            ->assertJsonPath('data.academic_profile.student_status', 'application_submitted')
            ->assertJsonPath('data.academic_profile.pbc_grad_year', 2030)
            ->assertJsonPath('data.academic_profile.major_studied', 'Missions');
        $revision = $first->json('data.source_revision');
        $first->assertHeader('ETag', '"'.$revision.'"');

        $person->refresh();
        $this->assertSame('applied', $person->recruitingProfile->engagement_stage);
        $this->assertNotNull($person->recruitingProfile->inactive_at);
        $this->assertSame('converted_to_academic', $person->recruitingProfile->inactive_reason);
        $this->assertEqualsCanonicalizing(['Onboarding', 'Member'], $person->roles);

        $this->withHeaders($this->headers())
            ->getJson('/api/integrations/maverick/v1/academic-people/'.$person->public_uuid)
            ->assertOk()
            ->assertJsonPath('data.source_revision', $revision);

        $this->withHeaders($headers)
            ->postJson($this->attachPath($person), $payload)
            ->assertOk()
            ->assertHeader('Idempotency-Replayed', 'true')
            ->assertHeader('ETag', '"'.$revision.'"')
            ->assertJsonPath('data.id', $person->public_uuid);

        $this->withHeaders($this->headers([
            'Idempotency-Key' => 'attach-person-002',
            'X-Request-ID' => 'req-attach-recovery-001',
        ]))->postJson($this->attachPath($person), $payload)
            ->assertOk()
            ->assertJsonPath('data.id', $person->public_uuid)
            ->assertJsonPath('data.source_revision', $revision);

        $changed = $payload;
        $changed['academic_profile']['major_studied'] = 'Evangelism';
        $this->withHeaders($headers)
            ->postJson($this->attachPath($person), $changed)
            ->assertConflict()
            ->assertJsonPath('error.code', 'idempotency_conflict');

        $this->flushHeaders()
            ->withHeaders($this->headers())
            ->postJson($this->attachPath($person), $payload)
            ->assertBadRequest()
            ->assertJsonPath('error.code', 'invalid_idempotency_key');

        $this->assertDatabaseCount('academic_profiles', 1);
        $this->assertDatabaseCount('external_references', 1);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('integration_api_audits', 2);
        $this->assertDatabaseHas('integration_api_audits', [
            'request_id' => 'req-attach-001',
            'action' => 'academic_person.attached',
            'person_public_uuid' => $person->public_uuid,
            'before_revision' => null,
        ]);
        $this->assertDatabaseHas('integration_api_audits', [
            'request_id' => 'req-attach-recovery-001',
            'action' => 'academic_person.attach_recovered',
        ]);
        $this->assertDatabaseHas('person_change_events', [
            'person_id' => $person->id,
            'event_type' => 'recruiting_converted_to_academic',
            'source' => 'maverick',
        ]);
    }

    public function test_attach_links_an_existing_onboarding_profile_and_refuses_other_academic_states(): void
    {
        $onboarding = Person::query()->create(['first_name' => 'Already', 'last_name' => 'Onboarding']);
        $onboarding->academicProfile()->create(['student_status' => 'application_submitted', 'major_studied' => 'Missions']);

        $this->withHeaders($this->headers(['Idempotency-Key' => 'attach-onboarding-001']))
            ->postJson($this->attachPath($onboarding), [
                'contract_version' => 'bridge-maverick-academic-v1',
                'maverick_origin_id' => (string) Str::uuid(),
            ])
            ->assertOk()
            ->assertJsonPath('data.academic_profile.student_status', 'application_submitted')
            ->assertJsonPath('data.academic_profile.major_studied', 'Missions')
            ->assertJsonCount(1, 'data.maverick_origin_ids');
        $this->assertDatabaseHas('integration_api_audits', [
            'person_public_uuid' => $onboarding->public_uuid,
            'action' => 'academic_person.attached',
        ]);
        $this->assertNotNull(
            IntegrationApiAudit::query()->where('person_public_uuid', $onboarding->public_uuid)->value('before_revision')
        );

        $student = Person::query()->create(['first_name' => 'Current', 'last_name' => 'Student']);
        $student->academicProfile()->create(['student_status' => 'current_student']);
        $this->withHeaders($this->headers(['Idempotency-Key' => 'attach-student-001']))
            ->postJson($this->attachPath($student), $this->attachPayload())
            ->assertConflict()
            ->assertJsonPath('error.code', 'academic_profile_exists')
            ->assertJsonPath('error.details.student_status', 'current_student')
            ->assertJsonPath('error.details.record_state', 'active');

        $inactive = Person::query()->create(['first_name' => 'Inactive', 'last_name' => 'Onboarding']);
        $inactive->academicProfile()->create([
            'student_status' => 'application_submitted',
            'inactive_at' => now(),
            'inactive_reason' => 'other',
        ]);
        $this->withHeaders($this->headers(['Idempotency-Key' => 'attach-inactive-001']))
            ->postJson($this->attachPath($inactive), $this->attachPayload())
            ->assertConflict()
            ->assertJsonPath('error.code', 'academic_profile_exists')
            ->assertJsonPath('error.details.record_state', 'inactive');

        $this->assertDatabaseCount('external_references', 1);
        $this->assertSame('current_student', $student->academicProfile()->value('student_status'));
    }

    public function test_attach_rejects_conflicting_origins_missing_or_merged_people_and_invalid_payloads(): void
    {
        $first = Person::query()->create(['first_name' => 'First', 'last_name' => 'Person']);
        $second = Person::query()->create(['first_name' => 'Second', 'last_name' => 'Person']);
        $payload = $this->attachPayload();

        $this->withHeaders($this->headers(['Idempotency-Key' => 'attach-origin-001']))
            ->postJson($this->attachPath($first), $payload)
            ->assertOk();

        $this->withHeaders($this->headers(['Idempotency-Key' => 'attach-origin-002']))
            ->postJson($this->attachPath($second), $payload)
            ->assertConflict()
            ->assertJsonPath('error.code', 'origin_identity_conflict');
        $this->assertNull($second->academicProfile()->first());

        $this->withHeaders($this->headers(['Idempotency-Key' => 'attach-missing-001']))
            ->postJson('/api/integrations/maverick/v1/academic-people/'.Str::uuid().'/attach', $this->attachPayload())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'person_not_found');

        $duplicate = Person::query()->create(['first_name' => 'Merged', 'last_name' => 'Duplicate']);
        $duplicateId = $duplicate->id;
        $duplicateUuid = $duplicate->public_uuid;
        $duplicate->delete();
        PersonMerge::query()->create([
            'survivor_person_id' => $second->id,
            'duplicate_person_id' => $duplicateId,
            'merged_at' => now(),
            'duplicate_snapshot' => ['attributes' => ['id' => $duplicateId, 'public_uuid' => $duplicateUuid]],
        ]);
        $this->withHeaders($this->headers(['Idempotency-Key' => 'attach-merged-001']))
            ->postJson('/api/integrations/maverick/v1/academic-people/'.$duplicateUuid.'/attach', $this->attachPayload())
            ->assertConflict()
            ->assertJsonPath('error.code', 'person_merged')
            ->assertJsonPath('error.details.merged_into.id', $second->public_uuid);

        foreach ([
            'maverick_origin_id' => ['contract_version' => 'bridge-maverick-academic-v1'],
            'person' => array_merge($this->attachPayload(), ['person' => ['email' => 'changed@example.test']]),
            'academic_profile' => array_merge($this->attachPayload(), ['academic_profile' => ['student_status' => 'current_student']]),
            'contract_version' => array_merge($this->attachPayload(), ['contract_version' => 'other']),
        ] as $field => $invalidPayload) {
            $response = $this->withHeaders($this->headers(['Idempotency-Key' => 'attach-invalid-'.$field]))
                ->postJson($this->attachPath($second), $invalidPayload)
                ->assertUnprocessable()
                ->assertJsonPath('error.code', 'validation_failed');

            $this->assertArrayHasKey($field, $response->json('error.details'));
        }

        $this->assertDatabaseCount('academic_profiles', 1);
        $this->assertDatabaseCount('integration_idempotency_keys', 1);
    }

    public function test_mirrored_person_matches_fixture_declares_only_the_contract_fields(): void
    {
        $fixture = json_decode(
            file_get_contents(base_path('tests/Fixtures/bridge-maverick-academic-v1/person-matches.json')),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        $this->assertSame('bridge-maverick-academic-v1', $fixture['contract_version']);
        $this->assertSame(['id', 'display_name', 'city', 'birth_year', 'church', 'score', 'signals'], array_keys($fixture['data'][0]));
        $this->assertSame(['type', 'label'], array_keys($fixture['data'][0]['signals'][0]));
    }

    private function matchPayload(?string $churchUuid = null): array
    {
        return [
            'contract_version' => 'bridge-maverick-academic-v1',
            'person' => array_filter([
                'first_name' => 'Jane',
                'last_name' => 'Student',
                'email' => 'jane@example.test',
                'phone' => '+18475550100',
                'birthday' => '2007-04-12',
                'home_church_public_uuid' => $churchUuid,
            ]),
        ];
    }

    private function attachPayload(): array
    {
        return [
            'contract_version' => 'bridge-maverick-academic-v1',
            'maverick_origin_id' => (string) Str::uuid(),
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

    private function matchPath(): string
    {
        return '/api/integrations/maverick/v1/person-matches';
    }

    private function attachPath(Person $person): string
    {
        return '/api/integrations/maverick/v1/academic-people/'.$person->public_uuid.'/attach';
    }
}
