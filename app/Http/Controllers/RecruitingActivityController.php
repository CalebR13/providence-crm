<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\RecruitingActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RecruitingActivityController extends Controller
{
    public function index(): View
    {
        return view('recruiting-activities.index', [
            'activities' => RecruitingActivity::with('church')->orderByDesc('date')->paginate(10),
        ]);
    }

    public function create(): View
    {
        return view('recruiting-activities.create', $this->createData());
    }

    public function drawerCreate(): View
    {
        return view('recruiting-activities._drawer-create', $this->createData());
    }

    protected function createData(): array
    {
        return [
            'activity' => new RecruitingActivity(),
            'churches' => Church::orderBy('name')->get(),
            'types' => RecruitingActivity::TYPES,
        ];
    }

    public function store(Request $request): RedirectResponse|Response
    {
        try {
            $activity = RecruitingActivity::create($this->validatedData($request));
            $activity->syncGenericActivity($request->user()?->id);
        } catch (ValidationException $exception) {
            if ($this->isHtmx($request)) {
                $request->flash();

                return response(view('recruiting-activities._drawer-create', array_merge($this->createData(), [
                    'errors' => (new ViewErrorBag)->put('default', $exception->validator->errors()),
                ])), 422);
            }

            throw $exception;
        }

        if ($this->isHtmx($request)) {
            return response('', 204)->header('HX-Redirect', route('recruiting-activities.show', $activity));
        }

        return redirect()->route('recruiting-activities.show', $activity)
            ->with('status', 'Recruiting activity created successfully.');
    }

    public function show(RecruitingActivity $recruitingActivity): View
    {
        return view('recruiting-activities.show', [
            'activity' => $recruitingActivity->load('church'),
        ]);
    }

    public function edit(RecruitingActivity $recruitingActivity): View
    {
        return view('recruiting-activities.edit', [
            'activity' => $recruitingActivity,
            'churches' => Church::orderBy('name')->get(),
            'types' => RecruitingActivity::TYPES,
        ]);
    }

    public function update(Request $request, RecruitingActivity $recruitingActivity): RedirectResponse
    {
        $recruitingActivity->update($this->validatedData($request));
        $recruitingActivity->syncGenericActivity($request->user()?->id);

        return redirect()->route('recruiting-activities.show', $recruitingActivity)
            ->with('status', 'Recruiting activity updated successfully.');
    }

    public function destroy(RecruitingActivity $recruitingActivity): RedirectResponse
    {
        $recruitingActivity->genericActivity?->delete();
        $recruitingActivity->delete();

        return redirect()->route('recruiting-activities.index')
            ->with('status', 'Recruiting activity deleted successfully.');
    }

    protected function validatedData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(RecruitingActivity::TYPES)],
            'date' => ['required', 'date'],
            'church_id' => ['nullable', 'exists:churches,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'attendee_count' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);
    }

    protected function isHtmx(Request $request): bool
    {
        return $request->headers->get('HX-Request') === 'true';
    }
}
