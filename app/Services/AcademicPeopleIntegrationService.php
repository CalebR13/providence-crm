<?php

namespace App\Services;

use App\Exceptions\AcademicPeopleIntegrationException;
use App\Models\Church;
use App\Models\ExternalReference;
use App\Models\IntegrationApiAudit;
use App\Models\IntegrationCredential;
use App\Models\Person;
use App\Models\PersonMerge;
use App\Support\PersonPhone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

class AcademicPeopleIntegrationService
{
    private const LIFECYCLE_ROLES = ['Onboarding', 'Student', 'Alumni', 'Former Student'];

    private const MAVERICK_SOURCE = 'maverick_academic_person';

    private const STUDENT_STATUSES = ['application_submitted', 'current_student', 'alumni', 'former_student'];

    public function paginate(array $filters): array
    {
        $filters = $this->normalizedFilters($filters);
        $cursor = isset($filters['cursor']) ? $this->decodeCursor($filters['cursor'], $filters) : null;
        $limit = $filters['per_page'] + 1;
        $items = [];

        if (($cursor['section'] ?? 'people') === 'people' && $filters['state'] !== 'merged') {
            $people = $this->peopleQuery($filters)
                ->when($cursor, fn (Builder $query) => $query->where('people.id', '>', $cursor['id']))
                ->limit($limit)
                ->get();

            foreach ($people as $person) {
                $items[] = [
                    'section' => 'people',
                    'id' => $person->id,
                    'resource' => $this->resource($person),
                ];
            }
        }

        if (count($items) < $limit && in_array($filters['state'], ['all', 'merged'], true)) {
            $mergeCursor = ($cursor['section'] ?? null) === 'merges' ? $cursor['id'] : 0;
            $merges = PersonMerge::query()
                ->where('duplicate_was_academic', true)
                ->when($filters['updated_after'], function (Builder $query, string $updatedAfter): void {
                    $query->where(function (Builder $updated) use ($updatedAfter): void {
                        $updated->where('merged_at', '>=', $updatedAfter)
                            ->orWhere('updated_at', '>=', $updatedAfter);
                    });
                })
                ->where('id', '>', $mergeCursor)
                ->orderBy('id')
                ->limit($limit - count($items))
                ->get();

            foreach ($merges as $merge) {
                $items[] = [
                    'section' => 'merges',
                    'id' => $merge->id,
                    'resource' => $this->mergedResource($merge),
                ];
            }
        }

        $hasMore = count($items) > $filters['per_page'];
        $items = array_slice($items, 0, $filters['per_page']);
        $last = end($items);

        return [
            'items' => array_column($items, 'resource'),
            'per_page' => $filters['per_page'],
            'next_cursor' => $hasMore && is_array($last)
                ? $this->encodeCursor($last['section'], $last['id'], $filters)
                : null,
            'has_more' => $hasMore,
        ];
    }

    private function peopleQuery(array $filters): Builder
    {
        $state = $filters['state'];

        $query = Person::query()
            ->whereHas('academicProfile', function (Builder $query) use ($state): void {
                if ($state === 'active') {
                    $query->whereNull('inactive_at');
                } elseif ($state === 'inactive') {
                    $query->whereNotNull('inactive_at');
                }
            })
            ->when($filters['population'] === 'onboarding', function (Builder $query): void {
                $query->whereHas('academicProfile', fn (Builder $profile) => $profile->where('student_status', 'application_submitted'));
            })
            ->when($filters['student_status'], function (Builder $query, string $status): void {
                $query->whereHas('academicProfile', function (Builder $profile) use ($status): void {
                    if ($status === 'unknown') {
                        $profile->where(function (Builder $unknown): void {
                            $unknown->whereNull('student_status')
                                ->orWhereNotIn('student_status', self::STUDENT_STATUSES);
                        });
                    } else {
                        $profile->where('student_status', $status);
                    }
                });
            })
            ->when($filters['updated_after'], function (Builder $query, string $updatedAfter): void {
                $query->where(function (Builder $updated) use ($updatedAfter): void {
                    $updated->where('people.updated_at', '>=', $updatedAfter)
                        ->orWhereHas('academicProfile', fn (Builder $profile) => $profile->where('updated_at', '>=', $updatedAfter))
                        ->orWhereHas('homeChurch', fn (Builder $church) => $church->where('updated_at', '>=', $updatedAfter))
                        ->orWhereHas('externalReferences', fn (Builder $reference) => $reference
                            ->where('source', self::MAVERICK_SOURCE)
                            ->where('updated_at', '>=', $updatedAfter));
                });
            })
            ->with([
                'academicProfile',
                'homeChurch',
                'externalReferences' => fn ($query) => $query->where('source', self::MAVERICK_SOURCE),
            ])
            ->orderBy('people.id');

        return $query;
    }

