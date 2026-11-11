<?php

namespace App\Console\Commands;

use App\Exceptions\SeniorPastorAssignmentException;
use App\Models\Activity;
use App\Models\Church;
use App\Models\ExternalReference;
use App\Models\ImportRun;
use App\Models\Note;
use App\Models\Person;
use App\Models\Tag;
use App\Services\PersonActivityProjection;
use App\Services\SeniorPastorAssignmentService;
use App\Services\SeniorPastorMatcher;
use App\Support\LocalDateTime;
use App\Support\PersonPhone;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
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
        'Recruiting Profiles' => ['create' => 0, 'update' => 0],
        'Academic Profiles' => ['create' => 0, 'update' => 0],
        'Ministry Profiles' => ['create' => 0, 'update' => 0],
        'Senior Pastor Links' => ['create' => 0, 'update' => 0],
        'People Roles' => ['create' => 0, 'update' => 0],
        'Spouse Links' => ['create' => 0, 'update' => 0],
        'Tags' => ['create' => 0, 'update' => 0],
        'Activities' => ['create' => 0, 'update' => 0],
        'Notes' => ['create' => 0, 'update' => 0],
    ];

    protected array $leadTypeSummary = [
        'Aware' => 0,
        'Engaged' => 0,
        'Applied' => 0,
        'Committed' => 0,
        'Not Interested' => 0,
    ];

    protected array $fallbacks = [
        'titles' => [],
        'student_statuses' => [],
        'lead_types' => [],
    ];

    protected ?ImportRun $importRun = null;

    protected array $archiveRecords = [];

    protected array $seniorPastorSourcePersonIds = [];

    protected array $seniorPastorReview = [];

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
            $this->reportProgress('metadata', 1, 3, 'Loaded organization field definitions.');
            $personFields = $this->fetchFieldMap('personFields');
            $this->reportProgress('metadata', 2, 3, 'Loaded person field definitions.');
            $dealFields = $this->fetchFieldMap('dealFields');
            $this->reportProgress('metadata', 3, 3, 'Loaded deal field definitions.');

            $this->migrateOrganizations($organizationFields);
            $importedPeople = $this->migratePeople($personFields);
            $this->linkImportedSeniorPastors();
            $dealMap = $this->migrateDeals($dealFields);
            $this->resolveSpouses($importedPeople['pending_spouses'], $importedPeople['imported_people']);
            $this->migrateNotes($dealMap);
            $this->migrateActivities($dealMap);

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

            foreach ($records as $organization) {
                $this->abortIfCanceled();

                $pipedriveId = (int) $organization['id'];
                $parsedName = $this->parseChurchName($this->stringValue($organization['name'] ?? null) ?? 'Unnamed Organization');
                $addressCity = $parsedName['city']
                    ?? $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['City']))
                    ?? $this->stringValue($organization['address_locality'] ?? null);
                $addressState = $parsedName['state']
                    ?? $this->stateValue($this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['State'])) ?? $this->stringValue($organization['address_admin_area_level_1'] ?? null));
                $existing = $this->modelForExternalReference(Church::class, $pipedriveId)
                    ?? $this->findChurchBySignature($parsedName['name'], $addressCity, $addressState);

                $this->bumpSummary('Churches', $existing ? 'update' : 'create');

                $pastorValue = $this->resolveFieldValue($organization, $fieldMap, ['Pastor']);
                $pastorName = $this->stringValue($pastorValue);
                $sourcePastorPersonId = is_array($pastorValue)
                    ? $this->linkedEntityId($pastorValue)
                    : null;

                if ($sourcePastorPersonId) {
                    $this->seniorPastorSourcePersonIds[$pipedriveId] = $sourcePastorPersonId;
                }

                $attributes = [
                    'name' => $parsedName['name'],
                    'pastor' => $pastorName,
                    'address_city' => $addressCity,
                    'address_state' => $addressState,
                    'address_street' => $this->streetAddress($organization, 'address'),
                    'address_zip' => $this->stringValue($organization['address_postal_code'] ?? null),
                    'phone' => PhoneNumber::normalizeForStorage($this->extractContactValue($this->resolveFieldValue($organization, $fieldMap, ['Business Phone', 'Phone']) ?? ($organization['phone'] ?? null))),
                    'email' => $this->extractContactValue($this->resolveFieldValue($organization, $fieldMap, ['Business Email', 'Email']) ?? ($organization['email'] ?? null)),
                    'website' => $this->stringValue($this->resolveFieldValue($organization, $fieldMap, ['Website'])) ?? $this->stringValue($organization['website'] ?? null),
                    'has_christian_school' => $this->booleanValue($this->resolveFieldValue($organization, $fieldMap, ['Christian School'])),
                ];

                if (! $this->isDryRun()) {
                    if ($existing) {
                        $matcher = app(SeniorPastorMatcher::class);

                        if ($existing->senior_pastor_id && filled($attributes['pastor'])) {
                            $existing->loadMissing('seniorPastor');

                            if ($matcher->normalizeName($existing->seniorPastor?->full_name) !== $matcher->normalizeName($attributes['pastor'])) {
                                $this->seniorPastorReview[] = [
                                    'church_id' => $existing->id,
                                    'church_name' => $existing->display_name,
                                    'existing_person_id' => $existing->senior_pastor_id,
                                    'incoming_source_name' => $attributes['pastor'],
                                    'reason' => 'source_pastor_name_conflicts_with_established_link',
                                ];
                            }

                            unset($attributes['pastor']);
                        } elseif (blank($attributes['pastor']) || (filled($existing->pastor) && $matcher->normalizeName($existing->pastor) !== $matcher->normalizeName($attributes['pastor']))) {
                            if (filled($attributes['pastor']) && filled($existing->pastor) && $matcher->normalizeName($existing->pastor) !== $matcher->normalizeName($attributes['pastor'])) {
                                $this->seniorPastorReview[] = [
                                    'church_id' => $existing->id,
                                    'church_name' => $existing->display_name,
                                    'existing_source_name' => $existing->pastor,
                                    'incoming_source_name' => $attributes['pastor'],
                                    'reason' => 'source_pastor_name_changed',
                                ];
                            }

                            unset($attributes['pastor']);
                        }

                        $existing->update($attributes);
                        $churchModel = $existing->refresh();
                    } else {
                        $churchModel = Church::create($attributes);
                    }

                    $this->syncExternalReference($churchModel, 'pipedrive', (string) $pipedriveId, [
                        'pipedrive_type' => 'organization',
                    ]);
                }
            }

            $this->lineAndReport("Organizations page {$page}: ".$records->count().' mapped');
            $processed += $records->count();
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

            foreach ($records as $person) {
                $this->abortIfCanceled();

                $rawTitle = $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Title']));
                $studentStatus = $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['PBC: Student Status', 'PBC Student Status']));
                $leadType = $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['PBC: Lead Type', 'Lead Type']));
                $classification = $this->classifyPerson($rawTitle, $studentStatus);
                $interestLevel = $this->mapLeadTypeToInterestLevel($leadType);
                if ($interestLevel && $classification['profile_selection'] === 'none') {
                    $classification['profile_selection'] = 'recruiting';
                    $classification['roles'] = $classification['roles'] === ['Member']
                        ? ['Prospect']
                        : array_values(array_unique(array_merge($classification['roles'], ['Prospect'])));
                }
                $nameParts = $this->splitName($person);
                $linkedSpouseRaw = $this->resolveFieldValue($person, $fieldMap, ['PBC: Spouse']);
                $textSpouseRaw = $this->resolveFieldValue($person, $fieldMap, ['Spouse', 'Spouse Name']);
                $spouseRaw = $linkedSpouseRaw ?: $textSpouseRaw;
                $spouseName = $this->linkedEntityId($linkedSpouseRaw) ? null : $this->stringValue($textSpouseRaw);
                $existing = $existingPeople->get($person['id']);
                $churchId = $existingChurches[$this->linkedEntityId($person['org_id'] ?? null)] ?? null;
                $isRecruitingProfile = $classification['profile_selection'] === 'recruiting';

                $this->bumpSummary('People', $existing ? 'update' : 'create');

                $personAttributes = $this->preparePersonPayload([
                    'first_name' => $nameParts['first_name'],
                    'last_name' => $nameParts['last_name'],
                    'email' => $this->extractContactValue($person['email'] ?? null),
                    'phone' => $this->extractContactValue($person['phone'] ?? null),
                    'home_church_id' => $churchId,
                    'gender' => $this->genderValue($this->resolveFieldValue($person, $fieldMap, ['Gender'])),
                    'birthday' => $this->dateValue($this->resolveFieldValue($person, $fieldMap, ['Birthday'])),
                    'address_street' => $this->streetAddress($person, $this->fieldKey($fieldMap, 'Personal Address') ?: 'postal_address'),
                    'address_city' => $this->stringValue($this->addressSubfieldValue($person, $fieldMap, 'Personal Address', 'locality')),
                    'address_state' => $this->stateValue($this->stringValue($this->addressSubfieldValue($person, $fieldMap, 'Personal Address', 'admin_area_level_1'))),
                    'address_zip' => $this->stringValue($this->addressSubfieldValue($person, $fieldMap, 'Personal Address', 'postal_code')),
                    'maiden_name' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Maiden Name'])),
                    'spouse_name_unlisted' => $spouseName,
                    'spouse_id' => null,
                    'unsubscribe' => $this->jsonValue($this->resolveFieldValue($person, $fieldMap, ['Unsubscribe'])),
                    'nationality' => $this->stringValue($this->resolveFieldValue($person, $fieldMap, ['Nationality'])),
                ]);

                $profileData = [
                    'profile_selection' => $classification['profile_selection'],
                    'student_status' => $classification['student_status'],
                    'completion_status' => $classification['completion_status'],
                    'recruited_church_id' => $isRecruitingProfile ? $churchId : null,
                    'hs_grad_year' => $this->yearValue($this->resolveFieldValue($person, $fieldMap, ['PBC: HS Grad Year', 'HS Grad Year', 'High School Grad Year'])),
                    'pbc_grad_year' => $this->yearValue($this->resolveFieldValue($person, $fieldMap, ['PBC: PBC Grad Year', 'PBC Grad Year'])),
                    'interest_level' => $interestLevel,
                    'ministry_role' => $this->ministryRoleFromRoles($classification['roles']),
                ];

                $existingRoles = $existing ? $existing->personRoles->pluck('role')->sort()->values()->all() : [];
                $newRoles = collect($classification['roles'])->sort()->values()->all();

                if ($existingRoles !== $newRoles) {
                    $this->bumpSummary('People Roles', $existing ? 'update' : 'create', count($newRoles));
                }

                if (! $this->isDryRun()) {
                    if ($existing) {
                        DB::transaction(function () use ($existing, $personAttributes): void {
                            if ((int) ($existing->home_church_id ?? 0) !== (int) ($personAttributes['home_church_id'] ?? 0)) {
                                app(SeniorPastorAssignmentService::class)->clearForPerson($existing);
                            }

                            $phone = $personAttributes['phone'] ?? null;
                            unset($personAttributes['phone']);
                            $existing->update($personAttributes);
                            foreach (PersonPhone::compatibilityAttributes($existing, $phone) as $key => $value) {
                                $existing->setAttribute($key, $value);
                            }
                            $existing->save();
                        });
                        $personModel = $existing->refresh();
                    } else {
                        $personModel = Person::create($personAttributes);
                    }

                    $this->syncExternalReference($personModel, 'pipedrive', (string) $person['id'], [
                        'pipedrive_type' => 'person',
                    ]);
                    $this->bumpProfileSummaries($personModel, $profileData);
                    $personModel->syncProfileData($profileData);
                    $personModel->refresh()->load(['recruitingProfile', 'academicProfile', 'ministryProfile', 'churchAffiliations']);
                    $personModel->syncRoles($classification['roles']);
                    $this->syncPipedrivePersonTags($personModel, $person, $fieldMap);
                    $existingPeople[(int) $person['id']] = $personModel->load('personRoles');
                }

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

            $this->lineAndReport("People page {$page}: ".$records->count().' mapped');
            $processed += $records->count();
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

    protected function linkImportedSeniorPastors(): void
    {
        $matcher = app(SeniorPastorMatcher::class);
        $assignments = app(SeniorPastorAssignmentService::class);
        $peopleByPipedrive = $this->existingPersonIdsByPipedriveId();

        Church::query()
            ->whereHas('externalReferences', fn ($query) => $query
                ->where('source', 'pipedrive')
                ->where('external_id', 'not like', ''))
            ->with('externalReferences')
            ->orderBy('id')
            ->chunkById(200, function ($churches) use ($matcher, $assignments, $peopleByPipedrive): void {
                foreach ($churches as $church) {
                    if ($church->senior_pastor_id) {
                        continue;
                    }

                    $pipedriveId = $church->externalReferences
                        ->first(fn (ExternalReference $reference) => $reference->source === 'pipedrive')?->external_id;
                    $directPerson = null;
                    $directPersonId = $pipedriveId ? ($this->seniorPastorSourcePersonIds[(int) $pipedriveId] ?? null) : null;

                    if ($directPersonId) {
                        $directPerson = Person::query()->find($peopleByPipedrive->get($directPersonId));

                        if (! $directPerson || (int) $directPerson->home_church_id !== (int) $church->id) {
                            $this->seniorPastorReview[] = [
                                'church_id' => $church->id,
                                'church_name' => $church->display_name,
                                'reason' => 'source_person_home_church_mismatch',
                                'source_person_id' => $directPersonId,
                            ];

                            continue;
                        }
                    }

                    $report = $matcher->analyze($church);
                    $person = $directPerson ?: ($report['confidence'] === 'high' && $report['selected_person_id']
                        ? Person::query()->find($report['selected_person_id'])
                        : null);

                    if (! $person) {
                        if ($report['review_reason']) {
                            $this->seniorPastorReview[] = $report;
                        }

                        continue;
                    }

                    $this->bumpSummary('Senior Pastor Links', 'create');

                    if ($this->isDryRun()) {
                        $this->lineAndReport('WOULD LINK senior pastor '.$person->full_name.' to '.$church->display_name.'.');

                        continue;
                    }

                    try {
                        $assignments->assign($church, $person, source: 'pipedrive');
                        $this->lineAndReport('LINK senior pastor '.$person->full_name.' to '.$church->display_name.'.');
                    } catch (SeniorPastorAssignmentException $exception) {
                        $this->seniorPastorReview[] = [
                            'church_id' => $church->id,
                            'church_name' => $church->display_name,
                            'person_id' => $person->id,
                            'reason' => $exception->getMessage(),
                        ];
                    }
                }
            });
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

    protected function migrateDeals(array $fieldMap): array
    {
        $deals = $this->fetchAll('deals', [], 500, 'deals');
        $peopleByPipedrive = $this->existingPersonIdsByPipedriveId();
        $churchesByPipedrive = $this->existingChurchIdsByPipedriveId();
        $dealMap = [];
        $processed = 0;
        $total = count($deals);

        $this->reportProgress('deals', 0, $total, 'Loading deals from Pipedrive.');

        foreach ($deals as $deal) {
            $this->abortIfCanceled();

            $dealId = (int) ($deal['id'] ?? 0);
            $personId = $peopleByPipedrive[$this->linkedEntityId($deal['person_id'] ?? null)] ?? null;
            $churchId = $churchesByPipedrive[$this->linkedEntityId($deal['org_id'] ?? null)] ?? null;
            $leadSource = $this->stringValue($this->resolveFieldValue($deal, $fieldMap, ['Lead Source']));

            if ($dealId > 0) {
                $dealMap[$dealId] = [
                    'person_id' => $personId,
                    'church_id' => $churchId,
                    'lead_source' => $leadSource,
                    'title' => $this->stringValue($deal['title'] ?? null),
                ];
            }

            if ($leadSource && $personId) {
                $person = Person::with('recruitingProfile')->find($personId);

                if ($person) {
                    $this->bumpSummary('Recruiting Profiles', $person->recruitingProfile ? 'update' : 'create');

                    if (! $this->isDryRun()) {
                        if ($person->recruitingProfile) {
                            $person->recruitingProfile->update(['origin' => $this->limitString($leadSource, 255)]);
                        } else {
                            $person->recruitingProfile()->create([
                                'origin' => $this->limitString($leadSource, 255),
                            ]);
                        }
                    }
                }
            }

            $processed++;

            if ($processed === $total || $processed % 500 === 0) {
                $this->reportProgress('deals', $processed, $total, $this->progressMessage('deals', $processed, $total));
            }
        }

        $this->reportProgress('deals', $processed, $total, $this->progressMessage('deals', $processed, $total));

        return $dealMap;
    }

    protected function migrateNotes(array $dealMap): void
    {
        $notes = $this->fetchAll('notes', [], 500, 'notes');
        $peopleByPipedrive = $this->existingPersonIdsByPipedriveId();
        $churchesByPipedrive = $this->existingChurchIdsByPipedriveId();
        $processed = 0;
        $total = count($notes);

        $this->reportProgress('notes', 0, $total, 'Loading notes from Pipedrive.');

        foreach ($notes as $note) {
            $this->abortIfCanceled();

            $processed++;
            $noteId = (int) ($note['id'] ?? 0);
            $target = $this->noteTarget($note, $dealMap, $peopleByPipedrive, $churchesByPipedrive);

            if ($noteId <= 0 || ! $target) {
                continue;
            }

            $existing = $this->modelForExternalReference(Note::class, $noteId);
            $this->bumpSummary('Notes', $existing ? 'update' : 'create');

            if (! $this->isDryRun()) {
                $attributes = [
                    'notable_type' => $target::class,
                    'notable_id' => $target->id,
                    'body' => $this->htmlToMarkdown((string) ($note['content'] ?? '')),
                    'format' => 'markdown',
                ];

                if ($existing) {
                    $existing->update($attributes);
                    $noteModel = $existing->refresh();
                } else {
                    $noteModel = Note::create($attributes);
                }

                $noteModel->forceFill([
                    'created_at' => $this->dateTimeValue($note['add_time'] ?? null) ?? $noteModel->created_at,
                    'updated_at' => $this->dateTimeValue($note['update_time'] ?? null) ?? $noteModel->updated_at,
                ])->save();

                $this->syncExternalReference($noteModel, 'pipedrive', (string) $noteId, [
                    'pipedrive_type' => 'note',
                ]);
                app(PersonActivityProjection::class)->touchForNote($noteModel);
            }

            if ($processed === $total || $processed % 500 === 0) {
                $this->reportProgress('notes', $processed, $total, $this->progressMessage('notes', $processed, $total));
            }
        }

        $this->reportProgress('notes', $processed, $total, $this->progressMessage('notes', $processed, $total));
    }

    protected function migrateActivities(array $dealMap): void
    {
        $activities = $this->fetchAll('activities', [], 500, 'activities');
        $peopleByPipedrive = $this->existingPersonIdsByPipedriveId();
        $churchesByPipedrive = $this->existingChurchIdsByPipedriveId();
        $processed = 0;
        $total = count($activities);

        $this->reportProgress('activities', 0, $total, 'Loading activities from Pipedrive.');

        foreach ($activities as $activity) {
            $this->abortIfCanceled();

            $processed++;
            $activityId = (int) ($activity['id'] ?? 0);

            if ($activityId <= 0) {
                continue;
            }

            $existing = $this->modelForExternalReference(Activity::class, $activityId);
            $this->bumpSummary('Activities', $existing ? 'update' : 'create');

            if (! $this->isDryRun()) {
                $attributes = [
                    'type' => $this->stringValue($activity['type'] ?? null) ?? 'activity',
                    'category' => $this->activityCategory($this->stringValue($activity['type'] ?? null)),
                    'title' => $this->limitString($this->stringValue($activity['subject'] ?? null)
                        ?? $this->stringValue($activity['type_name'] ?? null)
                        ?? 'Pipedrive activity #'.$activityId, 255),
                    'body' => $this->activityBody($activity),
                    'occurred_at' => $this->activityOccurredAt($activity),
                    'source' => 'pipedrive',
                    'source_reference' => (string) $activityId,
                    'score_weight' => null,
                    'score_category' => null,
                    'decays' => false,
                    'decay_floor' => null,
                ];

                if ($existing) {
                    $existing->update($attributes);
                    $activityModel = $existing->refresh();
                } else {
                    $activityModel = Activity::create($attributes);
                }

                $activityModel->forceFill([
                    'created_at' => $this->dateTimeValue($activity['add_time'] ?? null) ?? $activityModel->created_at,
                    'updated_at' => $this->dateTimeValue($activity['update_time'] ?? null) ?? $activityModel->updated_at,
                ])->save();

                $this->syncExternalReference($activityModel, 'pipedrive', (string) $activityId, [
                    'pipedrive_type' => 'activity',
                ]);
                $this->syncActivityTargets($activityModel, $this->activityTargets($activity, $dealMap, $peopleByPipedrive, $churchesByPipedrive));
                app(PersonActivityProjection::class)->touchForActivity($activityModel);
            }

            if ($processed === $total || $processed % 500 === 0) {
                $this->reportProgress('activities', $processed, $total, $this->progressMessage('activities', $processed, $total));
            }
        }

        $this->reportProgress('activities', $processed, $total, $this->progressMessage('activities', $processed, $total));
    }

    protected function existingPeopleByPipedriveId()
    {
        $references = ExternalReference::query()
            ->where('referencable_type', Person::class)
            ->where('source', 'pipedrive')
            ->get(['external_id', 'referencable_id']);

        if ($references->isEmpty()) {
            return collect();
        }

        $people = Person::with('personRoles')
            ->whereKey($references->pluck('referencable_id'))
            ->get()
            ->keyBy('id');

        return $references
            ->mapWithKeys(fn (ExternalReference $reference) => [(int) $reference->external_id => $people->get($reference->referencable_id)])
            ->filter();
    }

    protected function existingPersonIdsByPipedriveId()
    {
        return $this->existingPeopleByPipedriveId()->map(fn (Person $person) => $person->id);
    }

    protected function existingChurchIdsByPipedriveId()
    {
        return ExternalReference::query()
            ->where('referencable_type', Church::class)
            ->where('source', 'pipedrive')
            ->pluck('referencable_id', 'external_id')
            ->mapWithKeys(fn (int $churchId, string $externalId) => [(int) $externalId => $churchId])
            ->all();
    }

    protected function modelForExternalReference(string $modelClass, int|string $externalId): ?object
    {
        $reference = ExternalReference::query()
            ->where('referencable_type', $modelClass)
            ->where('source', 'pipedrive')
            ->where('external_id', (string) $externalId)
            ->first();

        return $reference ? $modelClass::query()->find($reference->referencable_id) : null;
    }

    protected function syncExternalReference(object $model, string $source, string $externalId, array $metadata = []): ExternalReference
    {
        return ExternalReference::query()->updateOrCreate([
            'source' => $source,
            'external_id' => $externalId,
            'referencable_type' => $model::class,
        ], [
            'referencable_id' => $model->getKey(),
            'metadata' => $metadata ?: null,
            'last_synced_at' => now(),
        ]);
    }

    protected function bumpProfileSummaries(Person $person, array $profileData): void
    {
        $person->loadMissing(['recruitingProfile', 'academicProfile', 'ministryProfile']);

        $profileSelection = $profileData['profile_selection'] ?? null;
        $interestLevel = $profileData['interest_level'] ?? null;
        $studentStatus = $profileData['student_status'] ?? null;
        $ministryRole = $profileData['ministry_role'] ?? null;

        if ($profileSelection === 'recruiting'
            || filled($interestLevel)
            || filled($profileData['hs_grad_year'] ?? null)
            || filled($profileData['origin'] ?? null)
            || filled($profileData['recruited_church_id'] ?? null)
        ) {
            $this->bumpSummary('Recruiting Profiles', $person->recruitingProfile ? 'update' : 'create');
        }

        if (in_array($studentStatus, ['current_student', 'alumni', 'former_student'], true)
            || filled($profileData['pbc_grad_year'] ?? null)
            || filled($profileData['major_studied'] ?? null)
            || filled($profileData['completion_status'] ?? null)
        ) {
            $this->bumpSummary('Academic Profiles', $person->academicProfile ? 'update' : 'create');
        }

        if ($ministryRole && $ministryRole !== 'member') {
            $this->bumpSummary('Ministry Profiles', $person->ministryProfile ? 'update' : 'create');
        }
    }

    protected function syncPipedrivePersonTags(Person $person, array $record, array $fieldMap): void
    {
        $tagNames = collect()
            ->merge($this->tagValuesFromField($record, $fieldMap, ['Labels', 'Label']))
            ->merge($this->tagValuesFromField($record, $fieldMap, ['Mailing List']))
            ->merge($this->tagValuesFromField($record, $fieldMap, ['Supporter'])->map(fn (string $supporter) => match ($this->normalize($supporter)) {
                'pbc' => 'PBC Supporter',
                'nbbm' => 'NBBM Supporter',
                'krrc' => 'KRRC Supporter',
                default => $supporter,
            }))
            ->filter()
            ->unique()
            ->values();

        $tagIds = $tagNames
            ->map(fn (string $name) => $this->tagForName($name)->id)
            ->all();

        $currentPipedriveTagIds = $person->tags()
            ->wherePivot('source', 'pipedrive')
            ->pluck('tags.id')
            ->all();

        $person->tags()->detach(array_diff($currentPipedriveTagIds, $tagIds));

        foreach ($tagIds as $tagId) {
            $person->tags()->syncWithoutDetaching([$tagId => ['source' => 'pipedrive']]);
        }
    }

    protected function tagValuesFromField(array $record, array $fieldMap, array $aliases)
    {
        $values = collect();

        foreach ($aliases as $alias) {
            $value = $this->resolveFieldValue($record, $fieldMap, [$alias]);

            if ($value === null && $alias === 'Labels') {
                $value = $this->resolveOptionValue($record['label_ids'] ?? null, $fieldMap[$this->normalize('Labels')]['options'] ?? []);
            }

            if ($value === null && $alias === 'Label') {
                $value = $this->resolveOptionValue($record['label'] ?? null, $fieldMap[$this->normalize('Label')]['options'] ?? []);
            }

            $values = $values->merge($this->listValues($value));
        }

        return $values
            ->map(fn (mixed $value) => $this->stringValue($value))
            ->filter()
            ->values();
    }

    protected function tagForName(string $name): Tag
    {
        $name = trim($name);
        $slug = Str::slug($name) ?: md5($name);
        $tag = Tag::query()->firstOrCreate([
            'slug' => $slug,
        ], [
            'name' => $name,
            'type' => Tag::SCOPE_PERSON,
        ]);

        $this->bumpSummary('Tags', $tag->wasRecentlyCreated ? 'create' : 'update');

        if (! $tag->wasRecentlyCreated && ($tag->name !== $name || $tag->normalizedScope() !== Tag::SCOPE_PERSON)) {
            $tag->update(['name' => $name, 'type' => Tag::SCOPE_PERSON]);
        }

        return $tag;
    }

    protected function noteTarget(array $note, array $dealMap, $peopleByPipedrive, array $churchesByPipedrive): Person|Church|null
    {
        $dealId = $this->linkedEntityId($note['deal_id'] ?? null);
        $personId = $peopleByPipedrive[$this->linkedEntityId($note['person_id'] ?? null)] ?? null;
        $churchId = $churchesByPipedrive[$this->linkedEntityId($note['org_id'] ?? null)] ?? null;

        if ($dealId && isset($dealMap[$dealId])) {
            $personId ??= $dealMap[$dealId]['person_id'] ?? null;
            $churchId ??= $dealMap[$dealId]['church_id'] ?? null;
        }

        return $personId ? Person::find($personId) : ($churchId ? Church::find($churchId) : null);
    }

    protected function activityTargets(array $activity, array $dealMap, $peopleByPipedrive, array $churchesByPipedrive): array
    {
        $targets = [];
        $personId = $peopleByPipedrive[$this->linkedEntityId($activity['person_id'] ?? null)] ?? null;
        $churchId = $churchesByPipedrive[$this->linkedEntityId($activity['org_id'] ?? null)] ?? null;
        $dealId = $this->linkedEntityId($activity['deal_id'] ?? null);

        if ($dealId && isset($dealMap[$dealId])) {
            $personId ??= $dealMap[$dealId]['person_id'] ?? null;
            $churchId ??= $dealMap[$dealId]['church_id'] ?? null;
        }

        if ($personId) {
            $targets[] = ['target_type' => Person::class, 'target_id' => $personId, 'role' => 'person'];
        }

        if ($churchId) {
            $targets[] = ['target_type' => Church::class, 'target_id' => $churchId, 'role' => 'church'];
        }

        foreach ($this->listValues($activity['participants'] ?? null) as $participant) {
            $participantPersonId = is_array($participant) ? $this->linkedEntityId($participant['person_id'] ?? null) : null;
            $targetPersonId = $peopleByPipedrive[$participantPersonId] ?? null;

            if ($targetPersonId) {
                $targets[] = ['target_type' => Person::class, 'target_id' => $targetPersonId, 'role' => 'participant'];
            }
        }

        return collect($targets)
            ->unique(fn (array $target) => implode('|', $target))
            ->values()
            ->all();
    }

    protected function syncActivityTargets(Activity $activity, array $targets): void
    {
        $activity->targets()->delete();

        foreach ($targets as $target) {
            $activity->targets()->create($target);
        }
    }

    protected function activityBody(array $activity): ?string
    {
        return collect([
            $this->stringValue($activity['public_description'] ?? null),
            $this->stringValue($activity['note'] ?? null),
            $this->stringValue($activity['outcome'] ?? null),
        ])
            ->filter()
            ->map(fn (string $value) => $this->htmlToMarkdown($value))
            ->join("\n\n") ?: null;
    }

    protected function activityOccurredAt(array $activity): string
    {
        $dueDate = $this->stringValue($activity['due_date'] ?? null);
        $dueTime = $this->stringValue($activity['due_time'] ?? null) ?: '00:00:00';

        return $this->dateTimeValue($dueDate ? trim($dueDate.' '.$dueTime) : null)
            ?? $this->dateTimeValue($activity['marked_as_done_time'] ?? null)
            ?? $this->dateTimeValue($activity['add_time'] ?? null)
            ?? now()->utc()->toDateTimeString();
    }

    protected function activityCategory(?string $type): string
    {
        return match ($type) {
            'call', 'email', 'text_sms' => 'communication',
            'meeting', 'tour_stop', 'pbc_tour', 'event' => 'visit',
            'mailing', 'pbc_card', 'web_touch' => 'outreach',
            default => 'activity',
        };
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
        $profileSelection = 'none';
        $studentProfileStatus = null;
        $completionStatus = null;

        foreach ($titleParts as $titlePart) {
            $mapped = $this->mapTitle($titlePart, $studentStatus);

            if (! $mapped) {
                $this->recordFallback('titles', $titlePart);

                continue;
            }

            $roles = array_merge($roles, $mapped['roles']);

            if ($mapped['profile_selection'] !== 'none' || $roles === $mapped['roles']) {
                $profileSelection = $mapped['profile_selection'];
                $studentProfileStatus = $mapped['student_status'];
                $completionStatus = $mapped['completion_status'];
            }
        }

        if ($roles === []) {
            $roles = $studentStatus ? ['Prospect'] : ['Member'];
            $profileSelection = $studentStatus ? 'recruiting' : 'none';
        }

        return [
            'roles' => array_values(array_unique(array_intersect($roles, Person::ROLES))),
            'profile_selection' => $profileSelection,
            'student_status' => $studentProfileStatus,
            'completion_status' => $completionStatus,
        ];
    }

    protected function mapTitle(string $title, ?string $studentStatus): ?array
    {
        return match ($this->normalize($title)) {
            'pastor' => ['roles' => ['Pastor'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'pastoremeritus' => ['roles' => ['Pastor Emeritus'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'spanishpastor' => ['roles' => ['Spanish Pastor'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'associatepastor' => ['roles' => ['Associate Pastor'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'youthdirector' => ['roles' => ['Youth Director'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'evangelist' => ['roles' => ['Evangelist'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'missionary' => ['roles' => ['Missionary'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'pastorswife' => ['roles' => ["Pastor's Wife"], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'associatepastorswife' => ['roles' => ["Associate Pastor's Wife"], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'missionaryswife' => ['roles' => ["Missionary's Wife"], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'evangelistswife' => ['roles' => ["Evangelist's Wife"], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'youthdirectorswife' => ['roles' => ["Youth Director's Wife"], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'director' => ['roles' => ['Director'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'president' => ['roles' => ['President'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'presidentemeritus' => ['roles' => ['President Emeritus'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'principal' => ['roles' => ['Principal'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'owner' => ['roles' => ['Owner'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'secretary' => ['roles' => ['Secretary'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'staff' => ['roles' => ['Staff'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'teacher' => ['roles' => ['Teacher'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'circuitjudge' => ['roles' => ['Circuit Judge'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null],
            'student' => ['roles' => ['Student'], 'profile_selection' => 'current_student', 'student_status' => 'current_student', 'completion_status' => null],
            'alumni' => ['roles' => ['Alumni'], 'profile_selection' => 'alumni', 'student_status' => 'alumni', 'completion_status' => 'graduated'],
            'prospect' => ['roles' => ['Prospect'], 'profile_selection' => 'recruiting', 'student_status' => null, 'completion_status' => null],
            'formerstudent' => ['roles' => ['Former Student'], 'profile_selection' => 'former_student', 'student_status' => 'former_student', 'completion_status' => 'withdrew'],
            'member' => $this->mapStudentStatus($studentStatus),
            default => null,
        };
    }

    protected function mapStudentStatus(?string $studentStatus): array
    {
        $normalizedStatus = $this->normalize((string) $studentStatus);

        if ($normalizedStatus === '') {
            return ['roles' => ['Member'], 'profile_selection' => 'none', 'student_status' => null, 'completion_status' => null];
        }

        return match ($normalizedStatus) {
            'active' => ['roles' => ['Student'], 'profile_selection' => 'current_student', 'student_status' => 'current_student', 'completion_status' => null],
            'graduated' => ['roles' => ['Alumni'], 'profile_selection' => 'alumni', 'student_status' => 'alumni', 'completion_status' => 'graduated'],
            'walked' => ['roles' => ['Former Student'], 'profile_selection' => 'former_student', 'student_status' => 'former_student', 'completion_status' => 'walked'],
            'dropout' => ['roles' => ['Former Student'], 'profile_selection' => 'former_student', 'student_status' => 'former_student', 'completion_status' => 'withdrew'],
            default => $this->recordStudentStatusFallback($studentStatus),
        };
    }

    protected function recordStudentStatusFallback(?string $studentStatus): array
    {
        $this->recordFallback('student_statuses', $studentStatus ?: '[blank]');

        return ['roles' => ['Prospect'], 'profile_selection' => 'recruiting', 'student_status' => null, 'completion_status' => null];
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
            'rapplicationreceived', 'r', 'rspapplicationreceivedspring', 'rsp' => 'Applied',
            'ycommittedtoapply', 'y', 'yspcommittedspring', 'ysp', 'xaccepted', 'x', 'xspacceptedspring', 'xsp', 'rtreturningstudent', 'rt', 'rtspreturningspring', 'rtsp' => 'Committed',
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

        // The payload is saved through Person, whose array cast encodes `unsubscribe`.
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

    protected function fieldKey(array $fieldMap, string $alias): ?string
    {
        return $fieldMap[$this->normalize($alias)]['key'] ?? null;
    }

    protected function addressSubfieldValue(array $entity, array $fieldMap, string $alias, string $suffix): mixed
    {
        $fieldKey = $this->fieldKey($fieldMap, $alias);

        foreach (array_filter([$fieldKey, 'postal_address', 'address']) as $baseKey) {
            $subfieldKey = $baseKey.'_'.$suffix;

            if (array_key_exists($subfieldKey, $entity)) {
                return $entity[$subfieldKey];
            }
        }

        return null;
    }

    protected function streetAddress(array $entity, string $baseKey): ?string
    {
        $subpremise = $this->stringValue($entity[$baseKey.'_subpremise'] ?? null);
        $streetNumber = $this->stringValue($entity[$baseKey.'_street_number'] ?? null);
        $route = $this->stringValue($entity[$baseKey.'_route'] ?? null);
        $street = trim(collect([$streetNumber, $route])->filter()->join(' '));

        if ($subpremise && $street) {
            $street .= ' '.$subpremise;
        }

        if ($street !== '') {
            return $street;
        }

        return $this->stringValue($entity[$baseKey] ?? null)
            ?? $this->stringValue($entity[$baseKey.'_formatted_address'] ?? null);
    }

    protected function stateValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if (preg_match('/^[A-Za-z]{2}$/', $value)) {
            return strtoupper($value);
        }

        $states = [
            'alabama' => 'AL',
            'alaska' => 'AK',
            'arizona' => 'AZ',
            'arkansas' => 'AR',
            'california' => 'CA',
            'colorado' => 'CO',
            'connecticut' => 'CT',
            'delaware' => 'DE',
            'florida' => 'FL',
            'georgia' => 'GA',
            'hawaii' => 'HI',
            'idaho' => 'ID',
            'illinois' => 'IL',
            'indiana' => 'IN',
            'iowa' => 'IA',
            'kansas' => 'KS',
            'kentucky' => 'KY',
            'louisiana' => 'LA',
            'maine' => 'ME',
            'maryland' => 'MD',
            'massachusetts' => 'MA',
            'michigan' => 'MI',
            'minnesota' => 'MN',
            'mississippi' => 'MS',
            'missouri' => 'MO',
            'montana' => 'MT',
            'nebraska' => 'NE',
            'nevada' => 'NV',
            'newhampshire' => 'NH',
            'newjersey' => 'NJ',
            'newmexico' => 'NM',
            'newyork' => 'NY',
            'northcarolina' => 'NC',
            'northdakota' => 'ND',
            'ohio' => 'OH',
            'oklahoma' => 'OK',
            'oregon' => 'OR',
            'pennsylvania' => 'PA',
            'rhodeisland' => 'RI',
            'southcarolina' => 'SC',
            'southdakota' => 'SD',
            'tennessee' => 'TN',
            'texas' => 'TX',
            'utah' => 'UT',
            'vermont' => 'VT',
            'virginia' => 'VA',
            'washington' => 'WA',
            'westvirginia' => 'WV',
            'wisconsin' => 'WI',
            'wyoming' => 'WY',
            'districtofcolumbia' => 'DC',
        ];

        return $states[$this->normalize($value)] ?? null;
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

        if (array_key_exists($stringValue, $options)) {
            return $options[$stringValue];
        }

        // Pipedrive returns a multi-option "set" field as comma-separated option IDs ("63,64").
        $optionIds = preg_split('/\s*,\s*/', $stringValue) ?: [];

        if (count($optionIds) > 1 && collect($optionIds)->every(fn (string $optionId) => array_key_exists($optionId, $options))) {
            return array_map(fn (string $optionId) => $options[$optionId], $optionIds);
        }

        return $value;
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

    protected function listValues(mixed $value)
    {
        if ($value === null || $value === '') {
            return collect();
        }

        if (is_array($value)) {
            return array_is_list($value) ? collect($value) : collect([$value]);
        }

        return collect(preg_split('/\s*,\s*/', (string) $value) ?: [])
            ->filter(fn (string $item) => $item !== '')
            ->values();
    }

    protected function genderValue(mixed $value): ?string
    {
        return match ($this->normalize((string) $this->stringValue($value))) {
            'male', 'm' => 'male',
            'female', 'f' => 'female',
            default => null,
        };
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

    protected function dateTimeValue(mixed $value): ?string
    {
        $value = $this->stringValue($value);

        if ($value === null) {
            return null;
        }

        return LocalDateTime::fromInput($value)?->toDateTimeString();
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

    protected function limitString(?string $value, int $length): ?string
    {
        return $value ? Str::limit($value, $length, '') : null;
    }

    protected function htmlToMarkdown(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        $value = preg_replace_callback('/<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', function (array $matches) {
            $url = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);
            $label = trim(strip_tags(html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5)));

            return $label && $label !== $url ? '['.$label.']('.$url.')' : $url;
        }, $value) ?? $value;

        $replacements = [
            '/<\s*br\s*\/?>/i' => "\n",
            '/<\s*\/p\s*>/i' => "\n\n",
            '/<\s*\/div\s*>/i' => "\n",
            '/<\s*\/li\s*>/i' => "\n",
            '/<\s*li\s*>/i' => '- ',
            '/<\s*\/h[1-6]\s*>/i' => "\n\n",
        ];

        foreach ($replacements as $pattern => $replacement) {
            $value = preg_replace($pattern, $replacement, $value) ?? $value;
        }

        $value = strip_tags($value);
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5);
        $value = preg_replace("/\r\n|\r/", "\n", $value) ?? $value;
        $value = preg_replace("/\n{3,}/", "\n\n", $value) ?? $value;
        $value = preg_replace('/[ \t]+/', ' ', $value) ?? $value;

        return trim($value);
    }

    protected function normalize(?string $value): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower((string) $value)) ?: '';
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
            'dealFields' => $this->readArchiveJsonLinesIfExists($archivePath.'/metadata/dealFields.jsonl'),
            'activityFields' => $this->readArchiveJsonLinesIfExists($archivePath.'/metadata/activityFields.jsonl'),
            'organizations' => $this->readArchiveJsonLines($archivePath.'/records/organizations.jsonl'),
            'persons' => $this->readArchiveJsonLines($archivePath.'/records/persons.jsonl'),
            'deals' => $this->readArchiveJsonLinesIfExists($archivePath.'/records/deals.jsonl'),
            'activities' => $this->readArchiveJsonLinesIfExists($archivePath.'/records/activities.jsonl'),
            'notes' => $this->readArchiveJsonLinesIfExists($archivePath.'/records/notes.jsonl'),
        ];

        $this->lineAndReport('Archive loaded: '.count($this->archiveRecords['organizations']).' organizations, '.count($this->archiveRecords['persons']).' people, '.count($this->archiveRecords['deals']).' deals, '.count($this->archiveRecords['activities']).' activities, '.count($this->archiveRecords['notes']).' notes.');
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

    protected function readArchiveJsonLinesIfExists(string $path): array
    {
        return is_file($path) ? $this->readArchiveJsonLines($path) : [];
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
                'senior_pastor_review' => $this->seniorPastorReview,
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
