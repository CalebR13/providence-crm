<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use App\Support\GlobalSearch;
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
            'results' => $this->search->search($query, 6, 6)->values()->all(),
        ]);
    }

    public function churchOptions(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        $selected = (string) $request->query('selected', '');

        $churches = Church::query()
            ->select(['id', 'name', 'pastor', 'address_city', 'address_state'])
            ->when(mb_strlen($query) < 2, fn ($builder) => $builder->orderBy('name')->limit(10))
            ->when(mb_strlen($query) >= 2, function ($builder) use ($query) {
                $like = '%'.$query.'%';

                $builder
                    ->where(function ($search) use ($like) {
                        $search
                            ->where('name', 'like', $like)
                            ->orWhere('pastor', 'like', $like)
                            ->orWhere('address_city', 'like', $like)
                            ->orWhere('address_state', 'like', $like);
                    })
                    ->orderBy('name')
                    ->limit(20);
            })
            ->get();

        return view('search._church-options', [
            'churches' => $churches,
            'selected' => $selected,
            'emptyLabel' => (string) $request->query('empty_label', 'No church selected'),
        ]);
    }

    public function personOptions(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));
        $selected = (string) $request->query('selected', '');
        $excludeId = (int) $request->query('exclude_id', 0);

        $people = Person::query()
            ->select(['id', 'first_name', 'last_name', 'home_church_id', 'recruited_church_id'])
            ->with(['homeChurch:id,name,pastor,address_city,address_state', 'recruitedChurch:id,name,pastor,address_city,address_state'])
            ->when($excludeId > 0, fn ($builder) => $builder->whereKeyNot($excludeId))
            ->when(mb_strlen($query) < 2, fn ($builder) => $builder->orderBy('first_name')->orderBy('last_name')->limit(10))
            ->when(mb_strlen($query) >= 2, function ($builder) use ($query) {
                $like = '%'.$query.'%';

                $builder
                    ->where(function ($search) use ($like) {
                        $search
                            ->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like])
                            ->orWhere('email', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    })
                    ->orderBy('first_name')
                    ->orderBy('last_name')
                    ->limit(20);
            })
            ->get();

        return view('search._person-options', [
            'people' => $people,
            'selected' => $selected,
            'emptyLabel' => (string) $request->query('empty_label', 'No person selected'),
        ]);
    }

    public function index(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));

        return view('search.index', [
            'query' => $query,
            'results' => $query !== '' ? $this->search->search($query, 25, 25) : collect(),
        ]);
    }

}
