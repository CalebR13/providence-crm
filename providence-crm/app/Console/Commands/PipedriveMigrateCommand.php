<?php

namespace App\Console\Commands;

use App\Models\Church;
use App\Models\Person;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PipedriveMigrateCommand extends Command
{
    protected $signature = 'pipedrive:migrate {--api-key=} {--dry-run}';

    protected $description = 'Migrate organizations and people from Pipedrive using PBC Lead Type for recruiting status';

    protected string $baseUrl = 'https://api.pipedrive.com/v1';

    protected float $windowStartedAt = 0.0;

    protected int $requestsInWindow = 0;

    protected array $summary = [
        'Churches' => ['create' => 0, 'update' => 0],
        'People' => ['create' => 0, 'update' => 0],
        'People Roles' => ['create' => 0, 'update' => 0],
        'Spouse Links' => ['create' => 0, 'update' => 0],
    ];

    protected array $leadTypeSummary = [
        'awareness' => 0,
        'engaged' => 0,
        'committed' => 0,
        'applied' => 0,
        'accepted' => 0,
        'enrolled' => 0,
        'not_interested' => 0,
        'declined' => 0,
    ];

    protected array $fallbacks = [
        'titles' => [],
        'student_statuses' => [],
        'lead_types' => [],
    ];

    public function handle(): int
    {
        $apiKey = (string) $this->option('api-key');

        if ($apiKey === '') {
            $this->error('The --api-key option is required.');

            return self::FAILURE;
        }

        $this->windowStartedAt = microtime(true);

        if ($this->isDryRun()) {
            $this->warn('Dry run mode enabled. No database changes will be written.');
        }

        $this->info('Loading Pipedrive field definitions...');

        $organizationFields = $this->fetchFieldMap('organizationFields');
        $personFields = $this->fetchFieldMap('personFields');

        $importedPeople = $this->migrateOrganizations($organizationFields);
        $importedPeople = $this->migratePeople($personFields);
        $this->resolveSpouses($importedPeople['pending_spouses'], $importedPeople['imported_people']);

        $this->newLine();
        $this->info($this->isDryRun() ? 'Dry-run summary' : 'Migration summary');
        $this->table(
            ['Type', $this->isDryRun() ? 'Would Create' : 'Create', $this->isDryRun() ? 'Would Update' : 'Update'],
            collect($this->summary)->map(fn (array $counts, string $type) => [
                $type,
                $counts['create'],
                $counts['update'],
            ])->values()->all()
        );

        $this->newLine();
        $this->info('Lead Type Mapping Summary');
        $this->table(
            ['Recruiting Status', 'Mapped Count'],
            collect($this->leadTypeSummary)->map(fn (int $count, string $status) => [
                $status,
                $count,
            ])->values()->all()
        );

        $this->renderFallbacks();

        return self::SUCCESS;
    }

    protected function migrateOrganizations(array $fieldMap): void
    {
        $existingChurches = Church::pluck('id', 'pipedrive_id');
        $start = 0;
        $limit = 500;
        $page = 1;

        do {
            $response = $this->request('organizations', [
                'start' => $start,
                'limit' => $limit,
            ]);

            $records = collect($response['data'] ?? []);

            if ($records->isEmpty()) {
                break;
            }

            $timestamp = now();

            $payload = $records->map(function (array $organization) use ($fieldMap, $timestamp, $existingChurches) {
                $exists = $existingChurches->has($organization['id']);
                $this->bumpSummary('Churches', $exists ? 'update' : 'create');

                return [
                    'name' => $this->stringValue($organization['name'] ?? null) ?? 'Unnamed Organization',
                    'pastor' => $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['Pastor'])),
                    'denomination' => $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['Denomination'])),
                    'city' => $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['City'])) ?? $this->stringValue($organization['address_locality'] ?? null),
                    'state' => $this->truncate($this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['State'])) ?? $this->stringValue($organization['address_admin_area_level_1'] ?? null), 2),
                    'phone' => $this->extractContactValue($organization['phone'] ?? null),
                    'email' => $this->extractContactValue($organization['email'] ?? null),
                    'website' => $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['Website'])) ?? $this->stringValue($organization['website'] ?? null),
                    'nationality' => $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['Nationality'])),
                    'christian_school' => $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['Christian School'])),
                    'po_box' => $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['PO Box', 'P.O. Box'])),
                    'pipedrive_id' => $organization['id'],
                    'notes' => $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['Notes'])),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            })->all();

            if (! $this->isDryRun()) {
                Church::upsert($payload, ['pipedrive_id'], ['name', 'pastor', 'denomination', 'city', 'state', 'phone', 'email', 'website', 'nationality', 'christian_school', 'po_box', 'notes', 'updated_at']);
            }

            $this->line("Organizations page {$page}: ".count($payload).' mapped');

            $pagination = data_get($response, 'additional_data.pagination', []);
            $start = $pagination['next_start'] ?? null;
            $page++;
        } while (($pagination['more_items_in_collection'] ?? false) && $start !== null);
    }

    protected function migratePeople(array $fieldMap): array
    {
        $existingPeople = Person::with('personRoles')->whereNotNull('pipedrive_id')->get()->keyBy('pipedrive_id');
        $existingChurches = Church::pluck('id', 'pipedrive_id');
        $start = 0;
        $limit = 500;
        $page = 1;
        $pendingSpouses = [];
        $importedPeople = [];

        do {
            $response = $this->request('persons', [
                'start' => $start,
                'limit' => $limit,
            ]);

            $records = collect($response['data'] ?? []);

            if ($records->isEmpty()) {
                break;
            }

            $timestamp = now();
            $payload = [];
            $rolesToSync = [];

            foreach ($records as $person) {
                $rawTitle = $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Title']));
                $studentStatus = $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['PBC Student Status']));
                $leadType = $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['PBC: Lead Type', 'Lead Type']));
                $classification = $this->classifyPerson($rawTitle, $studentStatus);
                $recruitingStatus = $this->mapLeadTypeToRecruitingStatus($leadType);
                $nameParts = $this->splitName($person);
                $spouseRaw = $this->resolveFieldValue($person, $fieldMap, ['Spouse', 'Spouse Name']);
                $spouseName = $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Spouse Name'])) ?? $this->stringValue($spouseRaw);
                $existing = $existingPeople->get($person['id']);

                $this->bumpSummary('People', $existing ? 'update' : 'create');

                $payload[] = $this->preparePersonPayload([
                    'first_name' => $nameParts['first_name'],
                    'last_name' => $nameParts['last_name'],
                    'email' => $this->extractContactValue($person['email'] ?? null),
                    'phone' => $this->extractContactValue($person['phone'] ?? null),
                    'church_id' => $existingChurches[$this->linkedEntityId($person['org_id'] ?? null)] ?? null,
                    'title' => $rawTitle,
                    'gender' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Gender'])),
                    'birthday' => $this->dateValue($this->resolveFieldValue($person, $fieldMap, ['Birthday'])),
                    'personal_address' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Personal Address', 'Address'])),
                    'maiden_name' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Maiden Name'])),
                    'spouse_name' => $spouseName,
                    'spouse_id' => null,
                    'hs_grad_year' => $this->yearValue($this->resolveFieldValue($person, $fieldMap, ['HS Grad Year', 'High School Grad Year'])),
                    'pbc_grad_year' => $this->yearValue($this->resolveFieldValue($person, $fieldMap, ['PBC Grad Year'])),
                    'location' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Location'])) ?? $this->stringValue($person['address'] ?? null),
                    'relationship_status' => $classification['relationship_status'],
                    'completion_status' => $classification['completion_status'],
                    'lead_type' => $leadType,
                    'mailing_list' => $this->booleanValue($this->resolveFieldValue($person, $fieldMap, ['Mailing List'])),
                    'unsubscribe' => $this->jsonValue($this->resolveFieldValue($person, $fieldMap, ['Unsubscribe'])),
                    'supporter' => $this->jsonValue($this->resolveFieldValue($person, $fieldMap, ['Supporter'])),
                    'bio' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Bio'])),
                    'potential_camps' => $this->jsonValue($this->resolveFieldValue($person, $fieldMap, ['Potential Camps'])),
                    'lead_source' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Lead Source'])),
                    'pipedrive_id' => $person['id'],
                    'nationality' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Nationality'])),
                    'notes' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Notes'])),
                    'recruiting_status' => $recruitingStatus,
                    'campus_visit' => $existing?->campus_visit ?? false,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

                $existingRoles = $existing ? $existing->personRoles->pluck('role')->sort()->values()->all() : [];
                $newRoles = collect($classification['roles'])->sort()->values()->all();

                if ($existingRoles !== $newRoles) {
                    $this->bumpSummary('People Roles', $existing ? 'update' : 'create', count($newRoles));
                }

                $rolesToSync[$person['id']] = $classification['roles'];
                $importedPeople[$person['id']] = [
                    'full_name' => trim($nameParts['first_name'].' '.$nameParts['last_name']),
                    'roles' => $classification['roles'],
                ];
                $pendingSpouses[] = [
                    'person_pipedrive_id' => $person['id'],
                    'spouse_name' => $spouseName,
                    'spouse_raw' => $spouseRaw,
                ];
            }

            if (! $this->isDryRun()) {
                Person::upsert($payload, ['pipedrive_id'], ['first_name', 'last_name', 'email', 'phone', 'church_id', 'title', 'gender', 'birthday', 'personal_address', 'maiden_name', 'spouse_name', 'spouse_id', 'hs_grad_year', 'pbc_grad_year', 'location', 'relationship_status', 'completion_status', 'lead_type', 'mailing_list', 'unsubscribe', 'supporter', 'bio', 'potential_camps', 'lead_source', 'nationality', 'notes', 'recruiting_status', 'campus_visit', 'updated_at']);

                $peopleByPipedrive = Person::whereIn('pipedrive_id', array_keys($rolesToSync))->get()->keyBy('pipedrive_id');

                foreach ($rolesToSync as $pipedriveId => $roles) {
                    $personModel = $peopleByPipedrive->get($pipedriveId);

                    if ($personModel) {
                        $personModel->syncRoles($roles);
                    }
                }
            }

            $this->line("People page {$page}: ".count($payload).' mapped');

            $pagination = data_get($response, 'additional_data.pagination', []);
            $start = $pagination['next_start'] ?? null;
            $page++;
        } while (($pagination['more_items_in_collection'] ?? false) && $start !== null);

        return [
            'pending_spouses' => $pendingSpouses,
            'imported_people' => $importedPeople,
        ];
    }

    protected function resolveSpouses(array $pendingSpouses, array $importedPeople): void
    {
        $peopleByPipedrive = Person::whereNotNull('pipedrive_id')->pluck('id', 'pipedrive_id');
        $peopleByName = Person::all()->mapWithKeys(fn (Person $person) => [$person->full_name => $person->id])->all();

        foreach ($importedPeople as $pipedriveId => $person) {
            $peopleByName[$person['full_name']] = $peopleByName[$person['full_name']] ?? null;
            $peopleByPipedrive[$pipedriveId] = $peopleByPipedrive[$pipedriveId] ?? null;
        }

        foreach ($pendingSpouses as $pendingSpouse) {
            $personId = $peopleByPipedrive[$pendingSpouse['person_pipedrive_id']] ?? -1;
            $currentSpouseId = $personId && $personId !== -1 ? Person::query()->whereKey($personId)->value('spouse_id') : null;
            $spouseId = null;
            $rawValue = $pendingSpouse['spouse_raw'];

            if (is_array($rawValue) && isset($rawValue['value'])) {
                $rawValue = $rawValue['value'];
            }

            if (is_numeric($rawValue)) {
                $spouseId = $peopleByPipedrive[(int) $rawValue] ?? -1;
            }

            if (($spouseId === null || $spouseId === -1) && $pendingSpouse['spouse_name']) {
                $spouseId = $peopleByName[$pendingSpouse['spouse_name']] ?? -1;
            }

            if (! $spouseId || $spouseId === -1 || $spouseId === $personId || $currentSpouseId === $spouseId) {
                continue;
            }

            $this->bumpSummary('Spouse Links', $currentSpouseId ? 'update' : 'create');

            if (! $this->isDryRun() && $personId !== -1) {
                Person::whereKey($personId)->update(['spouse_id' => $spouseId]);
            }
        }
    }

    protected function classifyPerson(?string $rawTitle, ?string $studentStatus): array
    {
        $titleParts = collect(preg_split('/\s*(?:,|\/|&|\band\b)\s*/i', $rawTitle ?: ''))
            ->filter()
            ->values();

        if ($titleParts->isEmpty() && $studentStatus) {
            $titleParts = collect(['Member']);
        }

        $roles = [];
        $relationshipStatus = 'never_attended';
        $completionStatus = null;

        foreach ($titleParts as $titlePart) {
            $mapped = $this->mapTitle($titlePart, $studentStatus);

            if (! $mapped) {
                $this->recordFallback('titles', $titlePart);
                continue;
            }

            $roles = array_merge($roles, $mapped['roles']);

            if ($mapped['relationship_status'] !== 'never_attended' || $roles === $mapped['roles']) {
                $relationshipStatus = $mapped['relationship_status'];
                $completionStatus = $mapped['completion_status'];
            }
        }

        if ($roles === []) {
            $roles = $studentStatus ? ['Prospect'] : ['Key Contact'];
            $relationshipStatus = $studentStatus ? 'prospect' : 'never_attended';
        }

        return [
            'roles' => array_values(array_unique(array_intersect($roles, Person::ROLES))),
            'relationship_status' => $relationshipStatus,
            'completion_status' => $completionStatus,
        ];
    }

    protected function mapTitle(string $title, ?string $studentStatus): ?array
    {
        return match ($this->normalize($title)) {
            'pastor', 'pastoremeritus', 'spanishpastor' => ['roles' => ['Pastor'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'associatepastor', 'youthdirector' => ['roles' => ['Associate Pastor'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'evangelist' => ['roles' => ['Evangelist'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'missionary' => ['roles' => ['Missionary'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'pastorswife', 'associatepastorswife', 'missionaryswife', 'evangelistswife', 'youthdirectorswife' => ['roles' => ['Spouse'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'director', 'president', 'presidentemeritus', 'principal', 'owner' => ['roles' => ['Leadership'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'secretary', 'staff', 'teacher' => ['roles' => ['Staff'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'circuitjudge' => ['roles' => ['Key Contact'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'member' => $this->mapStudentStatus($studentStatus),
            default => null,
        };
    }

    protected function mapStudentStatus(?string $studentStatus): array
    {
        $normalizedStatus = $this->normalize((string) $studentStatus);

        return match ($normalizedStatus) {
            'active' => ['roles' => ['Student'], 'relationship_status' => 'current_student', 'completion_status' => null],
            'graduated' => ['roles' => ['Alumni'], 'relationship_status' => 'alumni', 'completion_status' => 'graduated'],
            'walked' => ['roles' => ['Former Student'], 'relationship_status' => 'former_student', 'completion_status' => 'walked'],
            'dropout' => ['roles' => ['Former Student'], 'relationship_status' => 'former_student', 'completion_status' => 'withdrew'],
            default => $this->recordStudentStatusFallback($studentStatus),
        };
    }

    protected function recordStudentStatusFallback(?string $studentStatus): array
    {
        $this->recordFallback('student_statuses', $studentStatus ?: '[blank]');

        return ['roles' => ['Prospect'], 'relationship_status' => 'prospect', 'completion_status' => null];
    }

    protected function mapLeadTypeToRecruitingStatus(?string $leadType): ?string
    {
        if ($leadType === null || $leadType === '') {
            return null;
        }

        if (trim($leadType) === '?') {
            $this->leadTypeSummary['awareness']++;

            return 'awareness';
        }

        $normalizedLeadType = $this->normalize($leadType);

        $mappedStatus = match ($normalizedLeadType) {
            'acoldlead', 'a', 'ffuturelead', 'futurelead', 'f' => 'awareness',
            'uinterestednoconnection', 'u', 'winterestedconnected', 'w' => 'engaged',
            'ycommittedtoapply', 'y', 'yspcommittedspring', 'ysp' => 'committed',
            'rapplicationreceived', 'r', 'rspapplicationreceivedspring', 'rsp' => 'applied',
            'xaccepted', 'x', 'xspacceptedspring', 'xsp' => 'accepted',
            'rtreturningstudent', 'rt', 'rtspreturningspring', 'rtsp' => 'enrolled',
            'ddeadlead', 'd' => 'not_interested',
            default => null,
        };

        if ($mappedStatus === null) {
            $this->recordFallback('lead_types', $leadType);

            return null;
        }

        $this->leadTypeSummary[$mappedStatus]++;

        return $mappedStatus;
    }

    protected function preparePersonPayload(array $payload): array
    {
        foreach (['unsubscribe', 'supporter', 'potential_camps'] as $jsonField) {
            if (is_array($payload[$jsonField] ?? null)) {
                $payload[$jsonField] = json_encode($payload[$jsonField], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        return $payload;
    }

    protected function fetchFieldMap(string $endpoint): array
    {
        $fields = $this->fetchAll($endpoint, [], 500, $endpoint);

        return collect($fields)->mapWithKeys(function (array $field) {
            $fieldKey = $field['key'] ?? null;

            if (! $fieldKey) {
                return [];
            }

            return [
                $this->normalize((string) ($field['name'] ?? '')) => [
                    'key' => $fieldKey,
                    'options' => collect($field['options'] ?? [])->mapWithKeys(function (array $option) {
                        $id = $option['id'] ?? null;
                        $label = $option['label'] ?? $option['name'] ?? null;

                        return $id !== null && $label !== null
                            ? [(string) $id => (string) $label]
                            : [];
                    })->all(),
                ],
            ];
        })->all();
    }

    protected function fetchAll(string $endpoint, array $params = [], int $limit = 500, string $label = 'records'): array
    {
        $start = 0;
        $all = [];

        do {
            $response = $this->request($endpoint, array_merge($params, ['start' => $start, 'limit' => $limit]));
            $rows = $response['data'] ?? [];

            if (is_array($rows)) {
                $all = array_merge($all, $rows);
            }

            $pagination = data_get($response, 'additional_data.pagination', []);
            $start = $pagination['next_start'] ?? null;
        } while (($pagination['more_items_in_collection'] ?? false) && $start !== null);

        $this->line(ucfirst($label).': '.count($all).' loaded');

        return $all;
    }

    protected function request(string $endpoint, array $params = []): array
    {
        $this->throttle();

        $response = Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->timeout(60)
            ->get($endpoint, array_merge($params, [
                'api_token' => $this->option('api-key'),
            ]));

        $this->requestsInWindow++;

        if ($response->status() === 429) {
            $retryAfter = max(1, (int) $response->header('Retry-After', 10));
            usleep($retryAfter * 1000000);

            return $this->request($endpoint, $params);
        }

        $response->throw();

        return $response->json();
    }

    protected function throttle(): void
    {
        $elapsed = microtime(true) - $this->windowStartedAt;

        if ($elapsed >= 10) {
            $this->windowStartedAt = microtime(true);
            $this->requestsInWindow = 0;

            return;
        }

        if ($this->requestsInWindow < 100) {
            return;
        }

        usleep((int) max(0, (10 - $elapsed) * 1000000));
        $this->windowStartedAt = microtime(true);
        $this->requestsInWindow = 0;
    }

    protected function resolveFieldValue(array $entity, array $fieldMap, array $aliases): mixed
    {
        foreach ($aliases as $alias) {
            if (array_key_exists($alias, $entity)) {
                return $entity[$alias];
            }

            $fieldDefinition = $fieldMap[$this->normalize($alias)] ?? null;
            $fieldKey = $fieldDefinition['key'] ?? null;

            if ($fieldKey && array_key_exists($fieldKey, $entity)) {
                return $this->resolveOptionValue($entity[$fieldKey], $fieldDefinition['options'] ?? []);
            }
        }

        return null;
    }

    protected function resolveOptionValue(mixed $value, array $options): mixed
    {
        if ($value === null || $options === []) {
            return $value;
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map(fn (mixed $item) => $this->resolveOptionValue($item, $options), $value);
            }

            if (isset($value['value'])) {
                $value['value'] = $this->resolveOptionValue($value['value'], $options);

                return $value;
            }

            return $value;
        }

        if (is_bool($value)) {
            return $value;
        }

        $stringValue = trim((string) $value);

        return $options[$stringValue] ?? $value;
    }

    protected function splitName(array $person): array
    {
        $firstName = $this->stringValue($person['first_name'] ?? null);
        $lastName = $this->stringValue($person['last_name'] ?? null);

        if ($firstName || $lastName) {
            return [
                'first_name' => $firstName ?: 'Unknown',
                'last_name' => $lastName ?: 'Unknown',
            ];
        }

        $fullName = trim((string) ($person['name'] ?? 'Unknown'));
        $parts = preg_split('/\s+/', $fullName) ?: ['Unknown'];

        return [
            'first_name' => array_shift($parts) ?: 'Unknown',
            'last_name' => $parts !== [] ? implode(' ', $parts) : 'Unknown',
        ];
    }

    protected function linkedEntityId(mixed $value): ?int
    {
        if (is_array($value)) {
            $value = $value['value'] ?? $value['id'] ?? null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    protected function extractContactValue(mixed $value): ?string
    {
        if (is_array($value)) {
            $first = $value[0] ?? $value['value'] ?? null;

            if (is_array($first)) {
                $first = $first['value'] ?? null;
            }

            return $this->stringValue($first);
        }

        return $this->stringValue($value);
    }

    protected function jsonValue(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_array($value)) {
            return array_values(array_filter($value, fn (mixed $item) => $item !== null && $item !== ''));
        }

        if (is_bool($value) || is_numeric($value)) {
            return ['value' => $value];
        }

        $decoded = json_decode((string) $value, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        return array_values(array_filter(array_map('trim', preg_split('/[,\n]/', (string) $value) ?: [])));
    }

    protected function booleanValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array($this->normalize((string) $value), ['1', 'yes', 'true', 'y'], true);
    }

    protected function dateValue(mixed $value): ?string
    {
        $value = $this->stringValue($value);

        if ($value === null) {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp !== false ? date('Y-m-d', $timestamp) : null;
    }

    protected function yearValue(mixed $value): ?int
    {
        $value = $this->stringValue($value);

        return $value !== null && is_numeric($value) ? (int) $value : null;
    }

    protected function stringValue(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['label'] ?? $value['name'] ?? $value['value'] ?? null;
        }

        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    protected function truncate(?string $value, int $length): ?string
    {
        return $value ? Str::limit(strtoupper($value), $length, '') : null;
    }

    protected function normalize(string $value): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower($value)) ?: '';
    }

    protected function bumpSummary(string $type, string $column, int $amount = 1): void
    {
        $this->summary[$type][$column] += $amount;
    }

    protected function recordFallback(string $bucket, string $value): void
    {
        $key = $value === '' ? '[blank]' : $value;
        $this->fallbacks[$bucket][$key] = ($this->fallbacks[$bucket][$key] ?? 0) + 1;
    }

    protected function renderFallbacks(): void
    {
        foreach ([
            'titles' => 'Fallback Titles',
            'student_statuses' => 'Fallback Student Statuses',
            'lead_types' => 'Fallback Lead Types',
        ] as $bucket => $label) {
            if ($this->fallbacks[$bucket] === []) {
                continue;
            }

            $this->newLine();
            $this->warn($label);
            $this->table(
                ['Value', 'Count'],
                collect($this->fallbacks[$bucket])
                    ->sortKeys()
                    ->map(fn (int $count, string $value) => [$value, $count])
                    ->values()
                    ->all()
            );
        }
    }

    protected function isDryRun(): bool
    {
        return (bool) $this->option('dry-run');
    }
}
