<?php

namespace App\Http\Controllers;

use App\Models\Church;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChurchController extends Controller
{
    public function index(Request $request): View
    {
        $perPage = $this->resolvePerPage($request);

        $filters = [
            'search' => trim((string) $request->string('search')),
            'state' => $request->string('state')->toString(),
            'city' => $request->string('city')->toString(),
            'has_christian_school' => $request->string('has_christian_school')->toString(),
            'has_pastor' => $request->string('has_pastor')->toString(),
            'has_people' => $request->string('has_people')->toString(),
        ];

        $query = Church::query()->withCount('homePeople');

        return view('churches.index', [
            'churches' => $this->applyIndexFilters($query, $filters)
                ->latest()
                ->paginate($perPage)
                ->withQueryString(),
            'filters' => $filters,
            'perPage' => $perPage,
            'perPageOptions' => [50, 100, 200],
            'states' => Church::query()
                ->whereNotNull('address_state')
                ->where('address_state', '!=', '')
                ->distinct()
                ->orderBy('address_state')
                ->pluck('address_state'),
            'cities' => Church::query()
                ->whereNotNull('address_city')
                ->where('address_city', '!=', '')
                ->distinct()
                ->orderBy('address_city')
                ->pluck('address_city'),
        ]);
    }

    protected function resolvePerPage(Request $request): int
    {
        $perPage = $request->integer('per_page', 50);

        return in_array($perPage, [50, 100, 200], true) ? $perPage : 50;
    }

    public function create(): View
    {
        return view('churches.create', [
            'church' => new Church(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $church = Church::create($this->validatedData($request));

        return redirect()->route('churches.show', $church)
            ->with('status', 'Church created successfully.');
    }

    public function show(Church $church): View
    {
        $church->load([
            'homePeople' => fn ($query) => $query->with('personRoles')->orderBy('last_name')->orderBy('first_name'),
        ]);

        return view('churches.show', [
            'church' => $church,
        ]);
    }

    public function edit(Church $church): View
    {
        return view('churches.edit', [
            'church' => $church,
        ]);
    }

    public function update(Request $request, Church $church): RedirectResponse
    {
        $church->update($this->validatedData($request));

        return redirect()->route('churches.show', $church)
            ->with('status', 'Church updated successfully.');
    }

    public function destroy(Church $church): RedirectResponse
    {
        $church->delete();

        return redirect()->route('churches.index')
            ->with('status', 'Church deleted successfully.');
    }

    protected function validatedData(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'pastor' => ['nullable', 'string', 'max:255'],
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:255'],
            'address_state' => ['nullable', 'string', 'size:2'],
            'address_zip' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'has_christian_school' => ['nullable', 'boolean'],
        ]);

        $validated['has_christian_school'] = (bool) ($validated['has_christian_school'] ?? false);

        return $validated;
    }

    protected function applyIndexFilters(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] !== '', function (Builder $query) use ($filters) {
                $term = '%'.$filters['search'].'%';

                $query->where(function (Builder $searchQuery) use ($term) {
                    $searchQuery
                        ->where('name', 'like', $term)
                        ->orWhere('pastor', 'like', $term)
                        ->orWhere('address_city', 'like', $term)
                        ->orWhere('address_state', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('phone', 'like', $term);
                });
            })
            ->when($filters['state'] !== '', fn (Builder $query) => $query->where('address_state', $filters['state']))
            ->when($filters['city'] !== '', fn (Builder $query) => $query->where('address_city', $filters['city']))
            ->when($filters['has_christian_school'] !== '', fn (Builder $query) => $query->where('has_christian_school', $filters['has_christian_school'] === 'yes'))
            ->when($filters['has_pastor'] !== '', function (Builder $query) use ($filters) {
                $filters['has_pastor'] === 'yes'
                    ? $query->whereNotNull('pastor')->where('pastor', '!=', '')
                    : $query->where(function (Builder $pastorQuery) {
                        $pastorQuery->whereNull('pastor')->orWhere('pastor', '');
                    });
            })
            ->when($filters['has_people'] !== '', function (Builder $query) use ($filters) {
                $filters['has_people'] === 'yes'
                    ? $query->has('homePeople')
                    : $query->doesntHave('homePeople');
            });
    }
}
