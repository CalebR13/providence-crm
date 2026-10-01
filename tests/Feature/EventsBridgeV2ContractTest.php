<?php

namespace Tests\Feature;

use App\Jobs\RunEventsNwbbcImport;
use App\Models\Campaign;
use App\Models\Church;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventYear;
use App\Models\ExternalReference;
use App\Models\ImportReviewItem;
use App\Models\ImportRun;
use App\Models\Person;
use App\Services\CampaignMemberService;
use App\Services\EventsBridgeSnapshotImporter;
use App\Services\EventsNwbbcClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EventsBridgeV2ContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_mocked_v2_snapshot_is_idempotent_and_converts_linked_campaign_member(): void
    {
        $event = Event::create(['name' => 'Old Paths Conference', 'type' => 'conference', 'active' => true]);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'name' => 'Old Paths Conference 2026', 'status' => 'open']);
        ExternalReference::create(['referencable_type' => Event::class, 'referencable_id' => $event->id, 'source' => 'events_nwbbc', 'external_id' => 'series:old-paths']);
        ExternalReference::create(['referencable_type' => EventYear::class, 'referencable_id' => $eventYear->id, 'source' => 'events_nwbbc', 'external_id' => 'event:evt_old_paths_2026']);
        $campaign = $this->campaign($eventYear);
        $person = Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);
        $member = app(CampaignMemberService::class)->addMember($campaign, $person);
        $run = ImportRun::create(['type' => 'events_nwbbc', 'mode' => 'sync', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(EventsBridgeSnapshotImporter::class)->import($this->snapshot(), $run);
        $repeat = app(EventsBridgeSnapshotImporter::class)->import($this->snapshot(), $run);

        $this->assertSame(1, $summary['attendances_created']);
        $this->assertSame(1, $summary['campaign_conversions']);
        $this->assertSame(0, $repeat['campaign_conversions']);
        $this->assertDatabaseCount('event_attendances', 1);
        $this->assertDatabaseCount('event_attendance_status_events', 2);
        $this->assertSame('registered', $member->fresh()->currentStage->key);
        $this->assertDatabaseCount('campaign_stage_events', 2);
        $metadata = EventAttendance::firstOrFail()->metadata;
        $this->assertSame(['svc_mon_pm'], $metadata['service_ids']);
        $this->assertSame(['requested' => true, 'program' => 'alumni_ministry_guaranteed', 'integration_status' => 'submitted'], $metadata['lodging']);
        $this->assertArrayNotHasKey('requested_nights', $metadata['lodging']);
    }

    public function test_v2_snapshot_rejects_sensitive_lodging_fields(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['registrations'][0]['lodging']['requested_nights'] = ['2026-09-21'];

        $this->expectException(ValidationException::class);
        app(EventsBridgeSnapshotImporter::class)->import($snapshot);
    }

    public function test_v2_snapshot_preserves_attended_history_when_member_cancellation_arrives(): void
    {
        $person = Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);
        $importer = app(EventsBridgeSnapshotImporter::class);
        $importer->import($this->snapshot());
        $cancelled = $this->snapshot();
        $cancelled['registrations'][0]['party_members'][0]['registration_status'] = 'cancelled';
        $cancelled['registrations'][0]['party_members'][0]['status_changed_at'] = '2026-09-22T15:00:00Z';

        $importer->import($cancelled);

        $this->assertSame('cancelled', EventAttendance::firstOrFail()->status);
        $this->assertDatabaseHas('event_attendance_status_events', ['person_id' => $person->id, 'status' => 'registered']);
        $this->assertDatabaseHas('event_attendance_status_events', ['person_id' => $person->id, 'status' => 'attended']);
        $this->assertDatabaseHas('event_attendance_status_events', [
            'person_id' => $person->id,
            'status' => 'cancelled',
            'occurred_at' => '2026-09-22 15:00:00',
        ]);
        $this->assertDatabaseCount('event_attendance_status_events', 3);
    }

    public function test_non_attending_contact_does_not_create_duplicate_participation(): void
    {
        Person::create(['first_name' => 'Jane', 'last_name' => 'Attendee', 'email' => 'jane@example.test']);
        $snapshot = $this->snapshot();
        $snapshot['registrations'][0]['contact']['person_id'] = 'per_organizer';
        $snapshot['registrations'][0]['contact']['is_attending'] = false;
        $snapshot['registrations'][0]['party_members'][0]['person_id'] = 'per_attendee';
        $snapshot['registrations'][0]['party_members'][0]['first_name'] = 'Jane';
        $snapshot['registrations'][0]['party_members'][0]['last_name'] = 'Attendee';
        $snapshot['registrations'][0]['party_members'][0]['email'] = 'jane@example.test';

        app(EventsBridgeSnapshotImporter::class)->import($snapshot);

        $this->assertDatabaseCount('event_attendances', 1);
        $this->assertDatabaseMissing('external_references', ['external_id' => 'person:per_organizer']);
    }

    public function test_invalid_v2_enum_is_rejected_and_ambiguous_person_enters_review(): void
    {
        $invalid = $this->snapshot();
        $invalid['registrations'][0]['party_members'][0]['registration_status'] = 'confirmed-ish';
        try {
            app(EventsBridgeSnapshotImporter::class)->import($invalid);
            $this->fail('Invalid enum should be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('event_attendances', 0);
        }

        Person::create(['first_name' => 'John', 'last_name' => 'One', 'email' => 'john@example.test']);
        Person::create(['first_name' => 'John', 'last_name' => 'Two', 'email' => 'john@example.test']);
        $run = ImportRun::create(['type' => 'events_nwbbc', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'running']);
        $summary = app(EventsBridgeSnapshotImporter::class)->import($this->snapshot(), $run, true);

        $this->assertSame(1, $summary['people_needing_review']);
        $this->assertDatabaseHas('import_review_items', ['import_run_id' => $run->id, 'source_key' => 'person:per_contact', 'status' => 'pending']);
    }

    public function test_v2_client_follows_snapshot_cursors_with_stable_generation_time(): void
    {
        config([
            'services.events_nwbbc.url' => 'https://events.example.test',
            'services.events_nwbbc.api_key' => 'fixture-key',
            'services.events_nwbbc.contract_version' => 'v2',
        ]);
        $first = $this->snapshot();
        $first['registrations'] = [];
        $first['next_cursor'] = 'page-two';
        $second = $this->snapshot();
        $second['next_cursor'] = null;
        Http::fakeSequence()->push($first)->push($second);

        $snapshot = app(EventsNwbbcClient::class)->eventSnapshot('evt_old_paths_2026');

        $this->assertCount(1, $snapshot['registrations']);
        $this->assertNull($snapshot['next_cursor']);
        Http::assertSentCount(2);
    }

    public function test_v2_dry_run_does_not_mutate_domain_records_or_external_references(): void
    {
        Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);

        $summary = app(EventsBridgeSnapshotImporter::class)->import($this->snapshot(), dryRun: true);

        $this->assertSame(1, $summary['people_linked']);
        $this->assertDatabaseCount('people', 1);
        $this->assertDatabaseCount('events', 0);
        $this->assertDatabaseCount('event_years', 0);
        $this->assertDatabaseCount('event_attendances', 0);
        $this->assertDatabaseCount('external_references', 0);
    }

    public function test_v2_import_applies_an_approved_person_review_decision(): void
    {
        $person = Person::create(['first_name' => 'Approved', 'last_name' => 'Match']);
        $reviewRun = ImportRun::create(['type' => 'events_nwbbc', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'completed']);
        $item = ImportReviewItem::create([
            'import_run_id' => $reviewRun->id,
            'type' => ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON,
            'source_key' => 'person:per_contact',
            'source_id' => 'per_contact',
            'status' => 'approved',
            'proposed_action' => 'match_person',
            'selected_action' => 'match_person',
            'selected_person_id' => $person->id,
        ]);

        app(EventsBridgeSnapshotImporter::class)->import($this->snapshot(), reviewRun: $reviewRun);

        $this->assertDatabaseHas('event_attendances', ['person_id' => $person->id, 'status' => 'attended']);
        $this->assertDatabaseHas('external_references', ['external_id' => 'person:per_contact', 'referencable_id' => $person->id]);
        $this->assertNotNull($item->fresh()->applied_at);
    }

    public function test_v2_import_creates_a_person_only_from_an_approved_review_decision(): void
    {
        $church = Church::create(['name' => 'Approved Church', 'address_city' => 'Elgin', 'address_state' => 'IL']);
        ExternalReference::create([
            'source' => 'events_nwbbc',
            'external_id' => 'church:approved-church',
            'referencable_type' => Church::class,
            'referencable_id' => $church->id,
        ]);
        $reviewRun = ImportRun::create(['type' => 'events_nwbbc', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'completed']);
        ImportReviewItem::create([
            'import_run_id' => $reviewRun->id,
            'type' => ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON,
            'source_key' => 'person:per_contact',
            'source_id' => 'per_contact',
            'status' => 'approved',
            'proposed_action' => 'create_person',
            'selected_action' => 'create_person',
        ]);

        $snapshot = $this->snapshot();
        $snapshot['registrations'][0]['church_or_ministry'] = [
            'id' => 'approved-church', 'name' => 'Approved Church', 'city' => 'Elgin', 'state' => 'IL',
        ];
        app(EventsBridgeSnapshotImporter::class)->import($snapshot, reviewRun: $reviewRun);
        app(EventsBridgeSnapshotImporter::class)->import($snapshot, reviewRun: $reviewRun);

        $this->assertDatabaseHas('people', ['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);
        $this->assertDatabaseCount('people', 1);
        $this->assertDatabaseCount('event_attendances', 1);
        $this->assertDatabaseHas('church_affiliations', [
            'person_id' => Person::firstOrFail()->id,
            'church_id' => $church->id,
            'source' => 'legacy_people',
            'is_primary' => true,
        ]);
    }

    public function test_v2_rejects_globally_duplicate_registration_and_member_ids(): void
    {
        $duplicateRegistration = $this->snapshot();
        $duplicateRegistration['registrations'][] = $duplicateRegistration['registrations'][0];

        try {
            app(EventsBridgeSnapshotImporter::class)->import($duplicateRegistration);
            $this->fail('Duplicate registration IDs should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('registrations', $exception->errors());
        }

        $duplicateMember = $this->snapshot();
        $second = $duplicateMember['registrations'][0];
        $second['id'] = 'reg_second';
        $duplicateMember['registrations'][] = $second;

        $this->expectException(ValidationException::class);
        app(EventsBridgeSnapshotImporter::class)->import($duplicateMember);
    }

    public function test_v2_preserves_archived_events_and_does_not_regress_attended_status(): void
    {
        Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);
        $attended = $this->snapshot();
        $attended['event']['status'] = 'archived';
        $attended['registrations'][0]['party_members'][0]['registration_status'] = 'attended';
        $attended['registrations'][0]['party_members'][0]['checked_in_at'] = '2026-09-21T19:15:00Z';
        $attended['registrations'][0]['party_members'][0]['status_changed_at'] = '2026-09-21T19:15:00Z';
        $importer = app(EventsBridgeSnapshotImporter::class);

        $importer->import($attended);
        $importer->import($this->snapshot());

        $this->assertFalse(Event::firstOrFail()->active);
        $this->assertSame('completed', EventYear::firstOrFail()->status);
        $this->assertSame('attended', EventAttendance::firstOrFail()->status);
        $this->assertDatabaseCount('event_attendance_status_events', 2);
    }

    public function test_status_recurrence_appends_without_rewriting_prior_fact(): void
    {
        Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);
        $snapshot = $this->snapshot();
        $snapshot['registrations'][0]['party_members'][0]['registration_status'] = 'attended';
        $snapshot['registrations'][0]['party_members'][0]['checked_in_at'] = '2026-09-21T19:15:00Z';
        $snapshot['registrations'][0]['party_members'][0]['status_changed_at'] = '2026-09-21T19:15:00Z';
        $importer = app(EventsBridgeSnapshotImporter::class);
        $importer->import($snapshot);
        $original = EventAttendance::firstOrFail()->statusEvents()->where('status', 'attended')->firstOrFail();

        $snapshot['registrations'][0]['party_members'][0]['checked_in_at'] = '2026-09-22T19:15:00Z';
        $snapshot['registrations'][0]['party_members'][0]['status_changed_at'] = '2026-09-22T19:15:00Z';
        $importer->import($snapshot);

        $this->assertSame('2026-09-21 19:15:00', $original->fresh()->occurred_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('event_attendance_status_events', 3);
    }

    public function test_v2_client_paginates_event_list_and_preserves_zero_cursor(): void
    {
        $this->configureV2Client();
        Http::fakeSequence()
            ->push(['contract_version' => 'events-bridge-v2', 'data' => [['id' => 'evt-a']], 'next_cursor' => '0'])
            ->push(['contract_version' => 'events-bridge-v2', 'data' => [['id' => 'evt-a'], ['id' => 'evt-b']], 'next_cursor' => null]);

        $events = app(EventsNwbbcClient::class)->events();

        $this->assertSame(['evt-a', 'evt-b'], collect($events)->pluck('id')->all());
        Http::assertSent(fn ($request) => $request->url() === 'https://events.example.test/api/nw-bridge/v2/events?cursor=0');
    }

    public function test_v2_client_rejects_repeated_cursors_and_snapshot_drift(): void
    {
        $this->configureV2Client();
        Http::fakeSequence()
            ->push(['contract_version' => 'events-bridge-v2', 'data' => [], 'next_cursor' => 'again'])
            ->push(['contract_version' => 'events-bridge-v2', 'data' => [], 'next_cursor' => 'again']);

        try {
            app(EventsNwbbcClient::class)->events();
            $this->fail('Repeated cursors should be rejected.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('repeated', $exception->getMessage());
        }

        $first = $this->snapshot();
        $first['registrations'] = [];
        $first['next_cursor'] = 'next';
        $second = $this->snapshot();
        $second['event']['name'] = 'Changed while paging';
        Http::fakeSequence()->push($first)->push($second);

        $this->expectException(\RuntimeException::class);
        app(EventsNwbbcClient::class)->eventSnapshot('opaque:event');
    }

    public function test_http_client_retries_only_transient_responses(): void
    {
        $this->configureV2Client();
        Http::fakeSequence()
            ->push([], 422)
            ->push([], 503)
            ->push(['contract_version' => 'events-bridge-v2', 'data' => [], 'next_cursor' => null]);

        try {
            app(EventsNwbbcClient::class)->events();
            $this->fail('A 422 response should fail.');
        } catch (RequestException) {
            $this->assertTrue(true);
        }
        Http::assertSentCount(1);

        app(EventsNwbbcClient::class)->events();
        Http::assertSentCount(3);
    }

    public function test_snapshot_unavailable_is_reported_once_as_a_deterministic_provider_defect(): void
    {
        $this->configureV2Client();
        Http::fakeSequence()
            ->push([
                'error' => [
                    'code' => 'snapshot_unavailable',
                    'message' => 'The event snapshot is temporarily unavailable.',
                    'request_id' => 'req-fixture',
                ],
            ], 409)
            ->push($this->snapshot());

        try {
            app(EventsNwbbcClient::class)->eventSnapshot('evt-defect');
            $this->fail('snapshot_unavailable should fail without retrying.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('snapshot_unavailable', $exception->getMessage());
            $this->assertStringContainsString('req-fixture', $exception->getMessage());
            $this->assertStringContainsString('not retried', $exception->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_snapshot_unavailable_fails_the_import_run_instead_of_releasing_the_job(): void
    {
        $this->configureV2Client();
        Http::fake([
            '*' => Http::response([
                'error' => [
                    'code' => 'snapshot_unavailable',
                    'message' => 'The event snapshot is temporarily unavailable.',
                    'request_id' => 'req-job-fixture',
                ],
            ], 409),
        ]);
        $run = ImportRun::create([
            'type' => 'events_nwbbc',
            'mode' => 'dry-run',
            'source' => 'api',
            'status' => 'queued',
            'summary' => ['event_ids' => ['evt-defect'], 'contract_version' => 'events-bridge-v2'],
        ]);

        (new RunEventsNwbbcImport($run->id))->handle();

        $run->refresh();
        $this->assertSame('failed', $run->status);
        $this->assertSame(1, $run->exit_code);
        $this->assertStringContainsString('snapshot_unavailable', $run->error);
        $this->assertStringContainsString('req-job-fixture', $run->progress_message);
        Http::assertSentCount(1);
    }

    public function test_queued_v2_write_fails_before_http_when_configuration_rolls_back_to_legacy(): void
    {
        config([
            'services.events_nwbbc.url' => 'https://events.example.test',
            'services.events_nwbbc.api_key' => 'fixture-key',
            'services.events_nwbbc.contract_version' => 'legacy',
        ]);
        Http::fake();
        $digest = hash('sha256', json_encode(['evt-reviewed' => str_repeat('a', 64)], JSON_THROW_ON_ERROR));
        $reviewRun = ImportRun::create([
            'type' => 'events_nwbbc',
            'mode' => 'dry-run',
            'source' => 'api',
            'status' => 'completed',
            'summary' => [
                'event_ids' => ['evt-reviewed'],
                'contract_version' => 'events-bridge-v2',
                'review_snapshot_hashes' => ['evt-reviewed' => str_repeat('a', 64)],
                'review_snapshot_digest' => $digest,
            ],
        ]);
        $run = ImportRun::create([
            'type' => 'events_nwbbc',
            'mode' => 'sync',
            'source' => 'api',
            'status' => 'queued',
            'summary' => [
                'event_ids' => ['evt-reviewed'],
                'review_run_id' => $reviewRun->id,
                'contract_version' => 'events-bridge-v2',
                'review_snapshot_digest' => $digest,
            ],
        ]);

        (new RunEventsNwbbcImport($run->id))->handle();

        $this->assertSame('failed', $run->fresh()->status);
        $this->assertStringContainsString('requires events-bridge-v2', $run->fresh()->output);
        Http::assertNothingSent();
    }

    public function test_legacy_endpoint_remains_the_default_until_the_coordinated_v2_switch(): void
    {
        config([
            'services.events_nwbbc.url' => 'https://events.example.test',
            'services.events_nwbbc.api_key' => 'fixture-key',
            'services.events_nwbbc.contract_version' => 'legacy',
        ]);
        Http::fake([
            'https://events.example.test/api/nw-bridge/events' => Http::response(['events' => [['id' => 501]]]),
        ]);

        $this->assertSame([['id' => 501]], app(EventsNwbbcClient::class)->events());
        Http::assertSent(fn ($request) => $request->url() === 'https://events.example.test/api/nw-bridge/events');
    }

    public function test_invalid_cutover_configuration_has_an_actionable_diagnostic(): void
    {
        config(['services.events_nwbbc.contract_version' => 'events-bridge-v2']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Use legacy until the coordinated provider cutover, then switch it to v2.');
        app(EventsNwbbcClient::class)->usesV2Contract();
    }

    public function test_provider_fixture_maps_distinct_ids_demographics_services_and_management_url(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['services'][] = [
            'id' => 'svc_tue_am',
            'name' => 'Tuesday AM',
            'starts_at' => '2026-09-22T09:00:00-05:00',
            'ends_at' => '2026-09-22T11:00:00-05:00',
            'location' => null,
            'active' => true,
            'updated_at' => '2026-07-30T14:30:00Z',
        ];
        $snapshot['registrations'][0]['service_ids'][] = 'svc_tue_am';
        $snapshot['registrations'][0]['party_members'][0]['age_at_event'] = 47;
        $reviewRun = ImportRun::create(['type' => 'events_nwbbc', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'completed']);
        ImportReviewItem::create([
            'import_run_id' => $reviewRun->id,
            'type' => ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON,
            'source_key' => 'person:per_contact',
            'source_id' => 'per_contact',
            'status' => 'approved',
            'proposed_action' => 'create_person',
            'selected_action' => 'create_person',
        ]);

        app(EventsBridgeSnapshotImporter::class)->import($snapshot, reviewRun: $reviewRun);

        $person = Person::firstOrFail();
        $attendance = EventAttendance::firstOrFail();
        $reference = $attendance->externalReference()->firstOrFail();
        $this->assertSame('male', $person->fresh()->gender);
        $this->assertSame('reg_party', $attendance->metadata['events_registration_id']);
        $this->assertSame('mem_contact', $attendance->metadata['events_member_id']);
        $this->assertSame('per_contact', $attendance->metadata['events_person_id']);
        $this->assertSame(47, $attendance->metadata['age_at_event']);
        $this->assertSame(['svc_mon_pm', 'svc_tue_am'], $attendance->metadata['service_ids']);
        $this->assertSame($snapshot['registrations'][0]['management_url'], $reference->external_url);
    }

    public function test_linked_people_are_not_silently_enriched_from_snapshot_identity_data(): void
    {
        $person = Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);

        app(EventsBridgeSnapshotImporter::class)->import($this->snapshot());

        $this->assertNull($person->fresh()->gender);
        $this->assertDatabaseCount('person_change_events', 0);
        $this->assertDatabaseCount('church_affiliations', 0);
    }

    public function test_registration_cancellation_does_not_infer_a_verbal_no_campaign_stage(): void
    {
        $event = Event::create(['name' => 'Old Paths Conference', 'type' => 'conference', 'active' => true]);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'name' => 'Old Paths Conference 2026', 'status' => 'open']);
        ExternalReference::create(['referencable_type' => Event::class, 'referencable_id' => $event->id, 'source' => 'events_nwbbc', 'external_id' => 'series:old-paths']);
        ExternalReference::create(['referencable_type' => EventYear::class, 'referencable_id' => $eventYear->id, 'source' => 'events_nwbbc', 'external_id' => 'event:evt_old_paths_2026']);
        $campaign = $this->campaign($eventYear);
        $person = Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);
        $member = app(CampaignMemberService::class)->addMember($campaign, $person);
        $importer = app(EventsBridgeSnapshotImporter::class);
        $importer->import($this->snapshot());
        $cancelled = $this->snapshot();
        $cancelled['registrations'][0]['status'] = 'cancelled';
        $cancelled['registrations'][0]['cancelled_at'] = '2026-09-22T15:00:00Z';

        $importer->import($cancelled);

        $this->assertSame('cancelled', EventAttendance::firstOrFail()->status);
        $this->assertSame('registered', $member->fresh()->currentStage->key);
        $this->assertDatabaseHas('event_attendance_status_events', ['person_id' => $person->id, 'status' => 'registered']);
        $this->assertDatabaseHas('event_attendance_status_events', ['person_id' => $person->id, 'status' => 'attended']);
        $this->assertDatabaseHas('event_attendance_status_events', [
            'person_id' => $person->id,
            'status' => 'cancelled',
            'occurred_at' => '2026-09-22 15:00:00',
        ]);
        $this->assertDatabaseMissing('campaign_stage_events', [
            'campaign_member_id' => $member->id,
            'to_stage_id' => $campaign->stages()->where('key', 'verbal_no')->value('id'),
        ]);
    }

    public function test_v2_import_applies_approved_church_creation(): void
    {
        Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);
        $snapshot = $this->snapshot();
        $snapshot['registrations'][0]['church_or_ministry'] = [
            'id' => 'church-new', 'name' => 'New Baptist Church', 'city' => 'Elgin', 'state' => 'IL',
        ];
        $reviewRun = ImportRun::create(['type' => 'events_nwbbc', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'completed']);
        $item = ImportReviewItem::create([
            'import_run_id' => $reviewRun->id,
            'type' => ImportReviewItem::TYPE_EVENTS_NWBBC_CHURCH,
            'source_key' => 'church:church-new',
            'source_id' => 'church-new',
            'status' => 'approved',
            'proposed_action' => 'create_church',
            'selected_action' => 'create_church',
        ]);

        app(EventsBridgeSnapshotImporter::class)->import($snapshot, reviewRun: $reviewRun);
        app(EventsBridgeSnapshotImporter::class)->import($snapshot, reviewRun: $reviewRun);

        $church = Church::firstOrFail();
        $this->assertDatabaseCount('churches', 1);
        $this->assertSame('New Baptist Church', $church->name);
        $this->assertSame($church->id, EventAttendance::firstOrFail()->church_id);
        $this->assertDatabaseHas('external_references', ['external_id' => 'church:church-new', 'referencable_id' => $church->id]);
        $this->assertNotNull($item->fresh()->applied_at);
    }

    public function test_v2_review_can_resolve_member_without_events_person_id(): void
    {
        $person = Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);
        $snapshot = $this->snapshot();
        $snapshot['registrations'][0]['contact']['is_attending'] = false;
        $snapshot['registrations'][0]['party_members'][0]['person_id'] = null;
        $reviewRun = ImportRun::create(['type' => 'events_nwbbc', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'completed']);
        ImportReviewItem::create([
            'import_run_id' => $reviewRun->id,
            'type' => ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON,
            'source_key' => 'unresolved-member:mem_contact',
            'source_id' => 'mem_contact',
            'status' => 'approved',
            'proposed_action' => 'match_person',
            'selected_action' => 'match_person',
            'selected_person_id' => $person->id,
        ]);

        app(EventsBridgeSnapshotImporter::class)->import($snapshot, reviewRun: $reviewRun);

        $this->assertDatabaseHas('event_attendances', ['person_id' => $person->id]);
        $this->assertDatabaseHas('external_references', ['external_id' => 'unresolved-member:mem_contact', 'referencable_id' => $person->id]);
    }

    public function test_registration_conversion_skips_suppressed_and_inactive_campaigns(): void
    {
        $event = Event::create(['name' => 'Old Paths Conference', 'type' => 'conference', 'active' => true]);
        $eventYear = EventYear::create(['event_id' => $event->id, 'year' => 2026, 'name' => 'Old Paths Conference 2026', 'status' => 'open']);
        ExternalReference::create(['referencable_type' => Event::class, 'referencable_id' => $event->id, 'source' => 'events_nwbbc', 'external_id' => 'series:old-paths']);
        ExternalReference::create(['referencable_type' => EventYear::class, 'referencable_id' => $eventYear->id, 'source' => 'events_nwbbc', 'external_id' => 'event:evt_old_paths_2026']);
        $person = Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);
        $active = $this->campaign($eventYear);
        $suppressed = app(CampaignMemberService::class)->addMember($active, $person);
        app(CampaignMemberService::class)->suppress($suppressed, 'Do not call');
        $completed = $this->campaign($eventYear, 'completed-campaign');
        $completedMember = app(CampaignMemberService::class)->addMember($completed, $person);
        $completed->update(['status' => 'completed']);

        $summary = app(EventsBridgeSnapshotImporter::class)->import($this->snapshot());

        $this->assertSame(0, $summary['campaign_conversions']);
        $this->assertSame('do_not_call', $suppressed->fresh()->currentStage->key);
        $this->assertSame('not_contacted', $completedMember->fresh()->currentStage->key);
    }

    public function test_approved_identity_decisions_take_precedence_over_later_local_links(): void
    {
        $approvedPerson = Person::create(['first_name' => 'Approved', 'last_name' => 'Person']);
        $otherPerson = Person::create(['first_name' => 'Other', 'last_name' => 'Person']);
        $approvedChurch = Church::create(['name' => 'Approved Church', 'address_city' => 'Elgin', 'address_state' => 'IL']);
        $otherChurch = Church::create(['name' => 'Other Church', 'address_city' => 'Elgin', 'address_state' => 'IL']);
        ExternalReference::create(['source' => 'events_nwbbc', 'external_id' => 'person:per_contact', 'referencable_type' => Person::class, 'referencable_id' => $otherPerson->id]);
        ExternalReference::create(['source' => 'events_nwbbc', 'external_id' => 'church:church-reviewed', 'referencable_type' => Church::class, 'referencable_id' => $otherChurch->id]);
        $snapshot = $this->snapshot();
        $snapshot['registrations'][0]['church_or_ministry'] = [
            'id' => 'church-reviewed', 'name' => 'Reviewed Church', 'city' => 'Elgin', 'state' => 'IL',
        ];
        $reviewRun = ImportRun::create(['type' => 'events_nwbbc', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'completed']);
        ImportReviewItem::create([
            'import_run_id' => $reviewRun->id, 'type' => ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON,
            'source_key' => 'person:per_contact', 'source_id' => 'per_contact', 'status' => 'approved',
            'proposed_action' => 'match_person', 'selected_action' => 'match_person', 'selected_person_id' => $approvedPerson->id,
        ]);
        ImportReviewItem::create([
            'import_run_id' => $reviewRun->id, 'type' => ImportReviewItem::TYPE_EVENTS_NWBBC_CHURCH,
            'source_key' => 'church:church-reviewed', 'source_id' => 'church-reviewed', 'status' => 'approved',
            'proposed_action' => 'match_church', 'selected_action' => 'match_church', 'selected_church_id' => $approvedChurch->id,
        ]);

        app(EventsBridgeSnapshotImporter::class)->import($snapshot, reviewRun: $reviewRun);

        $attendance = EventAttendance::firstOrFail();
        $this->assertSame($approvedPerson->id, $attendance->person_id);
        $this->assertSame($approvedChurch->id, $attendance->church_id);
        $this->assertDatabaseHas('external_references', ['external_id' => 'person:per_contact', 'referencable_id' => $approvedPerson->id]);
        $this->assertDatabaseHas('external_references', ['external_id' => 'church:church-reviewed', 'referencable_id' => $approvedChurch->id]);
    }

    public function test_canceled_v2_run_stops_between_registration_transactions(): void
    {
        Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);
        Person::create(['first_name' => 'Jane', 'last_name' => 'Smith', 'email' => 'jane@example.test']);
        $snapshot = $this->snapshot();
        $second = $snapshot['registrations'][0];
        $second['id'] = 'reg_second';
        $second['contact']['person_id'] = 'per_second';
        $second['party_members'][0]['id'] = 'mem_second';
        $second['party_members'][0]['person_id'] = 'per_second';
        $second['party_members'][0]['first_name'] = 'Jane';
        $second['party_members'][0]['email'] = 'jane@example.test';
        $snapshot['registrations'][] = $second;
        $run = ImportRun::create(['type' => 'events_nwbbc', 'mode' => 'sync', 'source' => 'fixture', 'status' => 'running']);
        EventAttendance::created(fn () => $run->update(['status' => 'canceled']));

        app(EventsBridgeSnapshotImporter::class)->import($snapshot, $run);

        $this->assertDatabaseCount('event_attendances', 1);
        $this->assertSame('canceled', $run->fresh()->status);
    }

    public function test_exact_contact_match_with_conflicting_name_requires_review(): void
    {
        Person::create(['first_name' => 'Different', 'last_name' => 'Person', 'email' => 'john@example.test']);
        $run = ImportRun::create(['type' => 'events_nwbbc', 'mode' => 'dry-run', 'source' => 'fixture', 'status' => 'running']);

        $summary = app(EventsBridgeSnapshotImporter::class)->import($this->snapshot(), $run, true);

        $this->assertSame(1, $summary['people_needing_review']);
        $this->assertDatabaseCount('event_attendances', 0);
        $this->assertStringContainsString('conflict', ImportReviewItem::where('type', ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON)->firstOrFail()->warnings[0]);
    }

    private function campaign(EventYear $eventYear, string $slug = 'old-paths-2026', string $status = 'active'): Campaign
    {
        $campaign = Campaign::create(['name' => 'Old Paths 2026', 'slug' => $slug, 'status' => $status, 'event_year_id' => $eventYear->id]);
        foreach (Campaign::DEFAULT_STAGES as $position => $stage) {
            $campaign->stages()->create(array_merge($stage, ['position' => $position + 1, 'is_terminal' => $stage['is_terminal'] ?? false]));
        }

        return $campaign;
    }

    private function snapshot(): array
    {
        return json_decode(file_get_contents(base_path('tests/Fixtures/events-bridge-v2/checked-in-registration.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    private function registeredSnapshot(): array
    {
        $snapshot = $this->snapshot();
        $snapshot['registrations'][0]['party_members'][0]['registration_status'] = 'registered';
        $snapshot['registrations'][0]['party_members'][0]['status_changed_at'] = null;
        $snapshot['registrations'][0]['party_members'][0]['checked_in_at'] = null;

        return $snapshot;
    }

    private function configureV2Client(): void
    {
        config([
            'services.events_nwbbc.url' => 'https://events.example.test',
            'services.events_nwbbc.api_key' => 'fixture-key',
            'services.events_nwbbc.contract_version' => 'v2',
        ]);
    }
}