    public function show(string $publicUuid): array
    {
        $person = Person::query()
            ->where('public_uuid', $publicUuid)
            ->with(['academicProfile', 'homeChurch'])
            ->first();

        if ($person?->academicProfile) {
            return $this->resource($person);
        }

        $merge = PersonMerge::query()
            ->where('duplicate_public_uuid', $publicUuid)
            ->where('duplicate_was_academic', true)
            ->first();
        if ($merge) {
            return $this->mergedResource($merge);
        }

        throw new AcademicPeopleIntegrationException(404, 'academic_person_not_found', 'Academic person was not found.');
    }

    public function create(array $data, Request $request): array
    {
        return DB::transaction(function () use ($data, $request): array {
            $existingReference = ExternalReference::query()
                ->where('source', self::MAVERICK_SOURCE)
                ->where('external_id', $data['maverick_origin_id'])
                ->where('referencable_type', Person::class)
                ->lockForUpdate()
                ->first();

            if ($existingReference) {
                $person = Person::query()
                    ->with(['academicProfile', 'homeChurch', 'externalReferences'])
                    ->find($existingReference->referencable_id);

                if (! $person?->academicProfile) {
                    throw new AcademicPeopleIntegrationException(
                        409,
                        'origin_identity_conflict',
                        'The Maverick origin identity is already attached to a non-academic Bridge person.'
                    );
                }

                $resource = $this->resource($person);
                $this->audit($request, 'academic_person.create_recovered', $person, $resource['source_revision'], $resource['source_revision'], [
                    'maverick_origin_id' => $data['maverick_origin_id'],
                ]);

                return $resource;
            }

            $personData = $data['person'];
            $homeChurchPublicUuid = $personData['home_church_public_uuid'] ?? null;
            unset($personData['home_church_public_uuid']);

            if ($homeChurchPublicUuid) {
                $personData['home_church_id'] = Church::query()->where('public_uuid', $homeChurchPublicUuid)->value('id');
            }

            $person = Person::query()->create($personData);
            $person->academicProfile()->create(array_merge($data['academic_profile'] ?? [], [
                'student_status' => 'application_submitted',
                'completion_status' => null,
                'inactive_at' => null,
                'inactive_reason' => null,
            ]));
            $person->externalReferences()->create([
                'source' => self::MAVERICK_SOURCE,
                'external_id' => $data['maverick_origin_id'],
                'last_synced_at' => now(),
            ]);
            $person->syncRoles(['Onboarding']);
            $person->load(['academicProfile', 'homeChurch', 'externalReferences']);
            $resource = $this->resource($person);

            $this->audit($request, 'academic_person.created', $person, null, $resource['source_revision'], [
                'created_fields' => [
                    'person' => array_keys($data['person']),
                    'academic_profile' => array_keys($data['academic_profile'] ?? []),
                ],
                'maverick_origin_id' => $data['maverick_origin_id'],
            ]);

            return $resource;
        });
    }

