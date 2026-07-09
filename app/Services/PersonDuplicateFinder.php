<?php

namespace App\Services;

use App\Models\Person;
use App\Models\PersonDuplicateDecision;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PersonDuplicateFinder
{
    protected ?EloquentCollection $peopleCache = null;

    protected array $groupsCache = [];

    protected const KEY_WEIGHTS = [
        'email' => 55,
        'phone' => 50,
        'name_birthday' => 45,
        'name_church' => 35,
        'name' => 25,
    ];

    protected const KEY_LABELS = [
        'email' => 'same email',
        'phone' => 'same phone',
        'name_birthday' => 'same name and birthday',
        'name_church' => 'same name and church',
        'name' => 'same normalized name',
    ];

    public function paginatedGroups(int $perPage = 20, ?int $page = null, array $options = []): LengthAwarePaginator
    {
        $groups = $this->groups();
        $page ??= Paginator::resolveCurrentPage();

        return new Paginator(
            $groups->forPage($page, $perPage)->values(),
            $groups->count(),
            $perPage,
            $page,
            $options
        );
    }

    public function groups(bool $includeDismissed = false): Collection
    {
        if (array_key_exists($includeDismissed ? 'with-dismissed' : 'open', $this->groupsCache)) {
            return $this->groupsCache[$includeDismissed ? 'with-dismissed' : 'open'];
        }

        $people = $this->people();
        $keysByPerson = [];
        $peopleByKey = [];

        foreach ($people as $person) {
            $keysByPerson[$person->id] = $this->keysFor($person);

            foreach ($keysByPerson[$person->id] as $key) {
                $peopleByKey[$key] ??= [];
                $peopleByKey[$key][] = $person->id;
            }
        }

        $duplicateKeys = collect($peopleByKey)
            ->map(fn (array $ids) => collect($ids)->unique()->values()->all())
            ->filter(fn (array $ids) => count($ids) > 1);

        $components = $this->components($duplicateKeys);
        $dismissedKeys = $includeDismissed ? collect() : $this->dismissedGroupKeys();
        $peopleById = $people->keyBy('id');

        $groups = collect($components)
            ->map(function (array $ids) use ($duplicateKeys, $keysByPerson, $peopleById) {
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

                $signals = $this->signalsFor($ids, $duplicateKeys, $keysByPerson);
                $score = collect($signals)->sum(fn (array $signal) => $signal['weight']);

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

        $this->groupsCache[$includeDismissed ? 'with-dismissed' : 'open'] = $groups;

        return $groups;
    }

    public function findGroup(string $groupKey, bool $includeDismissed = true): ?array
    {
        return $this->groups($includeDismissed)->firstWhere('key', $groupKey);
    }

    public function summary(): array
    {
        $groups = $this->groups();

        return [
            'groups' => $groups->count(),
            'people' => $groups->pluck('person_ids')->flatten()->unique()->count(),
            'high_confidence' => $groups->where('confidence', 'High')->count(),
            'dismissed' => $this->dismissedGroupKeys()->count(),
        ];
    }

    public function groupKey(array $personIds): string
    {
        $ids = collect($personIds)->map(fn (mixed $id) => (int) $id)->sort()->values()->join('-');

        return sha1($ids);
    }

    protected function people(): EloquentCollection
    {
        return $this->peopleCache ??= Person::query()
            ->with([
                'homeChurch:id,name,pastor,address_city,address_state',
                'personRoles:id,person_id,role',
                'recruitingProfile:id,person_id,engagement_stage,hs_grad_year,inactive_at,inactive_reason',
                'academicProfile:id,person_id,student_status,pbc_grad_year',
                'ministryProfile:id,person_id,primary_role',
                'guestSpeakerProfile:id,person_id',
                'tags:id,name,slug,type,status',
            ])
            ->withCount([
                'activityTargets',
                'churchAffiliations',
                'externalReferences',
                'householdMemberships',
                'notes',
            ])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }

    protected function keysFor(Person $person): array
    {
        $name = $this->normalizedFullName($person);
        $keys = [];

        if (filled($person->email)) {
            $keys[] = 'email:'.Str::lower(trim($person->email));
        }

        if ($phone = $this->normalizedPhone($person->phone)) {
            $keys[] = 'phone:'.$phone;
        }

        if ($name !== null) {
            $keys[] = 'name:'.$name;

            if ($person->birthday) {
                $keys[] = 'name_birthday:'.$name.'|'.$person->birthday->toDateString();
            }

            if ($person->home_church_id) {
                $keys[] = 'name_church:'.$name.'|'.$person->home_church_id;
            }
        }

        return collect($keys)->unique()->values()->all();
    }

    protected function components(Collection $duplicateKeys): array
    {
        $adjacent = [];

        foreach ($duplicateKeys as $ids) {
            $firstId = $ids[0];
            $adjacent[$firstId] ??= [];

            foreach (array_slice($ids, 1) as $id) {
                $adjacent[$firstId][] = $id;
                $adjacent[$id] ??= [];
                $adjacent[$id][] = $firstId;
            }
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

    protected function signalsFor(array $ids, Collection $duplicateKeys, array $keysByPerson): array
    {
        return $duplicateKeys
            ->filter(fn (array $keyIds) => collect($keyIds)->intersect($ids)->count() > 1)
            ->keys()
            ->map(function (string $key) {
                $type = Str::before($key, ':');

                return [
                    'type' => $type,
                    'label' => self::KEY_LABELS[$type] ?? str($type)->replace('_', ' ')->toString(),
                    'value' => Str::after($key, ':'),
                    'weight' => self::KEY_WEIGHTS[$type] ?? 10,
                ];
            })
            ->unique('label')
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

        if ($first === '' || $last === '') {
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

    protected function normalizedPhone(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);

        return strlen($digits) >= 7 ? $digits : null;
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
