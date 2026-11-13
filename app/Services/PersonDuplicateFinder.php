<?php

namespace App\Services;

use App\Models\Person;
use App\Models\PersonDuplicateDecision;
use App\Support\PersonPhone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PersonDuplicateFinder
{
    protected array $peopleCache = [];

    protected array $groupsCache = [];

    protected const MIN_DUPLICATE_SCORE = 25;

    protected const MAX_CANDIDATE_BLOCK_SIZE = 50;

    protected const MAX_PROBE_CANDIDATES = 500;

    protected const KEY_WEIGHTS = [
        'email' => 55,
        'mobile_phone' => 45,
        'phone' => 40,
        'home_phone' => 10,
        'cross_phone' => 20,
        'name_birthday' => 60,
        'similar_name_birthday' => 60,
        'similar_name' => 30,
        'name_church' => 25,
        'name' => 25,
    ];

    protected const KEY_LABELS = [
        'email' => 'same email',
        'mobile_phone' => 'same mobile phone',
        'phone' => 'same phone',
        'home_phone' => 'same home phone',
        'cross_phone' => 'same number with different phone types',
        'name_birthday' => 'same name and birthday',
        'similar_name_birthday' => 'similar name and birthday',
        'similar_name' => 'similar normalized name',
        'name_church' => 'same name and church',
        'name' => 'same normalized name',
    ];

    protected const INVALID_CONTACT_VALUES = [
        'blank',
        'didntprovideone',
        'na',
        'noemail',
        'none',
        'notgiven',
        'null',
        'unknown',
    ];

    public function paginatedGroups(int $perPage = 20, ?int $page = null, array $options = []): LengthAwarePaginator
    {
        $groups = $this->groups(withDetails: false);
        $page ??= Paginator::resolveCurrentPage();
        $pageGroups = $this->hydrateGroups($groups->forPage($page, $perPage)->values());

        return new Paginator(
            $pageGroups,
            $groups->count(),
            $perPage,
            $page,
            $options
        );
    }

    public function groups(bool $includeDismissed = false, bool $withDetails = true): Collection
    {
        $cacheKey = $this->groupCacheKey($includeDismissed, $withDetails);

        if (array_key_exists($cacheKey, $this->groupsCache)) {
            return $this->groupsCache[$cacheKey];
        }

        $people = $this->people($withDetails);
        $pairMatches = $this->candidatePairMatches($people);
        $components = $this->components($pairMatches);
        $dismissedKeys = $includeDismissed ? collect() : $this->dismissedGroupKeys();
        $peopleById = $people->keyBy('id');

        $groups = collect($components)
            ->map(function (array $ids) use ($pairMatches, $peopleById) {
                $ids = collect($ids)->sort()->values()->all();
                $groupPeople = collect($ids)
                    ->map(fn (int $id) => $peopleById->get($id))
                    ->filter()
                    ->sortBy([
                        ['last_name', 'asc'],
                        ['first_name', 'asc'],
                        ['id', 'asc'],
                    ])
                    ->values();

                $signals = $this->signalsFor($ids, $pairMatches);
                $score = $this->scoreFor($ids, $pairMatches);

                return [
                    'key' => $this->groupKey($ids),
                    'person_ids' => $ids,
                    'people' => $groupPeople,
                    'score' => min(100, $score),
                    'confidence' => $this->confidence(min(100, $score)),
                    'signals' => $signals,
                    'primary_name' => $this->primaryName($groupPeople),
                    'updated_at' => $groupPeople->max('updated_at'),
                ];
            })
            ->reject(fn (array $group) => $dismissedKeys->contains($group['key']))
            ->sortByDesc(fn (array $group) => sprintf('%03d-%03d-%s', $group['score'], count($group['person_ids']), $group['primary_name']))
            ->values();

        $this->groupsCache[$cacheKey] = $groups;

        return $groups;
    }

    public function findGroup(string $groupKey, bool $includeDismissed = true): ?array
    {
        $group = $this->groups($includeDismissed, false)->firstWhere('key', $groupKey);

        if (! $group) {
            return null;
        }

        return $this->hydrateGroups(collect([$group]))->first();
    }

    public function summary(): array
    {
        $groups = $this->groupsCache[$this->groupCacheKey(false, true)] ?? $this->groups(withDetails: false);

        return [
            'groups' => $groups->count(),
            'people' => $groups->pluck('person_ids')->flatten()->unique()->count(),
            'high_confidence' => $groups->where('confidence', 'High')->count(),
            'dismissed' => $this->dismissedGroupKeys()->count(),
        ];
    }

    /**
     * Score stored people against an unsaved probe using the same blocking
     * keys, name rules, and signal weights as duplicate review.
     *
     * @return Collection<int, array{person: Person, score: int, confidence: string, signals: array}>
     */
    public function candidatesFor(Person $probe, int $limit): Collection
    {
        $fingerprint = $this->duplicateFingerprint($probe);
        $probeKeys = $this->blockingKeysFor($fingerprint);

        if ($probeKeys === []) {
            return collect();
        }

        return $this->probeCandidateQuery($probe, $fingerprint)
            ->get()
            ->map(function (Person $person) use ($fingerprint, $probeKeys): ?array {
                $candidate = $this->duplicateFingerprint($person);

                if (array_intersect($probeKeys, $this->blockingKeysFor($candidate)) === []) {
                    return null;
                }

                $match = $this->matchPair($fingerprint, $candidate);

                if ($match === null) {
                    return null;
                }

                return [
                    'person' => $person,
                    'score' => $match['score'],
                    'confidence' => $this->confidence($match['score']),
                    'signals' => collect($match['signals'])->sortByDesc('weight')->values()->all(),
                ];
            })
            ->filter()
            ->sortBy([
                ['score', 'desc'],
                fn (array $left, array $right) => count($right['signals']) <=> count($left['signals']),
                fn (array $left, array $right) => $left['person']->id <=> $right['person']->id,
            ])
            ->take($limit)
            ->values();
    }

    protected function probeCandidateQuery(Person $probe, array $fingerprint): Builder
    {
        return Person::query()
            ->select(['id', 'public_uuid', 'first_name', 'legal_first_name', 'last_name', 'email', 'phone', 'mobile_phone', 'home_phone', 'preferred_phone_type', 'birthday', 'home_church_id', 'address_city', 'address_state'])
            ->where(function (Builder $query) use ($probe, $fingerprint): void {
                if ($fingerprint['full_name'] !== null) {
                    // Either side may hold a legal first name (Raymond) beside the name the person goes by (Max).
                    $firstNames = array_values(array_filter([$fingerprint['first_name'], $fingerprint['legal_first_name']]));
                    $query->orWhere(fn (Builder $name) => $name
                        ->where(fn (Builder $first) => $first
                            ->whereRaw($this->normalizedNameSql('first_name').' IN ('.implode(', ', array_fill(0, count($firstNames), '?')).')', $firstNames)
                            ->orWhereRaw($this->normalizedNameSql('legal_first_name').' IN ('.implode(', ', array_fill(0, count($firstNames), '?')).')', $firstNames))
                        ->whereRaw($this->normalizedNameSql('last_name').' = ?', [$fingerprint['last_name']]));
                }

                if ($fingerprint['email'] !== null) {
                    $query->orWhereRaw('LOWER(TRIM(email)) = ?', [$fingerprint['email']]);
                }

                foreach (PersonPhone::numbers($probe) as $phone) {
                    $query->orWhere(fn (Builder $phoneQuery) => PersonPhone::whereMatches($phoneQuery, $phone));
                }

                if ($fingerprint['birthday'] !== null) {
                    $query->orWhereDate('birthday', $fingerprint['birthday']);
                }
            })
            ->when($probe->exists, fn (Builder $query) => $query->whereKeyNot($probe->getKey()))
            ->orderBy('id')
            ->limit(self::MAX_PROBE_CANDIDATES);
    }

    protected function normalizedNameSql(string $column): string
    {
        return "LOWER(REPLACE(REPLACE(REPLACE(REPLACE({$column}, ' ', ''), '-', ''), '''', ''), '.', ''))";
    }

    public function groupKey(array $personIds): string
    {
        $ids = collect($personIds)->map(fn (mixed $id) => (int) $id)->sort()->values()->join('-');

        return sha1($ids);
    }

    protected function people(bool $withDetails = true): EloquentCollection
    {
        $cacheKey = $withDetails ? 'details' : 'summary';

        if (array_key_exists($cacheKey, $this->peopleCache)) {
            return $this->peopleCache[$cacheKey];
        }

        $query = Person::query()
            ->select(['id', 'first_name', 'legal_first_name', 'last_name', 'email', 'phone', 'mobile_phone', 'home_phone', 'preferred_phone_type', 'birthday', 'home_church_id', 'updated_at'])
            ->orderBy('last_name')
            ->orderBy('first_name');

        if (! $withDetails) {
            return $this->peopleCache[$cacheKey] = $query->get();
        }

        return $this->peopleCache[$cacheKey] = $query
            ->with([
                'homeChurch:id,name,senior_pastor_id,pastor,address_city,address_state',
                'homeChurch.seniorPastor:id,first_name,last_name',
                'personRoles:id,person_id,role',
                'recruitingProfile:id,person_id,engagement_stage,hs_grad_year,inactive_at,inactive_reason',
                'academicProfile:id,person_id,student_status,pbc_grad_year,completion_status',
                'ministryProfile:id,person_id,primary_role',
                'guestSpeakerProfile:id,person_id',
                'tags:id,name,slug,type,status',
            ])
            ->withCount([
                'activityTargets',
                'churchAffiliations',
                'eventAttendances',
                'eventSpeakers',
                'externalReferences',
                'householdMemberships',
                'notes',
                'relationships',
                'relatedRelationships',
                'tags',
            ])
            ->get();
    }

    protected function hydrateGroups(Collection $groups): Collection
    {
        if ($groups->isEmpty()) {
            return $groups;
        }

        $people = Person::query()
            ->whereIn('id', $groups->pluck('person_ids')->flatten()->unique()->all())
            ->with([
                'homeChurch:id,name,senior_pastor_id,pastor,address_city,address_state',
                'homeChurch.seniorPastor:id,first_name,last_name',
                'personRoles:id,person_id,role',
                'recruitingProfile:id,person_id,engagement_stage,hs_grad_year,inactive_at,inactive_reason',
                'academicProfile:id,person_id,student_status,pbc_grad_year,completion_status',
                'ministryProfile:id,person_id,primary_role',
                'guestSpeakerProfile:id,person_id',
                'tags:id,name,slug,type,status',
                'spouse:id,first_name,last_name',
            ])
            ->withCount([
                'activityTargets',
                'churchAffiliations',
                'eventAttendances',
                'eventSpeakers',
                'externalReferences',
                'householdMemberships',
                'notes',
                'relationships',
                'relatedRelationships',
                'tags',
            ])
            ->get()
            ->keyBy('id');

        return $groups
            ->map(function (array $group) use ($people) {
                $group['people'] = collect($group['person_ids'])
                    ->map(fn (int $id) => $people->get($id))
                    ->filter()
                    ->sortBy([
                        ['last_name', 'asc'],
                        ['first_name', 'asc'],
                        ['id', 'asc'],
                    ])
                    ->values();

                $group['primary_name'] = $this->primaryName($group['people']);
                $group['updated_at'] = $group['people']->max('updated_at');

                return $group;
            });
    }

    protected function groupCacheKey(bool $includeDismissed, bool $withDetails): string
    {
        return ($includeDismissed ? 'with-dismissed' : 'open').($withDetails ? ':details' : ':summary');
    }

    protected function candidatePairMatches(EloquentCollection $people): array
    {
        $fingerprints = [];
        $blocks = [];

        foreach ($people as $person) {
            $fingerprint = $this->duplicateFingerprint($person);
            $fingerprints[$person->id] = $fingerprint;

            foreach ($this->blockingKeysFor($fingerprint) as $key) {
                $blocks[$key] ??= [];
                $blocks[$key][] = $person->id;
            }
        }

        $seenPairs = [];
        $matches = [];

        foreach ($blocks as $ids) {
            $ids = collect($ids)->unique()->sort()->values()->all();

            if (count($ids) < 2 || count($ids) > self::MAX_CANDIDATE_BLOCK_SIZE) {
                continue;
            }

            for ($left = 0; $left < count($ids); $left++) {
                for ($right = $left + 1; $right < count($ids); $right++) {
                    $pairKey = $this->pairKey($ids[$left], $ids[$right]);

                    if (isset($seenPairs[$pairKey])) {
                        continue;
                    }

                    $seenPairs[$pairKey] = true;
                    $match = $this->matchPair($fingerprints[$ids[$left]], $fingerprints[$ids[$right]]);

                    if ($match !== null) {
                        $matches[$pairKey] = $match;
                    }
                }
            }
        }

        return $matches;
    }

    protected function duplicateFingerprint(Person $person): array
    {
        $firstName = $this->normalizedNamePart($person->first_name);
        $legalFirstName = $this->normalizedNamePart($person->legal_first_name);
        $lastName = $this->normalizedNamePart($person->last_name);
        $fullName = $this->normalizedFullName($person);
        $legalFullName = $fullName !== null && $this->isUsableNamePart($legalFirstName) && $legalFirstName !== $firstName
            ? $legalFirstName.'|'.$lastName
            : null;

        return [
            'id' => (int) $person->id,
            'first_name' => $firstName,
            'legal_first_name' => $legalFullName !== null ? $legalFirstName : null,
            'last_name' => $lastName,
            'full_name' => $fullName,
            'legal_full_name' => $legalFullName,
            'birthday' => $person->birthday?->toDateString(),
            'church_id' => $person->home_church_id ? (int) $person->home_church_id : null,
            'email' => $this->normalizedEmail($person->email),
            'phones' => $this->classifiedPhones($person),
        ];
    }

    protected function blockingKeysFor(array $person): array
    {
        $keys = [];

        if ($person['full_name'] !== null) {
            $keys[] = 'name:'.$person['full_name'];
        }

        if (($person['legal_full_name'] ?? null) !== null) {
            $keys[] = 'name:'.$person['legal_full_name'];
        }

        if ($person['email'] !== null) {
            $keys[] = 'email:'.$person['email'];
        }

        foreach (array_keys($person['phones']) as $phone) {
            $keys[] = 'phone:'.$phone;
        }

        if ($person['birthday'] !== null) {
            if ($this->isUsableNamePart($person['first_name'])) {
                $keys[] = 'first_birthday:'.$person['first_name'].'|'.$person['birthday'];
            }

            if ($this->isUsableNamePart($person['last_name'])) {
                $keys[] = 'last_birthday:'.$person['last_name'].'|'.$person['birthday'];
            }
        }

        return collect($keys)->unique()->values()->all();
    }

    protected function matchPair(array $left, array $right): ?array
    {
        $sharedName = $this->sharedFullName($left, $right);
        $sameName = $sharedName !== null;
        $similarName = ! $sameName && $this->similarNames($left, $right);
        $nameCompatible = $sameName || $similarName;

        if (! $nameCompatible) {
            return null;
        }

        $signals = [];

        if ($sameName) {
            $signals[] = $this->signal('name', $sharedName);
        } else {
            $signals[] = $this->signal('similar_name', $left['full_name'].'|'.$right['full_name']);
        }

        $sameBirthday = $left['birthday'] !== null && $left['birthday'] === $right['birthday'];
        $sameEmail = $left['email'] !== null && $left['email'] === $right['email'];
        $phoneMatch = $this->matchingPhone($left['phones'], $right['phones']);

        if ($sameBirthday) {
            $signals[] = $sameName
                ? $this->signal('name_birthday', $sharedName.'|'.$left['birthday'])
                : $this->signal('similar_name_birthday', $left['full_name'].'|'.$right['full_name'].'|'.$left['birthday']);
        }

        if ($sameName && $left['church_id'] !== null && $left['church_id'] === $right['church_id']) {
            $signals[] = $this->signal('name_church', $sharedName.'|'.$left['church_id']);
        }

        if ($sameEmail) {
            $signals[] = $this->signal('email', $left['email']);
        }

        if ($phoneMatch && ($sameName || $sameBirthday || $sameEmail)) {
            $signals[] = $this->signal($phoneMatch['type'], $phoneMatch['value']);
        }

        $score = collect($signals)->sum(fn (array $signal) => $signal['weight']);

        if ($score < self::MIN_DUPLICATE_SCORE) {
            return null;
        }

        return [
            'ids' => [$left['id'], $right['id']],
            'score' => min(100, $score),
            'signals' => $signals,
        ];
    }

    protected function components(array $pairMatches): array
    {
        $adjacent = [];

        foreach ($pairMatches as $match) {
            [$leftId, $rightId] = $match['ids'];
            $adjacent[$leftId] ??= [];
            $adjacent[$rightId] ??= [];
            $adjacent[$leftId][] = $rightId;
            $adjacent[$rightId][] = $leftId;
        }

        $seen = [];
        $components = [];

        foreach (array_keys($adjacent) as $startId) {
            if (isset($seen[$startId])) {
                continue;
            }

            $stack = [$startId];
            $component = [];

            while ($stack !== []) {
                $id = array_pop($stack);

                if (isset($seen[$id])) {
                    continue;
                }

                $seen[$id] = true;
                $component[] = $id;

                foreach ($adjacent[$id] ?? [] as $nextId) {
                    if (! isset($seen[$nextId])) {
                        $stack[] = $nextId;
                    }
                }
            }

            if (count($component) > 1) {
                $components[] = $component;
            }
        }

        return $components;
    }

    protected function scoreFor(array $ids, array $pairMatches): int
    {
        $idLookup = array_flip($ids);

        return collect($pairMatches)
            ->filter(fn (array $match) => isset($idLookup[$match['ids'][0]], $idLookup[$match['ids'][1]]))
            ->max('score') ?? 0;
    }

    protected function signalsFor(array $ids, array $pairMatches): array
    {
        $idLookup = array_flip($ids);

        return collect($pairMatches)
            ->filter(fn (array $match) => isset($idLookup[$match['ids'][0]], $idLookup[$match['ids'][1]]))
            ->flatMap(fn (array $match) => $match['signals'])
            ->unique('type')
            ->sortByDesc('weight')
            ->values()
            ->all();
    }

    protected function dismissedGroupKeys(): Collection
    {
        return PersonDuplicateDecision::query()
            ->where('decision', PersonDuplicateDecision::DECISION_DISMISSED)
            ->pluck('group_key');
    }

    protected function normalizedFullName(Person $person): ?string
    {
        $first = $this->normalizedNamePart($person->first_name);
        $last = $this->normalizedNamePart($person->last_name);

        if (! $this->isUsableNamePart($first) || ! $this->isUsableNamePart($last)) {
            return null;
        }

        return $first.'|'.$last;
    }

    protected function normalizedNamePart(?string $value): string
    {
        return Str::of((string) $value)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->toString();
    }

    protected function normalizedEmail(?string $value): ?string
    {
        $email = Str::lower(trim((string) $value));
        $normalized = $this->normalizedContactValue($email);

        if ($email === '' || in_array($normalized, self::INVALID_CONTACT_VALUES, true)) {
            return null;
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    protected function normalizedPhone(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);

        if (strlen($digits) < 7 || count(array_unique(str_split($digits))) === 1) {
            return null;
        }

        return $digits;
    }

    protected function classifiedPhones(Person $person): array
    {
        $phones = [];
        $preferredType = $person->getAttribute('preferred_phone_type');

        foreach (PersonPhone::numbers($person) as $field => $rawValue) {
            $value = $this->normalizedPhone($rawValue);
            if ($value === null) {
                continue;
            }

            $type = match ($field) {
                'mobile_phone' => 'mobile_phone',
                'home_phone' => 'home_phone',
                default => in_array($preferredType, ['mobile', 'home'], true) ? $preferredType.'_phone' : 'phone',
            };
            $phones[$value] = $this->strongerPhoneType($phones[$value] ?? null, $type);
        }

        return $phones;
    }

    protected function matchingPhone(array $left, array $right): ?array
    {
        $matches = array_intersect_key($left, $right);

        if ($matches === []) {
            return null;
        }

        $rank = ['mobile_phone' => 4, 'phone' => 3, 'cross_phone' => 2, 'home_phone' => 1];
        $candidates = [];
        foreach (array_keys($matches) as $value) {
            $leftType = $left[$value];
            $rightType = $right[$value];
            $type = $leftType === $rightType
                ? $leftType
                : (in_array($leftType, ['mobile_phone', 'home_phone'], true) && in_array($rightType, ['mobile_phone', 'home_phone'], true) ? 'cross_phone' : 'phone');
            $candidates[] = ['type' => $type, 'value' => $value, 'rank' => $rank[$type]];
        }

        return collect($candidates)->sortByDesc('rank')->first();
    }

    protected function strongerPhoneType(?string $left, string $right): string
    {
        $rank = ['mobile_phone' => 4, 'phone' => 3, 'cross_phone' => 2, 'home_phone' => 1];

        return ($rank[$right] ?? 0) > ($rank[$left] ?? 0) ? $right : ($left ?? $right);
    }

    protected function normalizedContactValue(?string $value): string
    {
        return Str::of((string) $value)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->toString();
    }

    protected function isUsableNamePart(?string $value): bool
    {
        return $value !== null && $value !== '' && ! in_array($value, self::INVALID_CONTACT_VALUES, true);
    }

    /**
     * The full name both people share, counting a legal first name on either side.
     */
    protected function sharedFullName(array $left, array $right): ?string
    {
        $leftNames = array_filter([$left['full_name'], $left['legal_full_name'] ?? null]);
        $rightNames = array_filter([$right['full_name'], $right['legal_full_name'] ?? null]);

        return array_values(array_intersect($leftNames, $rightNames))[0] ?? null;
    }

    protected function similarNames(array $left, array $right): bool
    {
        if (! $this->isUsableNamePart($left['first_name'])
            || ! $this->isUsableNamePart($right['first_name'])
            || ! $this->isUsableNamePart($left['last_name'])
            || ! $this->isUsableNamePart($right['last_name'])) {
            return false;
        }

        return ($left['first_name'] === $right['first_name'] && $this->withinDistance($left['last_name'], $right['last_name'], 2, 4))
            || ($left['last_name'] === $right['last_name'] && $this->withinDistance($left['first_name'], $right['first_name'], 1, 4));
    }

    protected function withinDistance(string $left, string $right, int $distance, int $minimumLength): bool
    {
        return min(strlen($left), strlen($right)) >= $minimumLength
            && levenshtein($left, $right) <= $distance;
    }

    protected function signal(string $type, string $value): array
    {
        return [
            'type' => $type,
            'label' => self::KEY_LABELS[$type] ?? str($type)->replace('_', ' ')->toString(),
            'value' => $value,
            'weight' => self::KEY_WEIGHTS[$type] ?? 10,
        ];
    }

    protected function pairKey(int $leftId, int $rightId): string
    {
        return min($leftId, $rightId).':'.max($leftId, $rightId);
    }

    protected function confidence(int $score): string
    {
        return match (true) {
            $score >= 70 => 'High',
            $score >= 40 => 'Medium',
            default => 'Low',
        };
    }

    protected function primaryName(Collection $people): string
    {
        $person = $people->first();

        return $person?->full_name ?: 'Duplicate group';
    }
}
