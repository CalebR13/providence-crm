<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RecruitingCentralController extends Controller
{
    public function __invoke(Request $request): View
    {
        $perPage = $this->resolvePerPage($request);

        $baseQuery = Person::query()
            ->whereHas('personRoles', fn (Builder $query) => $query->where('role', 'Prospect'));

        $pipeline = collect(Person::INTEREST_LEVELS)
            ->map(fn (string $level) => [
                'level' => $level,
                'count' => (clone $baseQuery)->where('interest_level', $level)->count(),
            ]);

        $filters = [
            'search' => trim((string) $request->string('search')),
            'interest_level' => $request->string('interest_level')->toString(),
            'recruited_church_id' => $request->string('recruited_church_id')->toString(),
            'hs_grad_year' => $request->string('hs_grad_year')->toString(),
            'origin' => $request->string('origin')->toString(),
            'major' => $request->string('major')->toString(),
        ];

        $people = $this->applyFilters((clone $baseQuery), $filters)
            ->with(['recruitedChurch', 'personRoles'])
            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        $churches = Church::query()
            ->whereIn('id', Person::query()->whereHas('personRoles', fn (Builder $query) => $query->where('role', 'Prospect'))->whereNotNull('recruited_church_id')->pluck('recruited_church_id')->unique())
            ->orderBy('name')
            ->get(['id', 'name', 'address_city', 'address_state']);

        $hsGradYears = Person::query()
            ->whereHas('personRoles', fn (Builder $query) => $query->where('role', 'Prospect'))
            ->whereNotNull('hs_grad_year')
            ->distinct()
            ->orderBy('hs_grad_year')
            ->pluck('hs_grad_year');

        return view('recruiting.index', [
            'pipeline' => $pipeline,
            'people' => $people,
            'filters' => $filters,
            'perPage' => $perPage,
            'perPageOptions' => [50, 100, 200],
            'churches' => $churches,
            'hsGradYears' => $hsGradYears,
            'origins' => Person::ORIGINS,
            'majors' => Person::MAJORS_OF_INTEREST,
            'stats' => [
                'recruiting_people' => (clone $baseQuery)->count(),
                'missing_contact' => (clone $baseQuery)
                    ->where(function (Builder $query) {
                        $query->whereNull('email')->orWhere('email', '');
                    })
                    ->where(function (Builder $query) {
                        $query->whereNull('phone')->orWhere('phone', '');
                    })
                    ->count(),
            ],
        ]);
    }

    protected function resolvePerPage(Request $request): int
    {
        $perPage = $request->integer('per_page', 50);

        return in_array($perPage, [50, 100, 200], true) ? $perPage : 50;
    }

    protected function applyFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $query->where(function (Builder $searchQuery) use ($filters) {
                    $term = '%'.$filters['search'].'%';
                    $searchQuery
                        ->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('phone', 'like', $term);
                });
            })
            ->when($filters['interest_level'] !== '', fn (Builder $query) => $query->where('interest_level', $filters['interest_level']))
            ->when($filters['recruited_church_id'] !== '', fn (Builder $query) => $query->where('recruited_church_id', $filters['recruited_church_id']))
            ->when($filters['hs_grad_year'] !== '', fn (Builder $query) => $query->where('hs_grad_year', $filters['hs_grad_year']))
            ->when($filters['origin'] !== '', fn (Builder $query) => $query->where('origin', $filters['origin']))
            ->when($filters['major'] !== '', fn (Builder $query) => $query->whereJsonContains('majors_of_interest', $filters['major']));
    }
}
