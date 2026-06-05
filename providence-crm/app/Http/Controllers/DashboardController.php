<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $recruitingPeople = Person::query()->whereNotNull('recruiting_status');

        $pipeline = collect(Person::RECRUITING_STATUSES)
            ->map(fn (string $status) => [
                'status' => $status,
                'count' => (clone $recruitingPeople)
                    ->where('recruiting_status', $status)
                    ->count(),
            ]);

        return view('dashboard', [
            'stats' => [
                'churches' => Church::count(),
                'people' => (clone $recruitingPeople)->count(),
                'prospects' => (clone $recruitingPeople)->where('relationship_status', 'prospect')->count(),
            ],
            'pipeline' => $pipeline,
            'recentPeople' => (clone $recruitingPeople)
                ->with(['church', 'personRoles'])
                ->latest()
                ->take(5)
                ->get(),
        ]);
    }
}
