<?php

namespace Tests\Feature;

use App\Models\AcademicProfile;
use App\Models\Church;
use App\Models\Person;
use App\Services\IntegrationCredentialIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class MaverickChurchIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = app(IntegrationCredentialIssuer::class)->issue('Maverick churches test', [
            'academic_people.read',
        ])['token'];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_church_routes_require_the_existing_academic_people_read_scope(): void
    {
        $this->getJson($this->basePath())
            ->assertUnauthorized()
            ->assertJsonPath('contract_version', 'bridge-maverick-academic-v1')
            ->assertJsonPath('error.code', 'unauthenticated');

        $this->getJson($this->searchPath().'?q=church')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        $writeOnly = app(IntegrationCredentialIssuer::class)->issue('Write only', [
            'academic_people.write',
        ])['token'];

        $this->withHeaders($this->headers($writeOnly))
            ->getJson($this->basePath())
            ->assertForbidden()
            ->assertJsonPath('error.code', 'insufficient_scope');

        $this->withHeaders($this->headers($writeOnly))
            ->getJson($this->searchPath().'?q=church')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'insufficient_scope');
    }

    public function test_search_strictly_validates_query_and_limit(): void
    {
        $this->withHeaders($this->headers())
            ->getJson($this->searchPath())
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonValidationErrors('q', 'error.details');

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q=%20a%20')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q', 'error.details');

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q='.urlencode('... --- !!!'))
            ->assertUnprocessable()
            ->assertJsonPath('error.details.q.0', 'The query must contain searchable letters or numbers.');

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q='.urlencode('one two three four five six'))
            ->assertUnprocessable()
            ->assertJsonPath('error.details.q.0', 'The query may contain at most 5 search terms.');

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q='.str_repeat('a', 101))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q', 'error.details');

        foreach (['0', '21', '1.5'] as $limit) {
            $this->withHeaders($this->headers())
                ->getJson($this->searchPath().'?q=church&limit='.$limit)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('limit', 'error.details');
        }

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q=church&cursor=unexpected')
            ->assertUnprocessable()
            ->assertJsonPath('error.details.cursor.0', 'This field is not permitted by the contract.');
    }

    public function test_search_uses_complete_directory_semantics_for_name_location_and_pastor(): void
    {
        $nameChurch = Church::query()->create(['name' => 'Heritage Baptist Church']);
        $locationChurch = Church::query()->create([
            'name' => 'Community Bible Church',
            'address_city' => 'Elgin',
            'address_state' => 'IL',
            'address_zip' => '60120',
        ]);
        $pastorChurch = Church::query()->create(['name' => 'Faith Baptist Church']);
        $pastor = Person::query()->create([
            'first_name' => 'Barnabas',
            'last_name' => 'Shepherd',
            'email' => 'barnabas@example.test',
            'phone' => '8475550101',
            'home_church_id' => $pastorChurch->id,
        ]);
        $pastorChurch->update(['senior_pastor_id' => $pastor->id]);

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q=Heritage')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $nameChurch->public_uuid);

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q='.urlencode('Elgin, IL'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $locationChurch->public_uuid);

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q=60120')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $locationChurch->public_uuid);

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q='.urlencode('Barnabas Shepherd'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pastorChurch->public_uuid)
            ->assertJsonPath('data.0.senior_pastor.id', $pastor->public_uuid);
    }

    public function test_search_handles_state_only_and_non_state_two_letter_terms(): void
    {
        $illinois = Church::query()->create([
            'name' => 'Pastorless Illinois Church',
            'address_state' => 'IL',
        ]);
        Church::query()->create([
            'name' => 'Indiana Church',
            'address_state' => 'IN',
        ]);
        $twoLetterName = Church::query()->create([
            'name' => 'BC Fellowship',
            'address_state' => 'IL',
        ]);

        $stateResponse = $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q=IL')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $illinois->public_uuid]);
        $this->assertNull(
            collect($stateResponse->json('data'))->firstWhere('id', $illinois->public_uuid)['senior_pastor']
        );

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q=BC')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $twoLetterName->public_uuid);
    }

    public function test_search_does_not_match_private_contact_address_or_legacy_pastor_fields(): void
    {
        $church = Church::query()->create([
            'name' => 'Public Selection Church',
            'pastor' => 'Legacysecret Person',
            'address_street' => '900 Streetsecret Avenue',
            'phone' => '8475550199',
            'email' => 'Emailsecret@example.test',
            'website' => 'https://websitesecret.example.test',
        ]);
        $pastor = Person::query()->create([
            'first_name' => 'Public',
            'last_name' => 'Pastor',
            'email' => 'Pastoremailsecret@example.test',
            'phone' => '8475550188',
            'home_church_id' => $church->id,
        ]);
        $church->update(['senior_pastor_id' => $pastor->id]);

        foreach (['Legacysecret', 'Streetsecret', 'Emailsecret', 'Websitesecret', '5550199', 'Pastoremailsecret', '5550188'] as $query) {
            $this->withHeaders($this->headers())
                ->getJson($this->searchPath().'?q='.$query)
                ->assertOk()
                ->assertJsonCount(0, 'data');
        }
    }

    public function test_search_includes_churches_outside_academic_status_populations(): void
    {
        $church = Church::query()->create(['name' => 'Independent Directory Church']);
        Person::query()->create([
            'first_name' => 'Directory',
            'last_name' => 'Contact',
            'home_church_id' => $church->id,
        ]);

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q=Independent')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $church->public_uuid);
    }

    public function test_search_is_deterministically_ordered_and_honors_the_bounded_limit(): void
    {
        $zeta = Church::query()->create(['name' => 'Zeta Limit Church']);
        $alpha = Church::query()->create(['name' => 'Alpha Limit Church']);
        $beta = Church::query()->create(['name' => 'Beta Limit Church']);

        $response = $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q=Limit&limit=2')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertSame([
            $alpha->public_uuid,
            $beta->public_uuid,
        ], collect($response->json('data'))->pluck('id')->all());
        $this->assertNotContains($zeta->public_uuid, collect($response->json('data'))->pluck('id')->all());

        $firstSameName = Church::query()->create(['name' => 'Same Name Limit Church']);
        $secondSameName = Church::query()->create(['name' => 'Same Name Limit Church']);
        $sameNameResponse = $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q='.urlencode('Same Name'))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertSame([
            $firstSameName->public_uuid,
            $secondSameName->public_uuid,
        ], collect($sameNameResponse->json('data'))->pluck('id')->all());

        foreach (range(1, 21) as $index) {
            Church::query()->create(['name' => sprintf('Defaultcap Church %02d', $index)]);
        }

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q=Defaultcap')
            ->assertOk()
            ->assertJsonCount(20, 'data');
    }

    public function test_search_returns_only_the_compact_selection_shape_and_envelope(): void
    {
        $church = Church::query()->create([
            'name' => 'Resource Shape Church',
            'address_city' => 'Chicago',
            'address_state' => 'IL',
            'address_zip' => '60601',
            'address_street' => 'Private Street',
            'phone' => '8475550100',
            'email' => 'private-church@example.test',
            'website' => 'https://private.example.test',
        ]);
        $pastor = Person::query()->create([
            'first_name' => 'Full',
            'last_name' => 'Resource',
            'email' => 'private-pastor@example.test',
            'phone' => '8475550101',
            'home_church_id' => $church->id,
        ]);
        $church->update(['senior_pastor_id' => $pastor->id]);

        $response = $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q=Shape')
            ->assertOk()
            ->assertJsonPath('contract_version', 'bridge-maverick-academic-v1')
            ->assertJsonStructure(['contract_version', 'request_id', 'data']);

        $this->assertSame([
            'id',
            'name',
            'city',
            'state',
            'postal_code',
            'senior_pastor',
        ], array_keys($response->json('data.0')));
        $this->assertSame([
            'id',
            'first_name',
            'last_name',
        ], array_keys($response->json('data.0.senior_pastor')));
        $this->assertSame($church->public_uuid, $response->json('data.0.id'));
        $this->assertSame($pastor->public_uuid, $response->json('data.0.senior_pastor.id'));
        $this->assertSame('Chicago', $response->json('data.0.city'));
        $this->assertSame('IL', $response->json('data.0.state'));
        $this->assertSame('60601', $response->json('data.0.postal_code'));
    }

    public function test_search_returns_null_senior_pastor_in_the_compact_shape(): void
    {
        $church = Church::query()->create(['name' => 'Pastorless Shape Church']);

        $this->withHeaders($this->headers())
            ->getJson($this->searchPath().'?q=Pastorless')
            ->assertOk()
            ->assertJsonPath('data.0.id', $church->public_uuid)
            ->assertJsonPath('data.0.senior_pastor', null);
    }

    public function test_show_returns_the_exact_stable_church_shape_and_etag(): void
    {
        Carbon::setTestNow('2026-08-05 14:00:00 UTC');
        $church = Church::query()->create([
            'name' => 'Example Baptist Church',
            'phone' => '8475550100',
            'email' => 'office@example.test',
            'website' => 'https://example.test',
            'address_street' => '100 Main Street',
            'address_city' => 'Elgin',
            'address_state' => 'IL',
            'address_zip' => '60120',
        ]);
        Carbon::setTestNow('2026-08-05 15:00:00 UTC');
        $pastor = Person::query()->create([
            'first_name' => 'John',
            'last_name' => 'Pastor',
            'email' => 'john@example.test',
            'phone' => '8475550101',
            'home_church_id' => $church->id,
        ]);
        $church->update(['senior_pastor_id' => $pastor->id]);

        $response = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'/'.$church->public_uuid)
            ->assertOk()
            ->assertJsonPath('contract_version', 'bridge-maverick-academic-v1');

        $resource = $response->json('data');
        $this->assertSame([
            'type',
            'id',
            'source_revision',
            'name',
            'phone',
            'email',
            'website',
            'address_street',
            'address_city',
            'address_state',
            'address_zip',
            'senior_pastor',
            'updated_at',
        ], array_keys($resource));
        $this->assertSame([
            'id',
            'first_name',
            'last_name',
            'email',
            'phone',
        ], array_keys($resource['senior_pastor']));
        $this->assertSame('church', $resource['type']);
        $this->assertSame($church->public_uuid, $resource['id']);
        $this->assertSame($pastor->public_uuid, $resource['senior_pastor']['id']);
        $this->assertSame('2026-08-05T15:00:00+00:00', $resource['updated_at']);
        $this->assertMatchesRegularExpression('/^sha256:[a-f0-9]{64}$/', $resource['source_revision']);
        $response->assertHeader('ETag', '"'.$resource['source_revision'].'"');

        $churchWithoutPastor = Church::query()->create(['name' => 'No Pastor Church']);
        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'/'.$churchWithoutPastor->public_uuid)
            ->assertOk()
            ->assertJsonPath('data.senior_pastor', null);

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'/'.Str::uuid())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'church_not_found');
    }

    public function test_list_uses_signed_filter_bound_cursor_pagination_and_strict_filters(): void
    {
        $firstChurch = Church::query()->create(['name' => 'First Church']);
        $secondChurch = Church::query()->create(['name' => 'Second Church']);

        $first = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $firstChurch->public_uuid)
            ->assertJsonPath('meta.pagination.has_more', true);
        $cursor = $first->json('meta.pagination.next_cursor');

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?per_page=1&cursor='.urlencode($cursor))
            ->assertOk()
            ->assertJsonPath('data.0.id', $secondChurch->public_uuid)
            ->assertJsonPath('meta.pagination.has_more', false);

        $tamperedCursor = substr($cursor, 0, -1).(str_ends_with($cursor, '0') ? '1' : '0');
        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?per_page=1&cursor='.urlencode($tamperedCursor))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_cursor');

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?per_page=2&cursor='.urlencode($cursor))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_cursor');

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?state=active')
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonPath('error.details.state.0', 'This field is not permitted by the contract.');
    }

    public function test_church_and_senior_pastor_changes_drive_incremental_updated_at_and_revision(): void
    {
        Carbon::setTestNow('2026-08-05 12:00:00 UTC');
        $church = Church::query()->create(['name' => 'Incremental Church']);
        $pastor = Person::query()->create([
            'first_name' => 'Initial',
            'last_name' => 'Pastor',
            'home_church_id' => $church->id,
        ]);
        $church->update(['senior_pastor_id' => $pastor->id]);

        $initial = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'/'.$church->public_uuid)
            ->assertOk();

        Carbon::setTestNow('2026-08-05 13:00:00 UTC');
        $pastor->update(['first_name' => 'Updated']);

        $pastorIncremental = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?updated_after=2026-08-05T12%3A30%3A00Z')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $church->public_uuid)
            ->assertJsonPath('data.0.senior_pastor.first_name', 'Updated')
            ->assertJsonPath('data.0.updated_at', '2026-08-05T13:00:00+00:00');
        $this->assertNotSame(
            $initial->json('data.source_revision'),
            $pastorIncremental->json('data.0.source_revision')
        );

        Carbon::setTestNow('2026-08-05 14:00:00 UTC');
        $church->update(['email' => 'new@example.test']);

        $churchIncremental = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?updated_after=2026-08-05T13%3A30%3A00Z')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'new@example.test')
            ->assertJsonPath('data.0.updated_at', '2026-08-05T14:00:00+00:00');
        $this->assertNotSame(
            $pastorIncremental->json('data.0.source_revision'),
            $churchIncremental->json('data.0.source_revision')
        );
    }

    public function test_list_filters_churches_by_selected_academic_status_regardless_of_profile_activity(): void
    {
        $currentChurch = Church::query()->create(['name' => 'Current Student Church']);
        $inactiveAlumniChurch = Church::query()->create(['name' => 'Inactive Alumni Church']);
        $unknownChurch = Church::query()->create(['name' => 'Unknown Status Church']);
        $excludedChurch = Church::query()->create(['name' => 'Former Student Church']);
        Church::query()->create(['name' => 'No Academic People Church']);

        $this->attachAcademicPerson($currentChurch, 'current_student');
        $this->attachAcademicPerson($inactiveAlumniChurch, 'alumni', inactive: true);
        $this->attachAcademicPerson($unknownChurch, 'unsupported_status');
        $this->attachAcademicPerson($excludedChurch, 'former_student');

        $response = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?'.http_build_query([
                'student_statuses' => ['current_student', 'alumni', 'unknown'],
                'per_page' => 100,
            ]))
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->assertEqualsCanonicalizing([
            $currentChurch->public_uuid,
            $inactiveAlumniChurch->public_uuid,
            $unknownChurch->public_uuid,
        ], collect($response->json('data'))->pluck('id')->all());
    }

    public function test_status_filter_is_validated_normalized_and_bound_to_the_cursor(): void
    {
        $firstChurch = Church::query()->create(['name' => 'First Current Church']);
        $secondChurch = Church::query()->create(['name' => 'Second Current Church']);
        $this->attachAcademicPerson($firstChurch, 'current_student');
        $this->attachAcademicPerson($secondChurch, 'current_student');

        $first = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?'.http_build_query([
                'student_statuses' => ['current_student'],
                'per_page' => 1,
            ]))
            ->assertOk()
            ->assertJsonPath('meta.pagination.has_more', true);

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?'.http_build_query([
                'student_statuses' => ['alumni'],
                'per_page' => 1,
                'cursor' => $first->json('meta.pagination.next_cursor'),
            ]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_cursor');

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?'.http_build_query([
                'student_statuses' => ['current_student', 'current_student'],
            ]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed');

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?'.http_build_query([
                'student_statuses' => ['not_a_status'],
            ]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed');
    }

    public function test_pagination_snapshot_defers_lower_id_changes_until_the_next_incremental_request(): void
    {
        Carbon::setTestNow('2026-08-05 10:00:00 UTC');
        $lowerChurch = Church::query()->create(['name' => 'Lower ID Church']);
        $pastor = Person::query()->create([
            'first_name' => 'Original',
            'last_name' => 'Pastor',
            'home_church_id' => $lowerChurch->id,
        ]);
        $lowerChurch->update(['senior_pastor_id' => $pastor->id]);
        $higherChurch = Church::query()->create(['name' => 'Higher ID Church']);

        Carbon::setTestNow('2026-08-05 12:00:00 UTC');
        $firstPage = $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $lowerChurch->public_uuid)
            ->assertJsonPath('data.0.senior_pastor.first_name', 'Original')
            ->assertJsonPath('meta.pagination.snapshot_through', '2026-08-05T12:00:00+00:00')
            ->assertJsonPath('meta.pagination.has_more', true);
        $cursor = $firstPage->json('meta.pagination.next_cursor');
        $snapshotThrough = $firstPage->json('meta.pagination.snapshot_through');

        Carbon::setTestNow('2026-08-05 13:00:00 UTC');
        $pastor->update(['first_name' => 'Changed Between Pages']);

        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?per_page=1&cursor='.urlencode($cursor))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $higherChurch->public_uuid)
            ->assertJsonPath('meta.pagination.snapshot_through', $snapshotThrough)
            ->assertJsonPath('meta.pagination.has_more', false);

        Carbon::setTestNow('2026-08-05 14:00:00 UTC');
        $this->withHeaders($this->headers())
            ->getJson($this->basePath().'?updated_after='.urlencode($snapshotThrough))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $lowerChurch->public_uuid)
            ->assertJsonPath('data.0.senior_pastor.first_name', 'Changed Between Pages')
            ->assertJsonPath('data.0.updated_at', '2026-08-05T13:00:00+00:00');
    }

    public function test_mirrored_fixture_declares_the_exact_supported_contract_shape(): void
    {
        $fixture = json_decode(
            file_get_contents(base_path('tests/Fixtures/bridge-maverick-academic-v1/church.json')),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        $this->assertSame('bridge-maverick-academic-v1', $fixture['contract_version']);
        $this->assertSame([
            'type',
            'id',
            'source_revision',
            'name',
            'phone',
            'email',
            'website',
            'address_street',
            'address_city',
            'address_state',
            'address_zip',
            'senior_pastor',
            'updated_at',
        ], array_keys($fixture['data']));
        $this->assertSame([
            'id',
            'first_name',
            'last_name',
            'email',
            'phone',
        ], array_keys($fixture['data']['senior_pastor']));

        $searchFixture = json_decode(
            file_get_contents(base_path('tests/Fixtures/bridge-maverick-academic-v1/church-search.json')),
            true,
            flags: JSON_THROW_ON_ERROR
        );

        $this->assertSame([
            'contract_version' => 'bridge-maverick-academic-v1',
            'request_id' => 'req_fixture_church_search_001',
            'data' => [[
                'id' => '00000000-0000-4000-8000-000000000201',
                'name' => 'Example Baptist Church',
                'city' => 'Elgin',
                'state' => 'IL',
                'postal_code' => '60120',
                'senior_pastor' => [
                    'id' => '00000000-0000-4000-8000-000000000102',
                    'first_name' => 'John',
                    'last_name' => 'Pastor',
                ],
            ]],
        ], $searchFixture);
    }

    private function headers(?string $token = null): array
    {
        return [
            'Authorization' => 'Bearer '.($token ?? $this->token),
            'Accept' => 'application/json',
        ];
    }

    private function attachAcademicPerson(Church $church, ?string $status, bool $inactive = false): Person
    {
        $person = Person::query()->create([
            'first_name' => 'Academic',
            'last_name' => 'Person '.Str::random(6),
            'home_church_id' => $church->id,
        ]);
        AcademicProfile::query()->create([
            'person_id' => $person->id,
            'student_status' => $status,
            'inactive_at' => $inactive ? now() : null,
        ]);

        return $person;
    }

    private function basePath(): string
    {
        return '/api/integrations/maverick/v1/churches';
    }

    private function searchPath(): string
    {
        return $this->basePath().'/search';
    }
}