    public function attach(string $publicUuid, array $data, Request $request): array
    {
        return DB::transaction(function () use ($publicUuid, $data, $request): array {
            $existingReference = ExternalReference::query()
                ->where('source', self::MAVERICK_SOURCE)
                ->where('external_id', $data['maverick_origin_id'])
                ->where('referencable_type', Person::class)
                ->lockForUpdate()
                ->first();

            $person = Person::query()->where('public_uuid', $publicUuid)->lockForUpdate()->first();

            if (! $person) {
                $merge = PersonMerge::query()->where('duplicate_public_uuid', $publicUuid)->first();
                if ($merge) {
                    throw new AcademicPeopleIntegrationException(409, 'person_merged', 'The Bridge person was merged into another person.', [
                        'merged_into' => $merge->survivor_public_uuid ? ['id' => $this->finalSurvivorUuid($merge->survivor_public_uuid)] : null,
                    ]);
                }

                throw new AcademicPeopleIntegrationException(404, 'person_not_found', 'Bridge person was not found.');
            }

            if ($existingReference && (int) $existingReference->referencable_id !== (int) $person->id) {
                throw new AcademicPeopleIntegrationException(
                    409,
                    'origin_identity_conflict',
                    'The Maverick origin identity is already attached to a different Bridge person.'
                );
            }

            $profile = $person->academicProfile()->lockForUpdate()->first();

            if ($existingReference && $profile) {
                $resource = $this->resource($person);
                $this->audit($request, 'academic_person.attach_recovered', $person, $resource['source_revision'], $resource['source_revision'], [
                    'maverick_origin_id' => $data['maverick_origin_id'],
                ]);

                return $resource;
            }

            if ($profile && ($profile->inactive_at || $profile->student_status !== 'application_submitted')) {
                throw new AcademicPeopleIntegrationException(409, 'academic_profile_exists', 'The Bridge person already has an academic profile that cannot take a new application.', [
                    'record_state' => $profile->inactive_at ? 'inactive' : 'active',
                    'student_status' => $this->studentStatus($profile->student_status),
                ]);
            }

            $before = $profile ? $this->resource($person) : null;
            $academicData = $data['academic_profile'] ?? [];

            if ($profile) {
                $profile->fill($academicData)->save();
            } else {
                $profile = $person->academicProfile()->create(array_merge($academicData, [
                    'student_status' => 'application_submitted',
                    'completion_status' => null,
                    'inactive_at' => null,
                    'inactive_reason' => null,
                ]));
            }

            $recruiting = $person->recruitingProfile()->active()->lockForUpdate()->first();
            $recruitingStageFrom = $recruiting?->engagement_stage;
            $recruiting?->fill([
                'engagement_stage' => 'applied',
                'inactive_at' => now(),
                'inactive_reason' => 'converted_to_academic',
            ])->save();

            if (! $existingReference) {
                $person->externalReferences()->create([
                    'source' => self::MAVERICK_SOURCE,
                    'external_id' => $data['maverick_origin_id'],
                    'last_synced_at' => now(),
                ]);
            }

            $person->unsetRelation('recruitingProfile')
                ->unsetRelation('activeRecruitingProfile')
                ->unsetRelation('externalReferences')
                ->load(['academicProfile', 'homeChurch', 'ministryProfile']);
            $this->syncLifecycleRoles($person, ['Prospect']);
            app(PersonHistoryRecorder::class)->record(
                $person,
                $recruiting ? 'recruiting_converted_to_academic' : 'academic_application_attached',
                $recruiting
                    ? $person->full_name.' applied through Maverick and was converted from recruiting to academic onboarding.'
                    : $person->full_name.' applied through Maverick and was added to academic onboarding.',
                subject: $profile,
                source: 'maverick',
            );
            $resource = $this->resource($person->refresh());

            $this->audit($request, 'academic_person.attached', $person, $before['source_revision'] ?? null, $resource['source_revision'], [
                'academic_profile' => $before ? 'existing_application_submitted' : 'created',
                'changed_fields' => [
                    'academic_profile' => array_keys($academicData),
                ],
                'recruiting_stage' => $recruiting ? ['from' => $recruitingStageFrom, 'to' => 'applied'] : null,
                'maverick_origin_id' => $data['maverick_origin_id'],
            ]);

            return $resource;
        });
    }

