<?php

use App\Http\Controllers\AcademicController;
use App\Http\Controllers\Admin\ActivityTypeController as AdminActivityTypeController;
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
use App\Http\Controllers\GuestSpeakerController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\MinistryController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\PersonNoteController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecruitingActivityController;
use App\Http\Controllers\RecruitingController;
use App\Http\Controllers\RecruitIntakeController;
use App\Http\Controllers\SavedViewController;
use App\Http\Controllers\SearchController;
use App\Models\SegmentScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware(['auth', 'active_user'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/search', [SearchController::class, 'index'])->name('search.index');
    Route::get('/search/suggestions', [SearchController::class, 'suggestions'])->name('search.suggestions');
    Route::get('/search/churches/options', [SearchController::class, 'churchOptions'])->name('search.churches.options');
    Route::get('/search/people/options', [SearchController::class, 'personOptions'])->name('search.people.options');
    Route::get('/search/ministry-people/options', [SearchController::class, 'ministryPersonOptions'])->name('search.ministry-people.options');
    Route::get('/search/event-speaker-people/options', [SearchController::class, 'eventSpeakerPersonOptions'])->name('search.event-speaker-people.options');
    Route::middleware('segment:recruiting')->group(function () {
        Route::get('/recruiting/new', [RecruitIntakeController::class, 'create'])->name('recruiting.intake.create');
        Route::post('/recruiting/new', [RecruitIntakeController::class, 'store'])->name('recruiting.intake.store');
        Route::get('/recruiting/new/duplicate-candidates', [RecruitIntakeController::class, 'duplicateCandidates'])->name('recruiting.intake.duplicate-candidates');
    });
    Route::redirect('/recruiting', '/segments/recruiting');
    Route::get('/segments', function (Request $request) {
        $route = match ($request->user()->firstAccessibleSegmentScopeKey()) {
            SegmentScope::RECRUITING => 'recruiting.index',
            SegmentScope::ACADEMIC => 'segments.academic.index',
            SegmentScope::MINISTRY => 'segments.ministry.index',
            SegmentScope::GUEST_SPEAKERS => 'segments.guest-speakers.index',
            default => null,
        };

        abort_unless($route, 403);

        return redirect()->route($route);
    })->name('segments.index');
    Route::middleware('segment:recruiting')->group(function () {
        Route::get('/segments/recruiting', [RecruitingController::class, 'index'])->name('recruiting.index');
        Route::get('/segments/recruiting/new/drawer', [RecruitIntakeController::class, 'drawerCreate'])->name('recruiting.intake.drawer.create');
        Route::get('/segments/recruiting/filters', [RecruitingController::class, 'filters'])->name('recruiting.filters');
        Route::get('/segments/recruiting/church-options', [RecruitingController::class, 'churchOptions'])->name('recruiting.church-options');
        Route::get('/segments/recruiting/bulk/emails', [RecruitingController::class, 'bulkEmails'])->name('recruiting.bulk-emails');
        Route::post('/segments/recruiting/bulk/export', [RecruitingController::class, 'bulkExport'])->name('recruiting.bulk-export');
        Route::post('/segments/recruiting/bulk/apply-tag', [RecruitingController::class, 'bulkApplyTag'])->name('recruiting.bulk-apply-tag');
        Route::post('/segments/recruiting/bulk/recruiter', [RecruitingController::class, 'bulkRecruiter'])->name('recruiting.bulk-recruiter');
        Route::post('/segments/recruiting/bulk/stage', [RecruitingController::class, 'bulkStage'])->name('recruiting.bulk-stage');
        Route::post('/segments/recruiting/bulk/deactivate', [RecruitingController::class, 'bulkDeactivate'])->name('recruiting.bulk-deactivate');
    });
    Route::middleware('segment:academic')->group(function () {
        Route::get('/segments/academic', [AcademicController::class, 'index'])->name('segments.academic.index');
        Route::get('/segments/academic/filters', [AcademicController::class, 'filters'])->name('segments.academic.filters');
        Route::get('/segments/academic/bulk/emails', [AcademicController::class, 'bulkEmails'])->name('segments.academic.bulk-emails');
        Route::post('/segments/academic/bulk/export', [AcademicController::class, 'bulkExport'])->name('segments.academic.bulk-export');
        Route::post('/segments/academic/bulk/apply-tag', [AcademicController::class, 'bulkApplyTag'])->name('segments.academic.bulk-apply-tag');
    });
    Route::middleware('segment:ministry')->group(function () {
        Route::get('/segments/ministry', [MinistryController::class, 'index'])->name('segments.ministry.index');
        Route::get('/segments/ministry/filters', [MinistryController::class, 'filters'])->name('segments.ministry.filters');
        Route::get('/segments/ministry/church-options', [MinistryController::class, 'churchOptions'])->name('segments.ministry.church-options');
        Route::get('/segments/ministry/bulk/emails', [MinistryController::class, 'bulkEmails'])->name('segments.ministry.bulk-emails');
        Route::post('/segments/ministry/bulk/export', [MinistryController::class, 'bulkExport'])->name('segments.ministry.bulk-export');
        Route::post('/segments/ministry/bulk/apply-tag', [MinistryController::class, 'bulkApplyTag'])->name('segments.ministry.bulk-apply-tag');
    });
    Route::middleware('segment:guest_speakers')->group(function () {
        Route::get('/segments/guest-speakers', [GuestSpeakerController::class, 'index'])->name('segments.guest-speakers.index');
        Route::get('/segments/guest-speakers/filters', [GuestSpeakerController::class, 'filters'])->name('segments.guest-speakers.filters');
        Route::get('/segments/guest-speakers/bulk/emails', [GuestSpeakerController::class, 'bulkEmails'])->name('segments.guest-speakers.bulk-emails');
        Route::post('/segments/guest-speakers/bulk/export', [GuestSpeakerController::class, 'bulkExport'])->name('segments.guest-speakers.bulk-export');
        Route::post('/segments/guest-speakers/bulk/apply-tag', [GuestSpeakerController::class, 'bulkApplyTag'])->name('segments.guest-speakers.bulk-apply-tag');
    });
    Route::middleware('role:system_admin')->group(function () {
        Route::redirect('/admin/settings', '/admin/settings/general')->name('admin.settings.index');
        Route::get('/admin/settings/general', [GeneralSettingsController::class, 'edit'])->name('admin.settings.general.edit');
        Route::patch('/admin/settings/general', [GeneralSettingsController::class, 'update'])->name('admin.settings.general.update');
        Route::get('/admin/settings/tags', [AdminTagController::class, 'index'])->name('admin.settings.tags.index');
        Route::post('/admin/settings/tags', [AdminTagController::class, 'store'])->name('admin.settings.tags.store');
        Route::get('/admin/settings/tags/create', [AdminTagController::class, 'drawerCreate'])->name('admin.settings.tags.drawer.create');
        Route::get('/admin/settings/tags/{tag}/row', [AdminTagController::class, 'row'])->name('admin.settings.tags.row');
        Route::get('/admin/settings/tags/{tag}/drawer/edit', [AdminTagController::class, 'drawerEdit'])->name('admin.settings.tags.drawer.edit');
        Route::patch('/admin/settings/tags/{tag}', [AdminTagController::class, 'update'])->name('admin.settings.tags.update');
        Route::patch('/admin/settings/tags/{tag}/status', [AdminTagController::class, 'updateStatus'])->name('admin.settings.tags.status.update');
        Route::delete('/admin/settings/tags/{tag}', [AdminTagController::class, 'destroy'])->name('admin.settings.tags.destroy');
        Route::get('/admin/settings/activities', [AdminActivityTypeController::class, 'index'])->name('admin.settings.activity-types.index');
        Route::post('/admin/settings/activities', [AdminActivityTypeController::class, 'store'])->name('admin.settings.activity-types.store');
        Route::get('/admin/settings/activities/create', [AdminActivityTypeController::class, 'drawerCreate'])->name('admin.settings.activity-types.drawer.create');
        Route::get('/admin/settings/activities/{activityType}/row', [AdminActivityTypeController::class, 'row'])->name('admin.settings.activity-types.row');
        Route::get('/admin/settings/activities/{activityType}/drawer/edit', [AdminActivityTypeController::class, 'drawerEdit'])->name('admin.settings.activity-types.drawer.edit');
        Route::patch('/admin/settings/activities/{activityType}', [AdminActivityTypeController::class, 'update'])->name('admin.settings.activity-types.update');
        Route::patch('/admin/settings/activities/{activityType}/status', [AdminActivityTypeController::class, 'updateStatus'])->name('admin.settings.activity-types.status.update');
        Route::delete('/admin/settings/activities/{activityType}', [AdminActivityTypeController::class, 'destroy'])->name('admin.settings.activity-types.destroy');
        Route::get('/admin/settings/events', [AdminEventController::class, 'index'])->name('admin.settings.events.index');
        Route::post('/admin/settings/events', [AdminEventController::class, 'store'])->name('admin.settings.events.store');
        Route::get('/admin/settings/events/{event}/row', [AdminEventController::class, 'row'])->name('admin.settings.events.row');
        Route::get('/admin/settings/events/{event}/edit', [AdminEventController::class, 'editRow'])->name('admin.settings.events.edit-row');
        Route::patch('/admin/settings/events/{event}', [AdminEventController::class, 'update'])->name('admin.settings.events.update');
        Route::patch('/admin/settings/events/{event}/status', [AdminEventController::class, 'updateStatus'])->name('admin.settings.events.status.update');
        Route::delete('/admin/settings/events/{event}', [AdminEventController::class, 'destroy'])->name('admin.settings.events.destroy');
        Route::get('/admin/settings/users', [AdminUserController::class, 'index'])->name('admin.settings.users.index');
        Route::get('/admin/users', [AdminUserController::class, 'index'])->name('admin.users.index');
        Route::get('/admin/users/create', [AdminUserController::class, 'drawerCreate'])->name('admin.users.drawer.create');
        Route::post('/admin/users/invitations', [AdminUserController::class, 'invite'])->name('admin.users.invitations.store');
        Route::delete('/admin/users/invitations/{invitation}', [AdminUserController::class, 'destroyInvitation'])->name('admin.users.invitations.destroy');
        Route::get('/admin/users/{user}/edit', [AdminUserController::class, 'drawerEdit'])->name('admin.users.drawer.edit');
        Route::patch('/admin/users/{user}', [AdminUserController::class, 'update'])->name('admin.users.update');
        Route::post('/admin/users/{user}/welcome-email', [AdminUserController::class, 'resendWelcome'])->name('admin.users.welcome-email.store');
        Route::patch('/admin/users/{user}/roles', [AdminUserController::class, 'updateRoles'])->name('admin.users.roles.update');
        Route::patch('/admin/users/{user}/status', [AdminUserController::class, 'updateStatus'])->name('admin.users.status.update');
        Route::delete('/admin/users/{user}', [AdminUserController::class, 'destroy'])->name('admin.users.destroy');
        Route::get('/admin/data-quality', [DataQualityController::class, 'index'])->name('admin.data-quality.index');
        Route::get('/admin/data-quality/duplicates', [DataQualityController::class, 'duplicates'])->name('admin.data-quality.duplicates.index');
        Route::get('/admin/data-quality/duplicates/{groupKey}', [DataQualityController::class, 'compare'])->name('admin.data-quality.duplicates.compare');
        Route::post('/admin/data-quality/duplicates/{groupKey}/merge', [DataQualityController::class, 'merge'])->name('admin.data-quality.duplicates.merge');
        Route::post('/admin/data-quality/duplicates/{groupKey}/dismiss', [DataQualityController::class, 'dismiss'])->name('admin.data-quality.duplicates.dismiss');
        Route::get('/admin/data-quality/no-church', [DataQualityController::class, 'noChurch'])->name('admin.data-quality.no-church');
        Route::post('/admin/data-quality/churches-without-pastor/{church}/link', [DataQualityController::class, 'linkSeniorPastor'])->name('admin.data-quality.churches.link');
        Route::post('/admin/data-quality/churches-without-pastor/{church}/review', [DataQualityController::class, 'reviewMissingSeniorPastor'])->name('admin.data-quality.churches.review');
        Route::delete('/admin/data-quality/churches-without-pastor/{church}/review', [DataQualityController::class, 'reopenMissingSeniorPastorReview'])->name('admin.data-quality.churches.review.reopen');
        Route::get('/admin/data-quality/{category}', [DataQualityController::class, 'show'])->name('admin.data-quality.show');
        Route::get('/import', [ImportController::class, 'index'])->name('import.index');
        Route::get('/import/pipedrive', [ImportController::class, 'pipedriveIndex'])->name('import.pipedrive.index');
        Route::get('/import/pipedrive/event-attendance', [ImportController::class, 'pipedriveEventAttendanceIndex'])->name('import.pipedrive.event-attendance.index');
        Route::get('/import/interest-cards', [ImportController::class, 'interestCardsIndex'])->name('import.interest-cards.index');
        Route::post('/import/preview', [ImportController::class, 'preview'])->name('import.preview');
        Route::post('/import/process', [ImportController::class, 'process'])->name('import.process');
        Route::post('/import/pipedrive/dry-run', [ImportController::class, 'pipedriveDryRun'])->name('import.pipedrive.dry-run');
        Route::post('/import/pipedrive/process', [ImportController::class, 'pipedriveProcess'])->name('import.pipedrive.process');
        Route::post('/import/pipedrive/event-attendance/dry-run', [ImportController::class, 'pipedriveEventAttendanceDryRun'])->name('import.pipedrive.event-attendance.dry-run');
        Route::post('/import/pipedrive/event-attendance/process', [ImportController::class, 'pipedriveEventAttendanceProcess'])->name('import.pipedrive.event-attendance.process');
        Route::post('/import/events-nwbbc/load', [ImportController::class, 'eventsNwbbcLoad'])->name('import.events-nwbbc.load');
        Route::post('/import/events-nwbbc/dry-run', [ImportController::class, 'eventsNwbbcDryRun'])->name('import.events-nwbbc.dry-run');
        Route::post('/import/events-nwbbc/process', [ImportController::class, 'eventsNwbbcProcess'])->name('import.events-nwbbc.process');
        Route::get('/import/events-nwbbc/runs/status', [ImportController::class, 'eventsNwbbcRunsStatus'])->name('import.events-nwbbc.runs.status');
        Route::post('/import/events-nwbbc/runs/{importRun}/sync-approved', [ImportController::class, 'eventsNwbbcSyncApproved'])->name('import.events-nwbbc.runs.sync-approved');
        Route::patch('/import/events-nwbbc/review-items/{importReviewItem}', [ImportController::class, 'eventsNwbbcReviewItemUpdate'])->name('import.events-nwbbc.review-items.update');
        Route::get('/import/pipedrive/runs/{importRun}/drawer', [ImportController::class, 'pipedriveRunDrawer'])->name('import.pipedrive.runs.drawer');
        Route::post('/import/pipedrive/runs/{importRun}/cancel', [ImportController::class, 'cancelPipedriveRun'])->name('import.pipedrive.runs.cancel');
    });
    Route::get('/churches/create/drawer', [ChurchController::class, 'drawerCreate'])->name('churches.drawer.create');
    Route::get('/churches/bulk/emails', [ChurchController::class, 'bulkEmails'])->name('churches.bulk-emails');
    Route::post('/churches/bulk/export', [ChurchController::class, 'bulkExport'])->name('churches.bulk-export');
    Route::get('/churches/{church}/drawer', [ChurchController::class, 'drawer'])->name('churches.drawer');
    Route::get('/churches/{church}/drawer/edit', [ChurchController::class, 'drawerEdit'])->name('churches.drawer.edit');
    Route::get('/people/create/drawer', [PersonController::class, 'drawerCreate'])->name('people.drawer.create');
    Route::get('/people/church-options', [PersonController::class, 'churchOptions'])->name('people.church-options');
    Route::get('/people/bulk/emails', [PersonController::class, 'bulkEmails'])->name('people.bulk-emails');
    Route::post('/people/bulk/export', [PersonController::class, 'bulkExport'])->name('people.bulk-export');
    Route::post('/people/bulk/apply-tag', [PersonController::class, 'bulkApplyTag'])->name('people.bulk-apply-tag');
    Route::get('/people/{person}/profile/fields/{field}/edit', [PersonController::class, 'profileFieldEdit'])->name('people.profile.fields.edit');
    Route::patch('/people/{person}/profile/fields/{field}', [PersonController::class, 'profileFieldUpdate'])->name('people.profile.fields.update');
    Route::get('/people/{person}/profile/church/modal/edit', [PersonController::class, 'profileChurchModalEdit'])->name('people.profile.church.modal.edit');
    Route::get('/people/{person}/profile/profiles/{profile}/modal/create', [PersonController::class, 'profileProfileModalCreate'])->name('people.profile.profiles.modal.create');
    Route::post('/people/{person}/profile/profiles/{profile}', [PersonController::class, 'profileProfileStore'])->name('people.profile.profiles.store');
    Route::get('/people/{person}/profile/recruiting/modal/reactivate', [PersonController::class, 'profileRecruitingReactivateModal'])->name('people.profile.recruiting.modal.reactivate');
    Route::post('/people/{person}/profile/recruiting/reactivate', [PersonController::class, 'profileRecruitingReactivate'])->name('people.profile.recruiting.reactivate');
    Route::get('/people/{person}/drawer', [PersonController::class, 'drawer'])->name('people.drawer');
    Route::get('/people/{person}/drawer/edit', [PersonController::class, 'drawerEdit'])->name('people.drawer.edit');
    Route::get('/people/{person}/drawer/church/modal/edit', [PersonController::class, 'drawerChurchModalEdit'])->name('people.drawer.church.modal.edit');
    Route::get('/people/{person}/drawer/fields/{field}/edit', [PersonController::class, 'drawerFieldEdit'])->name('people.drawer.fields.edit');
    Route::patch('/people/{person}/drawer/fields/{field}', [PersonController::class, 'drawerFieldUpdate'])->name('people.drawer.fields.update');
    Route::post('/people/{person}/drawer/recruiting/deactivate', [PersonController::class, 'drawerRecruitingDeactivate'])->name('people.drawer.recruiting.deactivate');
    Route::post('/people/{person}/drawer/recruiting/accept-application', [PersonController::class, 'drawerRecruitingAcceptApplication'])->name('people.drawer.recruiting.accept-application');
    Route::post('/people/{person}/drawer/academic/deactivate', [PersonController::class, 'drawerAcademicDeactivate'])->name('people.drawer.academic.deactivate');
    Route::get('/people/{person}/notes/modal/create', [PersonNoteController::class, 'modalCreate'])->name('people.notes.modal.create');
    Route::post('/people/{person}/notes', [PersonNoteController::class, 'store'])->name('people.notes.store');
    Route::get('/people/{person}/notes/{note}/modal/edit', [PersonNoteController::class, 'modalEdit'])->name('people.notes.modal.edit');
    Route::patch('/people/{person}/notes/{note}', [PersonNoteController::class, 'update'])->name('people.notes.update');
    Route::delete('/people/{person}/notes/{note}', [PersonNoteController::class, 'destroy'])->name('people.notes.destroy');
    Route::get('/people/{person}/activities/modal/create', [RecruitingActivityController::class, 'personModalCreate'])->name('people.activities.modal.create');
    Route::get('/people/{person}/activities/{activity}/modal/edit', [RecruitingActivityController::class, 'personModalEdit'])->name('people.activities.modal.edit');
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
    Route::middleware('segment:guest_speakers')->group(function () {
        Route::get('/events/{event}/speakers/drawer', [EventAttendanceController::class, 'speakerDrawer'])->name('events.speakers.drawer');
        Route::post('/events/{event}/speakers', [EventAttendanceController::class, 'storeSpeaker'])->name('events.speakers.store');
        Route::get('/event-speakers/{eventSpeaker}/drawer', [EventAttendanceController::class, 'speakerEditDrawer'])->name('event-speakers.drawer');
        Route::patch('/event-speakers/{eventSpeaker}', [EventAttendanceController::class, 'updateSpeaker'])->name('event-speakers.update');
        Route::delete('/event-speakers/{eventSpeaker}', [EventAttendanceController::class, 'destroySpeaker'])->name('event-speakers.destroy');
    });
    Route::get('/events/{event}/attendance-groups/{church}/people', [EventAttendanceController::class, 'groupPeople'])->name('events.attendance-groups.people');
    Route::get('/events/{event}/attendance-groups/{church}/available-people', [EventAttendanceController::class, 'availableGroupPeople'])->name('events.attendance-groups.available-people');
    Route::delete('/event-attendances/{eventAttendance}', [EventAttendanceController::class, 'destroy'])->name('event-attendances.destroy');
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
