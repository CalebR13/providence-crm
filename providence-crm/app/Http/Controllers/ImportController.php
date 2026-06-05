<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\ChurchVisit;
use App\Models\Person;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ImportController extends Controller
{
    public function index(Request $request): View
    {
        return view('import.index', [
            'activeTab' => $request->query('tab', 'interest-cards'),
            'preview' => session('import.preview'),
            'result' => session('import.result'),
            'majors' => Person::MAJORS_OF_INTEREST,
        ]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tab' => ['required', Rule::in(['interest-cards', 'church-evaluations'])],
            'csv_file' => ['required', 'file', 'mimes:csv,txt'],
        ]);

        $rows = $this->readCsv($request->file('csv_file')->getRealPath());

        $preview = $validated['tab'] === 'interest-cards'
            ? $this->buildInterestCardPreview($rows)
            : $this->buildChurchEvaluationPreview($rows);

        session()->forget('import.result');
        session(['import.preview' => array_merge($preview, ['tab' => $validated['tab']])]);

        return redirect()->route('import.index', ['tab' => $validated['tab']]);
    }

    public function process(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tab' => ['required', Rule::in(['interest-cards', 'church-evaluations'])],
        ]);

        $preview = session('import.preview');

        abort_unless($preview && $preview['tab'] === $validated['tab'], 422, 'Import preview expired. Please upload the CSV again.');

        $result = $validated['tab'] === 'interest-cards'
            ? $this->importInterestCards($preview)
            : $this->importChurchEvaluations($preview);

        session()->forget('import.preview');
        session(['import.result' => $result]);

        return redirect()->route('import.index', ['tab' => $validated['tab']]);
    }

    protected function buildInterestCardPreview(array $rows): array
    {
        $previewRows = [];

        foreach ($rows as $index => $row) {
            if ($this->rowIsEmpty($row)) {
                continue;
            }

            $church = $this->matchOrCreateChurchCandidate(
                Arr::get($row, 'Church Name / City / State'),
                Arr::get($row, 'Pastor Name')
            );

            $birthday = $this->normalizeDate(Arr::get($row, 'Date of Birth'));
            $existingPerson = $this->findExistingPerson(
                Arr::get($row, 'Email'),
                Arr::get($row, 'First Name'),
                Arr::get($row, 'Last Name'),
                $birthday,
            );

            $interests = Str::lower((string) Arr::get($row, 'Interests', ''));

            $previewRows[] = [
                'row_number' => $index + 2,
                'first_name' => trim((string) Arr::get($row, 'First Name')),
                'last_name' => trim((string) Arr::get($row, 'Last Name')),
                'email' => trim((string) Arr::get($row, 'Email')) ?: null,
                'birthday' => $birthday,
                'church' => $church,
                'existing_person_id' => $existingPerson?->id,
                'action' => $existingPerson ? 'update' : 'create',
                'origin' => match (Str::lower((string) Arr::get($row, 'Tour Group'))) {
                    'mens' => 'mens_tour',
                    'ladies' => 'ladies_tour',
                    default => 'other',
                },
                'interested_in_visiting' => Str::contains($interests, 'visiting'),
                'interested_in_applying' => Str::contains($interests, 'applying'),
                'majors_of_interest' => $this->parseMajors((string) Arr::get($row, 'Majors of Interest')),
                'row' => $row,
            ];
        }

        return [
            'rows' => $previewRows,
            'count' => count($previewRows),
        ];
    }

    protected function buildChurchEvaluationPreview(array $rows): array
    {
        $previewRows = [];

        foreach ($rows as $index => $row) {
            if ($this->rowIsEmpty($row)) {
                continue;
            }

            $timestamp = trim((string) Arr::get($row, 'Timestamp'));
            $church = $this->matchOrCreateChurchCandidate(
                Arr::get($row, 'Church Name / City / State'),
                Arr::get($row, 'Pastor Name')
            );

            $duplicateVisit = ChurchVisit::query()
                ->where('source_timestamp', $timestamp)
                ->when($church['matched_id'], fn ($query) => $query->where('church_id', $church['matched_id']))
                ->exists();

            $previewRows[] = [
                'row_number' => $index + 2,
                'visit_date' => $this->normalizeDate(Arr::get($row, 'Visit Date')),
                'church' => $church,
                'duplicate' => $duplicateVisit,
                'action' => $duplicateVisit ? 'skip' : 'create',
                'provided_by_church' => $this->parseProvidedByChurch((string) Arr::get($row, 'Provided by Church')),
                'row' => $row,
            ];
        }

        return [
            'rows' => $previewRows,
            'count' => count($previewRows),
        ];
    }

    protected function importInterestCards(array $preview): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($preview['rows'] as $previewRow) {
            $row = $previewRow['row'];
            $church = $this->resolveChurch($previewRow['church']);
            $person = $previewRow['existing_person_id'] ? Person::find($previewRow['existing_person_id']) : new Person();

            if (! $church) {
                $skipped++;
                continue;
            }

            $person->fill([
                'first_name' => trim((string) Arr::get($row, 'First Name')),
                'last_name' => trim((string) Arr::get($row, 'Last Name')),
                'gender' => trim((string) Arr::get($row, 'Gender')) ?: null,
                'birthday' => $previewRow['birthday'],
                'hs_grad_year' => $this->normalizeYear(Arr::get($row, 'HS Grad Year')),
                'email' => trim((string) Arr::get($row, 'Email')) ?: null,
                'phone' => trim((string) Arr::get($row, 'Phone')) ?: null,
                'location' => collect([
                    trim((string) Arr::get($row, 'City')),
                    trim((string) Arr::get($row, 'State')),
                    trim((string) Arr::get($row, 'Zip')),
                ])->filter()->join(', '),
                'church_id' => $church->id,
                'origin' => $previewRow['origin'],
                'interested_in_visiting' => $previewRow['interested_in_visiting'],
                'interested_in_applying' => $previewRow['interested_in_applying'],
                'majors_of_interest' => $previewRow['majors_of_interest'],
                'card_photo_url' => trim((string) Arr::get($row, 'Interest Form Photo Link')) ?: null,
                'submitted_by' => trim((string) Arr::get($row, 'Submitted By')) ?: null,
                'relationship_status' => 'prospect',
            ]);

            $wasExisting = $person->exists;
            $person->save();
            $person->syncRoles(['Prospect']);

            $wasExisting ? $updated++ : $created++;
        }

        return [
            'tab' => 'interest-cards',
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    protected function importChurchEvaluations(array $preview): array
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($preview['rows'] as $previewRow) {
            if ($previewRow['duplicate']) {
                $skipped++;
                continue;
            }

            $row = $previewRow['row'];
            $church = $this->resolveChurch($previewRow['church']);

            if (! $church) {
                $skipped++;
                continue;
            }

            $connectedPeople = $this->resolveConnectedPeople((string) Arr::get($row, 'PBC Connection Details'));

            $church->churchVisits()->create([
                'visit_date' => $previewRow['visit_date'],
                'tour_group' => Str::lower((string) Arr::get($row, 'Tour Group')) === 'ladies' ? 'ladies' : 'mens',
                'submitted_by' => trim((string) Arr::get($row, 'Submitted By')) ?: null,
                'teenagers_in_attendance' => $this->normalizeTeenAttendance(Arr::get($row, 'Teenagers in Attendance')),
                'pbc_connections' => $this->yesNo((string) Arr::get($row, 'PBC Connections')),
                'pbc_connection_details' => trim((string) Arr::get($row, 'PBC Connection Details')) ?: null,
                'pbc_connected_people' => $connectedPeople,
                'other_bible_college_connections' => trim((string) Arr::get($row, 'Other Bible College Connections')) ?: null,
                'provided_by_church' => $previewRow['provided_by_church'],
                'soul_winning_rating' => $this->normalizeRating(Arr::get($row, 'Soul-Winning Rating'), 1, 5),
                'differences_from_standards' => trim((string) Arr::get($row, 'Differences from Standards')) ?: null,
                'notes_for_future_visits' => trim((string) Arr::get($row, 'Notes for Future Visits')) ?: null,
                'recommend_returning' => $this->normalizeRating(Arr::get($row, 'Recommend Returning'), 0, 5),
                'source_timestamp' => trim((string) Arr::get($row, 'Timestamp')) ?: null,
            ]);

            $created++;
        }

        return [
            'tab' => 'church-evaluations',
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    protected function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $headers = fgetcsv($handle) ?: [];
        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = array_combine($headers, array_pad($row, count($headers), null));
        }

        fclose($handle);

        return $rows;
    }

    protected function findExistingPerson(?string $email, ?string $firstName, ?string $lastName, ?string $birthday): ?Person
    {
        if ($email) {
            $person = Person::where('email', trim($email))->first();
            if ($person) {
                return $person;
            }
        }

        if ($firstName && $lastName && $birthday) {
            return Person::query()
                ->where('first_name', trim($firstName))
                ->where('last_name', trim($lastName))
                ->whereDate('birthday', $birthday)
                ->first();
        }

        return null;
    }

    protected function matchOrCreateChurchCandidate(?string $churchField, ?string $pastorName): array
    {
        $raw = trim((string) $churchField);
        $parts = collect(array_map('trim', preg_split('/\//', $raw) ?: []))->values();
        $name = $parts->get(0) ?: $raw;
        $city = $parts->get(1);
        $state = $parts->get(2);

        $bestMatch = null;
        $bestScore = 0;

        foreach (Church::all(['id', 'name', 'city', 'state']) as $church) {
            $score = 0;
            similar_text(Str::lower($church->name), Str::lower($name), $score);

            if ($city && $church->city && Str::lower($city) === Str::lower($church->city)) {
                $score += 5;
            }

            if ($state && $church->state && Str::upper($state) === Str::upper($church->state)) {
                $score += 5;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMatch = $church;
            }
        }

        return [
            'matched_id' => $bestScore >= 70 ? $bestMatch?->id : null,
            'name' => $name ?: 'Unknown Church',
            'city' => $city,
            'state' => $state,
            'pastor' => trim((string) $pastorName) ?: null,
        ];
    }

    protected function resolveChurch(array $candidate): ?Church
    {
        if ($candidate['matched_id']) {
            return Church::find($candidate['matched_id']);
        }

        return Church::create([
            'name' => $candidate['name'],
            'city' => $candidate['city'],
            'state' => $candidate['state'],
            'pastor' => $candidate['pastor'],
        ]);
    }

    protected function parseMajors(string $majors): array
    {
        return collect(array_map('trim', explode(',', $majors)))
            ->filter()
            ->intersect(Person::MAJORS_OF_INTEREST)
            ->values()
            ->all();
    }

    protected function parseProvidedByChurch(string $providedByChurch): array
    {
        return collect(array_map('trim', preg_split('/\//', $providedByChurch) ?: []))
            ->filter()
            ->intersect(ChurchVisit::PROVIDED_BY_CHURCH_OPTIONS)
            ->values()
            ->all();
    }

    protected function resolveConnectedPeople(string $details): array
    {
        $needle = Str::lower($details);

        return Person::query()
            ->get(['id', 'first_name', 'last_name'])
            ->filter(fn (Person $person) => $needle !== '' && Str::contains($needle, Str::lower($person->full_name)))
            ->pluck('id')
            ->values()
            ->all();
    }

    protected function normalizeDate(mixed $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp ? date('Y-m-d', $timestamp) : null;
    }

    protected function normalizeYear(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    protected function normalizeTeenAttendance(mixed $value): ?string
    {
        $value = trim((string) $value);

        return in_array($value, ChurchVisit::TEENAGER_ATTENDANCE_OPTIONS, true) ? $value : null;
    }

    protected function normalizeRating(mixed $value, int $min, int $max): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $value = (int) $value;

        return $value >= $min && $value <= $max ? $value : null;
    }

    protected function yesNo(string $value): bool
    {
        return in_array(Str::lower(trim($value)), ['yes', 'y', 'true', '1'], true);
    }

    protected function rowIsEmpty(array $row): bool
    {
        return collect($row)->filter(fn ($value) => trim((string) $value) !== '')->isEmpty();
    }
}
