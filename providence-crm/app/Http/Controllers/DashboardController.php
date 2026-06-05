<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Person;
use App\Models\RecruitingActivity;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $pipeline = collect(Person::RECRUITING_STATUSES)
            ->map(fn (string $status) => [
                'status' => $status,
                'count' => Person::query()
                    ->where('recruiting_status', $status)
                    ->count(),
            ]);

        return view('dashboard', [
            'stats' => [
                'churches' => Church::count(),
                'people' => Person::count(),
                'prospects' => Person::where('relationship_status', 'prospect')->count(),
                'activities' => RecruitingActivity::count(),
            ],
            'pipeline' => $pipeline,
            'recentPeople' => Person::with(['church', 'personRoles'])->latest()->take(5)->get(),
            'upcomingActivities' => RecruitingActivity::with('church')
                ->orderBy('date')
                ->take(5)
                ->get(),
        ]);
    }
}
