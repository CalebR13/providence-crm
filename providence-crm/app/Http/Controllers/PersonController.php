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
            'people' => Person::with(['church', 'personRoles'])->latest()->paginate(12),
        ]);
    }

    public function create(): View
    {
        return view('people.create', [
            'person' => new Person(),
            'churches' => Church::orderBy('name')->get(),
            'roles' => Person::ROLES,
            'relationshipStatuses' => Person::RELATIONSHIP_STATUSES,
            'completionStatuses' => Person::COMPLETION_STATUSES,
            'recruitingStatuses' => Person::RECRUITING_STATUSES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$attributes, $roles] = $this->validatedData($request);

        $person = Person::create($attributes);
        $person->syncRoles($roles);

        return redirect()->route('people.show', $person)
            ->with('status', 'Person created successfully.');
    }

    public function show(Person $person): View
    {
        return view('people.show', [
            'person' => $person->load(['church', 'spouse', 'personRoles']),
        ]);
    }

    public function edit(Person $person): View
    {
        return view('people.edit', [
            'person' => $person->load('personRoles'),
            'churches' => Church::orderBy('name')->get(),
            'roles' => Person::ROLES,
            'relationshipStatuses' => Person::RELATIONSHIP_STATUSES,
            'completionStatuses' => Person::COMPLETION_STATUSES,
            'recruitingStatuses' => Person::RECRUITING_STATUSES,
        ]);
    }

    public function update(Request $request, Person $person): RedirectResponse
    {
        [$attributes, $roles] = $this->validatedData($request);

        $person->update($attributes);
        $person->syncRoles($roles);

        return redirect()->route('people.show', $person)
            ->with('status', 'Person updated successfully.');
    }

    public function destroy(Person $person): RedirectResponse
    {
        $person->delete();

        return redirect()->route('people.index')
            ->with('status', 'Person deleted successfully.');
    }

    protected function validatedData(Request $request): array
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['required', Rule::in(Person::ROLES)],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'church_id' => ['nullable', 'exists:churches,id'],
            'title' => ['nullable', 'string', 'max:255'],
            'gender' => ['nullable', 'string', 'max:255'],
            'birthday' => ['nullable', 'date'],
            'personal_address' => ['nullable', 'string'],
            'maiden_name' => ['nullable', 'string', 'max:255'],
            'spouse_name' => ['nullable', 'string', 'max:255'],
            'spouse_id' => ['nullable', 'exists:people,id'],
            'hs_grad_year' => ['nullable', 'integer', 'between:1900,2100'],
            'pbc_grad_year' => ['nullable', 'integer', 'between:1900,2100'],
            'location' => ['nullable', 'string', 'max:255'],
            'relationship_status' => ['required', Rule::in(Person::RELATIONSHIP_STATUSES)],
            'completion_status' => ['nullable', Rule::in(Person::COMPLETION_STATUSES)],
            'origin' => ['nullable', Rule::in(Person::ORIGINS)],
            'lead_type' => ['nullable', 'string', 'max:255'],
            'mailing_list' => ['nullable', 'boolean'],
            'campus_visit' => ['nullable', 'boolean'],
            'interested_in_visiting' => ['nullable', 'boolean'],
            'interested_in_applying' => ['nullable', 'boolean'],
            'majors_of_interest' => ['nullable', 'array'],
            'majors_of_interest.*' => ['required', Rule::in(Person::MAJORS_OF_INTEREST)],
            'card_photo_url' => ['nullable', 'url', 'max:2048'],
            'lead_source' => ['nullable', 'string', 'max:255'],
            'submitted_by' => ['nullable', 'string', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:255'],
            'bio' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'recruiting_status' => [
                'nullable',
                Rule::in(Person::RECRUITING_STATUSES),
            ],
        ]);

        $validated['mailing_list'] = (bool) ($validated['mailing_list'] ?? false);
        $validated['campus_visit'] = (bool) ($validated['campus_visit'] ?? false);
        $validated['interested_in_visiting'] = (bool) ($validated['interested_in_visiting'] ?? false);
        $validated['interested_in_applying'] = (bool) ($validated['interested_in_applying'] ?? false);

        if (in_array($validated['relationship_status'], ['prospect', 'applicant', 'never_attended'], true)) {
            $validated['completion_status'] = null;
        }

        if (! in_array('Prospect', $validated['roles'] ?? [], true)) {
            $validated['recruiting_status'] = null;
        }

        return [
            collect($validated)->except('roles')->all(),
            $validated['roles'] ?? [],
        ];
    }
}
