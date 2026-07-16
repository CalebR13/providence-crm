<?php

namespace App\Services;

use App\Models\Church;
use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SeniorPastorMatcher
{
    public const ELIGIBLE_AFFILIATION_ROLES = ['pastor'];

    public function analyze(Church $church, ?Collection $candidateOverride = null): array
    {
        $legacyName = trim((string) $church->pastor);
        $candidates = $candidateOverride ?? $this->candidates($church);
        $normalizedLegacyName = $this->normalizeName($legacyName);
        $exactCandidates = $normalizedLegacyName === ''
            ? collect()
            : $candidates->filter(fn (Person $person) => $this->normalizeName($person->full_name) === $normalizedLegacyName);

        $result = [
            'church_id' => $church->id,
            'church_name' => $church->display_name,
            'legacy_pastor_name' => $legacyName ?: null,
            'selected_person_id' => null,
            'candidate_person_ids' => $candidates->pluck('id')->values()->all(),
            'match_reason' => null,
            'confidence' => 'none',
            'review_reason' => null,
        ];

        if ($church->senior_pastor_id) {
            $result['selected_person_id'] = (int) $church->senior_pastor_id;
            $result['match_reason'] = 'already_linked';
            $result['confidence'] = 'established';

            return $result;
        }

        if ($legacyName === '') {
            $hasCurrentPastorAffiliation = $candidates->count() === 1
                && $candidates->first()->churchAffiliations->contains(fn ($affiliation) => $affiliation->role === 'pastor' && $affiliation->is_current);

            if ($hasCurrentPastorAffiliation) {
                $result['selected_person_id'] = $candidates->first()->id;
                $result['match_reason'] = 'unique_current_pastor_affiliation';
                $result['confidence'] = 'high';
            } elseif ($candidates->count() === 1) {
                $result['selected_person_id'] = $candidates->first()->id;
                $result['review_reason'] = 'candidate_has_no_current_pastor_affiliation';
            } else {
                $result['review_reason'] = $candidates->isEmpty()
                    ? 'no_matching_person_record'
                    : 'multiple_current_pastor_candidates';
            }

            return $result;
        }

        if ($exactCandidates->count() === 1) {
            $result['selected_person_id'] = $exactCandidates->first()->id;
            $result['match_reason'] = 'exact_normalized_name';
            $result['confidence'] = 'high';

            return $result;
        }

        if ($exactCandidates->count() > 1) {
            $result['candidate_person_ids'] = $exactCandidates->pluck('id')->values()->all();
            $result['review_reason'] = 'multiple_matching_people';

            return $result;
        }

        $result['review_reason'] = $candidates->isEmpty()
            ? 'no_matching_person_record'
            : 'source_name_conflicts_with_candidates';

        return $result;
    }

    public function candidates(Church $church): Collection
    {
        $people = Person::query()
            ->where('home_church_id', $church->id)
            ->where(function (Builder $query): void {
                $query
                    ->whereHas('churchAffiliations', function (Builder $affiliationQuery): void {
                        $affiliationQuery
                            ->whereColumn('church_affiliations.church_id', 'people.home_church_id')
                            ->whereIn('role', self::ELIGIBLE_AFFILIATION_ROLES)
                            ->where('is_current', true);
                    })
                    ->orWhereHas('ministryProfile', fn (Builder $profileQuery) => $profileQuery->where('primary_role', 'pastor'))
                    ->orWhereHas('personRoles', fn (Builder $roleQuery) => $roleQuery->where('role', 'Pastor'));
            })
            ->with(['churchAffiliations' => fn ($query) => $query
                ->where('church_id', $church->id)
                ->where('is_current', true), 'ministryProfile', 'personRoles'])
            ->with('externalReferences')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'home_church_id']);

        return $people
            ->filter(fn (Person $person) => (int) $person->home_church_id === (int) $church->id)
            ->values();
    }

    public function normalizeName(?string $name): string
    {
        $name = Str::of((string) $name)
            ->ascii()
            ->squish()
            ->lower()
            ->toString();

        $name = preg_replace('/^(?:pastor|rev|reverend|dr|bishop|elder)\.?\s+/i', '', $name) ?? $name;

        return preg_replace('/[^a-z0-9]+/', '', $name) ?: '';
    }
}
