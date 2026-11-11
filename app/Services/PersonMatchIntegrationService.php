<?php

namespace App\Services;

use App\Models\Church;
use App\Models\Person;
use App\Support\PersonPhone;

class PersonMatchIntegrationService
{
    public const DEFAULT_LIMIT = 5;

    public const MAX_LIMIT = 10;

    public function __construct(private readonly PersonDuplicateFinder $finder) {}

    /**
     * Rank existing Bridge people (with or without an academic profile)
     * against applicant details. The probe is never saved, and candidates
     * expose only identity hints a coordinator needs to confirm a match:
     * never contact details, addresses, or internal IDs.
     */
    public function match(array $person, int $limit): array
    {
        $probe = new Person;
        $probe->forceFill([
            'first_name' => $person['first_name'],
            'last_name' => $person['last_name'],
            'email' => $person['email'] ?? null,
            'phone' => PersonPhone::normalize($person['phone'] ?? null),
            'birthday' => $person['birthday'] ?? null,
            'home_church_id' => isset($person['home_church_public_uuid'])
                ? Church::query()->where('public_uuid', $person['home_church_public_uuid'])->value('id')
                : null,
        ]);

        $candidates = $this->finder->candidatesFor($probe, $limit)
            ->filter(fn (array $candidate) => filled($candidate['person']->public_uuid))
            ->values();

        $churches = Church::query()
            ->whereIn('id', $candidates->pluck('person.home_church_id')->filter()->unique()->all())
            ->get(['id', 'public_uuid', 'name', 'address_city', 'address_state'])
            ->keyBy('id');

        return $candidates
            ->map(function (array $candidate) use ($churches): array {
                /** @var Person $match */
                $match = $candidate['person'];
                $church = $match->home_church_id ? $churches->get($match->home_church_id) : null;

                return [
                    'id' => $match->public_uuid,
                    'display_name' => $match->full_name,
                    'city' => $this->cityLabel($match->address_city, $match->address_state),
                    'birth_year' => $match->birthday?->year,
                    'church' => $church && $church->public_uuid ? [
                        'id' => $church->public_uuid,
                        'name' => $church->name,
                        'city' => $church->address_city,
                        'state' => $church->address_state,
                    ] : null,
                    'score' => $candidate['score'],
                    'signals' => collect($candidate['signals'])
                        ->map(fn (array $signal) => [
                            'type' => $signal['type'],
                            'label' => $signal['label'],
                        ])
                        ->values()
                        ->all(),
                ];
            })
            ->all();
    }

    private function cityLabel(?string $city, ?string $state): ?string
    {
        $label = collect([trim((string) $city), trim((string) $state)])->filter()->join(', ');

        return $label === '' ? null : $label;
    }
}
