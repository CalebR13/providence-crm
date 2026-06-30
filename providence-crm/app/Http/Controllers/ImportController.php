<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ImportController extends Controller
{
    public function index(): View
    {
        return view('import.index', [
            'activeTab' => 'interest-cards',
            'preview' => session('import.preview'),
            'result' => session('import.result'),
            'majors' => Person::MAJORS_OF_INTEREST,
            'pipedriveConfigured' => filled(config('services.pipedrive.api_key')),
        ]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tab' => ['required', Rule::in(['interest-cards'])],
            'csv_file' => ['required', 'file', 'mimes:csv,txt'],
        ]);

        $rows = $this->readCsv($request->file('csv_file')->getRealPath());
        $preview = $this->buildInterestCardPreview($rows);

        session()->forget('import.result');
        session(['import.preview' => array_merge($preview, ['tab' => $validated['tab']])]);

        return redirect()->route('import.index');
    }

    public function process(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tab' => ['required', Rule::in(['interest-cards'])],
        ]);

        $preview = session('import.preview');

        abort_unless($preview && $preview['tab'] === $validated['tab'], 422, 'Import preview expired. Please upload the CSV again.');

        $result = $this->importInterestCards($preview);

        session()->forget('import.preview');
        session(['import.result' => $result]);

        return redirect()->route('import.index');
    }

    public function pipedriveDryRun(): RedirectResponse
    {
        return $this->runPipedriveImport(true);
    }

    public function pipedriveProcess(): RedirectResponse
    {
        return $this->runPipedriveImport(false);
    }

    protected function runPipedriveImport(bool $dryRun): RedirectResponse
    {
        $apiKey = (string) config('services.pipedrive.api_key');

        session()->forget(['import.preview', 'import.result']);

        if ($apiKey === '') {
            session(['import.result' => [
                'tab' => 'pipedrive',
                'mode' => $dryRun ? 'dry-run' : 'import',
                'status' => 'error',
                'output' => 'PIPEDRIVE_API_KEY is not configured. Add it to your environment before running the Pipedrive import.',
            ]]);

            return redirect()->route('import.index');
        }

        $arguments = ['--api-key' => $apiKey];

        if ($dryRun) {
            $arguments['--dry-run'] = true;
        }

        $exitCode = Artisan::call('pipedrive:migrate', $arguments);

        session(['import.result' => [
            'tab' => 'pipedrive',
            'mode' => $dryRun ? 'dry-run' : 'import',
            'status' => $exitCode === 0 ? 'success' : 'error',
            'exit_code' => $exitCode,
            'output' => Artisan::output(),
        ]]);

        return redirect()->route('import.index');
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
                'majors_of_interest' => $this->parseMajors((string) Arr::get($row, 'Majors of Interest')),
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
                'address_city' => trim((string) Arr::get($row, 'City')) ?: null,
                'address_state' => trim((string) Arr::get($row, 'State')) ?: null,
                'address_zip' => trim((string) Arr::get($row, 'Zip')) ?: null,
                'home_church_id' => $church->id,
                'origin' => $previewRow['origin'],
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

        foreach (Church::all(['id', 'name', 'address_city', 'address_state']) as $church) {
            $score = 0;
            similar_text(Str::lower($church->name), Str::lower($name), $score);

            if ($city && $church->address_city && Str::lower($city) === Str::lower($church->address_city)) {
                $score += 5;
            }

            if ($state && $church->address_state && Str::upper($state) === Str::upper($church->address_state)) {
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
            'address_city' => $candidate['city'],
            'address_state' => $candidate['state'],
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

    protected function rowIsEmpty(array $row): bool
    {
        return collect($row)->filter(fn ($value) => trim((string) $value) !== '')->isEmpty();
    }
}
