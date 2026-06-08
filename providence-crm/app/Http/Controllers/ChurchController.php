<?php

namespace App\Http\Controllers;

use App\Models\Church;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChurchController extends Controller
{
    public function index(): View
    {
        return view('churches.index', [
            'churches' => Church::query()->latest()->paginate(10),
        ]);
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
            'homePeople' => fn ($query) => $query->with('personRoles')->latest()->take(8),
            'currentPeople' => fn ($query) => $query->with('personRoles')->latest()->take(8),
            'ministryPeople' => fn ($query) => $query->with('personRoles')->latest()->take(8),
            'recruitingActivities' => fn ($query) => $query->latest('date')->take(8),
            'churchVisits' => fn ($query) => $query->latest('visit_date'),
        ]);

        return view('churches.show', [
            'church' => $church,
            'visitPeople' => $church->homePeople()->orderBy('first_name')->orderBy('last_name')->get(),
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
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'pastor' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'size:2'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string'],
        ]);
    }
}
