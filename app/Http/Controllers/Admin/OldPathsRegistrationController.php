<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OldPathsRegistrationProjection;
use App\Models\OldPathsRegistrationReceipt;
use Illuminate\View\View;

class OldPathsRegistrationController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.old-paths-registrations.index', [
            'projections' => OldPathsRegistrationProjection::query()
                ->with('linkedMembers')
                ->withCount('linkedMembers')
                ->latest('updated_at')
                ->limit(50)
                ->get(),
            'receipts' => OldPathsRegistrationReceipt::query()
                ->withCount('attempts')
                ->latest('id')
                ->limit(100)
                ->get(),
        ]);
    }
}
