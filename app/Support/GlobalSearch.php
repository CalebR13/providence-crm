<?php

namespace App\Support;

use App\Models\Church;
use App\Models\Person;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class GlobalSearch
{
    public function search(string $query, int $peopleLimit = 8, int $churchLimit = 8): Collection
    {
        $query = trim($query);

        if ($query === '') {
            return collect();
        }

        return $this->searchPeople($query, $peopleLimit)
            ->merge($this->searchChurches($query, $churchLimit))
            ->sortByDesc('score')
            ->values();
    }

    protected function searchPeople(string $query, int $limit): Collection
    {
        $like = '%'.$query.'%';
        $phoneLike = PhoneNumber::normalizeUs($query);

        return Person::query()
            ->with(['homeChurch', 'recruitedChurch', 'personRoles'])
            ->where(function ($builder) use ($like, $phoneLike) {
                $builder
                    ->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like])
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhereHas('homeChurch', function ($churchQuery) use ($like) {
                        $churchQuery->where('name', 'like', $like);
                    })
                    ->orWhereHas('recruitedChurch', function ($churchQuery) use ($like) {
                        $churchQuery->where('name', 'like', $like);
                    });

                if ($phoneLike) {
                    $builder->orWhere('phone', 'like', '%'.$phoneLike.'%');
                }
            })
            ->limit(40)
            ->get()
            ->map(fn (Person $person) => $this->mapPersonResult($person, $query))
            ->filter()
            ->sortByDesc('score')
            ->take($limit)
            ->values();
    }

    protected function searchChurches(string $query, int $limit): Collection
    {
        $like = '%'.$query.'%';
        $phoneLike = PhoneNumber::normalizeUs($query);

        return Church::query()
            ->where(function ($builder) use ($like, $phoneLike) {
                $builder
                    ->where('name', 'like', $like)
                    ->orWhere('pastor', 'like', $like)
                    ->orWhere('address_street', 'like', $like)
                    ->orWhere('address_city', 'like', $like)
                    ->orWhere('address_state', 'like', $like)
                    ->orWhere('address_zip', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('website', 'like', $like);

                if ($phoneLike) {
                    $builder->orWhere('phone', 'like', '%'.$phoneLike.'%');
                }
            })
            ->limit(40)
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
        $match = $this->bestMatch($query, [
            'name' => $fullName,
            'email' => $person->email,
            'phone' => $person->formatted_phone,
            'recruited church' => $person->recruitedChurch?->display_name,
            'home church' => $person->homeChurch?->display_name,
        ]);

        if (! $match) {
            return null;
        }

        $subtitleParts = collect([
            collect($person->roles)->join(', ') ?: null,
            $person->homeChurch?->display_name,
            $person->recruitedChurch?->display_name,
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
            'pastor' => $church->pastor,
            'email' => $church->email,
            'phone' => $church->formatted_phone,
            'website' => $church->website,
            'location' => $location,
        ]);

        if (! $match) {
            return null;
        }

        $subtitleParts = collect([
            $church->pastor ? 'Pastor '.$church->pastor : null,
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
