<?php

namespace App\Http\Controllers;

use App\Support\GlobalSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function __construct(protected GlobalSearch $search)
    {
    }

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

    public function index(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));

        return view('search.index', [
            'query' => $query,
            'results' => $query !== '' ? $this->search->search($query, 25, 25) : collect(),
        ]);
    }
}
