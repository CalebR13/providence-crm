<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DataQualityController extends Controller
{
    public function index(): View
    {
        return view('admin.data-quality.index', [
            'categories' => [
                [
                    'key' => 'people-without-roles',
                    'label' => 'People with no roles assigned',
                    'count' => $this->peopleWithoutRolesQuery()->count(),
                ],
                [
                    'key' => 'people-without-contact',
                    'label' => 'People with no email and no phone',
                    'count' => $this->peopleWithoutContactQuery()->count(),
                ],
                [
                    'key' => 'people-without-church',
                    'label' => 'People with no home church',
                    'count' => $this->peopleWithoutChurchQuery()->count(),
                ],
                [
                    'key' => 'recruiting-without-hs-grad-year',
                    'label' => 'People with recruiting status but no HS grad year',
                    'count' => $this->recruitingWithoutHsGradYearQuery()->count(),
                ],
                [
                    'key' => 'possible-duplicates',
                    'label' => 'Possible duplicates by matching first and last name',
                    'count' => $this->possibleDuplicatesQuery()->count(),
                ],
                [
                    'key' => 'churches-without-pastor',
                    'label' => 'Churches with no pastor name',
                    'count' => $this->churchesWithoutPastorQuery()->count(),
                ],
                [
                    'key' => 'churches-without-people',
                    'label' => 'Churches with no home church people',
                    'count' => $this->churchesWithoutPeopleQuery()->count(),
                ],
            ],
        ]);
    }

    public function show(string $category): View
    {
        return match ($category) {
            'people-without-roles' => $this->peopleListView($category, 'People with no roles assigned', $this->peopleWithoutRolesQuery()),
            'people-without-contact' => $this->peopleListView($category, 'People with no email and no phone', $this->peopleWithoutContactQuery()),
            'people-without-church' => $this->peopleListView($category, 'People with no home church', $this->peopleWithoutChurchQuery()),
            'recruiting-without-hs-grad-year' => $this->peopleListView($category, 'People with recruiting status but no HS grad year', $this->recruitingWithoutHsGradYearQuery()),
            'possible-duplicates' => $this->peopleListView($category, 'Possible duplicates by matching first and last name', $this->possibleDuplicatesQuery()),
            'churches-without-pastor' => $this->churchListView($category, 'Churches with no pastor name', $this->churchesWithoutPastorQuery()),
            'churches-without-people' => $this->churchListView($category, 'Churches with no home church people', $this->churchesWithoutPeopleQuery()),
            default => abort(404),
        };
    }

    protected function peopleListView(string $category, string $title, Builder $query): View
    {
        return view('admin.data-quality.people-list', [
            'title' => $title,
            'category' => $category,
            'people' => $query->with(['homeChurch', 'personRoles', 'recruitingProfile'])->orderBy('last_name')->orderBy('first_name')->paginate(50),
        ]);
    }

    protected function churchListView(string $category, string $title, Builder $query): View
    {
        return view('admin.data-quality.church-list', [
            'title' => $title,
            'category' => $category,
            'churches' => $query->withCount('homePeople')->orderBy('name')->paginate(50),
        ]);
    }

    protected function peopleWithoutRolesQuery(): Builder
    {
        return Person::query()->doesntHave('personRoles');
    }

    protected function peopleWithoutContactQuery(): Builder
    {
        return Person::query()
            ->where(function (Builder $query) {
                $query->whereNull('email')->orWhere('email', '');
            })
            ->where(function (Builder $query) {
                $query->whereNull('phone')->orWhere('phone', '');
            });
    }

    protected function peopleWithoutChurchQuery(): Builder
    {
        return Person::query()
            ->doesntHave('churchAffiliations')
            ->whereNull('home_church_id');
    }

    protected function recruitingWithoutHsGradYearQuery(): Builder
    {
        return Person::query()
            ->whereHas('recruitingProfile', fn (Builder $query) => $query->whereNull('hs_grad_year'));
    }

    protected function possibleDuplicatesQuery(): Builder
    {
        $duplicateNames = DB::table('people')
            ->select('first_name', 'last_name')
            ->groupBy('first_name', 'last_name')
            ->havingRaw('COUNT(*) > 1');

        return Person::query()
            ->joinSub($duplicateNames, 'duplicate_names', function ($join) {
                $join->on('people.first_name', '=', 'duplicate_names.first_name')
                    ->on('people.last_name', '=', 'duplicate_names.last_name');
            })
            ->select('people.*');
    }

    protected function churchesWithoutPastorQuery(): Builder
    {
        return Church::query()
            ->where(function (Builder $query) {
                $query->whereNull('pastor')->orWhere('pastor', '');
            });
    }

    protected function churchesWithoutPeopleQuery(): Builder
    {
        return Church::query()
            ->doesntHave('homePeople')
            ->doesntHave('affiliations');
    }
}
