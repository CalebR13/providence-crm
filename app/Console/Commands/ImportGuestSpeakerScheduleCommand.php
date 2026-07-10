<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\EventSpeaker;
use App\Models\EventYear;
use App\Models\Person;
use App\Services\PersonActivityProjection;
use App\Services\PersonHistoryRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ImportGuestSpeakerScheduleCommand extends Command
{
    protected $signature = 'guest-speakers:import-schedule {--dry-run : Preview changes without writing records}';

    protected $description = 'Import the visible guest speaker schedule into event speaker records';

    private const SOURCE = 'notion_speaking_schedule';

    private array $summary = [
        'events_created' => 0,
        'event_years_created' => 0,
        'people_created' => 0,
        'guest_profiles_created' => 0,
        'speakers_created' => 0,
        'speakers_updated' => 0,
        'gender_updates' => 0,
        'skipped' => 0,
    ];

    private array $unmatchedPeople = [];

    private array $ambiguousPeople = [];

    private array $eventCache = [];

    private array $eventYearCache = [];

    private array $plannedGuestProfilePersonIds = [];

    private array $plannedSpeakerKeys = [];

    private array $plannedPeople = [];

    private int $nextVirtualId = -1;

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $rows = $this->speakerRows();

        $this->info(($dryRun ? 'Dry-running' : 'Importing').' '.count($rows).' guest speaker schedule rows.');

        $import = function () use ($dryRun, $rows): void {
            foreach ($rows as $row) {
                $this->processRow($row, $dryRun);
            }
        };

        $dryRun ? $import() : DB::transaction($import);

        $this->newLine();
        $this->table(['Metric', 'Count'], collect($this->summary)->map(fn (int $count, string $metric) => [str($metric)->replace('_', ' ')->title(), $count])->values()->all());

        $this->reportUnresolvedPeople();

        if ($dryRun) {
            $this->warn('Dry run only. No records were written.');
        }

        return $this->unmatchedPeople || $this->ambiguousPeople ? self::FAILURE : self::SUCCESS;
    }

    private function processRow(array $row, bool $dryRun): void
    {
        $person = $this->personFor($row['speaker']);

        if (! $person) {
            $this->summary['skipped']++;

            return;
        }

        $event = $this->eventFor($row, $dryRun);
        $eventYear = $this->eventYearFor($event, $row, $dryRun);
        $speakerKey = $eventYear->id.':'.$person->id;
        $speaker = $eventYear->exists
            ? EventSpeaker::query()->where('event_year_id', $eventYear->id)->where('person_id', $person->id)->first()
            : null;

        if (! $person->guestSpeakerProfile()->exists() && ! isset($this->plannedGuestProfilePersonIds[$person->id])) {
            $this->summary['guest_profiles_created']++;

            if (! $dryRun) {
                $person->guestSpeakerProfile()->create([]);
                app(PersonHistoryRecorder::class)->record(
                    $person,
                    'guest_speaker_profile_created',
                    $person->full_name.' was added as a guest speaker.',
                    source: self::SOURCE,
                );
            }

            $this->plannedGuestProfilePersonIds[$person->id] = true;
        }

        if (($row['lady'] ?? false) && $person->gender === null) {
            $this->summary['gender_updates']++;

            if (! $dryRun) {
                $person->update(['gender' => 'female']);
                app(PersonHistoryRecorder::class)->record(
                    $person,
                    'person_field_updated',
                    'Gender changed from blank to female.',
                    'gender',
                    null,
                    'female',
                    source: self::SOURCE,
                );
            }
        }

        $payload = [
            'event_id' => $event->id,
            'event_year_id' => $eventYear->id,
            'person_id' => $person->id,
            'status' => $row['status'],
            'source' => self::SOURCE,
        ];

        if ($speaker || isset($this->plannedSpeakerKeys[$speakerKey])) {
            $this->summary['speakers_updated']++;

            if ($speaker && ! $dryRun) {
                $speaker->update($payload);
                app(PersonActivityProjection::class)->touchForSpeaker($speaker);
                app(PersonHistoryRecorder::class)->record(
                    $person,
                    'event_speaker_updated',
                    $person->full_name.' speaker status was imported for '.$eventYear->display_name.'.',
                    subject: $speaker,
                    source: self::SOURCE,
                );
            }

            return;
        }

        $this->summary['speakers_created']++;
        $this->plannedSpeakerKeys[$speakerKey] = true;

        if (! $dryRun) {
            $speaker = EventSpeaker::query()->create($payload);
            app(PersonActivityProjection::class)->touchForSpeaker($speaker);
            app(PersonHistoryRecorder::class)->record(
                $person,
                'event_speaker_saved',
                $person->full_name.' was imported as a speaker for '.$eventYear->display_name.'.',
                subject: $speaker,
                source: self::SOURCE,
            );
        }
    }

    private function eventFor(array $row, bool $dryRun): Event
    {
        $definition = $this->eventDefinitions()[$row['event']];
        $cacheKey = $definition['name'];

        if (isset($this->eventCache[$cacheKey])) {
            return $this->eventCache[$cacheKey];
        }

        $event = Event::query()->where('name', $definition['name'])->first();

        if ($event) {
            return $this->eventCache[$cacheKey] = $event;
        }

        $this->summary['events_created']++;
        $attributes = [
            'name' => $definition['name'],
            'type' => $definition['type'],
            'target_audience' => $definition['target_audience'] ?? 'general',
            'default_location' => $definition['default_location'] ?? null,
            'active' => true,
            'source' => self::SOURCE,
        ];

        if ($dryRun) {
            $event = new Event($attributes);
            $event->id = $this->nextVirtualId--;

            return $this->eventCache[$cacheKey] = $event;
        }

        return $this->eventCache[$cacheKey] = Event::query()->create($attributes);
    }

    private function eventYearFor(Event $event, array $row, bool $dryRun): EventYear
    {
        $cacheKey = $event->name.':'.$row['year'];

        if (isset($this->eventYearCache[$cacheKey])) {
            return $this->eventYearCache[$cacheKey];
        }

        $eventYear = $event->exists
            ? EventYear::query()->where('event_id', $event->id)->where('year', $row['year'])->first()
            : null;

        if ($eventYear) {
            return $this->eventYearCache[$cacheKey] = $eventYear;
        }

        $this->summary['event_years_created']++;
        $attributes = [
            'event_id' => $event->id,
            'year' => $row['year'],
            'location' => $row['location'],
            'status' => $row['year'] < now()->year ? 'completed' : 'planned',
            'source' => self::SOURCE,
        ];

        if ($dryRun) {
            $eventYear = new EventYear($attributes);
            $eventYear->id = $this->nextVirtualId--;
            $eventYear->setRelation('event', $event);

            return $this->eventYearCache[$cacheKey] = $eventYear;
        }

        return $this->eventYearCache[$cacheKey] = EventYear::query()->create($attributes);
    }

    private function personFor(string $speaker): ?Person
    {
        $overrideId = $this->personOverrides()[$speaker] ?? null;

        if ($overrideId) {
            return Person::query()->find($overrideId);
        }

        if (in_array($speaker, $this->creatablePeople(), true)) {
            return $this->createOrPreviewPerson($speaker);
        }

        [$lastName, $firstName] = $this->splitSpeakerName($speaker);
        $candidates = Person::query()
            ->with(['guestSpeakerProfile', 'eventSpeakers'])
            ->where('first_name', $firstName)
            ->where('last_name', $lastName)
            ->get();

        if ($candidates->count() === 1) {
            return $candidates->first();
        }

        if ($candidates->isEmpty()) {
            $this->unmatchedPeople[$speaker] = $speaker;

            return null;
        }

        $existingGuestSpeakers = $candidates->filter(fn (Person $person): bool => $person->guestSpeakerProfile !== null);

        if ($existingGuestSpeakers->count() === 1) {
            return $existingGuestSpeakers->first();
        }

        $existingEventSpeakers = $candidates->filter(fn (Person $person): bool => $person->eventSpeakers->isNotEmpty());

        if ($existingEventSpeakers->count() === 1) {
            return $existingEventSpeakers->first();
        }

        $this->ambiguousPeople[$speaker] = $candidates
            ->map(fn (Person $person): string => $person->id.': '.$person->full_name)
            ->values()
            ->all();

        return null;
    }

    private function reportUnresolvedPeople(): void
    {
        if ($this->unmatchedPeople) {
            $this->newLine();
            $this->error('Unmatched people');
            foreach ($this->unmatchedPeople as $speaker) {
                $this->line('- '.$speaker);
            }
        }

        if ($this->ambiguousPeople) {
            $this->newLine();
            $this->error('Ambiguous people');
            foreach ($this->ambiguousPeople as $speaker => $candidates) {
                $this->line('- '.$speaker.' => '.implode(', ', $candidates));
            }
        }
    }

    private function splitSpeakerName(string $speaker): array
    {
        $parts = array_map('trim', explode(',', $speaker, 2));

        return [$parts[0], $parts[1] ?? ''];
    }

    private function createOrPreviewPerson(string $speaker): Person
    {
        if (isset($this->plannedPeople[$speaker])) {
            return $this->plannedPeople[$speaker];
        }

        [$lastName, $firstName] = $this->splitSpeakerName($speaker);
        $existing = Person::query()
            ->where('first_name', $firstName)
            ->where('last_name', $lastName)
            ->first();

        if ($existing) {
            return $existing;
        }

        $this->summary['people_created']++;
        $person = new Person([
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);

        if ($this->option('dry-run')) {
            $person->id = $this->nextVirtualId--;

            return $this->plannedPeople[$speaker] = $person;
        }

        return $this->plannedPeople[$speaker] = Person::query()->create([
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);
    }

    private function speakerRows(): array
    {
        return collect($this->schedule())
            ->flatMap(function (array $eventRows): Collection {
                return collect($eventRows['years'])->flatMap(function (array $speakers, int $year) use ($eventRows): Collection {
                    return collect($speakers)->map(function (array|string $speaker) use ($eventRows, $year): array {
                        $speaker = is_array($speaker) ? $speaker : ['name' => $speaker];

                        return [
                            'event' => $eventRows['event'],
                            'year' => $year,
                            'speaker' => $speaker['name'],
                            'status' => $speaker['status'] ?? ($year === 2027 ? 'potential' : 'confirmed'),
                            'lady' => (bool) ($speaker['lady'] ?? false),
                            'location' => $eventRows['location'],
                        ];
                    });
                });
            })
            ->values()
            ->all();
    }

    private function eventDefinitions(): array
    {
        return [
            'Church Music Seminar' => ['name' => 'Church Music Seminar', 'type' => 'conference', 'target_audience' => 'general', 'default_location' => 'NWBBC'],
            'Missions Conf' => ['name' => 'Missions Conf', 'type' => 'conference', 'target_audience' => 'general', 'default_location' => 'NWBBC'],
            'Spring Revival' => ['name' => 'Spring Revival', 'type' => 'church_service', 'target_audience' => 'general', 'default_location' => 'NWBBC'],
            'Volleyball' => ['name' => 'Volleyball', 'type' => 'other', 'target_audience' => 'general', 'default_location' => 'NWBBC'],
            'Youth Conf' => ['name' => 'Youth Conference', 'type' => 'conference', 'target_audience' => 'teens', 'default_location' => 'NWBBC'],
            'Back To School Revival' => ['name' => 'Back To School Revival', 'type' => 'church_service', 'target_audience' => 'general', 'default_location' => 'NWBBC'],
            'Bus Conference' => ['name' => 'Bus Conference', 'type' => 'conference', 'target_audience' => 'general', 'default_location' => 'NWBBC'],
            'Old Paths' => ['name' => 'Old Paths Conference', 'type' => 'conference', 'target_audience' => 'pastors', 'default_location' => 'NWBBC'],
            'Young Adult' => ['name' => 'Young Adult Retreat', 'type' => 'conference', 'target_audience' => 'college', 'default_location' => 'Kyte River'],
            'Pri/Jr' => ['name' => 'Pri/Jr', 'type' => 'camp', 'target_audience' => 'kids', 'default_location' => 'Kyte River'],
            'Spanish' => ['name' => 'Spanish', 'type' => 'camp', 'target_audience' => 'general', 'default_location' => 'Kyte River'],
            'Teen 1' => ['name' => 'Teen Week 1', 'type' => 'camp', 'target_audience' => 'teens', 'default_location' => 'Kyte River'],
            'NW Pri/Jr' => ['name' => 'NW Pri/Jr', 'type' => 'camp', 'target_audience' => 'kids', 'default_location' => 'Kyte River'],
            'Bus' => ['name' => 'Bus', 'type' => 'camp', 'target_audience' => 'kids', 'default_location' => 'Kyte River'],
            'Family' => ['name' => 'Family Camp', 'type' => 'camp', 'target_audience' => 'families', 'default_location' => 'Kyte River'],
            'Teen 2' => ['name' => 'Teen Week 2', 'type' => 'camp', 'target_audience' => 'teens', 'default_location' => 'Kyte River'],
            'Teen/Jr Combo' => ['name' => 'Teen/Jr Combo', 'type' => 'camp', 'target_audience' => 'teens', 'default_location' => 'Kyte River'],
            'Teen 3' => ['name' => 'Teen 3', 'type' => 'camp', 'target_audience' => 'teens', 'default_location' => 'Kyte River'],
            'Ladies' => ['name' => 'Ladies Retreat', 'type' => 'conference', 'target_audience' => 'ladies', 'default_location' => 'Kyte River'],
            'The Forge' => ['name' => 'The Forge', 'type' => 'camp', 'target_audience' => 'teens', 'default_location' => 'Kyte River'],
        ];
    }

    private function personOverrides(): array
    {
        return [
            'Hallberg, Dave' => 5508,
            'Nichols, Steven Ray' => 830,
            'Gomez, Preacher' => 178,
            'Chae, Abe' => 455,
            'Richards, Julie' => 4260,
            'Chae, Mandy' => 8418,
            'Mast, Ed' => 761,
            'Cavanaugh, Pastor' => 5423,
            'Cavanaugh, Steve' => 218,
            'Bragg, Dave' => 1361,
            'Bragg, Ed' => 577,
            'Rahaus, Ryan' => 3728,
            'Cassell, Doug' => 52,
            'Hanks, Scott' => 526,
            'Shurilla, Chris' => 995,
            'Chae, Johnny' => 520,
        ];
    }

    private function creatablePeople(): array
    {
        return [
            'Anglea, Joyce',
            'Anglea, Ashley',
            'Fraser, Dan',
            'Fraser, Vicki',
            'Waddell, Michele',
            'Hanson, Emily',
            'Reed, Shannon',
            'Rodriguez, Hebert',
            'Woodward, Cindy',
            'Sexton, Heather',
            'O\'Donnell, Sheri',
        ];
    }

    private function schedule(): array
    {
        return [
            ['event' => 'Church Music Seminar', 'location' => 'NWBBC', 'years' => [
                2026 => ['Garraway, Caleb'],
                2025 => ['Hall, Mike', 'Hallberg, Dave', 'Nichols, Steven Ray'],
                2024 => ['Early, John', 'Hall, Mike', 'Hallberg, Dave', 'McCurry, Micah', 'Merriott, Austin'],
            ]],
            ['event' => 'Missions Conf', 'location' => 'NWBBC', 'years' => [
                2026 => ['Hanks, Scott'],
                2025 => ['Harrison, Keith'],
                2024 => ['Thompson, Adam'],
                2023 => ['Wynne, Kevin'],
                2022 => ['Smith, Bob'],
            ]],
            ['event' => 'Youth Conf', 'location' => 'NWBBC', 'years' => [
                2026 => ['Anglea, Terry', 'Gomez, Preacher', 'Jamison, Trent', 'Oprzedek, Mark', 'Reed, Jay', ['name' => 'Richards, Julie', 'lady' => true], 'Richards, Leejay', 'Rippy, Ren', 'Roberson, Jonathan'],
                2025 => ['Anglea, Terry', 'Ballard, Cecil', 'Caviness, Kyle', 'Reed, Jay', ['name' => 'Szwarga, Jackie', 'lady' => true]],
                2024 => ['Anglea, Ben', 'Anglea, Terry', 'Ballard, Cecil', 'Grimaldi, Joe'],
                2023 => ['Anglea, Terry', 'Ballard, Cecil', 'Cavanaugh, Kevin', 'Reed, Jay', 'Swanson, Mark'],
                2022 => ['Anglea, Terry', 'Ballard, Cecil', 'Hall, Mick'],
            ]],
            ['event' => 'Back To School Revival', 'location' => 'NWBBC', 'years' => [
                2026 => [['name' => 'Reed, Austin', 'status' => 'pending']],
                2025 => ['O\'Donnell, Josh'],
            ]],
            ['event' => 'Bus Conference', 'location' => 'NWBBC', 'years' => [
                2026 => ['Hall, Mick'],
                2025 => ['Roberson, Jonathan'],
            ]],
            ['event' => 'Old Paths', 'location' => 'NWBBC', 'years' => [
                2026 => [['name' => 'Anglea, Joyce', 'lady' => true], 'Anglea, Terry', ['name' => 'Brown, Linda', 'lady' => true], ['name' => 'Chae, Mandy', 'lady' => true], 'Fraser, Dan', ['name' => 'Fraser, Vicki', 'lady' => true], 'Gomez, Preacher', ['name' => 'Green, Tim', 'status' => 'pending'], ['name' => 'Montgomery, Heather', 'lady' => true], ['name' => 'Waddell, Michele', 'lady' => true]],
                2025 => ['Anglea, Terry', ['name' => 'Cavanaugh, Amanda', 'lady' => true], 'Chae, Abe', ['name' => 'Dickman, Lori', 'lady' => true], 'Gomez, Preacher', ['name' => 'Hall, Cindy', 'lady' => true], 'Hudson, Matt', 'Mast, Ed', 'O\'Donnell, Mark', 'Spencer, Bart', 'Szwarga, Kevin', 'Tharp, Russell', ['name' => 'Walker, Hannah', 'lady' => true]],
                2024 => [['name' => 'Anderson, Lucille', 'lady' => true], 'Anglea, Terry', 'Gomez, Preacher', 'Green, Tim', 'Hanson, Caleb', ['name' => 'Hanson, Emily', 'lady' => true], 'Letson, Don', 'Moncofsky, Jason', ['name' => 'Montgomery, Bernadette', 'lady' => true], ['name' => 'Putnam, Jamie', 'lady' => true], 'Putnam, Keith', ['name' => 'Szwarga, Alyse', 'lady' => true], 'Szwarga, Josh', ['name' => 'Szwarga, Liz', 'lady' => true], ['name' => 'Waddell, Michele', 'lady' => true]],
                2023 => [['name' => 'Anglea, Ashley', 'lady' => true], 'Anglea, Ben', 'Anglea, Terry', ['name' => 'Bragg, Naomi', 'lady' => true], ['name' => 'Cavanaugh, Amanda', 'lady' => true], 'Gomez, Preacher', 'Johnson, Mike', 'Lovens, Josh', ['name' => 'Reed, Shannon', 'lady' => true], 'Ross, Jerry', 'Way, Richard'],
                2022 => [['name' => 'Anglea, Joyce', 'lady' => true], 'Anglea, Terry', 'Graham, Ken', 'Green, Tim', 'Hanson, Caleb', 'McCurry, Micah', ['name' => 'Oprzedek, Mary Jo', 'lady' => true], ['name' => 'Seay, Alesha', 'lady' => true], 'Seay, John', 'Shurilla, Chris', ['name' => 'Walker, Hannah', 'lady' => true]],
            ]],
            ['event' => 'Young Adult', 'location' => 'Kyte River', 'years' => [
                2027 => [['name' => 'Chae, Abe', 'status' => 'potential'], ['name' => 'Chae, Mandy', 'status' => 'potential', 'lady' => true]],
                2026 => ['Waddell, Brad', ['name' => 'Waddell, Michele', 'lady' => true]],
                2025 => ['Rardin, Caleb', ['name' => 'Rardin, Jaclyn', 'lady' => true]],
                2024 => ['Rardin, Caleb', ['name' => 'Rardin, Jaclyn', 'lady' => true]],
                2023 => ['Rardin, Caleb', ['name' => 'Rardin, Jaclyn', 'lady' => true]],
                2022 => ['Rardin, Caleb', ['name' => 'Rardin, Jaclyn', 'lady' => true]],
            ]],
            ['event' => 'Pri/Jr', 'location' => 'Kyte River', 'years' => [
                2027 => [['name' => 'Stedman, Bill', 'status' => 'potential'], ['name' => 'Szwarga, Kevin', 'status' => 'potential']],
                2026 => ['Bible, Joel', 'Robideau, Rob'],
                2025 => ['Bartels, Jason', 'Putnam, Keith'],
                2024 => ['Oprzedek, Todd', 'Stedman, Bill'],
                2023 => ['Bartels, Jason', 'Oprzedek, Todd'],
                2022 => ['Merriott, Austin', 'Oprzedek, Todd'],
            ]],
            ['event' => 'Spanish', 'location' => 'Kyte River', 'years' => [
                2025 => ['Harrison, Keith'],
                2024 => ['Chacon, Carlos'],
                2023 => ['Rodriguez, Hebert'],
                2022 => ['Bingham, Randy'],
            ]],
            ['event' => 'Teen 1', 'location' => 'Kyte River', 'years' => [
                2027 => [['name' => 'Cavanaugh, Pastor', 'status' => 'potential'], ['name' => 'Roberson, Jonathan', 'status' => 'potential']],
                2026 => ['Hanson, Caleb', 'Potter, AJ'],
                2025 => ['Grimaldi, Joe', 'Hall, Mick'],
                2024 => ['Bragg, Dave', 'McCurry, Micah'],
                2023 => ['Hall, Mick', 'Hanson, Caleb'],
                2022 => ['Lovens, Josh', 'Szwarga, Kevin'],
            ]],
            ['event' => 'NW Pri/Jr', 'location' => 'Kyte River', 'years' => [
                2027 => [['name' => 'Cavanaugh, Steve', 'status' => 'potential'], ['name' => 'Ossewaarde, Don', 'status' => 'potential']],
                2026 => ['Cavanaugh, Pete'],
                2025 => ['Cavanaugh, Steve'],
            ]],
            ['event' => 'Bus', 'location' => 'Kyte River', 'years' => [
                2027 => [['name' => 'Richards, Leejay', 'status' => 'potential']],
                2026 => ['Heims, Trevor'],
                2025 => ['Letson, Don'],
                2024 => ['Griggs, Jay'],
                2023 => ['Robideau, Jake'],
                2022 => ['Baker, Dan'],
            ]],
            ['event' => 'Family', 'location' => 'Kyte River', 'years' => [
                2027 => [['name' => 'Seay, Alesha', 'status' => 'potential', 'lady' => true], ['name' => 'Seay, John', 'status' => 'potential']],
                2026 => ['Hudson, Matt'],
                2025 => ['Bragg, Ed'],
                2024 => [['name' => 'Woodward, Cindy', 'lady' => true], 'Woodward, Dan'],
                2023 => ['Gomez, Preacher'],
                2022 => ['Grimaldi, Joe'],
            ]],
            ['event' => 'Teen 2', 'location' => 'Kyte River', 'years' => [
                2027 => [['name' => 'Chae, Johnny', 'status' => 'potential'], ['name' => 'Ross, Jerry', 'status' => 'potential']],
                2026 => ['Anglea, Terry', 'Cavanaugh, Pastor'],
                2025 => ['Brown, Joe', 'Cavanaugh, Pastor'],
                2024 => ['Cavanaugh, Pastor', 'Johnson, Mike'],
                2023 => ['Cavanaugh, Pastor', 'Chae, Johnny'],
                2022 => ['Brown, Joe', 'Cavanaugh, Pastor'],
            ]],
            ['event' => 'Teen/Jr Combo', 'location' => 'Kyte River', 'years' => [
                2027 => [['name' => 'Hanks, Scott', 'status' => 'potential'], ['name' => 'Oprzedek, Mark', 'status' => 'potential']],
                2026 => ['Ballard, Cecil', 'Bragg, Dave'],
                2025 => ['Bragg, Mike', 'Rahaus, Ryan'],
                2024 => ['Chae, Abe', 'Huston, Jeremy'],
                2023 => ['Oprzedek, Mark', 'Roberson, Jonathan'],
                2022 => ['Chae, Abe', 'Moncofsky, Jason'],
            ]],
            ['event' => 'Teen 3', 'location' => 'Kyte River', 'years' => [
                2027 => [['name' => 'Anglea, Terry', 'status' => 'potential'], ['name' => 'Hall, Mick', 'status' => 'potential']],
                2026 => ['Chae, Abe', 'Johnson, Mike'],
                2025 => ['Gomez, Preacher', 'Way, Richard'],
                2024 => ['Hemphill, David', 'Szwarga, Kevin'],
                2023 => ['Braudis, Brad', 'Potter, AJ'],
            ]],
            ['event' => 'Ladies', 'location' => 'Kyte River', 'years' => [
                2027 => [['name' => 'Sexton, Heather', 'status' => 'potential', 'lady' => true]],
                2026 => [['name' => 'Harrison, Judy', 'lady' => true]],
                2025 => [['name' => 'Brown, Linda', 'lady' => true]],
                2024 => [['name' => 'Anglea, Joyce', 'lady' => true]],
                2023 => [['name' => 'O\'Donnell, Sheri', 'lady' => true]],
                2022 => [['name' => 'Brown, Linda', 'lady' => true]],
            ]],
            ['event' => 'The Forge', 'location' => 'Kyte River', 'years' => [
                2027 => [['name' => 'Gomez, Preacher', 'status' => 'potential'], ['name' => 'Sexton, David', 'status' => 'potential']],
                2026 => ['Gomez, Preacher'],
                2024 => ['Gomez, Preacher'],
                2023 => ['Howe, William'],
                2022 => ['Cassell, Doug'],
            ]],
        ];
    }
}
