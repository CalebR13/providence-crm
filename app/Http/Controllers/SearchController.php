<?php

namespace App\Http\Controllers;

use App\Models\Church;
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

    public function churches(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        $ids = collect((array) $request->query('ids', []))
            ->map(fn (mixed $id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $churches = Church::query()
            ->select(['id', 'name', 'pastor', 'address_city', 'address_state'])
            ->when($ids->isNotEmpty(), fn ($builder) => $builder->whereKey($ids))
            ->when($ids->isEmpty(), function ($builder) use ($query) {
                if (mb_strlen($query) < 2) {
                    $builder->orderBy('name')->limit(10);

                    return;
                }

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

        return response()->json([
            'results' => $churches
                ->map(fn (Church $church) => $this->mapChurchOption($church))
                ->values()
                ->all(),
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

    protected function mapChurchOption(Church $church): array
    {
        $location = collect([$church->address_city, $church->address_state])->filter()->join(', ');

        return [
            'id' => (string) $church->id,
            'name' => $church->display_name,
            'pastor' => $church->pastor,
            'location' => $location,
            'subtitle' => collect([$church->pastor ? 'Pastor '.$church->pastor : null, $location])->filter()->join(' · '),
        ];
    }
}
