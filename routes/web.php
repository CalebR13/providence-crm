<?php

use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\ChurchController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataQualityController;
use App\Http\Controllers\EventAttendanceController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\PersonNoteController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecruitingActivityController;
use App\Http\Controllers\RecruitingController;
use App\Http\Controllers\SavedViewController;
use App\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware(['auth', 'active_user'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/search', [SearchController::class, 'index'])->name('search.index');
    Route::get('/search/suggestions', [SearchController::class, 'suggestions'])->name('search.suggestions');
    Route::get('/search/churches/options', [SearchController::class, 'churchOptions'])->name('search.churches.options');
    Route::get('/search/people/options', [SearchController::class, 'personOptions'])->name('search.people.options');
    Route::redirect('/recruiting', '/segments/recruiting');
    Route::redirect('/segments', '/segments/recruiting')->name('segments.index');
    Route::get('/segments/recruiting', [RecruitingController::class, 'index'])->name('recruiting.index');
    Route::get('/segments/recruiting/filters', [RecruitingController::class, 'filters'])->name('recruiting.filters');
    Route::view('/segments/academic', 'segments.placeholder', [
        'segmentKey' => 'academic',
        'segmentName' => 'Academic',
        'segmentDescription' => 'Current students, alumni, former students, academic history, and completion status.',
    ])->name('segments.academic.index');
    Route::view('/segments/ministry', 'segments.placeholder', [
        'segmentKey' => 'ministry',
        'segmentName' => 'Ministry',
        'segmentDescription' => 'Pastors, assistants, church workers, youth contacts, and ministry prospects.',
    ])->name('segments.ministry.index');
    Route::view('/segments/guest-speakers', 'segments.placeholder', [
        'segmentKey' => 'guest-speakers',
        'segmentName' => 'Guest Speakers',
        'segmentDescription' => 'Potential speakers, prior events, declined events, preferences, and pairing notes.',
    ])->name('segments.guest-speakers.index');
    Route::middleware('role:system_admin')->group(function () {
        Route::get('/admin/users', [AdminUserController::class, 'index'])->name('admin.users.index');
        Route::post('/admin/users/invitations', [AdminUserController::class, 'invite'])->name('admin.users.invitations.store');
        Route::delete('/admin/users/invitations/{invitation}', [AdminUserController::class, 'destroyInvitation'])->name('admin.users.invitations.destroy');
        Route::patch('/admin/users/{user}/roles', [AdminUserController::class, 'updateRoles'])->name('admin.users.roles.update');
        Route::patch('/admin/users/{user}/status', [AdminUserController::class, 'updateStatus'])->name('admin.users.status.update');
        Route::delete('/admin/users/{user}', [AdminUserController::class, 'destroy'])->name('admin.users.destroy');
        Route::get('/admin/data-quality', [DataQualityController::class, 'index'])->name('admin.data-quality.index');
        Route::get('/admin/data-quality/{category}', [DataQualityController::class, 'show'])->name('admin.data-quality.show');
        Route::get('/import', [ImportController::class, 'index'])->name('import.index');
        Route::post('/import/preview', [ImportController::class, 'preview'])->name('import.preview');
        Route::post('/import/process', [ImportController::class, 'process'])->name('import.process');
        Route::post('/import/pipedrive/dry-run', [ImportController::class, 'pipedriveDryRun'])->name('import.pipedrive.dry-run');
        Route::post('/import/pipedrive/process', [ImportController::class, 'pipedriveProcess'])->name('import.pipedrive.process');
        Route::get('/import/pipedrive/runs/{importRun}/drawer', [ImportController::class, 'pipedriveRunDrawer'])->name('import.pipedrive.runs.drawer');
        Route::post('/import/pipedrive/runs/{importRun}/cancel', [ImportController::class, 'cancelPipedriveRun'])->name('import.pipedrive.runs.cancel');
    });
    Route::get('/churches/create/drawer', [ChurchController::class, 'drawerCreate'])->name('churches.drawer.create');
    Route::get('/churches/{church}/drawer', [ChurchController::class, 'drawer'])->name('churches.drawer');
    Route::get('/churches/{church}/drawer/edit', [ChurchController::class, 'drawerEdit'])->name('churches.drawer.edit');
    Route::get('/people/create/drawer', [PersonController::class, 'drawerCreate'])->name('people.drawer.create');
    Route::get('/people/bulk/emails', [PersonController::class, 'bulkEmails'])->name('people.bulk-emails');
    Route::get('/people/{person}/drawer', [PersonController::class, 'drawer'])->name('people.drawer');
    Route::get('/people/{person}/drawer/edit', [PersonController::class, 'drawerEdit'])->name('people.drawer.edit');
    Route::post('/people/{person}/notes', [PersonNoteController::class, 'store'])->name('people.notes.store');
    Route::get('/recruiting-activities/create/drawer', [RecruitingActivityController::class, 'drawerCreate'])->name('recruiting-activities.drawer.create');
    Route::resource('churches', ChurchController::class);
    Route::resource('events', EventController::class);
    Route::post('/events/{event}/attendances', [EventAttendanceController::class, 'store'])->name('events.attendances.store');
    Route::delete('/event-attendances/{eventAttendance}', [EventAttendanceController::class, 'destroy'])->name('event-attendances.destroy');
    Route::resource('people', PersonController::class);
    Route::resource('recruiting-activities', RecruitingActivityController::class);
    Route::get('/saved-views/{savedView}/apply', [SavedViewController::class, 'apply'])->name('saved-views.apply');
    Route::post('/saved-views/{savedView}/duplicate', [SavedViewController::class, 'duplicate'])->name('saved-views.duplicate');
    Route::post('/saved-views/{savedView}/default', [SavedViewController::class, 'setDefault'])->name('saved-views.default');
    Route::resource('saved-views', SavedViewController::class)->only(['store', 'update', 'destroy']);
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
