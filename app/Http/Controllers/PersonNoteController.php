<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Support\PersonTimeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PersonNoteController extends Controller
{
    public function modalCreate(Person $person): View
    {
        return view('people._drawer-quick-note-modal', ['person' => $person]);
    }

    public function store(Request $request, Person $person): RedirectResponse|Response
    {
        try {
            $validated = $request->validate([
                'body' => ['required', 'string'],
            ]);
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('people._drawer-quick-note-modal', [
                    'person' => $person,
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ]), 422);
            }

            throw $exception;
        }

        $person->notes()->create([
            'body' => $validated['body'],
            'format' => 'plain',
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]);

        if ($this->isHtmx($request)) {
            $person = $person->fresh(['notes.creator']);
            $timelineItems = app(PersonTimeline::class)->itemsFor($person);

            return response()->view('people._drawer-note-store-response', [
                'person' => $person,
                'noteItems' => $timelineItems->where('type', 'note')->take(4)->values(),
            ]);
        }

        return redirect()->route('people.show', $person)
            ->with('status', 'Note added successfully.');
    }

    protected function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }
}
