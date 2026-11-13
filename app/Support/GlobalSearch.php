<?php

namespace App\Support;

use App\Models\Church;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class GlobalSearch
{
    public function search(string $query, int $peopleLimit = 8, int $churchLimit = 8, ?User $user = null): Collection
    {
        $query = trim($query);

        if ($query === '') {
            return collect();
        }

        return collect($this->searchPeople($query, $peopleLimit, $user))
            ->merge(collect($this->searchChurches($query, $churchLimit, $user)))
            ->sortByDesc('score')
            ->values();
    }

    protected function searchPeople(string $query, int $limit, ?User $user = null): Collection
    {
        $like = '%'.$query.'%';

        return Person::query()
            ->when($user, fn ($builder) => $builder->visibleToUser($user))
            ->with(['homeChurch.seniorPastor', 'personRoles'])
            ->where(function ($builder) use ($query, $like) {
                $builder
                    ->searchNameContact($query)
                    ->orWhereHas('homeChurch', function ($churchQuery) use ($like) {
                        $churchQuery->where('name', 'like', $like);
                    });
            })
            ->limit(40)
            ->get()
            ->map(fn (Person $person) => $this->mapPersonResult($person, $query))
            ->filter()
            ->sortByDesc('score')
            ->take($limit)
            ->values();
    }

    protected function searchChurches(string $query, int $limit, ?User $user = null): Collection
    {
        if ($user && ! $user->can(PermissionCatalog::CHURCHES_VIEW)) {
            return collect();
        }

        return Church::query()
            ->search($query)
            ->limit(40)
            ->with('seniorPastor')
            ->get()
            ->map(fn (Church $church) => $this->mapChurchResult($church, $query))
            ->filter()
            ->sortByDesc('score')
            ->take($limit)
            ->values();
    }

    protected function mapPersonResult(Person $person, string $query): ?array
    {
        $fullName = $person->full_name;
        $maidenFullName = $person->maiden_name ? trim($person->first_name.' '.$person->maiden_name) : null;
        $maidenNameReversed = $person->maiden_name ? trim($person->maiden_name.', '.$person->first_name) : null;
        $match = $this->bestMatch($query, [
            'name' => $fullName,
            'legal name' => $person->legal_first_name ? $person->legal_full_name : null,
            'maiden name' => $person->maiden_name,
            'maiden full name' => $maidenFullName,
            'maiden name reversed' => $maidenNameReversed,
            'email' => $person->email,
            'phone' => $person->formatted_phone,
            'church' => $person->homeChurch?->display_name,
        ]);

        if (! $match) {
            return null;
        }

        $subtitleParts = collect([
            collect($person->roles)->join(', ') ?: null,
            $person->homeChurch?->display_name,
            $person->legal_first_name ? 'Legal name: '.$person->legal_full_name : null,
            $person->maiden_name ? 'Maiden name: '.$person->maiden_name : null,
            $person->email,
        ])->filter()->values();

        return [
            'type' => 'person',
            'id' => $person->id,
            'url' => route('people.show', $person),
            'title' => $fullName,
            'title_html' => $this->highlight($fullName, $query),
            'subtitle' => $subtitleParts->join(' · '),
            'subtitle_html' => $this->highlight($subtitleParts->join(' · '), $query),
            'match_context' => 'Matched on '.$match['field'],
            'score' => $match['score'],
            'icon' => strtoupper(substr($person->first_name ?: $person->last_name ?: 'P', 0, 1).substr($person->last_name ?: '', 0, 1)),
            'badge' => 'Person',
        ];
    }

    protected function mapChurchResult(Church $church, string $query): ?array
    {
        $location = collect([$church->address_city, $church->address_state])->filter()->join(', ');
        $match = $this->bestMatch($query, [
            'church name' => $church->name,
            'pastor' => $church->seniorPastor?->full_name ?: $church->pastor,
            'email' => $church->email,
            'phone' => $church->formatted_phone,
            'website' => $church->website,
            'location' => $location,
            'church/location' => $church->display_name,
        ]);

        if (! $match) {
            return null;
        }

        $subtitleParts = collect([
            $church->seniorPastor ? 'Pastor '.$church->seniorPastor->full_name : ($church->pastor ? 'Unlinked pastor: '.$church->pastor : null),
            $location,
            $church->email,
        ])->filter()->values();

        return [
            'type' => 'church',
            'id' => $church->id,
            'url' => route('churches.show', $church),
            'title' => $church->display_name,
            'title_html' => $this->highlight($church->display_name, $query),
            'subtitle' => $subtitleParts->join(' · '),
            'subtitle_html' => $this->highlight($subtitleParts->join(' · '), $query),
            'match_context' => 'Matched on '.$match['field'],
            'score' => $match['score'],
            'icon' => 'CH',
            'badge' => 'Church',
        ];
    }

    protected function bestMatch(string $query, array $fields): ?array
    {
        $best = null;

        foreach ($fields as $field => $value) {
            if (! $value) {
                continue;
            }

            $score = $this->scoreField($query, (string) $value);

            if ($score === 0) {
                continue;
            }

            if (! $best || $score > $best['score']) {
                $best = ['field' => $field, 'score' => $score];
            }
        }

        return $best;
    }

    protected function scoreField(string $query, string $value): int
    {
        $queryLower = Str::lower($query);
        $valueLower = Str::lower($value);

        if ($valueLower === $queryLower) {
            return 120;
        }

        if (Str::startsWith($valueLower, $queryLower)) {
            return 100;
        }

        if (Str::contains($valueLower, ' '.$queryLower)) {
            return 90;
        }

        if (Str::contains($valueLower, $queryLower)) {
            return 75;
        }

        $tokens = collect(preg_split('/[^\pL\pN]+/u', $queryLower) ?: [])
            ->filter()
            ->values();

        if ($tokens->isNotEmpty() && $tokens->every(fn (string $token) => Str::contains($valueLower, $token))) {
            return 65;
        }

        return 0;
    }

    protected function highlight(?string $text, string $query): string
    {
        $text ??= '';

        if ($text === '' || trim($query) === '') {
            return e($text);
        }

        $escaped = e($text);
        $pattern = '/('.preg_quote($query, '/').')/i';

        return preg_replace($pattern, '<mark class="rounded bg-amber-200/80 px-0.5 text-slate-950">$1</mark>', $escaped) ?: $escaped;
    }
}
