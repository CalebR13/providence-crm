<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ProfileRevisionConflictException;
use App\Http\Controllers\Controller;
use App\Models\OldPathsProfileCorrectionProposal;
use App\Models\Person;
use App\Services\OldPathsProfileCorrectionService;
use App\Support\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ProfileCorrectionReviewController extends Controller
{
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ['reviewed', 'accepted', 'rejected', 'superseded'], true)
            ? 'reviewed'
            : 'pending';

        return $this->view($request, $status);
    }

    public function review(Request $request, OldPathsProfileCorrectionProposal $proposal, OldPathsProfileCorrectionService $corrections): RedirectResponse|Response
    {
        $user = $request->user();
        abort_unless($user?->can(PermissionCatalog::DATA_QUALITY_REVIEW) && $user->can(PermissionCatalog::PEOPLE_EDIT), 403);
        $person = Person::query()->with(['guestSpeakerProfile', 'recruitingProfile', 'academicProfile', 'ministryProfile', 'campaignMembers'])->find($proposal->person_id);
        abort_unless($person && $user->canViewPerson($person) && $user->canEditPerson($person), 403);

        $request->merge(['reason' => trim(preg_replace(
            '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',
            '',
            strip_tags((string) $request->input('reason')),
        ) ?? '')]);
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['accepted', 'rejected', 'superseded'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $reason = $validated['reason'];
        if ($reason === '') {
            return back()->withErrors(['reason' => 'A review reason is required.'])->withInput();
        }

        try {
            $corrections->review($proposal, $user, $validated['decision'], $reason);
        } catch (ProfileRevisionConflictException $exception) {
            return response()->view('admin.data-quality.profile-corrections', $this->viewData(
                $request,
                $proposal->fresh()->status === 'pending' ? 'pending' : 'reviewed',
                $exception->errorCode.': '.$exception->getMessage(),
            ), 409);
        }

        return back()->with('status', 'Profile correction proposal reviewed.');
    }

    private function view(Request $request, string $status, ?string $conflict = null): View
    {
        return view('admin.data-quality.profile-corrections', $this->viewData($request, $status, $conflict));
    }

    private function viewData(Request $request, string $status, ?string $conflict = null): array
    {
        $query = OldPathsProfileCorrectionProposal::query()
            ->with(['person', 'reviewAction'])
            ->whereHas('person', fn ($people) => $people->visibleToUser($request->user()));
        $status === 'pending' ? $query->where('status', 'pending') : $query->whereIn('status', ['accepted', 'rejected', 'superseded']);

        return [
            'proposals' => $query->orderByDesc('created_at')->paginate(25)->withQueryString(),
            'queueStatus' => $status,
            'conflict' => $conflict,
            'canReview' => $request->user()->can(PermissionCatalog::DATA_QUALITY_REVIEW) && $request->user()->can(PermissionCatalog::PEOPLE_EDIT),
        ];
    }
}
