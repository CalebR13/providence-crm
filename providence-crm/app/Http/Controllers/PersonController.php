<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PersonController extends Controller
{
    public function index(): View
    {
        return view('people.index', [
            'people' => Person::with(['homeChurch', 'currentChurch', 'primaryMinistryChurch', 'personRoles'])->latest()->paginate(12),
        ]);
    }

    public function create(): View
    {
        return view('people.create', [
            'person' => new Person(),
            'churches' => Church::orderBy('name')->get(),
            'peopleOptions' => Person::with(['currentChurch:id,name,pastor,city,state', 'homeChurch:id,name,pastor,city,state'])
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name', 'current_church_id', 'home_church_id']),
            'genders' => Person::GENDERS,
            'relationshipStatuses' => Person::RELATIONSHIP_STATUSES,
            'completionStatuses' => Person::COMPLETION_STATUSES,
            'ministryRoleOptions' => Person::MINISTRY_ROLE_OPTIONS,
            'interestLevels' => Person::INTEREST_LEVELS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $attributes = $this->validatedData($request);

        $person = Person::create($attributes);
        $person->syncRoles($person->derivedRoles());

        return redirect()->route('people.show', $person)
            ->with('status', 'Person created successfully.');
    }

    public function show(Person $person): View
    {
        return view('people.show', [
            'person' => $person->load(['homeChurch', 'currentChurch', 'primaryMinistryChurch', 'spouse', 'personRoles']),
        ]);
    }

    public function edit(Person $person): View
    {
        return view('people.edit', [
            'person' => $person->load('personRoles'),
            'churches' => Church::orderBy('name')->get(),
            'peopleOptions' => Person::query()
                ->with(['currentChurch:id,name,pastor,city,state', 'homeChurch:id,name,pastor,city,state'])
                ->whereKeyNot($person->id)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(['id', 'first_name', 'last_name', 'current_church_id', 'home_church_id']),
            'genders' => Person::GENDERS,
            'relationshipStatuses' => Person::RELATIONSHIP_STATUSES,
            'completionStatuses' => Person::COMPLETION_STATUSES,
            'ministryRoleOptions' => Person::MINISTRY_ROLE_OPTIONS,
            'interestLevels' => Person::INTEREST_LEVELS,
        ]);
    }

    public function update(Request $request, Person $person): RedirectResponse
    {
        $attributes = $this->validatedData($request, $person);

        $person->update($attributes);
        $person->syncRoles($person->fresh()->derivedRoles());

        return redirect()->route('people.show', $person)
            ->with('status', 'Person updated successfully.');
    }

    public function destroy(Person $person): RedirectResponse
    {
        $person->delete();

        return redirect()->route('people.index')
            ->with('status', 'Person deleted successfully.');
    }

    protected function validatedData(Request $request, ?Person $person = null): array
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'home_church_id' => ['nullable', 'exists:churches,id'],
            'current_church_id' => ['nullable', 'exists:churches,id'],
            'primary_ministry_church_id' => ['nullable', 'exists:churches,id'],
            'gender' => ['nullable', Rule::in(Person::GENDERS)],
            'birthday' => ['nullable', 'date'],
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:255'],
            'address_state' => ['nullable', 'string', 'size:2'],
            'address_zip' => ['nullable', 'string', 'max:20'],
            'maiden_name' => ['nullable', 'string', 'max:255'],
            'spouse_name_unlisted' => ['nullable', 'string', 'max:255'],
            'spouse_id' => ['nullable', 'exists:people,id'],
            'hs_grad_year' => ['nullable', 'integer', 'between:1900,2100'],
            'pbc_grad_year' => ['nullable', 'integer', 'between:1900,2100'],
            'major_studied' => ['nullable', Rule::in(Person::MAJORS_OF_INTEREST)],
            'has_providence_profile' => ['nullable', 'boolean'],
            'ministry_role' => ['nullable', Rule::in(array_keys(Person::MINISTRY_ROLE_OPTIONS))],
            'relationship_status' => ['nullable', Rule::in(Person::RELATIONSHIP_STATUSES)],
            'completion_status' => ['nullable', Rule::in(Person::COMPLETION_STATUSES)],
            'origin' => ['nullable', Rule::in(Person::ORIGINS)],
            'mailing_list' => ['nullable', 'boolean'],
            'majors_of_interest' => ['nullable', 'array'],
            'majors_of_interest.*' => ['required', Rule::in(Person::MAJORS_OF_INTEREST)],
            'card_photo_url' => ['nullable', 'url', 'max:2048'],
            'submitted_by' => ['nullable', 'string', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'interest_level' => [
                'nullable',
                Rule::in(Person::INTEREST_LEVELS),
            ],
        ]);

        foreach (['mailing_list', 'has_providence_profile'] as $booleanField) {
            if (array_key_exists($booleanField, $validated)) {
                $validated[$booleanField] = (bool) $validated[$booleanField];
            }
        }

        $validated['has_providence_profile'] = $validated['has_providence_profile'] ?? false;

        $validated['relationship_status'] = $this->resolveRelationshipStatus(
            $validated['has_providence_profile'],
            $validated['relationship_status'] ?? null,
            $person?->relationship_status,
        );

        if ($validated['has_providence_profile'] && in_array($validated['relationship_status'], ['prospect', 'applicant'], true) && empty($validated['home_church_id']) && ! empty($validated['current_church_id'])) {
            $validated['home_church_id'] = $validated['current_church_id'];
        }

        if ($validated['interest_level'] ?? null) {
            $validated['last_activity_date'] = now()->toDateString();
        }

        if (in_array($validated['relationship_status'], ['prospect', 'applicant', 'never_attended'], true)) {
            $validated['completion_status'] = null;
        }

        return $validated;
    }

    protected function resolveRelationshipStatus(bool $hasProvidenceProfile, ?string $selectedStatus, ?string $currentStatus = null): string
    {
        if (! $hasProvidenceProfile) {
            return 'never_attended';
        }

        if ($selectedStatus !== null && $selectedStatus !== '') {
            return $selectedStatus;
        }

        if (in_array($currentStatus, Person::RELATIONSHIP_STATUSES, true) && $currentStatus !== 'never_attended') {
            return $currentStatus;
        }

        return 'prospect';
    }
}
