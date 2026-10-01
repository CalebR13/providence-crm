<?php

namespace App\Http\Controllers;

use App\Models\Note;
use App\Models\Person;
use App\Services\PersonActivityProjection;
use App\Support\PermissionCatalog;
use App\Support\PersonTimeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PersonNoteController extends Controller
{
    public function modalCreate(Request $request, Person $person): View
    {
        $this->authorizePersonAccess($request, $person);

        return view('people._drawer-quick-note-modal', ['person' => $person]);
    }

    public function modalEdit(Request $request, Person $person, Note $note): View|Response
    {
        $this->authorizePersonAccess($request, $person);
        $this->ensureNoteBelongsToPerson($note, $person);

        if ($response = $this->authorizeManageNote($request, $note)) {
            return $response;
        }

        return view('people._drawer-quick-note-modal', [
            'person' => $person,
            'note' => $note,
            'isEditing' => true,
        ]);
    }

    public function store(Request $request, Person $person): RedirectResponse|Response
    {
        $this->authorizePersonAccess($request, $person);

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

        $note = $person->notes()->create([
            'body' => $validated['body'],
            'format' => 'markdown',
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]);
        app(PersonActivityProjection::class)->touchForNote($note);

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

    public function update(Request $request, Person $person, Note $note): RedirectResponse|Response
    {
        $this->authorizePersonAccess($request, $person);
        $this->ensureNoteBelongsToPerson($note, $person);

        if ($response = $this->authorizeManageNote($request, $note)) {
            return $response;
        }

        try {
            $validated = $request->validate([
                'body' => ['required', 'string'],
            ]);
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('people._drawer-quick-note-modal', [
                    'person' => $person,
                    'note' => $note,
                    'isEditing' => true,
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ]), 422);
            }

            throw $exception;
        }

        $note->update([
            'body' => $validated['body'],
            'format' => 'markdown',
            'updated_by' => $request->user()?->id,
        ]);
        app(PersonActivityProjection::class)->touchForNote($note);

        if ($this->isHtmx($request)) {
            return $this->notesCardResponse($person);
        }

        return redirect()->route('people.show', $person)
            ->with('status', 'Note updated successfully.');
    }

    public function destroy(Request $request, Person $person, Note $note): RedirectResponse|Response
    {
        $this->authorizePersonAccess($request, $person);
        $this->ensureNoteBelongsToPerson($note, $person);

        if ($response = $this->authorizeManageNote($request, $note)) {
            return $response;
        }

        $note->delete();
        app(PersonActivityProjection::class)->recalculate($person);

        if ($this->isHtmx($request)) {
            return $this->notesCardResponse($person);
        }

        return redirect()->route('people.show', $person)
            ->with('status', 'Note deleted successfully.');
    }

    protected function notesCardResponse(Person $person): Response
    {
        $person = $person->fresh(['notes.creator']);
        $timelineItems = app(PersonTimeline::class)->itemsFor($person);

        return response()->view('people._drawer-note-store-response', [
            'person' => $person,
            'noteItems' => $timelineItems->where('type', 'note')->take(4)->values(),
        ]);
    }

    protected function ensureNoteBelongsToPerson(Note $note, Person $person): void
    {
        abort_unless($note->notable_type === Person::class && (int) $note->notable_id === $person->id, 404);
    }

    protected function authorizeManageNote(Request $request, Note $note): ?Response
    {
        if ($this->canManageAuthoredRecord($request, $note->created_by)) {
            return null;
        }

        if ($this->isHtmx($request)) {
            return response('You can only edit or delete notes you created.', 403);
        }

        abort(403);
    }

    protected function canManageAuthoredRecord(Request $request, ?int $createdBy): bool
    {
        $user = $request->user();

        return $user && ((int) $createdBy === $user->id || $user->can(PermissionCatalog::NOTES_MANAGE_ALL));
    }

    protected function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }
}
