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
        $baseQuery = Person::query()
            ->whereNotNull('recruiting_status')
            ->whereNotNull('lead_type')
            ->where('lead_type', '!=', '');

        $pipeline = collect(Person::RECRUITING_STATUSES)
            ->map(fn (string $status) => [
                'status' => $status,
                'count' => (clone $baseQuery)->where('recruiting_status', $status)->count(),
            ]);

        $filters = [
            'search' => trim((string) $request->string('search')),
            'recruiting_status' => $request->string('recruiting_status')->toString(),
            'church_id' => $request->string('church_id')->toString(),
            'hs_grad_year' => $request->string('hs_grad_year')->toString(),
            'origin' => $request->string('origin')->toString(),
            'major' => $request->string('major')->toString(),
            'interested_in_visiting' => $request->boolean('interested_in_visiting'),
            'interested_in_applying' => $request->boolean('interested_in_applying'),
        ];

        $people = $this->applyFilters((clone $baseQuery), $filters)
            ->with(['church', 'personRoles'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $churches = Church::query()
            ->whereIn('id', Person::query()->whereNotNull('recruiting_status')->whereNotNull('church_id')->pluck('church_id')->unique())
            ->orderBy('name')
            ->get(['id', 'name']);

        $hsGradYears = Person::query()
            ->whereNotNull('recruiting_status')
            ->whereNotNull('hs_grad_year')
            ->distinct()
            ->orderBy('hs_grad_year')
            ->pluck('hs_grad_year');

        return view('recruiting.index', [
            'pipeline' => $pipeline,
            'people' => $people,
            'filters' => $filters,
            'churches' => $churches,
            'hsGradYears' => $hsGradYears,
            'origins' => Person::ORIGINS,
            'majors' => Person::MAJORS_OF_INTEREST,
            'stats' => [
                'recruiting_people' => (clone $baseQuery)->count(),
                'visiting_interest' => (clone $baseQuery)->where('interested_in_visiting', true)->count(),
                'applying_interest' => (clone $baseQuery)->where('interested_in_applying', true)->count(),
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
            ->when($filters['recruiting_status'] !== '', fn (Builder $query) => $query->where('recruiting_status', $filters['recruiting_status']))
            ->when($filters['church_id'] !== '', fn (Builder $query) => $query->where('church_id', $filters['church_id']))
            ->when($filters['hs_grad_year'] !== '', fn (Builder $query) => $query->where('hs_grad_year', $filters['hs_grad_year']))
            ->when($filters['origin'] !== '', fn (Builder $query) => $query->where('origin', $filters['origin']))
            ->when($filters['major'] !== '', fn (Builder $query) => $query->whereJsonContains('majors_of_interest', $filters['major']))
            ->when($filters['interested_in_visiting'], fn (Builder $query) => $query->where('interested_in_visiting', true))
            ->when($filters['interested_in_applying'], fn (Builder $query) => $query->where('interested_in_applying', true));
    }
}
