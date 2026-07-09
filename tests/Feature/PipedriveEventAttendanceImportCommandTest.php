<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\Event;
use App\Models\EventAttendance;
use App\Models\EventYear;
use App\Models\ExternalReference;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PipedriveEventAttendanceImportCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_reports_matches_without_writing_attendance(): void
    {
        $this->seedMappings();
        $this->fakePipedrive([
            'deals' => [
                ['id' => 301, 'title' => 'YC24: Pipedrive Baptist Church', 'status' => 'won', 'person_id' => 201, 'org_id' => 101, 'add_time' => '2026-06-20 10:00:00'],
            ],
        ]);

        $this->artisan('pipedrive:import-event-attendance', ['--api-key' => 'test-key', '--dry-run' => true])
            ->expectsOutputToContain('WOULD CREATE person attendance')
            ->assertSuccessful();

        $this->assertDatabaseCount('event_years', 0);
        $this->assertDatabaseCount('event_attendances', 0);
    }

    public function test_import_creates_attendance_and_dedupes_repeated_records(): void
    {
        $this->seedMappings();
        $this->fakePipedrive([
            'deals' => [
                ['id' => 301, 'title' => 'YC24: Pipedrive Baptist Church', 'status' => 'won', 'person_id' => 201, 'org_id' => 101, 'add_time' => '2026-06-20 10:00:00'],
            ],
            'activities' => [
                ['id' => 401, 'subject' => 'NBBC: YC', 'org_id' => 101, 'due_date' => '2024-06-21'],
            ],
        ]);

        $this->artisan('pipedrive:import-event-attendance', ['--api-key' => 'test-key'])
            ->expectsOutputToContain('CREATE person attendance')
            ->expectsOutputToContain('CREATE church attendance')
            ->assertSuccessful();

        $event = Event::where('name', 'Youth Conference')->firstOrFail();
        $person = Person::where('first_name', 'Pipedrive')->firstOrFail();
        $church = Church::where('name', 'Pipedrive Baptist Church')->firstOrFail();
        $eventYear = EventYear::where('event_id', $event->id)->where('year', 2024)->firstOrFail();

        $this->assertDatabaseHas('event_attendances', [
            'event_year_id' => $eventYear->id,
            'person_id' => $person->id,
            'church_id' => $church->id,
            'status' => 'attended',
            'source' => 'pipedrive_event_attendance',
        ]);
        $this->assertDatabaseHas('event_attendances', [
            'event_year_id' => $eventYear->id,
            'person_id' => null,
            'church_id' => $church->id,
            'status' => 'attended',
            'source' => 'pipedrive_event_attendance',
        ]);
        $this->assertDatabaseHas('external_references', [
            'source' => 'pipedrive_event_attendance',
            'external_id' => 'deal:301:person:'.$person->id,
            'referencable_type' => EventAttendance::class,
        ]);
        $this->assertSame(
            '2024-06-21 05:00:00',
            EventAttendance::whereNull('person_id')->firstOrFail()->occurred_at->utc()->toDateTimeString(),
        );

        $this->fakePipedrive([
            'deals' => [
                ['id' => 301, 'title' => 'YC24: Pipedrive Baptist Church', 'status' => 'won', 'person_id' => 201, 'org_id' => 101, 'add_time' => '2026-06-20 10:00:00'],
            ],
            'activities' => [
                ['id' => 401, 'subject' => 'NBBC: YC', 'org_id' => 101, 'due_date' => '2024-06-21'],
            ],
        ]);

        $this->artisan('pipedrive:import-event-attendance', ['--api-key' => 'test-key'])
            ->expectsOutputToContain('SKIP duplicate')
            ->assertSuccessful();

        $this->assertSame(2, EventAttendance::where('event_year_id', $eventYear->id)->count());
    }

    public function test_import_skips_lost_deals_and_noise_activities(): void
    {
        $this->seedMappings();
        $this->fakePipedrive([
            'deals' => [
                ['id' => 301, 'title' => 'YC24: Pipedrive Baptist Church', 'status' => 'lost', 'person_id' => 201, 'org_id' => 101, 'add_time' => '2024-06-20 10:00:00'],
            ],
            'activities' => [
                ['id' => 401, 'subject' => 'YC Followup', 'org_id' => 101, 'due_date' => '2024-06-21'],
            ],
        ]);

        $this->artisan('pipedrive:import-event-attendance', ['--api-key' => 'test-key'])
            ->expectsOutputToContain('SKIP deal #301')
            ->expectsOutputToContain('SKIP activity #401')
            ->assertSuccessful();

        $this->assertDatabaseCount('event_years', 0);
        $this->assertDatabaseCount('event_attendances', 0);
    }

    public function test_open_deals_import_as_registered(): void
    {
        $this->seedMappings();
        $this->fakePipedrive([
            'deals' => [
                ['id' => 301, 'title' => 'YC24: Pipedrive Baptist Church', 'status' => 'open', 'person_id' => 201, 'org_id' => 101, 'add_time' => '2026-06-20 10:00:00'],
            ],
        ]);

        $this->artisan('pipedrive:import-event-attendance', ['--api-key' => 'test-key'])
            ->expectsOutputToContain('CREATE person attendance')
            ->assertSuccessful();

        $event = Event::where('name', 'Youth Conference')->firstOrFail();
        $eventYear = EventYear::where('event_id', $event->id)->where('year', 2024)->firstOrFail();

        $this->assertDatabaseHas('event_attendances', [
            'event_year_id' => $eventYear->id,
            'status' => 'registered',
        ]);
    }

    protected function seedMappings(): void
    {
        Event::create(['name' => 'Youth Conference', 'type' => 'conference', 'active' => true]);
        $church = Church::create(['name' => 'Pipedrive Baptist Church']);
        $person = Person::create(['first_name' => 'Pipedrive', 'last_name' => 'Person', 'home_church_id' => $church->id]);

        ExternalReference::create([
            'referencable_type' => Church::class,
            'referencable_id' => $church->id,
            'source' => 'pipedrive',
            'external_id' => '101',
        ]);
        ExternalReference::create([
            'referencable_type' => Person::class,
            'referencable_id' => $person->id,
            'source' => 'pipedrive',
            'external_id' => '201',
        ]);
    }

    protected function fakePipedrive(array $payload): void
    {
        Http::fake([
            'https://api.pipedrive.com/v1/deals*' => Http::response($this->pipedrivePage($payload['deals'] ?? [])),
            'https://api.pipedrive.com/v1/activities*' => Http::response($this->pipedrivePage($payload['activities'] ?? [])),
        ]);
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
