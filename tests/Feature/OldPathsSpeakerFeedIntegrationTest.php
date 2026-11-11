<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Event;
use App\Models\EventSpeaker;
use App\Models\EventYear;
use App\Models\GuestSpeakerProfile;
use App\Models\IntegrationApiAudit;
use App\Models\IntegrationCredential;
use App\Models\OldPathsSpeakerAssignmentHistory;
use App\Models\OldPathsSpeakerFeedSnapshot;
use App\Models\Person;
use App\Services\IntegrationCredentialIssuer;
use App\Services\OldPathsSpeakerFeedService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class OldPathsSpeakerFeedIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = app(IntegrationCredentialIssuer::class)->issue(
            'Old Paths speaker test',
            ['old-paths:speakers:read'],
        )['token'];
    }

    public function test_authentication_exact_scope_and_active_credentials_are_required(): void
    {
        $occurrence = $this->occurrence();

        $this->withHeader('X-Request-ID', 'req-speaker-auth-001')
            ->getJson($this->path($occurrence))
            ->assertUnauthorized()
            ->assertHeader('X-Request-ID', 'req-speaker-auth-001')
            ->assertJsonPath('error.code', 'unauthenticated');

        $wrongScope = app(IntegrationCredentialIssuer::class)->issue(
            'Occurrence-only test',
            ['old-paths:occurrences:read'],
        )['token'];
        $this->withHeaders($this->headers($wrongScope))->getJson($this->path($occurrence))
            ->assertForbidden()
            ->assertJsonPath('error.code', 'insufficient_scope');

        foreach (['revoked', 'expired'] as $state) {
            $issued = app(IntegrationCredentialIssuer::class)->issue(
                ucfirst($state).' speaker test',
                ['old-paths:speakers:read'],
                $state === 'expired' ? now()->subMinute() : null,
            );
            if ($state === 'revoked') {
                $issued['credential']->update(['revoked_at' => now()]);
            }

            $this->withHeaders($this->headers($issued['token']))->getJson($this->path($occurrence))
                ->assertUnauthorized()
                ->assertJsonPath('error.code', 'unauthenticated');
        }
    }

    public function test_feed_exposes_only_confirmed_complete_minimized_stable_projections(): void
    {
        $occurrence = $this->occurrence();
        $church = Church::query()->create(['name' => 'Example Baptist Church']);
        $person = $this->person('Alex', 'Example', [
            'home_church_id' => $church->id,
            'email' => 'alex@example.test',
            'mobile_phone' => '+13125550100',
            'preferred_phone_type' => 'mobile',
            'notes' => 'Private CRM note',
            'address_street' => 'Private home address',
            'unsubscribe' => ['sms'],
        ]);
        GuestSpeakerProfile::query()->create([
            'person_id' => $person->id,
            'bio' => 'Approved reusable biography.',
            'headshot_path' => 'private/headshot.jpg',
            'shirt_size' => 'L',
            'snack_preferences' => 'No peanuts',
        ]);
        $confirmed = $this->speaker($occurrence, $person, 'confirmed', 'Private assignment note');
        $this->speaker($occurrence, $this->person('Pat', 'Prospect'), 'potential');

        $assignmentId = $confirmed->public_uuid;
        $personId = $person->public_uuid;
        $confirmed->forceFill(['public_uuid' => (string) Str::uuid()])->save();
        $person->forceFill(['public_uuid' => (string) Str::uuid()])->save();

        $response = $this->withHeaders($this->headers(extra: ['X-Request-ID' => 'req-speaker-feed-001']))
            ->getJson($this->path($occurrence))
            ->assertOk()
            ->assertHeader('X-Request-ID', 'req-speaker-feed-001')
            ->assertJsonPath('contract_version', 'bridge-old-paths-v1')
            ->assertJsonPath('data.schema', 'bridge-old-paths.speaker-feed.v1')
            ->assertJsonPath('data.occurrence_id', $occurrence->public_uuid)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.assignment_id', $assignmentId)
            ->assertJsonPath('data.items.0.person_id', $personId)
            ->assertJsonPath('data.items.0.assignment_revision', 1)
            ->assertJsonPath('data.items.0.profile.revision', 2)
            ->assertJsonPath('data.items.0.profile.title', null)
            ->assertJsonPath('data.items.0.profile.organization', 'Example Baptist Church')
            ->assertJsonPath('data.items.0.profile.headshot_asset_id', null)
            ->assertJsonPath('data.items.0.profile.preferences.shirt_size', 'L')
            ->assertJsonPath('data.items.0.contact_restrictions.email_operational', true)
            ->assertJsonPath('data.items.0.contact_restrictions.sms_operational', false);

        $json = $response->getContent();
        $this->assertStringNotContainsString('Private CRM note', $json);
        $this->assertStringNotContainsString('Private assignment note', $json);
        $this->assertStringNotContainsString('Private home address', $json);
        $this->assertStringNotContainsString('private/headshot.jpg', $json);
    }

    public function test_contact_restrictions_read_legacy_and_mixed_case_unsubscribe_flags(): void
    {
        $occurrence = $this->occurrence();
        // Raw `people.unsubscribe` column JSON; the Pipedrive import stored its values double-encoded.
        $cases = [
            'title-case email' => ['["Email"]', false, true],
            'double-encoded import' => ['"[\"Email\"]"', false, true],
            'double-encoded pipedrive option ids' => ['"[\"63\",\"64\"]"', false, true],
            'double-encoded postal mail only' => ['"[\"Mail\"]"', true, true],
            'double-encoded unrecognized value' => ['"{\"value\":\"1\"}"', true, true],
            'staff re-save of double-encoded ids' => ['["[\"63\"","\"64\"]"]', false, true],
            'upper-case sms' => ['[" SMS "]', true, false],
            'flag map' => ['{"Email":true,"sms":false}', false, true],
            'no flags' => [null, true, true],
        ];

        $personIds = [];
        foreach (array_keys($cases) as $index => $label) {
            $person = $this->person('Speaker', (string) $index, [
                'email' => "speaker{$index}@example.test",
                'mobile_phone' => '+1312555010'.$index,
                'preferred_phone_type' => 'mobile',
            ]);
            DB::table('people')->where('id', $person->id)->update(['unsubscribe' => $cases[$label][0]]);
            $this->speaker($occurrence, $person, 'confirmed');
            $personIds[$person->public_uuid] = $label;
        }

        $items = $this->withHeaders($this->headers())
            ->getJson($this->path($occurrence))
            ->assertOk()
            ->assertJsonCount(count($cases), 'data.items')
            ->json('data.items');

        foreach ($items as $item) {
            $label = $personIds[$item['person_id']];
            [, $emailOperational, $smsOperational] = $cases[$label];

            $this->assertSame([
                'email_operational' => $emailOperational,
                'sms_operational' => $smsOperational,
            ], $item['contact_restrictions'], $label);
        }
    }

    public function test_pagination_is_immutable_while_a_new_feed_revision_is_generated(): void
    {
        $occurrence = $this->occurrence();
        $people = [
            $this->person('Alpha', 'Speaker'),
            $this->person('Beta', 'Speaker'),
            $this->person('Gamma', 'Speaker'),
        ];
        foreach ($people as $person) {
            $this->speaker($occurrence, $person, 'confirmed');
        }

        $first = $this->withHeaders($this->headers())->getJson($this->path($occurrence).'?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
        $cursor = $first->json('data.next_cursor');
        $firstRevision = $first->json('data.feed_revision');
        $firstGeneratedAt = $first->json('data.generated_at');

        $people[0]->update(['first_name' => 'Changed']);
        $newFeed = $this->withHeaders($this->headers())->getJson($this->path($occurrence).'?per_page=1')->assertOk();
        $this->assertSame($firstRevision + 1, $newFeed->json('data.feed_revision'));

        $second = $this->withHeaders($this->headers())->getJson($this->path($occurrence).'?per_page=1&cursor='.urlencode($cursor))
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
        $this->assertSame($firstRevision, $second->json('data.feed_revision'));
        $this->assertSame($firstGeneratedAt, $second->json('data.generated_at'));

        $third = $this->withHeaders($this->headers())->getJson(
            $this->path($occurrence).'?per_page=1&cursor='.urlencode($second->json('data.next_cursor'))
        )->assertOk();
        $this->assertNull($third->json('data.next_cursor'));
        $this->assertSame(3, collect([$first, $second, $third])->sum(fn ($page) => count($page->json('data.items'))));
    }

    public function test_biography_creation_and_update_each_increment_profile_revision_once_and_feed_emits_it(): void
    {
        $occurrence = $this->occurrence();
        $person = $this->person('Biography', 'Speaker');
        $this->speaker($occurrence, $person, 'confirmed');

        $this->assertSame(1, $person->fresh()->profile_revision);
        $profile = GuestSpeakerProfile::query()->create([
            'person_id' => $person->id,
            'bio' => 'Initial represented biography.',
        ]);
        $this->assertSame(2, $person->fresh()->profile_revision);
        $this->withHeaders($this->headers())->getJson($this->path($occurrence))
            ->assertOk()
            ->assertJsonPath('data.items.0.profile.revision', 2)
            ->assertJsonPath('data.items.0.profile.biography', 'Initial represented biography.');

        $profile->update(['bio' => 'Updated represented biography.']);
        $this->assertSame(3, $person->fresh()->profile_revision);
        $this->withHeaders($this->headers())->getJson($this->path($occurrence))
            ->assertOk()
            ->assertJsonPath('data.items.0.profile.revision', 3)
            ->assertJsonPath('data.items.0.profile.biography', 'Updated represented biography.');
    }

    public function test_all_invalid_cursor_classes_return_feed_revision_expired(): void
    {
        $occurrence = $this->occurrence();
        $this->speaker($occurrence, $this->person('One', 'Speaker'), 'confirmed');
        $this->speaker($occurrence, $this->person('Two', 'Speaker'), 'confirmed');
        $valid = $this->withHeaders($this->headers())->getJson($this->path($occurrence).'?per_page=1')->json('data.next_cursor');

        $other = $this->occurrence();
        $cases = [
            'malformed' => 'not-a-cursor',
            'tampered' => $valid.'tampered',
            'expired' => $this->cursor($occurrence->public_uuid, 1, 1, 1, now()->subSecond()->timestamp),
            'cross-occurrence' => $this->cursor($other->public_uuid, 1, 1, 1, now()->addMinute()->timestamp),
            'cross-feed' => $this->cursor($occurrence->public_uuid, 999, 1, 1, now()->addMinute()->timestamp),
            'invalid-position' => $this->cursor($occurrence->public_uuid, 1, 99, 1, now()->addMinute()->timestamp),
        ];

        foreach ($cases as $cursor) {
            $this->withHeaders($this->headers())
                ->getJson($this->path($occurrence).'?per_page=1&cursor='.urlencode($cursor))
                ->assertStatus(409)
                ->assertJsonPath('error.code', 'feed_revision_expired');
        }

        $this->withHeaders($this->headers())->getJson($this->path($occurrence).'?cursor[]=bad')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'feed_revision_expired');
        $this->withHeaders($this->headers())->getJson($this->path($occurrence).'?per_page=2&cursor='.urlencode($valid))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'feed_revision_expired');
    }

    public function test_query_validation_and_unknown_occurrence_use_contract_errors(): void
    {
        $occurrence = $this->occurrence();

        foreach (['?other=1', '?per_page=0', '?per_page=101', '?per_page=1.5'] as $query) {
            $this->withHeaders($this->headers())->getJson($this->path($occurrence).$query)
                ->assertUnprocessable()
                ->assertJsonPath('error.code', 'validation_failed');
        }

        $this->withHeaders($this->headers())->getJson('/api/integrations/old-paths/v1/occurrences/'.Str::uuid().'/speakers')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'occurrence_not_found');
    }

    public function test_projection_and_feed_revisions_are_durable_and_withdrawals_are_retained(): void
    {
        $occurrence = $this->occurrence();
        $person = $this->person('Revision', 'Speaker');
        $speaker = $this->speaker($occurrence, $person, 'confirmed');

        $first = $this->withHeaders($this->headers())->getJson($this->path($occurrence))->assertOk();
        $duplicate = $this->withHeaders($this->headers())->getJson($this->path($occurrence))->assertOk();
        $this->assertSame($first->json('data.feed_revision'), $duplicate->json('data.feed_revision'));
        $this->assertSame(1, OldPathsSpeakerFeedSnapshot::query()->count());
        $this->assertSame(1, OldPathsSpeakerAssignmentHistory::query()->count());

        $person->update(['last_name' => 'Changed']);
        $changed = $this->withHeaders($this->headers())->getJson($this->path($occurrence))->assertOk();
        $this->assertSame(2, $changed->json('data.feed_revision'));
        $this->assertSame(2, $changed->json('data.items.0.assignment_revision'));
        $this->assertSame(2, $changed->json('data.items.0.profile.revision'));

        $speaker->update(['status' => 'cancelled']);
        $withdrawn = $this->withHeaders($this->headers())->getJson($this->path($occurrence))->assertOk();
        $this->assertSame('withdrawn', $withdrawn->json('data.items.0.status'));
        $this->assertSame(3, $withdrawn->json('data.items.0.assignment_revision'));
        $this->assertSame('cancelled', $withdrawn->json('data.items.0.withdrawal_reason'));
        $this->assertNotNull($withdrawn->json('data.items.0.withdrawn_at'));
        $this->assertArrayNotHasKey('profile', $withdrawn->json('data.items.0'));

        $removed = $this->speaker($occurrence, $this->person('Removed', 'Speaker'), 'confirmed');
        $this->withHeaders($this->headers())->getJson($this->path($occurrence))->assertOk();
        $removedId = $removed->public_uuid;
        $removed->delete();
        $afterRemoval = $this->withHeaders($this->headers())->getJson($this->path($occurrence))->assertOk();
        $removedProjection = collect($afterRemoval->json('data.items'))->firstWhere('assignment_id', $removedId);
        $this->assertSame('withdrawn', $removedProjection['status']);
        $this->assertSame('removed', $removedProjection['withdrawal_reason']);

        $directlyRemoved = $this->speaker($occurrence, $this->person('Direct', 'Removal'), 'confirmed');
        $this->withHeaders($this->headers())->getJson($this->path($occurrence))->assertOk();
        DB::table('event_speakers')->where('id', $directlyRemoved->id)->delete();
        $afterDirectRemoval = $this->withHeaders($this->headers())->getJson($this->path($occurrence))->assertOk();
        $directProjection = collect($afterDirectRemoval->json('data.items'))->firstWhere('assignment_id', $directlyRemoved->public_uuid);
        $this->assertSame('withdrawn', $directProjection['status']);
        $this->assertSame('removed', $directProjection['withdrawal_reason']);
    }

    public function test_never_exported_assignment_does_not_create_a_withdrawal(): void
    {
        $occurrence = $this->occurrence();
        $speaker = $this->speaker($occurrence, $this->person('Never', 'Exported'), 'confirmed');

        $speaker->update(['status' => 'cancelled']);

        $this->withHeaders($this->headers())->getJson($this->path($occurrence))
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
        $this->assertDatabaseCount('old_paths_speaker_assignment_history', 0);
    }

    public function test_page_audit_contains_only_safe_ids_and_revisions(): void
    {
        $occurrence = $this->occurrence();
        $person = $this->person('Audit', 'Speaker', ['notes' => 'Secret profile payload']);
        $speaker = $this->speaker($occurrence, $person, 'confirmed', 'Secret assignment payload');

        $this->withHeaders($this->headers(extra: ['X-Request-ID' => 'req-speaker-audit-001']))
            ->getJson($this->path($occurrence))->assertOk();

        $audit = IntegrationApiAudit::query()->where('request_id', 'req-speaker-audit-001')->firstOrFail();
        $credential = IntegrationCredential::query()->where('name', 'Old Paths speaker test')->firstOrFail();
        $encoded = json_encode($audit->getAttributes(), JSON_THROW_ON_ERROR);

        $this->assertSame($credential->id, $audit->integration_credential_id);
        $this->assertSame('old-paths:speakers:read', $audit->scope);
        $this->assertSame([$occurrence->public_uuid], $audit->occurrence_public_uuids);
        $this->assertEqualsCanonicalizing([$speaker->public_uuid, $person->public_uuid], $audit->resource_public_uuids);
        $this->assertSame('1', $audit->after_revision);
        $this->assertNull($audit->changes);
        $this->assertStringNotContainsString(explode('.', $this->token, 2)[1], $encoded);
        $this->assertStringNotContainsString('Secret profile payload', $encoded);
        $this->assertStringNotContainsString('Secret assignment payload', $encoded);
    }

    public function test_generation_failures_return_a_sanitized_503_and_are_audited(): void
    {
        $occurrence = $this->occurrence();
        $this->mock(OldPathsSpeakerFeedService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('page')->once()->andThrow(new RuntimeException('database password secret-value'));
        });

        $response = $this->withHeaders($this->headers(extra: ['X-Request-ID' => 'req-speaker-error-001']))
            ->getJson($this->path($occurrence))
            ->assertServiceUnavailable()
            ->assertJsonPath('error.code', 'temporarily_unavailable');

        $this->assertStringNotContainsString('database password', $response->getContent());
        $this->assertDatabaseHas('integration_api_audits', [
            'request_id' => 'req-speaker-error-001',
            'action' => 'old_paths.speakers.generation_failed',
            'scope' => 'old-paths:speakers:read',
        ]);
    }

    public function test_synthetic_fixture_is_a_complete_multi_page_contract_example(): void
    {
        $fixture = json_decode(
            file_get_contents(base_path('tests/Fixtures/bridge-old-paths-speaker-feed-v1/feed.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $this->assertCount(2, $fixture['pages']);
        $this->assertSame('bridge-old-paths.speaker-feed.v1', $fixture['pages'][0]['data']['schema']);
        $this->assertSame($fixture['pages'][0]['data']['feed_revision'], $fixture['pages'][1]['data']['feed_revision']);
        $this->assertNotNull($fixture['pages'][0]['data']['next_cursor']);
        $this->assertNull($fixture['pages'][1]['data']['next_cursor']);
        $items = collect($fixture['pages'])->flatMap(fn (array $page): array => $page['data']['items']);
        $this->assertSame(['confirmed', 'confirmed', 'withdrawn'], $items->pluck('status')->all());
        $this->assertSame([1, 3, 2], $items->pluck('assignment_revision')->all());
    }

    private function occurrence(): EventYear
    {
        $event = Event::query()->create([
            'name' => 'National Old Paths Conference',
            'type' => 'conference',
            'active' => true,
        ]);

        return EventYear::query()->create([
            'event_id' => $event->id,
            'year' => 2027,
            'name' => 'National Old Paths Conference 2027',
            'starts_at' => '2027-09-20',
            'ends_at' => '2027-09-23',
            'status' => 'planned',
            'old_paths_exposed' => true,
        ]);
    }

    private function person(string $firstName, string $lastName, array $attributes = []): Person
    {
        return Person::query()->create(array_merge([
            'first_name' => $firstName,
            'last_name' => $lastName,
        ], $attributes));
    }

    private function speaker(EventYear $occurrence, Person $person, string $status, ?string $notes = null): EventSpeaker
    {
        return EventSpeaker::query()->create([
            'event_id' => $occurrence->event_id,
            'event_year_id' => $occurrence->id,
            'person_id' => $person->id,
            'status' => $status,
            'notes' => $notes,
            'source' => 'test',
        ]);
    }

    private function cursor(string $occurrenceId, int $feedRevision, int $position, int $pageSize, int $expiresAt): string
    {
        return Crypt::encryptString(json_encode([
            'occurrence_id' => $occurrenceId,
            'feed_revision' => $feedRevision,
            'position' => $position,
            'page_size' => $pageSize,
            'expires_at' => $expiresAt,
        ], JSON_THROW_ON_ERROR));
    }

    private function headers(?string $token = null, array $extra = []): array
    {
        return array_merge([
            'Authorization' => 'Bearer '.($token ?? $this->token),
            'Accept' => 'application/json',
        ], $extra);
    }

    private function path(EventYear $occurrence): string
    {
        return '/api/integrations/old-paths/v1/occurrences/'.$occurrence->public_uuid.'/speakers';
    }
}
