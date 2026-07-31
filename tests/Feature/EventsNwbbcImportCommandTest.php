<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventYear;
use App\Models\ImportReviewItem;
use App\Models\ImportRun;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EventsNwbbcImportCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.events_nwbbc.contract_version' => 'legacy']);
    }

    public function test_dry_run_reports_changes_without_writing_records(): void
    {
        $this->fakeEventful();

        $this->artisan('events-nwbbc:import', ['--event-ids' => '501', '--dry-run' => true])
            ->expectsOutputToContain('WOULD CREATE base event')
            ->expectsOutputToContain('WOULD CREATE event occurrence')
            ->expectsOutputToContain('new person creation requires approval')
            ->assertSuccessful();

        $this->assertDatabaseCount('events', 0);
        $this->assertDatabaseCount('event_years', 0);
        $this->assertDatabaseCount('churches', 0);
        $this->assertDatabaseCount('people', 0);
        $this->assertDatabaseCount('event_attendances', 0);
    }

    public function test_dry_run_with_import_run_records_person_review_item(): void
    {
        $this->fakeEventful();
        $run = $this->reviewRun(['status' => 'running']);

        $this->artisan('events-nwbbc:import', ['--event-ids' => '501', '--dry-run' => true, '--import-run-id' => $run->id])
            ->expectsOutputToContain('new person creation requires approval')
            ->assertSuccessful();

        $this->assertDatabaseHas('import_review_items', [
            'import_run_id' => $run->id,
            'type' => ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON,
            'source_key' => 'person:901',
            'status' => 'pending',
            'proposed_action' => 'create_person',
        ]);
    }

    public function test_import_blocks_new_people_without_approved_review(): void
    {
        $this->fakeEventful();

        $this->artisan('events-nwbbc:import', ['--event-ids' => '501'])
            ->expectsOutputToContain('CREATE base event')
            ->expectsOutputToContain('new person creation requires an approved review item')
            ->assertSuccessful();

        $event = Event::where('name', 'Youth Conference')->firstOrFail();
        $eventYear = EventYear::where('event_id', $event->id)->where('year', 2024)->firstOrFail();
        $church = Church::where('name', 'Eventful Baptist Church')->firstOrFail();

        $this->assertDatabaseCount('people', 0);
        $this->assertDatabaseHas('event_attendances', [
            'event_year_id' => $eventYear->id,
            'person_id' => null,
            'church_id' => $church->id,
            'status' => 'attended',
            'source' => 'events_nwbbc',
        ]);
        $this->assertDatabaseHas('external_references', [
            'source' => 'events_nwbbc',
            'external_id' => 'event:501',
            'referencable_type' => EventYear::class,
        ]);
        $this->assertDatabaseMissing('external_references', [
            'source' => 'events_nwbbc',
            'external_id' => 'person:901',
            'referencable_type' => Person::class,
        ]);
    }

    public function test_import_creates_approved_people_attendance_and_dedupes(): void
    {
        $this->fakeEventful();
        $reviewRun = $this->approvedCreateReviewRun();

        $this->artisan('events-nwbbc:import', ['--event-ids' => '501', '--review-run-id' => $reviewRun->id])
            ->expectsOutputToContain('CREATE approved person')
            ->expectsOutputToContain('CREATE attended attendance')
            ->assertSuccessful();

        $event = Event::where('name', 'Youth Conference')->firstOrFail();
        $eventYear = EventYear::where('event_id', $event->id)->where('year', 2024)->firstOrFail();
        $church = Church::where('name', 'Eventful Baptist Church')->firstOrFail();
        $person = Person::where('email', 'camper@example.com')->firstOrFail();

        $this->assertDatabaseHas('event_attendances', [
            'event_year_id' => $eventYear->id,
            'person_id' => $person->id,
            'church_id' => $church->id,
            'status' => 'attended',
            'source' => 'events_nwbbc',
        ]);
        $this->assertDatabaseHas('external_references', [
            'source' => 'events_nwbbc',
            'external_id' => 'person:901',
            'referencable_type' => Person::class,
        ]);
        $this->assertDatabaseHas('external_references', [
            'source' => 'events_nwbbc',
            'external_id' => 'ticket:801',
            'referencable_type' => EventAttendance::class,
        ]);

        $this->fakeEventful();

        $this->artisan('events-nwbbc:import', ['--event-ids' => '501', '--review-run-id' => $reviewRun->id])
            ->expectsOutputToContain('SKIP duplicate')
            ->assertSuccessful();

        $this->assertSame(1, Event::count());
        $this->assertSame(1, EventYear::count());
        $this->assertSame(1, Church::count());
        $this->assertSame(1, Person::count());
        $this->assertSame(2, EventAttendance::count());
    }

    public function test_sync_upgrades_registered_attendance_to_attended(): void
    {
        config([
            'services.events_nwbbc.url' => 'https://events.test',
            'services.events_nwbbc.api_key' => 'test-key',
            'services.events_nwbbc.contract_version' => 'legacy',
        ]);
        Http::fake([
            'https://events.test/api/nw-bridge/events/501/snapshot' => Http::sequence()
                ->push($this->snapshot(['checked_in_at' => null, 'registration_checkin_count' => 0]))
                ->push($this->snapshot(['checked_in_at' => '2024-06-18T14:30:00+00:00', 'registration_checkin_count' => 1])),
        ]);
        $reviewRun = $this->approvedCreateReviewRun();

        $this->artisan('events-nwbbc:import', ['--event-ids' => '501', '--review-run-id' => $reviewRun->id])->assertSuccessful();

        $personAttendance = EventAttendance::whereNotNull('person_id')->firstOrFail();
        $this->assertSame('registered', $personAttendance->status);

        $this->artisan('events-nwbbc:import', ['--event-ids' => '501', '--review-run-id' => $reviewRun->id])->assertSuccessful();

        $this->assertSame('attended', $personAttendance->refresh()->status);
    }

    public function test_configured_v2_importer_preserves_opaque_event_ids(): void
    {
        $opaqueEventId = 'opaque/event, 2026';
        config([
            'services.events_nwbbc.url' => 'https://events.test',
            'services.events_nwbbc.api_key' => 'test-key',
            'services.events_nwbbc.contract_version' => 'v2',
        ]);
        $snapshot = json_decode(file_get_contents(base_path('tests/Fixtures/events-bridge-v2/checked-in-registration.json')), true, flags: JSON_THROW_ON_ERROR);
        Person::create(['first_name' => 'John', 'last_name' => 'Smith', 'email' => 'john@example.test']);
        Http::fake([
            'https://events.test/api/nw-bridge/v2/events/opaque%2Fevent%2C%202026/snapshot' => Http::response($snapshot),
        ]);
        $reviewRun = ImportRun::create([
            'type' => 'events_nwbbc', 'mode' => 'dry-run', 'source' => 'api', 'status' => 'running',
            'summary' => ['event_ids' => [$opaqueEventId], 'contract_version' => 'events-bridge-v2'],
        ]);

        $this->artisan('events-nwbbc:import', [
            '--event-id' => [$opaqueEventId], '--dry-run' => true, '--import-run-id' => $reviewRun->id,
        ])->assertSuccessful();
        $this->assertSame('events-bridge-v2', $reviewRun->fresh()->summary['contract_version']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $reviewRun->fresh()->summary['review_snapshot_digest']);
        $reviewRun->update(['status' => 'completed']);

        $this->artisan('events-nwbbc:import', [
            '--event-id' => [$opaqueEventId], '--review-run-id' => $reviewRun->id,
        ])->assertSuccessful();

        $this->assertDatabaseHas('external_references', [
            'source' => 'events_nwbbc',
            'external_id' => 'event:evt_old_paths_2026',
            'referencable_type' => EventYear::class,
        ]);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'opaque%2Fevent%2C%202026'));
    }

    public function test_configured_v2_sync_rejects_snapshot_changed_after_review(): void
    {
        config([
            'services.events_nwbbc.url' => 'https://events.test',
            'services.events_nwbbc.api_key' => 'test-key',
            'services.events_nwbbc.contract_version' => 'v2',
        ]);
        $snapshot = json_decode(file_get_contents(base_path('tests/Fixtures/events-bridge-v2/checked-in-registration.json')), true, flags: JSON_THROW_ON_ERROR);
        Http::fake(['*' => Http::response($snapshot)]);
        $reviewRun = ImportRun::create([
            'type' => 'events_nwbbc', 'mode' => 'dry-run', 'source' => 'api', 'status' => 'running',
            'summary' => ['event_ids' => ['opaque:event'], 'contract_version' => 'events-bridge-v2'],
        ]);
        $this->artisan('events-nwbbc:import', [
            '--event-id' => ['opaque:event'], '--dry-run' => true, '--import-run-id' => $reviewRun->id,
        ])->assertSuccessful();
        $summary = $reviewRun->fresh()->summary;
        $summary['review_snapshot_hashes']['opaque:event'] = str_repeat('0', 64);
        $summary['review_snapshot_digest'] = hash('sha256', json_encode($summary['review_snapshot_hashes'], JSON_THROW_ON_ERROR));
        $reviewRun->update(['status' => 'completed', 'summary' => $summary]);

        $this->expectException(\RuntimeException::class);
        $this->artisan('events-nwbbc:import', [
            '--event-id' => ['opaque:event'], '--review-run-id' => $reviewRun->id,
        ])->run();
    }

    public function test_configured_legacy_importer_rejects_a_v2_snapshot(): void
    {
        config([
            'services.events_nwbbc.url' => 'https://events.test',
            'services.events_nwbbc.api_key' => 'test-key',
            'services.events_nwbbc.contract_version' => 'legacy',
        ]);
        $snapshot = json_decode(file_get_contents(base_path('tests/Fixtures/events-bridge-v2/checked-in-registration.json')), true, flags: JSON_THROW_ON_ERROR);
        Http::fake(['https://events.test/api/nw-bridge/events/501/snapshot' => Http::response($snapshot)]);

        $this->expectException(\RuntimeException::class);
        $this->artisan('events-nwbbc:import', ['--event-id' => ['501']])->run();
    }

    protected function approvedCreateReviewRun(): ImportRun
    {
        $run = $this->reviewRun(['status' => 'completed']);

        ImportReviewItem::create([
            'import_run_id' => $run->id,
            'type' => ImportReviewItem::TYPE_EVENTS_NWBBC_PERSON,
            'source_key' => 'person:901',
            'source_id' => '901',
            'status' => 'approved',
            'proposed_action' => 'create_person',
            'selected_action' => 'create_person',
            'reviewed_at' => now(),
        ]);

        return $run;
    }

    protected function reviewRun(array $overrides = []): ImportRun
    {
        return ImportRun::create(array_merge([
            'type' => 'events_nwbbc',
            'mode' => 'dry-run',
            'source' => 'api',
            'status' => 'completed',
            'summary' => ['event_ids' => [501], 'contract_version' => 'legacy'],
        ], $overrides));
    }

    protected function fakeEventful(array $overrides = []): void
    {
        config([
            'services.events_nwbbc.url' => 'https://events.test',
            'services.events_nwbbc.api_key' => 'test-key',
        ]);

        Http::fake([
            'https://events.test/api/nw-bridge/events/501/snapshot' => Http::response($this->snapshot($overrides)),
        ]);
    }

    protected function snapshot(array $overrides = []): array
    {
        $checkedInAt = array_key_exists('checked_in_at', $overrides) ? $overrides['checked_in_at'] : '2024-06-18T14:30:00+00:00';
        $registrationCheckinCount = $overrides['registration_checkin_count'] ?? ($checkedInAt ? 1 : 0);

        return [
            'event' => [
                'id' => 501,
                'title' => 'Youth Conference 2024',
                'url' => 'https://events.nwbbc.com/events/yc-2024/',
                'year' => 2024,
                'starts_at' => '2024-06-17T14:00:00+00:00',
                'ends_at' => '2024-06-20T18:00:00+00:00',
                'venue' => [
                    'title' => 'Northwest Bible Baptist Church',
                    'address' => ['city' => 'Elgin', 'state' => 'IL'],
                ],
            ],
            'registrations' => [[
                'id' => 601,
                'created_at' => '2024-05-01T12:00:00+00:00',
                'created_officially_at' => '2024-05-01T12:00:00+00:00',
                'checkin_count' => $registrationCheckinCount,
                'church' => [
                    'id' => 701,
                    'name' => 'Eventful Baptist Church',
                    'pastor' => 'Pastor Example',
                    'phone' => '555-111-2222',
                    'address' => [
                        'street' => '1 Church Way',
                        'city' => 'Springfield',
                        'state' => 'IL',
                        'zip' => '62701',
                    ],
                ],
                'registrees' => [[
                    'id' => 801,
                    'checked_in_at' => $checkedInAt,
                    'ticket_type' => ['title' => 'Teen'],
                    'person' => [
                        'id' => 901,
                        'first_name' => 'Eventful',
                        'last_name' => 'Camper',
                        'email' => 'camper@example.com',
                        'phone' => '555-333-4444',
                        'birthdate' => '2007-04-05',
                        'gender' => ['value' => 'male'],
                        'address' => [
                            'city' => 'Springfield',
                            'state' => 'IL',
                        ],
                    ],
                ]],
            ]],
        ];
    }
}
