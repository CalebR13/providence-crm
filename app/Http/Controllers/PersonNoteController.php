<?php

namespace App\Http\Controllers;

use App\Models\Person;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PersonNoteController extends Controller
{
    public function store(Request $request, Person $person): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string'],
        ]);

        $person->notes()->create([
            'body' => $validated['body'],
            'format' => 'plain',
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]);

        return redirect()->route('people.show', $person)
            ->with('status', 'Note added successfully.');
    }
}
