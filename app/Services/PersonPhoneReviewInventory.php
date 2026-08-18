<?php

namespace App\Services;

use App\Models\Person;
use App\Models\PersonPhoneReview;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class PersonPhoneReviewInventory
{
    public function candidateQuery(): Builder
    {
        return Person::query()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->when(Schema::hasColumn('people', 'mobile_phone'), fn (Builder $query) => $query->whereNull('mobile_phone'))
            ->when(Schema::hasColumn('people', 'home_phone'), fn (Builder $query) => $query->whereNull('home_phone'));
    }

    public function sync(bool $apply = false): array
    {
        $summary = ['candidates' => 0, 'created' => 0, 'existing' => 0, 'stale' => 0];
        $candidateIds = [];

        $this->candidateQuery()
            ->with(['homeChurch', 'churchAffiliations' => fn ($query) => $query->where('is_current', true)->with('church'), 'seniorPastorChurch'])
            ->orderBy('id')
            ->chunkById(200, function ($people) use ($apply, &$summary, &$candidateIds): void {
                foreach ($people as $person) {
                    $summary['candidates']++;
                    $candidateIds[] = $person->id;
                    $evidence = $this->evidenceFor($person);
                    $hash = $this->hash($person->phone, $evidence);
                    $exists = PersonPhoneReview::query()
                        ->where('person_id', $person->id)
                        ->where('evidence_hash', $hash)
                        ->exists();

                    if ($exists) {
                        $summary['existing']++;

                        continue;
                    }

                    if (! $apply) {
                        $summary['created']++;

                        continue;
                    }

                    $summary['stale'] += PersonPhoneReview::query()
                        ->where('person_id', $person->id)
                        ->where('status', PersonPhoneReview::STATUS_PENDING)
                        ->update(['status' => PersonPhoneReview::STATUS_STALE]);

                    PersonPhoneReview::create([
                        'person_id' => $person->id,
                        'person_snapshot' => ['id' => $person->id, 'name' => $person->full_name],
                        'phone_snapshot' => $person->phone,
                        'evidence' => $evidence,
                        'has_exact_church_match' => $evidence['exact_church_match_ids'] !== [],
                        'evidence_hash' => $hash,
                        'status' => PersonPhoneReview::STATUS_PENDING,
                    ]);
                    $summary['created']++;
                }
            });

        if ($apply) {
            $summary['stale'] += PersonPhoneReview::query()
                ->where('status', PersonPhoneReview::STATUS_PENDING)
                ->when($candidateIds !== [], fn ($query) => $query->where(fn ($query) => $query->whereNull('person_id')->orWhereNotIn('person_id', $candidateIds)))
                ->update(['status' => PersonPhoneReview::STATUS_STALE]);
        }

        return $summary;
    }

    public function linkedChurchIds(Person $person): array
    {
        $person->loadMissing(['churchAffiliations', 'seniorPastorChurch']);

        return collect([$person->home_church_id, $person->seniorPastorChurch?->id])
            ->merge($person->churchAffiliations->where('is_current', true)->pluck('church_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    protected function evidenceFor(Person $person): array
    {
        $churches = collect();

        if ($person->homeChurch) {
            $churches->put($person->homeChurch->id, ['church' => $person->homeChurch, 'signals' => ['Home church']]);
        }

        foreach ($person->churchAffiliations as $affiliation) {
            if (! $affiliation->church) {
                continue;
            }

            $row = $churches->get($affiliation->church_id, ['church' => $affiliation->church, 'signals' => []]);
            $row['signals'][] = 'Current affiliation'.($affiliation->role ? ': '.Person::ministryRoleLabel($affiliation->role) : '');
            $churches->put($affiliation->church_id, $row);
        }

        if ($person->seniorPastorChurch) {
            $row = $churches->get($person->seniorPastorChurch->id, ['church' => $person->seniorPastorChurch, 'signals' => []]);
            $row['signals'][] = 'Linked senior pastor';
            $churches->put($person->seniorPastorChurch->id, $row);
        }

        $phone = PhoneNumber::comparisonKey($person->phone);
        $rows = $churches->map(function (array $row) use ($phone): array {
            $church = $row['church'];

            return [
                'id' => $church->id,
                'name' => $church->display_name,
                'phone' => $church->phone,
                'signals' => array_values(array_unique($row['signals'])),
                'exact_phone_match' => filled($phone) && $phone === PhoneNumber::comparisonKey($church->phone),
            ];
        })->sortByDesc('exact_phone_match')->values();

        return [
            'churches' => $rows->all(),
            'exact_church_match_ids' => $rows->where('exact_phone_match', true)->pluck('id')->values()->all(),
        ];
    }

    protected function hash(string $phone, array $evidence): string
    {
        return hash('sha256', json_encode(['phone' => $phone, 'evidence' => $evidence], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
