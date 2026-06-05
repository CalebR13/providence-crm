<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\ChurchVisit;
use App\Models\Person;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ChurchVisitController extends Controller
{
    public function store(Request $request, Church $church): RedirectResponse
    {
        $validated = $request->validate([
            'visit_date' => ['required', 'date'],
            'tour_group' => ['required', Rule::in(ChurchVisit::TOUR_GROUPS)],
            'submitted_by' => ['nullable', 'string', 'max:255'],
            'teenagers_in_attendance' => ['nullable', Rule::in(ChurchVisit::TEENAGER_ATTENDANCE_OPTIONS)],
            'pbc_connections' => ['nullable', 'boolean'],
            'pbc_connection_details' => ['nullable', 'string'],
            'pbc_connected_people' => ['nullable', 'array'],
            'pbc_connected_people.*' => ['required', 'exists:people,id'],
            'other_bible_college_connections' => ['nullable', 'string'],
            'provided_by_church' => ['nullable', 'array'],
            'provided_by_church.*' => ['required', Rule::in(ChurchVisit::PROVIDED_BY_CHURCH_OPTIONS)],
            'soul_winning_rating' => ['nullable', 'integer', 'between:1,5'],
            'differences_from_standards' => ['nullable', 'string'],
            'notes_for_future_visits' => ['nullable', 'string'],
            'recommend_returning' => ['nullable', 'integer', 'between:0,5'],
        ]);

        $validated['pbc_connections'] = (bool) ($validated['pbc_connections'] ?? false);

        $church->churchVisits()->create($validated);

        return redirect()->route('churches.show', $church)
            ->with('status', 'Church visit saved successfully.');
    }
}