    public function patch(string $publicUuid, string $expectedRevision, array $data, Request $request): array
    {
        return DB::transaction(function () use ($publicUuid, $expectedRevision, $data, $request): array {
            $person = $this->lockedActivePerson($publicUuid);
            $before = $this->resource($person);
            $this->guardRevision($expectedRevision, $before['source_revision']);

            if (isset($data['person'])) {
                $personData = $data['person'];
                if (array_key_exists('phone', $personData)) {
                    $personData = array_merge($personData, PersonPhone::compatibilityAttributes($person, $personData['phone']));
                }
                if (array_key_exists('home_church_public_uuid', $personData)) {
                    $churchUuid = $personData['home_church_public_uuid'];
                    $personData['home_church_id'] = $churchUuid
                        ? Church::query()->where('public_uuid', $churchUuid)->value('id')
                        : null;
                    unset($personData['home_church_public_uuid']);
                }
                $person->fill($personData)->save();
            }

            if (isset($data['academic_profile'])) {
                $person->academicProfile->fill($data['academic_profile'])->save();
            }

            $person->load(['academicProfile', 'homeChurch']);
            $after = $this->resource($person);
            $this->audit($request, 'academic_person.updated', $person, $before['source_revision'], $after['source_revision'], [
                'changed_fields' => [
                    'person' => array_keys($data['person'] ?? []),
                    'academic_profile' => array_keys($data['academic_profile'] ?? []),
                ],
            ]);

            return $after;
        });
    }

    public function transition(string $publicUuid, string $transition, string $expectedRevision, array $data, Request $request): array
    {
        return DB::transaction(function () use ($publicUuid, $transition, $expectedRevision, $data, $request): array {
            $person = $this->lockedActivePerson($publicUuid);
            $before = $this->resource($person);
            $this->guardRevision($expectedRevision, $before['source_revision']);
            $from = $person->academicProfile->student_status;

            $attributes = match ($transition) {
                'current_student' => $this->currentStudentTransition($from),
                'alumni' => $this->alumniTransition($from, $data),
                'former_student' => $this->formerStudentTransition($from, $data),
                default => throw new AcademicPeopleIntegrationException(404, 'transition_not_found', 'Academic transition was not found.'),
            };

            $person->academicProfile->fill($attributes)->save();
            $person->load('academicProfile');
            $this->syncLifecycleRoles($person);
            $person->load(['academicProfile', 'homeChurch']);
            $after = $this->resource($person);
            $this->audit($request, 'academic_person.transitioned', $person, $before['source_revision'], $after['source_revision'], [
                'transition' => $transition,
                'from' => $from,
                'to' => $person->academicProfile->student_status,
                'completion_status' => $person->academicProfile->completion_status,
            ]);

            return $after;
        });
    }

    public function resource(Person $person): array
    {
        $person->loadMissing([
            'academicProfile',
            'homeChurch',
            'externalReferences' => fn ($query) => $query->where('source', self::MAVERICK_SOURCE),
        ]);
        $profile = $person->academicProfile;

        if (! $profile) {
            throw new AcademicPeopleIntegrationException(404, 'academic_person_not_found', 'Academic person was not found.');
        }

        $this->ensurePublicUuid($person);
        if ($person->homeChurch) {
            $this->ensurePublicUuid($person->homeChurch);
        }

        $updatedAt = collect([$person->updated_at, $profile->updated_at, $person->homeChurch?->updated_at])
            ->merge($person->externalReferences->pluck('updated_at'))
            ->filter()
            ->sortByDesc(fn ($date) => $date->getTimestamp())
            ->first();

        $payload = [
            'type' => 'academic_person',
            'id' => $person->public_uuid,
            'maverick_origin_ids' => $person->externalReferences
                ->where('source', self::MAVERICK_SOURCE)
                ->pluck('external_id')
                ->sort()
                ->values()
                ->all(),
            'record_state' => $profile->inactive_at ? 'inactive' : 'active',
            'merged_into' => null,
            'person' => [
                'first_name' => $person->first_name,
                // Sent only when set, so existing source revisions (and Maverick's If-Match values) stay valid.
                ...($person->legal_first_name !== null ? ['legal_first_name' => $person->legal_first_name] : []),
                'last_name' => $person->last_name,
                'email' => $person->email,
                'phone' => $person->phone,
                'gender' => $person->gender,
                'birthday' => $person->birthday?->toDateString(),
                'address_street' => $person->address_street,
                'address_city' => $person->address_city,
                'address_state' => $person->address_state,
                'address_zip' => $person->address_zip,
                'home_church' => $person->homeChurch ? [
                    'id' => $person->homeChurch->public_uuid,
                    'name' => $person->homeChurch->name,
                    'city' => $person->homeChurch->address_city,
                    'state' => $person->homeChurch->address_state,
                ] : null,
            ],
            'academic_profile' => [
                'student_status' => $this->studentStatus($profile->student_status),
                'student_status_issue' => $this->studentStatusIssue($profile->student_status),
                'pbc_grad_year' => $profile->pbc_grad_year,
                'major_studied' => $profile->major_studied,
                'completion_status' => $profile->completion_status,
                'inactive_at' => $profile->inactive_at?->utc()->toIso8601String(),
                'inactive_reason' => $profile->inactive_reason,
            ],
            'updated_at' => $updatedAt?->utc()->toIso8601String(),
        ];

        return array_merge(
            array_slice($payload, 0, 2, true),
            ['source_revision' => $this->revision($payload)],
            array_slice($payload, 2, null, true)
        );
    }

