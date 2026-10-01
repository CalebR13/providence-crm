<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use App\Models\SegmentScope;
use App\Support\GlobalSearch;
use App\Support\PermissionCatalog;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function __construct(protected GlobalSearch $search) {}

    public function suggestions(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        if (mb_strlen($query) < 2) {
            return response()->json(['results' => []]);
        }

        return response()->json([
            'results' => $this->search->search($query, 6, 6, $request->user())->values()->all(),
        ]);
    }

    public function churchOptions(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        $selected = (string) $request->query('selected', '');
        $tokens = $this->searchTokens($query);

        $churches = mb_strlen($query) < 2 || $tokens === []
            ? collect()
            : Church::query()
                ->select(['id', 'name', 'senior_pastor_id', 'pastor', 'address_city', 'address_state'])
                ->with('seniorPastor:id,first_name,last_name')
                ->where(function ($builder) use ($tokens): void {
                    foreach ($tokens as $token) {
                        $like = '%'.$token.'%';
                        $phoneTerm = PhoneNumber::normalizeUs($token);

                        $builder->where(function ($term) use ($like, $phoneTerm): void {
                            $term
                                ->where('name', 'like', $like)
                                ->orWhere('pastor', 'like', $like)
                                ->orWhere('address_city', 'like', $like)
                                ->orWhere('address_state', 'like', $like)
                                ->orWhere('address_zip', 'like', $like)
                                ->orWhere('email', 'like', $like)
                                ->orWhere('website', 'like', $like);

                            if ($phoneTerm) {
                                $term->orWhere('phone', 'like', '%'.$phoneTerm.'%');
                            }

                            $term->orWhereHas('seniorPastor', function ($personQuery) use ($like): void {
                                $personQuery
                                    ->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like)
                                    ->orWhere('email', 'like', $like)
                                    ->orWhere('phone', 'like', $like);
                            });
                        });
                    }
                })
                ->orderBy('name')
                ->limit(20)
                ->get();

        return view('search._church-options', [
            'churches' => $churches,
            'selected' => $selected,
            'emptyLabel' => (string) $request->query('empty_label', 'No church selected'),
            'showEmptyOption' => mb_strlen($query) >= 2 && $tokens !== [] && $selected !== '',
            'query' => $query,
        ]);
    }

    private function searchTokens(string $query): array
    {
        return collect(preg_split('/[^\pL\pN]+/u', mb_strtolower($query)) ?: [])
            ->map(fn (string $token) => trim($token))
            ->filter(fn (string $token) => $token !== '')
            ->values()
            ->all();
    }

    public function personOptions(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        $selected = (string) $request->query('selected', '');
        $excludeId = (int) $request->query('exclude_id', 0);
        $minimumQueryLength = max(0, (int) $request->query('min_chars', 0));
        $queryTooShort = $minimumQueryLength > 0 && mb_strlen($query) < $minimumQueryLength;

        $people = $queryTooShort
            ? collect()
            : Person::query()
                ->when(! $request->user()->can(PermissionCatalog::EVENT_ATTENDANCE_EDIT), fn ($builder) => $builder->visibleToUser($request->user()))
                ->select(['id', 'first_name', 'last_name', 'maiden_name', 'birthday', 'home_church_id'])
                ->with([
                    'homeChurch' => fn ($query) => $query->select(['churches.id', 'name', 'senior_pastor_id', 'pastor', 'address_city', 'address_state']),
                    'homeChurch.seniorPastor:id,first_name,last_name',
                    'recruitingProfile:id,person_id,engagement_stage,hs_grad_year,inactive_at',
                    'academicProfile:id,person_id,student_status,pbc_grad_year,completion_status',
                    'ministryProfile:id,person_id,primary_role',
                    'guestSpeakerProfile:id,person_id',
                ])
                ->withCount([
                    'eventSpeakers as used_speaker_event_count' => fn ($query) => $query->whereIn('status', ['confirmed', 'pending']),
                ])
                ->when($excludeId > 0, fn ($builder) => $builder->whereKeyNot($excludeId))
                ->when(mb_strlen($query) < 2, fn ($builder) => $builder->orderBy('first_name')->orderBy('last_name')->limit(10))
                ->when(mb_strlen($query) >= 2, function ($builder) use ($query) {
                    $builder
                        ->searchNameContact($query)
                        ->orderBy('first_name')
                        ->orderBy('last_name')
                        ->limit(20);
                })
                ->get();

        return view('search._person-options', [
            'people' => $people,
            'selected' => $selected,
            'emptyLabel' => (string) $request->query('empty_label', 'No person selected'),
            'allowEmpty' => $request->boolean('allow_empty', true),
            'minimumQueryLength' => $minimumQueryLength,
            'query' => $query,
        ]);
    }

    public function ministryPersonOptions(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        $selected = (string) $request->query('selected', '');

        $people = mb_strlen($query) < 2
            ? collect()
            : Person::query()
                ->visibleToUser($request->user())
                ->select(['id', 'first_name', 'last_name', 'maiden_name', 'birthday', 'home_church_id'])
                ->with([
                    'homeChurch:id,name,senior_pastor_id,pastor,address_city,address_state',
                    'homeChurch.seniorPastor:id,first_name,last_name',
                    'ministryProfile:id,person_id,primary_role',
                    'recruitingProfile:id,person_id,engagement_stage,hs_grad_year,inactive_at',
                    'academicProfile:id,person_id,student_status,pbc_grad_year,completion_status',
                    'guestSpeakerProfile:id,person_id',
                ])
                ->withCount([
                    'eventSpeakers as used_speaker_event_count' => fn ($query) => $query->whereIn('status', ['confirmed', 'pending']),
                ])
                ->whereHas('ministryProfile')
                ->searchNameContact($query)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->limit(20)
                ->get();

        return view('search._person-options', [
            'people' => $people,
            'selected' => $selected,
            'emptyLabel' => (string) $request->query('empty_label', 'No person selected'),
            'allowEmpty' => $request->boolean('allow_empty', true),
        ]);
    }

    public function eventSpeakerPersonOptions(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        $selected = (string) $request->query('selected', '');
        $canCreateMinistryProfile = (bool) $request->user()?->canEditSegment(SegmentScope::MINISTRY);

        $ministryPeople = mb_strlen($query) < 2
            ? collect()
            : Person::query()
                ->visibleToUser($request->user())
                ->select(['id', 'first_name', 'last_name', 'maiden_name', 'home_church_id'])
                ->with(['homeChurch:id,name,senior_pastor_id,pastor,address_city,address_state', 'homeChurch.seniorPastor:id,first_name,last_name', 'ministryProfile:id,person_id,primary_role'])
                ->whereHas('ministryProfile')
                ->searchNameContact($query)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->limit(20)
                ->get();

        $peopleWithoutMinistryProfiles = $canCreateMinistryProfile && mb_strlen($query) >= 2 && $ministryPeople->isEmpty()
            ? Person::query()
                ->visibleToUser($request->user())
                ->select(['id', 'first_name', 'last_name', 'maiden_name', 'home_church_id'])
                ->with(['homeChurch:id,name,senior_pastor_id,pastor,address_city,address_state', 'homeChurch.seniorPastor:id,first_name,last_name'])
                ->whereDoesntHave('ministryProfile')
                ->searchNameContact($query)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->limit(20)
                ->get()
            : collect();

        return view('search._event-speaker-person-options', [
            'ministryPeople' => $ministryPeople,
            'peopleWithoutMinistryProfiles' => $peopleWithoutMinistryProfiles,
            'selected' => $selected,
            'query' => $query,
        ]);
    }

    public function index(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));

        return view('search.index', [
            'query' => $query,
            'results' => $query !== '' ? $this->search->search($query, 25, 25, $request->user()) : collect(),
        ]);
    }
}
