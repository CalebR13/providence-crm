<?php

namespace App\Console\Commands;

use App\Models\Church;
use App\Models\ExternalReference;
use App\Models\ImportRun;
use App\Models\Person;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PipedriveMigrateCommand extends Command
{
    protected $signature = 'pipedrive:migrate {--api-key=} {--dry-run} {--archive=} {--import-run-id=}';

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
        'Aware' => 0,
        'Engaged' => 0,
        'Committed' => 0,
        'Not Interested' => 0,
        'Declined' => 0,
    ];

    protected array $fallbacks = [
        'titles' => [],
        'student_statuses' => [],
        'lead_types' => [],
    ];

    protected ?ImportRun $importRun = null;

    protected array $archiveRecords = [];

    public function handle(): int
    {
        $apiKey = (string) $this->option('api-key');
        $archivePath = $this->archivePath();

        $this->importRun = $this->option('import-run-id')
            ? ImportRun::find((int) $this->option('import-run-id'))
            : null;

        try {
            $this->abortIfCanceled();

            if ($archivePath === null && $apiKey === '') {
                $this->error('The --api-key option is required.');

                return self::FAILURE;
            }

            if ($archivePath !== null) {
                $this->loadArchive($archivePath);
            }

            $this->windowStartedAt = microtime(true);
            $this->reportProgress('starting', 0, null, 'Starting Pipedrive '.($this->isDryRun() ? 'dry run' : 'import').'.');

            if ($this->isDryRun()) {
                $this->warnAndReport('Dry run mode enabled. No database changes will be written.');
            }

            $this->infoAndReport('Loading Pipedrive field definitions from '.($archivePath ? 'archive' : 'API').'...');
            $this->reportProgress('metadata', 0, 2, 'Loading Pipedrive field definitions.');

            $organizationFields = $this->fetchFieldMap('organizationFields');
            $this->reportProgress('metadata', 1, 2, 'Loaded organization field definitions.');
            $personFields = $this->fetchFieldMap('personFields');
            $this->reportProgress('metadata', 2, 2, 'Loaded person field definitions.');

            $this->migrateOrganizations($organizationFields);
            $importedPeople = $this->migratePeople($personFields);
            $this->resolveSpouses($importedPeople['pending_spouses'], $importedPeople['imported_people']);

            $this->abortIfCanceled();

            $this->newLine();
            $this->infoAndReport($this->isDryRun() ? 'Dry-run summary' : 'Migration summary');
            $this->table(
                ['Type', $this->isDryRun() ? 'Would Create' : 'Create', $this->isDryRun() ? 'Would Update' : 'Update'],
                collect($this->summary)->map(fn (array $counts, string $type) => [
                    $type,
                    $counts['create'],
                    $counts['update'],
                ])->values()->all()
            );

            $this->newLine();
            $this->infoAndReport('Lead Type Mapping Summary');
            $this->table(
                ['Recruiting Status', 'Mapped Count'],
                collect($this->leadTypeSummary)->map(fn (int $count, string $status) => [
                    $status,
                    $count,
                ])->values()->all()
            );

            $this->renderFallbacks();

            $this->updateImportRunSummary();

            return self::SUCCESS;
        } catch (PipedriveImportCanceled) {
            $this->warnAndReport('Pipedrive '.($this->isDryRun() ? 'dry run' : 'import').' canceled.');

            return self::FAILURE;
        }
    }

    protected function migrateOrganizations(array $fieldMap): void
    {
        $start = 0;
        $limit = 500;
        $page = 1;
        $processed = 0;
        $total = $this->archiveEndpointTotal('organizations');

        $this->reportProgress('organizations', 0, $total, 'Loading organizations from Pipedrive.');

        do {
            $this->abortIfCanceled();

            $response = $this->request('organizations', [
                'start' => $start,
                'limit' => $limit,
            ]);
            $total ??= $this->paginationTotal($response);

            $records = collect($response['data'] ?? []);

            if ($records->isEmpty()) {
                $this->reportProgress('organizations', $processed, $total, 'No more organizations to import.');
                break;
            }

            $payload = [];

            foreach ($records as $organization) {
                $this->abortIfCanceled();

                $pipedriveId = (int) $organization['id'];
                $parsedName = $this->parseChurchName($this->stringValue($organization['name'] ?? null) ?? 'Unnamed Organization');
                $addressCity = $parsedName['city']
                    ?? $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['City']))
                    ?? $this->stringValue($organization['address_locality'] ?? null);
                $addressState = $parsedName['state']
                    ?? $this->truncate($this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['State'])) ?? $this->stringValue($organization['address_admin_area_level_1'] ?? null), 2);
                $existing = Church::query()
                    ->whereHas('externalReferences', fn ($query) => $query
                        ->where('source', 'pipedrive')
                        ->where('external_id', (string) $pipedriveId))
                    ->first()
                    ?? Church::query()->where('pipedrive_id', $pipedriveId)->first()
                    ?? $this->findChurchBySignature($parsedName['name'], $addressCity, $addressState);

                $this->bumpSummary('Churches', $existing ? 'update' : 'create');

                $attributes = [
                    'name' => $parsedName['name'],
                    'pastor' => $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['Pastor'])),
                    'address_city' => $addressCity,
                    'address_state' => $addressState,
                    'address_street' => $this->stringValue($organization['address_street_number'] ?? null),
                    'address_zip' => $this->stringValue($organization['address_postal_code'] ?? null),
                    'phone' => PhoneNumber::normalizeForStorage($this->extractContactValue($organization['phone'] ?? null)),
                    'email' => $this->extractContactValue($organization['email'] ?? null),
                    'website' => $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['Website'])) ?? $this->stringValue($organization['website'] ?? null),
                    'has_christian_school' => $this->booleanValue($this->resolveFieldValue($organization, $fieldMap, ['Christian School'])),
                    'pipedrive_id' => $pipedriveId,
                ];

                $payload[] = $attributes;

                if (! $this->isDryRun()) {
                    if ($existing) {
                        $existing->update($attributes);
                        $churchModel = $existing->refresh();
                    } else {
                        $churchModel = Church::create($attributes);
                    }

                    $churchModel->externalReferences()->updateOrCreate([
                        'source' => 'pipedrive',
                        'external_id' => (string) $pipedriveId,
                    ]);
                }
            }

            $this->lineAndReport("Organizations page {$page}: ".count($payload).' mapped');
            $processed += count($payload);
            $this->reportProgress('organizations', $processed, $total, $this->progressMessage('organizations', $processed, $total));

            $pagination = data_get($response, 'additional_data.pagination', []);
            $start = $pagination['next_start'] ?? null;
            $page++;
        } while (($pagination['more_items_in_collection'] ?? false) && $start !== null);
    }

    protected function migratePeople(array $fieldMap): array
    {
        $existingPeople = $this->existingPeopleByPipedriveId();
        $existingChurches = $this->existingChurchIdsByPipedriveId();
        $start = 0;
        $limit = 500;
        $page = 1;
        $processed = 0;
        $total = $this->archiveEndpointTotal('persons');
        $pendingSpouses = [];
        $importedPeople = [];

        $this->reportProgress('people', 0, $total, 'Loading people from Pipedrive.');

        do {
            $this->abortIfCanceled();

            $response = $this->request('persons', [
                'start' => $start,
                'limit' => $limit,
            ]);
            $total ??= $this->paginationTotal($response);

            $records = collect($response['data'] ?? []);

            if ($records->isEmpty()) {
                $this->reportProgress('people', $processed, $total, 'No more people to import.');
                break;
            }

            $timestamp = now();
            $payload = [];
            $rolesToSync = [];

            foreach ($records as $person) {
                $this->abortIfCanceled();

                $rawTitle = $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Title']));
                $studentStatus = $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['PBC Student Status']));
                $leadType = $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['PBC: Lead Type', 'Lead Type']));
                $classification = $this->classifyPerson($rawTitle, $studentStatus);
                $interestLevel = $this->mapLeadTypeToInterestLevel($leadType);
                if ($interestLevel && $classification['relationship_status'] === 'never_attended') {
                    $classification['relationship_status'] = 'prospect';
                    $classification['roles'] = $classification['roles'] === ['Member']
                        ? ['Prospect']
                        : array_values(array_unique(array_merge($classification['roles'], ['Prospect'])));
                }
                $nameParts = $this->splitName($person);
                $spouseRaw = $this->resolveFieldValue($person, $fieldMap, ['Spouse', 'Spouse Name']);
                $spouseName = $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Spouse Name']))
                    ?? ($this->linkedEntityId($spouseRaw) ? null : $this->stringValue($spouseRaw));
                $existing = $existingPeople->get($person['id']);
                $churchId = $existingChurches[$this->linkedEntityId($person['org_id'] ?? null)] ?? null;
                $hasDomainProfile = $classification['relationship_status'] !== 'never_attended';
                $isRecruitingProfile = in_array($classification['relationship_status'], ['prospect', 'applicant', 'did_not_attend'], true);

                $this->bumpSummary('People', $existing ? 'update' : 'create');

                if (! $this->isDryRun() && $existing && ! $existing->pipedrive_id) {
                    $existing->forceFill(['pipedrive_id' => $person['id']])->save();
                }

                $payload[] = $this->preparePersonPayload([
                    'first_name' => $nameParts['first_name'],
                    'last_name' => $nameParts['last_name'],
                    'email' => $this->extractContactValue($person['email'] ?? null),
                    'phone' => $this->extractContactValue($person['phone'] ?? null),
                    'home_church_id' => $churchId,
                    'recruited_church_id' => $isRecruitingProfile ? $churchId : null,
                    'gender' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Gender'])),
                    'birthday' => $this->dateValue($this->resolveFieldValue($person, $fieldMap, ['Birthday'])),
                    'maiden_name' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Maiden Name'])),
                    'spouse_name_unlisted' => $spouseName,
                    'spouse_id' => null,
                    'hs_grad_year' => $this->yearValue($this->resolveFieldValue($person, $fieldMap, ['HS Grad Year', 'High School Grad Year'])),
                    'pbc_grad_year' => $this->yearValue($this->resolveFieldValue($person, $fieldMap, ['PBC Grad Year'])),
                    'has_providence_profile' => $hasDomainProfile,
                    'relationship_status' => $classification['relationship_status'],
                    'completion_status' => $classification['completion_status'],
                    'ministry_role' => $this->ministryRoleFromRoles($classification['roles']),
                    'mailing_list' => $this->booleanValue($this->resolveFieldValue($person, $fieldMap, ['Mailing List'])),
                    'unsubscribe' => $this->jsonValue($this->resolveFieldValue($person, $fieldMap, ['Unsubscribe'])),
                    'pipedrive_id' => $person['id'],
                    'nationality' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Nationality'])),
                    'notes' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Notes'])),
                    'interest_level' => $interestLevel,
                    'last_activity_date' => $interestLevel ? now()->toDateString() : null,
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
                    'spouse_name_unlisted' => $spouseName,
                    'spouse_raw' => $spouseRaw,
                ];
            }

            if (! $this->isDryRun()) {
                Person::upsert($payload, ['pipedrive_id'], ['first_name', 'last_name', 'email', 'phone', 'home_church_id', 'recruited_church_id', 'gender', 'birthday', 'maiden_name', 'spouse_name_unlisted', 'spouse_id', 'hs_grad_year', 'pbc_grad_year', 'has_providence_profile', 'relationship_status', 'completion_status', 'ministry_role', 'mailing_list', 'unsubscribe', 'nationality', 'notes', 'interest_level', 'last_activity_date', 'updated_at']);

                $peopleByPipedrive = Person::whereIn('pipedrive_id', array_keys($rolesToSync))->get()->keyBy('pipedrive_id');

                foreach ($rolesToSync as $pipedriveId => $roles) {
                    $personModel = $peopleByPipedrive->get($pipedriveId);

                    if ($personModel) {
                        $personModel->syncFoundationFromLegacy();
                        $personModel->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);
                        $personModel->syncRoles($roles);
                    }
                }
            }

            $this->lineAndReport("People page {$page}: ".count($payload).' mapped');
            $processed += count($payload);
            $this->reportProgress('people', $processed, $total, $this->progressMessage('people', $processed, $total));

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
        $peopleByPipedrive = $this->existingPersonIdsByPipedriveId();
        $peopleByName = Person::all()->mapWithKeys(fn (Person $person) => [$person->full_name => $person->id])->all();
        $processed = 0;
        $total = count($pendingSpouses);

        $this->reportProgress('spouses', 0, $total, 'Resolving spouse links.');

        foreach ($importedPeople as $pipedriveId => $person) {
            $peopleByName[$person['full_name']] = $peopleByName[$person['full_name']] ?? null;
            $peopleByPipedrive[$pipedriveId] = $peopleByPipedrive[$pipedriveId] ?? null;
        }

        foreach ($pendingSpouses as $pendingSpouse) {
            $processed++;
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

            if (($spouseId === null || $spouseId === -1) && $pendingSpouse['spouse_name_unlisted']) {
                $spouseId = $peopleByName[$pendingSpouse['spouse_name_unlisted']] ?? -1;
            }

            if (! $spouseId || $spouseId === -1 || $spouseId === $personId || $currentSpouseId === $spouseId) {
                continue;
            }

            $this->bumpSummary('Spouse Links', $currentSpouseId ? 'update' : 'create');

            if (! $this->isDryRun() && $personId !== -1) {
                $person = Person::find($personId);
                $person?->update(['spouse_id' => $spouseId]);
                $person?->syncSpouseRelationshipFromLegacy();
            }

            if ($processed === $total || $processed % 500 === 0) {
                $this->reportProgress('spouses', $processed, $total, $this->progressMessage('spouse links', $processed, $total));
            }
        }

        $this->reportProgress('spouses', $processed, $total, $this->progressMessage('spouse links', $processed, $total));
    }

    protected function existingPeopleByPipedriveId()
    {
        $people = Person::with('personRoles')->whereNotNull('pipedrive_id')->get()->keyBy('pipedrive_id');

        $externalIds = ExternalReference::query()
            ->where('referencable_type', Person::class)
            ->where('source', 'pipedrive')
            ->pluck('referencable_id', 'external_id');

        if ($externalIds->isEmpty()) {
            return $people;
        }

        Person::with('personRoles')
            ->whereKey($externalIds->values())
            ->get()
            ->each(function (Person $person) use ($people, $externalIds) {
                $externalId = $externalIds->search($person->id);

                if ($externalId !== false) {
                    $people[(int) $externalId] = $person;
                }
            });

        return $people;
    }

    protected function existingPersonIdsByPipedriveId()
    {
        return $this->existingPeopleByPipedriveId()->map(fn (Person $person) => $person->id);
    }

    protected function existingChurchIdsByPipedriveId()
    {
        $churches = Church::whereNotNull('pipedrive_id')->pluck('id', 'pipedrive_id');

        ExternalReference::query()
            ->where('referencable_type', Church::class)
            ->where('source', 'pipedrive')
            ->pluck('referencable_id', 'external_id')
            ->each(fn (int $churchId, string $externalId) => $churches[(int) $externalId] = $churchId);

        return $churches;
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
            $roles = $studentStatus ? ['Prospect'] : ['Member'];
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
            'pastor' => ['roles' => ['Pastor'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'pastoremeritus' => ['roles' => ['Pastor Emeritus'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'spanishpastor' => ['roles' => ['Spanish Pastor'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'associatepastor' => ['roles' => ['Associate Pastor'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'youthdirector' => ['roles' => ['Youth Director'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'evangelist' => ['roles' => ['Evangelist'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'missionary' => ['roles' => ['Missionary'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'pastorswife' => ['roles' => ["Pastor's Wife"], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'associatepastorswife' => ['roles' => ["Associate Pastor's Wife"], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'missionaryswife' => ['roles' => ["Missionary's Wife"], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'evangelistswife' => ['roles' => ["Evangelist's Wife"], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'youthdirectorswife' => ['roles' => ["Youth Director's Wife"], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'director' => ['roles' => ['Director'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'president' => ['roles' => ['President'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'presidentemeritus' => ['roles' => ['President Emeritus'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'principal' => ['roles' => ['Principal'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'owner' => ['roles' => ['Owner'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'secretary' => ['roles' => ['Secretary'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'staff' => ['roles' => ['Staff'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'teacher' => ['roles' => ['Teacher'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'circuitjudge' => ['roles' => ['Circuit Judge'], 'relationship_status' => 'never_attended', 'completion_status' => null],
            'student' => ['roles' => ['Student'], 'relationship_status' => 'current_student', 'completion_status' => null],
            'alumni' => ['roles' => ['Alumni'], 'relationship_status' => 'alumni', 'completion_status' => 'graduated'],
            'prospect' => ['roles' => ['Prospect'], 'relationship_status' => 'prospect', 'completion_status' => null],
            'formerstudent' => ['roles' => ['Former Student'], 'relationship_status' => 'former_student', 'completion_status' => 'withdrew'],
            'member' => $this->mapStudentStatus($studentStatus),
            default => null,
        };
    }

    protected function mapStudentStatus(?string $studentStatus): array
    {
        $normalizedStatus = $this->normalize((string) $studentStatus);

        if ($normalizedStatus === '') {
            return ['roles' => ['Member'], 'relationship_status' => 'never_attended', 'completion_status' => null];
        }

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

    protected function mapLeadTypeToInterestLevel(?string $leadType): ?string
    {
        if ($leadType === null || $leadType === '') {
            return null;
        }

        if (trim($leadType) === '?') {
            $this->leadTypeSummary['Aware']++;

            return 'Aware';
        }

        $normalizedLeadType = $this->normalize($leadType);

        $mappedStatus = match ($normalizedLeadType) {
            'acoldlead', 'a', 'ffuturelead', 'futurelead', 'f' => 'Aware',
            'uinterestednoconnection', 'u', 'winterestedconnected', 'w' => 'Engaged',
            'ycommittedtoapply', 'y', 'yspcommittedspring', 'ysp', 'rapplicationreceived', 'r', 'rspapplicationreceivedspring', 'rsp', 'xaccepted', 'x', 'xspacceptedspring', 'xsp', 'rtreturningstudent', 'rt', 'rtspreturningspring', 'rtsp' => 'Committed',
            'ddeadlead', 'd' => 'Not Interested',
            default => null,
        };

        if ($mappedStatus === null) {
            $this->recordFallback('lead_types', $leadType);

            return null;
        }

        $this->leadTypeSummary[$mappedStatus]++;

        return $mappedStatus;
    }

    protected function ministryRoleFromRoles(array $roles): ?string
    {
        $roleMap = array_flip(Person::MINISTRY_ROLE_OPTIONS);

        foreach ($roles as $role) {
            if (isset($roleMap[$role])) {
                return $roleMap[$role];
            }
        }

        return null;
    }

    protected function preparePersonPayload(array $payload): array
    {
        if (array_key_exists('phone', $payload)) {
            $payload['phone'] = PhoneNumber::normalizeForStorage($payload['phone']);
        }

        foreach (['unsubscribe'] as $jsonField) {
            if (is_array($payload[$jsonField] ?? null)) {
                $payload[$jsonField] = json_encode($payload[$jsonField], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        return $payload;
    }

    protected function parseChurchName(string $name): array
    {
        $name = trim($name);

        if (preg_match('/^(.*?)\s*\(([^()]+),\s*([A-Za-z]{2})\)$/', $name, $matches)) {
            return [
                'name' => trim($matches[1]) ?: $name,
                'city' => trim($matches[2]) ?: null,
                'state' => strtoupper($matches[3]),
            ];
        }

        return [
            'name' => $name,
            'city' => null,
            'state' => null,
        ];
    }

    protected function findChurchBySignature(string $name, ?string $city, ?string $state): ?Church
    {
        if (! $city || ! $state) {
            return null;
        }

        return Church::query()
            ->whereNull('pipedrive_id')
            ->get()
            ->first(fn (Church $church) => $this->churchSignature($church->name, $church->address_city, $church->address_state) === $this->churchSignature($name, $city, $state));
    }

    protected function churchSignature(?string $name, ?string $city, ?string $state): string
    {
        return implode('|', [
            $this->normalize((string) $name),
            $this->normalize((string) $city),
            strtoupper((string) $state),
        ]);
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
            $this->abortIfCanceled();

            $response = $this->request($endpoint, array_merge($params, ['start' => $start, 'limit' => $limit]));
            $rows = $response['data'] ?? [];

            if (is_array($rows)) {
                $all = array_merge($all, $rows);
            }

            $pagination = data_get($response, 'additional_data.pagination', []);
            $start = $pagination['next_start'] ?? null;
        } while (($pagination['more_items_in_collection'] ?? false) && $start !== null);

        $this->lineAndReport(ucfirst($label).': '.count($all).' loaded');

        return $all;
    }

    protected function request(string $endpoint, array $params = []): array
    {
        $this->abortIfCanceled();

        if ($this->archiveRecords !== []) {
            return $this->archiveResponse($endpoint, $params);
        }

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
            $this->warnAndReport($label);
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

    protected function archivePath(): ?string
    {
        $archive = trim((string) $this->option('archive'));

        if ($archive === '') {
            return null;
        }

        return str_starts_with($archive, '/') ? $archive : base_path($archive);
    }

    protected function loadArchive(string $archivePath): void
    {
        if (! is_dir($archivePath)) {
            throw new \InvalidArgumentException('Archive directory not found: '.$archivePath);
        }

        $this->archiveRecords = [
            'organizationFields' => $this->readArchiveJsonLines($archivePath.'/metadata/organizationFields.jsonl'),
            'personFields' => $this->readArchiveJsonLines($archivePath.'/metadata/personFields.jsonl'),
            'organizations' => $this->readArchiveJsonLines($archivePath.'/records/organizations.jsonl'),
            'persons' => $this->readArchiveJsonLines($archivePath.'/records/persons.jsonl'),
        ];

        $this->lineAndReport('Archive loaded: '.count($this->archiveRecords['organizations']).' organizations, '.count($this->archiveRecords['persons']).' people.');
    }

    protected function archiveResponse(string $endpoint, array $params): array
    {
        $rows = $this->archiveRecords[$endpoint] ?? [];
        $start = (int) ($params['start'] ?? 0);
        $limit = (int) ($params['limit'] ?? 500);
        $pageRows = array_slice($rows, $start, $limit);
        $nextStart = $start + $limit;

        return [
            'data' => $pageRows,
            'additional_data' => [
                'pagination' => [
                    'more_items_in_collection' => $nextStart < count($rows),
                    'next_start' => $nextStart < count($rows) ? $nextStart : null,
                ],
            ],
        ];
    }

    protected function readArchiveJsonLines(string $path): array
    {
        if (! is_file($path)) {
            throw new \InvalidArgumentException('Archive file not found: '.$path);
        }

        $rows = [];
        $handle = fopen($path, 'rb');

        if (! $handle) {
            throw new \RuntimeException('Unable to open archive file: '.$path);
        }

        while (($line = fgets($handle)) !== false) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $decoded = json_decode($line, true);

            if (is_array($decoded)) {
                $rows[] = $decoded;
            }
        }

        fclose($handle);

        return $rows;
    }

    protected function infoAndReport(string $message): void
    {
        $this->info($message);
        $this->importRun?->appendOutput($message);
    }

    protected function lineAndReport(string $message): void
    {
        $this->line($message);
        $this->importRun?->appendOutput($message);
    }

    protected function warnAndReport(string $message): void
    {
        $this->warn($message);
        $this->importRun?->appendOutput($message);
    }

    protected function updateImportRunSummary(): void
    {
        $this->importRun?->forceFill([
            'summary' => [
                'records' => $this->summary,
                'lead_types' => $this->leadTypeSummary,
                'fallbacks' => $this->fallbacks,
            ],
        ])->save();

        $this->reportProgress('complete', 1, 1, 'Pipedrive '.($this->isDryRun() ? 'dry run' : 'import').' complete.');
    }

    protected function reportProgress(string $step, int $current, ?int $total, string $message): void
    {
        if (! $this->importRun) {
            return;
        }

        $this->abortIfCanceled();

        $this->importRun->updateProgress($step, $current, $total, $message);
        $this->importRun->appendOutput($message);
    }

    protected function abortIfCanceled(): void
    {
        if ($this->importRun?->refresh()->status === 'canceled') {
            throw new PipedriveImportCanceled;
        }
    }

    protected function archiveEndpointTotal(string $endpoint): ?int
    {
        return $this->archiveRecords !== [] && isset($this->archiveRecords[$endpoint])
            ? count($this->archiveRecords[$endpoint])
            : null;
    }

    protected function paginationTotal(array $response): ?int
    {
        $total = data_get($response, 'additional_data.pagination.total');

        return is_numeric($total) ? (int) $total : null;
    }

    protected function progressMessage(string $label, int $current, ?int $total): string
    {
        if ($total !== null) {
            return 'Processed '.number_format($current).' of '.number_format($total).' '.$label.'.';
        }

        return 'Processed '.number_format($current).' '.$label.'.';
    }
}

class PipedriveImportCanceled extends \RuntimeException {}