    private function mergedResource(PersonMerge $merge): array
    {
        $updatedAt = collect([$merge->merged_at, $merge->updated_at])
            ->filter()
            ->sortByDesc(fn ($date) => $date->getTimestamp())
            ->first();
        $payload = [
            'type' => 'academic_person',
            'id' => $merge->duplicate_public_uuid,
            'maverick_origin_ids' => [],
            'record_state' => 'merged',
            'merged_into' => $merge->survivor_public_uuid ? ['id' => $this->finalSurvivorUuid($merge->survivor_public_uuid)] : null,
            'person' => null,
            'academic_profile' => null,
            'updated_at' => $updatedAt?->utc()->toIso8601String(),
        ];

        return array_merge(
            array_slice($payload, 0, 2, true),
            ['source_revision' => $this->revision($payload)],
            array_slice($payload, 2, null, true)
        );
    }

    private function lockedActivePerson(string $publicUuid): Person
    {
        $person = Person::query()->where('public_uuid', $publicUuid)->lockForUpdate()->first();
        $profile = $person?->academicProfile()->lockForUpdate()->first();

        if (! $person || ! $profile) {
            throw new AcademicPeopleIntegrationException(404, 'academic_person_not_found', 'Academic person was not found.');
        }

        $person->setRelation('academicProfile', $profile);
        $person->load('homeChurch');

        if ($profile->inactive_at) {
            throw new AcademicPeopleIntegrationException(409, 'academic_person_inactive', 'Inactive academic people are read-only through this integration.');
        }

        return $person;
    }

    private function guardRevision(string $expected, string $actual): void
    {
        if (! hash_equals($actual, $expected)) {
            throw new AcademicPeopleIntegrationException(409, 'revision_conflict', 'Source revision does not match the current record.', [
                'current_source_revision' => $actual,
            ]);
        }
    }

    private function currentStudentTransition(?string $from): array
    {
        if ($from !== 'application_submitted') {
            $this->invalidTransition($from, 'current_student');
        }

        return ['student_status' => 'current_student', 'completion_status' => null];
    }

    private function alumniTransition(?string $from, array $data): array
    {
        if ($from !== 'current_student') {
            $this->invalidTransition($from, 'alumni');
        }

        return [
            'student_status' => 'alumni',
            'completion_status' => 'graduated',
            'pbc_grad_year' => $data['pbc_grad_year'],
        ];
    }

    private function formerStudentTransition(?string $from, array $data): array
    {
        if ($from !== 'current_student') {
            $this->invalidTransition($from, 'former_student');
        }

        return [
            'student_status' => 'former_student',
            'completion_status' => $data['completion_status'],
        ];
    }

    private function invalidTransition(?string $from, string $to): never
    {
        throw new AcademicPeopleIntegrationException(
            409,
            'invalid_academic_transition',
            "Academic status cannot transition from [{$from}] to [{$to}] through this endpoint."
        );
    }

    private function syncLifecycleRoles(Person $person, array $alsoDerived = []): void
    {
        $derived = [...self::LIFECYCLE_ROLES, ...$alsoDerived];
        $roles = $person->personRoles()->pluck('role')
            ->reject(fn (string $role) => in_array($role, $derived, true))
            ->merge($person->derivedRoles())
            ->unique()
            ->values()
            ->all();

        $person->syncRoles($roles);
    }

