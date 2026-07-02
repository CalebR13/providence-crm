<?php

use App\Http\Controllers\Admin\EventController as AdminEventController;
use App\Http\Controllers\Admin\GeneralSettingsController;
use App\Http\Controllers\Admin\TagController as AdminTagController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\ChurchController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataQualityController;
use App\Http\Controllers\EventAttendanceController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventYearController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\MinistryController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\PersonNoteController;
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
    Route::get('/search/ministry-people/options', [SearchController::class, 'ministryPersonOptions'])->name('search.ministry-people.options');
    Route::redirect('/recruiting', '/segments/recruiting');
    Route::redirect('/segments', '/segments/recruiting')->name('segments.index');
    Route::get('/segments/recruiting', [RecruitingController::class, 'index'])->name('recruiting.index');
    Route::get('/segments/recruiting/filters', [RecruitingController::class, 'filters'])->name('recruiting.filters');
    Route::get('/segments/recruiting/bulk/emails', [RecruitingController::class, 'bulkEmails'])->name('recruiting.bulk-emails');
    Route::post('/segments/recruiting/bulk/export', [RecruitingController::class, 'bulkExport'])->name('recruiting.bulk-export');
    Route::view('/segments/academic', 'segments.placeholder', [
        'segmentKey' => 'academic',
        'segmentName' => 'Academic',
        'segmentDescription' => 'Current students, alumni, former students, academic history, and completion status.',
    ])->name('segments.academic.index');
    Route::get('/segments/ministry', [MinistryController::class, 'index'])->name('segments.ministry.index');
    Route::get('/segments/ministry/filters', [MinistryController::class, 'filters'])->name('segments.ministry.filters');
    Route::get('/segments/ministry/bulk/emails', [MinistryController::class, 'bulkEmails'])->name('segments.ministry.bulk-emails');
    Route::post('/segments/ministry/bulk/export', [MinistryController::class, 'bulkExport'])->name('segments.ministry.bulk-export');
    Route::view('/segments/guest-speakers', 'segments.placeholder', [
        'segmentKey' => 'guest-speakers',
        'segmentName' => 'Guest Speakers',
        'segmentDescription' => 'Potential speakers, prior events, declined events, preferences, and pairing notes.',
    ])->name('segments.guest-speakers.index');
    Route::middleware('role:system_admin')->group(function () {
        Route::redirect('/admin/settings', '/admin/settings/general')->name('admin.settings.index');
        Route::get('/admin/settings/general', [GeneralSettingsController::class, 'edit'])->name('admin.settings.general.edit');
        Route::patch('/admin/settings/general', [GeneralSettingsController::class, 'update'])->name('admin.settings.general.update');
        Route::get('/admin/settings/tags', [AdminTagController::class, 'index'])->name('admin.settings.tags.index');
        Route::get('/admin/settings/tags/{tag}/row', [AdminTagController::class, 'row'])->name('admin.settings.tags.row');
        Route::get('/admin/settings/tags/{tag}/drawer/edit', [AdminTagController::class, 'drawerEdit'])->name('admin.settings.tags.drawer.edit');
        Route::patch('/admin/settings/tags/{tag}', [AdminTagController::class, 'update'])->name('admin.settings.tags.update');
        Route::patch('/admin/settings/tags/{tag}/status', [AdminTagController::class, 'updateStatus'])->name('admin.settings.tags.status.update');
        Route::delete('/admin/settings/tags/{tag}', [AdminTagController::class, 'destroy'])->name('admin.settings.tags.destroy');
        Route::get('/admin/settings/events', [AdminEventController::class, 'index'])->name('admin.settings.events.index');
        Route::post('/admin/settings/events', [AdminEventController::class, 'store'])->name('admin.settings.events.store');
        Route::get('/admin/settings/events/{event}/row', [AdminEventController::class, 'row'])->name('admin.settings.events.row');
        Route::get('/admin/settings/events/{event}/edit', [AdminEventController::class, 'editRow'])->name('admin.settings.events.edit-row');
        Route::patch('/admin/settings/events/{event}', [AdminEventController::class, 'update'])->name('admin.settings.events.update');
        Route::patch('/admin/settings/events/{event}/status', [AdminEventController::class, 'updateStatus'])->name('admin.settings.events.status.update');
        Route::delete('/admin/settings/events/{event}', [AdminEventController::class, 'destroy'])->name('admin.settings.events.destroy');
        Route::get('/admin/settings/users', [AdminUserController::class, 'index'])->name('admin.settings.users.index');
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
    Route::get('/churches/bulk/emails', [ChurchController::class, 'bulkEmails'])->name('churches.bulk-emails');
    Route::post('/churches/bulk/export', [ChurchController::class, 'bulkExport'])->name('churches.bulk-export');
    Route::get('/churches/{church}/drawer', [ChurchController::class, 'drawer'])->name('churches.drawer');
    Route::get('/churches/{church}/drawer/edit', [ChurchController::class, 'drawerEdit'])->name('churches.drawer.edit');
    Route::get('/people/create/drawer', [PersonController::class, 'drawerCreate'])->name('people.drawer.create');
    Route::get('/people/bulk/emails', [PersonController::class, 'bulkEmails'])->name('people.bulk-emails');
    Route::post('/people/bulk/export', [PersonController::class, 'bulkExport'])->name('people.bulk-export');
    Route::get('/people/{person}/drawer', [PersonController::class, 'drawer'])->name('people.drawer');
    Route::get('/people/{person}/drawer/edit', [PersonController::class, 'drawerEdit'])->name('people.drawer.edit');
    Route::post('/people/{person}/notes', [PersonNoteController::class, 'store'])->name('people.notes.store');
    Route::get('/activities/create/drawer', [RecruitingActivityController::class, 'drawerCreate'])->name('activities.drawer.create');
    Route::get('/events/create/drawer', [EventController::class, 'drawerCreate'])->name('events.drawer.create');
    Route::get('/events/{event}/drawer/edit', [EventController::class, 'drawerEdit'])->name('events.drawer.edit');
    Route::resource('churches', ChurchController::class);
    Route::resource('events', EventController::class)->except(['edit']);
    Route::delete('/event-years/{eventYear}', [EventYearController::class, 'destroy'])->name('event-years.destroy');
    Route::post('/events/{event}/attendances', [EventAttendanceController::class, 'store'])->name('events.attendances.store');
    Route::post('/events/{event}/attendances/bulk', [EventAttendanceController::class, 'bulkStore'])->name('events.attendances.bulk-store');
    Route::get('/events/{event}/attendances/church/drawer', [EventAttendanceController::class, 'churchDrawer'])->name('events.attendances.drawer.church');
    Route::get('/events/{event}/attendances/church/drawer/group', [EventAttendanceController::class, 'churchDrawerGroup'])->name('events.attendances.drawer.church.group');
    Route::get('/events/{event}/attendances/person/drawer', [EventAttendanceController::class, 'personDrawer'])->name('events.attendances.drawer.person');
    Route::get('/events/{event}/speakers/drawer', [EventAttendanceController::class, 'speakerDrawer'])->name('events.speakers.drawer');
    Route::post('/events/{event}/speakers', [EventAttendanceController::class, 'storeSpeaker'])->name('events.speakers.store');
    Route::get('/events/{event}/attendance-groups/{church}/people', [EventAttendanceController::class, 'groupPeople'])->name('events.attendance-groups.people');
    Route::get('/events/{event}/attendance-groups/{church}/available-people', [EventAttendanceController::class, 'availableGroupPeople'])->name('events.attendance-groups.available-people');
    Route::delete('/event-attendances/{eventAttendance}', [EventAttendanceController::class, 'destroy'])->name('event-attendances.destroy');
    Route::delete('/event-speakers/{eventSpeaker}', [EventAttendanceController::class, 'destroySpeaker'])->name('event-speakers.destroy');
    Route::resource('people', PersonController::class);
    Route::resource('activities', RecruitingActivityController::class);
    Route::get('/saved-views/{savedView}/apply', [SavedViewController::class, 'apply'])->name('saved-views.apply');
    Route::post('/saved-views/{savedView}/duplicate', [SavedViewController::class, 'duplicate'])->name('saved-views.duplicate');
    Route::post('/saved-views/{savedView}/default', [SavedViewController::class, 'setDefault'])->name('saved-views.default');
    Route::resource('saved-views', SavedViewController::class)->only(['store', 'update', 'destroy']);
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