    private function audit(
        Request $request,
        string $action,
        Person $person,
        ?string $beforeRevision,
        ?string $afterRevision,
        array $changes
    ): void {
        /** @var IntegrationCredential $credential */
        $credential = $request->attributes->get('integration_credential');

        IntegrationApiAudit::query()->create([
            'integration_credential_id' => $credential->id,
            'person_id' => $person->id,
            'person_public_uuid' => $person->public_uuid,
            'request_id' => $request->attributes->get('integration_request_id'),
            'action' => $action,
            'before_revision' => $beforeRevision,
            'after_revision' => $afterRevision,
            'changes' => $changes,
        ]);
    }

    private function ensurePublicUuid(Person|Church $model): void
    {
        if ($model->public_uuid) {
            return;
        }

        $model->forceFill(['public_uuid' => (string) Str::uuid()])->saveQuietly();
    }

    private function normalizedFilters(array $filters): array
    {
        return [
            'population' => $filters['population'] ?? 'all',
            'state' => $filters['state'] ?? 'active',
            'student_status' => $filters['student_status'] ?? null,
            'updated_after' => isset($filters['updated_after'])
                ? Carbon::parse($filters['updated_after'])->utc()->format('Y-m-d H:i:s')
                : null,
            'per_page' => (int) ($filters['per_page'] ?? config('integrations.maverick_academic_people.default_page_size')),
            'cursor' => $filters['cursor'] ?? null,
        ];
    }

    private function encodeCursor(string $section, int $id, array $filters): string
    {
        $payload = $this->base64UrlEncode(json_encode([
            'version' => 1,
            'filters' => $this->filterHash($filters),
            'section' => $section,
            'id' => $id,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $signature = hash_hmac('sha256', $payload, (string) config('app.key'));

        return $payload.'.'.$signature;
    }

    private function decodeCursor(string $cursor, array $filters): array
    {
        if (! preg_match('/^([A-Za-z0-9_-]+)\.([a-f0-9]{64})$/', $cursor, $matches)) {
            throw new UnexpectedValueException('Malformed integration cursor.');
        }

        $expectedSignature = hash_hmac('sha256', $matches[1], (string) config('app.key'));
        if (! hash_equals($expectedSignature, $matches[2])) {
            throw new UnexpectedValueException('Invalid integration cursor signature.');
        }

        try {
            $decoded = json_decode($this->base64UrlDecode($matches[1]), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new UnexpectedValueException('Invalid integration cursor payload.');
        }

        if (! is_array($decoded)
            || ($decoded['version'] ?? null) !== 1
            || ! in_array($decoded['section'] ?? null, ['people', 'merges'], true)
            || ! is_int($decoded['id'] ?? null)
            || $decoded['id'] < 1
            || ! is_string($decoded['filters'] ?? null)
            || ! hash_equals($this->filterHash($filters), $decoded['filters'])) {
            throw new UnexpectedValueException('Integration cursor does not match this query.');
        }

        return $decoded;
    }

    private function filterHash(array $filters): string
    {
        unset($filters['cursor']);

        return hash('sha256', json_encode($filters, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        if ($decoded === false) {
            throw new UnexpectedValueException('Invalid integration cursor encoding.');
        }

        return $decoded;
    }

    private function studentStatus(?string $status): string
    {
        return in_array($status, self::STUDENT_STATUSES, true) ? $status : 'unknown';
    }

    private function studentStatusIssue(?string $status): ?array
    {
        if (in_array($status, self::STUDENT_STATUSES, true)) {
            return null;
        }

        return [
            'code' => $status === null || trim($status) === '' ? 'missing' : 'unsupported',
            'source_value' => $status === null || trim($status) === '' ? null : $status,
        ];
    }

    private function finalSurvivorUuid(string $publicUuid): string
    {
        $visited = [];

        while (! isset($visited[$publicUuid])) {
            $visited[$publicUuid] = true;
            $next = PersonMerge::query()
                ->where('duplicate_public_uuid', $publicUuid)
                ->value('survivor_public_uuid');

            if (! is_string($next) || $next === '') {
                break;
            }

            $publicUuid = $next;
        }

        return $publicUuid;
    }

    private function revision(array $payload): string
    {
        return 'sha256:'.hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}
