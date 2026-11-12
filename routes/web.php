<?php

use App\Http\Controllers\AcademicController;
use App\Http\Controllers\Admin\ActivityTypeController as AdminActivityTypeController;
use App\Http\Controllers\Admin\EventController as AdminEventController;
use App\Http\Controllers\Admin\GeneralSettingsController;
use App\Http\Controllers\Admin\IntegrationCredentialController as AdminIntegrationCredentialController;
use App\Http\Controllers\Admin\OldPathsRegistrationController as AdminOldPathsRegistrationController;
use App\Http\Controllers\Admin\ProfileCorrectionReviewController;
use App\Http\Controllers\Admin\TagController as AdminTagController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CampaignMemberController;
use App\Http\Controllers\ChurchController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataQualityController;
use App\Http\Controllers\EmailBroadcastController;
use App\Http\Controllers\EmailTemplateController;
use App\Http\Controllers\EmailUnsubscribeController;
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
use App\Http\Controllers\StagingMailpitController;
use App\Models\SegmentScope;
use App\Support\PermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request) => $request->user()
    ? redirect()->route('dashboard')
    : view('welcome'))->name('home');

// Staging only (404 elsewhere): nginx auth_request gate and login landing for /mailpit/.
Route::get('/staging/mailpit/check', [StagingMailpitController::class, 'check'])->name('staging.mailpit.check');
Route::get('/staging/mailpit', [StagingMailpitController::class, 'open'])
    ->middleware(['auth', 'active_user'])
    ->name('staging.mailpit');

// Public broadcast unsubscribe. GET only confirms (link scanners must not unsubscribe);
// POST unsubscribes and also accepts RFC 8058 one-click posts (CSRF-exempt in bootstrap/app.php).
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/email/unsubscribe/{token}', [EmailUnsubscribeController::class, 'show'])->name('email.unsubscribe.show');
    Route::post('/email/unsubscribe/{token}', [EmailUnsubscribeController::class, 'store'])->name('email.unsubscribe.store');
});

Route::middleware(['auth', 'active_user'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/search', [SearchController::class, 'index'])->name('search.index');
    Route::get('/search/suggestions', [SearchController::class, 'suggestions'])->name('search.suggestions');
    Route::get('/search/churches/options', [SearchController::class, 'churchOptions'])->middleware('permission:'.PermissionCatalog::CHURCHES_VIEW.'|'.PermissionCatalog::EVENT_ATTENDANCE_EDIT)->name('search.churches.options');
    Route::get('/search/people/options', [SearchController::class, 'personOptions'])->name('search.people.options');
    Route::get('/search/ministry-people/options', [SearchController::class, 'ministryPersonOptions'])->name('search.ministry-people.options');
    Route::get('/search/event-speaker-people/options', [SearchController::class, 'eventSpeakerPersonOptions'])->middleware(['permission:'.PermissionCatalog::EVENTS_EDIT, 'segment.edit:guest_speakers'])->name('search.event-speaker-people.options');
    Route::middleware('segment.edit:recruiting')->group(function () {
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
            SegmentScope::CAMPAIGNS => 'campaigns.index',
            default => null,
        };

        abort_unless($route, 403);

        return redirect()->route($route);
    })->name('segments.index');
    Route::middleware('segment.view:recruiting')->group(function () {
        Route::get('/segments/recruiting', [RecruitingController::class, 'index'])->name('recruiting.index');
        Route::get('/segments/recruiting/filters', [RecruitingController::class, 'filters'])->name('recruiting.filters');
        Route::get('/segments/recruiting/church-options', [RecruitingController::class, 'churchOptions'])->name('recruiting.church-options');
        Route::get('/segments/recruiting/bulk/emails', [RecruitingController::class, 'bulkEmails'])->middleware('permission:'.PermissionCatalog::DATA_EXPORT)->name('recruiting.bulk-emails');
        Route::post('/segments/recruiting/bulk/export', [RecruitingController::class, 'bulkExport'])->middleware('permission:'.PermissionCatalog::DATA_EXPORT)->name('recruiting.bulk-export');
        Route::post('/segments/recruiting/bulk/broadcast', [RecruitingController::class, 'bulkBroadcast'])->middleware('permission:'.PermissionCatalog::BROADCASTS_SEND)->name('recruiting.bulk-broadcast');
    });
    Route::middleware('segment.edit:recruiting')->group(function () {
        Route::get('/segments/recruiting/new/drawer', [RecruitIntakeController::class, 'drawerCreate'])->name('recruiting.intake.drawer.create');
        Route::post('/segments/recruiting/bulk/apply-tag', [RecruitingController::class, 'bulkApplyTag'])->name('recruiting.bulk-apply-tag');
        Route::post('/segments/recruiting/bulk/campaign', [RecruitingController::class, 'bulkCampaign'])->middleware('segment.edit:campaigns')->name('recruiting.bulk-campaign');
        Route::post('/segments/recruiting/bulk/recruiter', [RecruitingController::class, 'bulkRecruiter'])->name('recruiting.bulk-recruiter');
        Route::post('/segments/recruiting/bulk/stage', [RecruitingController::class, 'bulkStage'])->name('recruiting.bulk-stage');
        Route::post('/segments/recruiting/bulk/deactivate', [RecruitingController::class, 'bulkDeactivate'])->name('recruiting.bulk-deactivate');
    });
    Route::middleware('segment.view:academic')->group(function () {
        Route::get('/segments/academic', [AcademicController::class, 'index'])->name('segments.academic.index');
        Route::get('/segments/academic/filters', [AcademicController::class, 'filters'])->name('segments.academic.filters');
        Route::get('/segments/academic/bulk/emails', [AcademicController::class, 'bulkEmails'])->middleware('permission:'.PermissionCatalog::DATA_EXPORT)->name('segments.academic.bulk-emails');
        Route::post('/segments/academic/bulk/export', [AcademicController::class, 'bulkExport'])->middleware('permission:'.PermissionCatalog::DATA_EXPORT)->name('segments.academic.bulk-export');
        Route::post('/segments/academic/bulk/broadcast', [AcademicController::class, 'bulkBroadcast'])->middleware('permission:'.PermissionCatalog::BROADCASTS_SEND)->name('segments.academic.bulk-broadcast');
    });
    Route::middleware('segment.edit:academic')->group(function () {
        Route::post('/segments/academic/bulk/apply-tag', [AcademicController::class, 'bulkApplyTag'])->name('segments.academic.bulk-apply-tag');
        Route::post('/segments/academic/bulk/campaign', [AcademicController::class, 'bulkCampaign'])->middleware('segment.edit:campaigns')->name('segments.academic.bulk-campaign');
    });
    Route::middleware('segment.view:ministry')->group(function () {
        Route::get('/segments/ministry', [MinistryController::class, 'index'])->name('segments.ministry.index');
        Route::get('/segments/ministry/filters', [MinistryController::class, 'filters'])->name('segments.ministry.filters');
        Route::get('/segments/ministry/church-options', [MinistryController::class, 'churchOptions'])->name('segments.ministry.church-options');
        Route::get('/segments/ministry/bulk/emails', [MinistryController::class, 'bulkEmails'])->middleware('permission:'.PermissionCatalog::DATA_EXPORT)->name('segments.ministry.bulk-emails');
        Route::post('/segments/ministry/bulk/export', [MinistryController::class, 'bulkExport'])->middleware('permission:'.PermissionCatalog::DATA_EXPORT)->name('segments.ministry.bulk-export');
        Route::post('/segments/ministry/bulk/broadcast', [MinistryController::class, 'bulkBroadcast'])->middleware('permission:'.PermissionCatalog::BROADCASTS_SEND)->name('segments.ministry.bulk-broadcast');
    });
    Route::middleware('segment.edit:ministry')->group(function () {
        Route::post('/segments/ministry/bulk/apply-tag', [MinistryController::class, 'bulkApplyTag'])->name('segments.ministry.bulk-apply-tag');
        Route::post('/segments/ministry/bulk/campaign', [MinistryController::class, 'bulkCampaign'])->middleware('segment.edit:campaigns')->name('segments.ministry.bulk-campaign');
    });
    Route::middleware('segment.view:guest_speakers')->group(function () {
        Route::get('/segments/guest-speakers', [GuestSpeakerController::class, 'index'])->name('segments.guest-speakers.index');
        Route::get('/segments/guest-speakers/filters', [GuestSpeakerController::class, 'filters'])->name('segments.guest-speakers.filters');
        Route::get('/segments/guest-speakers/bulk/emails', [GuestSpeakerController::class, 'bulkEmails'])->middleware('permission:'.PermissionCatalog::DATA_EXPORT)->name('segments.guest-speakers.bulk-emails');
        Route::post('/segments/guest-speakers/bulk/export', [GuestSpeakerController::class, 'bulkExport'])->middleware('permission:'.PermissionCatalog::DATA_EXPORT)->name('segments.guest-speakers.bulk-export');
        Route::post('/segments/guest-speakers/bulk/broadcast', [GuestSpeakerController::class, 'bulkBroadcast'])->middleware('permission:'.PermissionCatalog::BROADCASTS_SEND)->name('segments.guest-speakers.bulk-broadcast');
    });
    Route::middleware('segment.edit:guest_speakers')->group(function () {
        Route::post('/segments/guest-speakers/bulk/apply-tag', [GuestSpeakerController::class, 'bulkApplyTag'])->name('segments.guest-speakers.bulk-apply-tag');
        Route::post('/segments/guest-speakers/bulk/campaign', [GuestSpeakerController::class, 'bulkCampaign'])->middleware('segment.edit:campaigns')->name('segments.guest-speakers.bulk-campaign');
    });
    Route::get('/campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
    Route::get('/campaigns/create', [CampaignController::class, 'drawerCreate'])->name('campaigns.drawer.create');
    Route::post('/campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
    Route::get('/campaigns/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show');
    Route::get('/campaigns/{campaign}/settings', [CampaignController::class, 'settings'])->name('campaigns.settings');
    Route::patch('/campaigns/{campaign}', [CampaignController::class, 'update'])->name('campaigns.update');
    Route::get('/campaigns/{campaign}/stages/create', [CampaignController::class, 'drawerCreateStage'])->name('campaigns.stages.drawer.create');
    Route::post('/campaigns/{campaign}/stages', [CampaignController::class, 'storeStage'])->name('campaigns.stages.store');
    Route::get('/campaigns/{campaign}/stages/{campaignStage}/row', [CampaignController::class, 'stageRow'])->name('campaigns.stages.row');
    Route::get('/campaigns/{campaign}/stages/{campaignStage}/drawer/edit', [CampaignController::class, 'drawerEditStage'])->name('campaigns.stages.drawer.edit');
    Route::patch('/campaigns/{campaign}/stages/{campaignStage}', [CampaignController::class, 'updateStage'])->name('campaigns.stages.update');
    Route::patch('/campaigns/{campaign}/stages/{campaignStage}/status', [CampaignController::class, 'updateStageStatus'])->name('campaigns.stages.status');
    Route::patch('/campaigns/{campaign}/stages/{campaignStage}/reorder', [CampaignController::class, 'reorderStage'])->name('campaigns.stages.reorder');
    Route::delete('/campaigns/{campaign}/stages/{campaignStage}', [CampaignController::class, 'destroyStage'])->name('campaigns.stages.destroy');
    Route::group([], function () {
        Route::get('/campaigns/{campaign}/members/create', [CampaignMemberController::class, 'drawerCreate'])->name('campaigns.members.drawer.create');
        Route::post('/campaigns/{campaign}/members', [CampaignMemberController::class, 'store'])->name('campaigns.members.store');
        Route::post('/people/{person}/campaign-memberships', [CampaignMemberController::class, 'storeForPerson'])->name('people.campaign-memberships.store');
        Route::get('/campaign-members', [CampaignMemberController::class, 'index'])->name('campaign-members.index');
        Route::get('/campaign-members/bulk/emails', [CampaignMemberController::class, 'bulkEmails'])->middleware('permission:'.PermissionCatalog::DATA_EXPORT)->name('campaign-members.bulk-emails');
        Route::post('/campaign-members/bulk/export', [CampaignMemberController::class, 'bulkExport'])->middleware('permission:'.PermissionCatalog::DATA_EXPORT)->name('campaign-members.bulk-export');
        Route::post('/campaign-members/bulk/assign', [CampaignMemberController::class, 'bulkAssign'])->name('campaign-members.bulk-assign');
        Route::post('/campaign-members/bulk/stage', [CampaignMemberController::class, 'bulkStage'])->name('campaign-members.bulk-stage');
        Route::post('/campaign-members/bulk/remove', [CampaignMemberController::class, 'bulkRemove'])->name('campaign-members.bulk-remove');
        Route::delete('/campaign-members/{campaignMember}', [CampaignMemberController::class, 'destroy'])->name('campaign-members.destroy');
        Route::get('/campaign-members/{campaignMember}/drawer', [CampaignMemberController::class, 'drawer'])->name('campaign-members.drawer');
        Route::get('/campaign-members/{campaignMember}/activities/modal', [CampaignMemberController::class, 'activityModal'])->name('campaign-members.activities.modal');
        Route::post('/campaign-members/{campaignMember}/activities', [CampaignMemberController::class, 'storeActivity'])->name('campaign-members.activities.store');
        Route::patch('/campaign-members/{campaignMember}/stage', [CampaignMemberController::class, 'updateStage'])->name('campaign-members.stage.update');
        Route::patch('/campaign-members/{campaignMember}/caller', [CampaignMemberController::class, 'updateCaller'])->name('campaign-members.caller.update');
        Route::get('/campaign-members/{campaignMember}/notes/modal', [CampaignMemberController::class, 'noteModal'])->name('campaign-members.notes.modal');
        Route::post('/campaign-members/{campaignMember}/notes', [CampaignMemberController::class, 'storeNote'])->name('campaign-members.notes.store');
        Route::post('/campaign-members/{campaignMember}/suppress', [CampaignMemberController::class, 'suppress'])->name('campaign-members.suppress');
        Route::post('/campaign-members/{campaignMember}/unsuppress', [CampaignMemberController::class, 'unsuppress'])->name('campaign-members.unsuppress');
    });
    Route::get('/admin/settings', function (Request $request) {
        $route = collect([
            PermissionCatalog::GENERAL_SETTINGS_MANAGE => 'admin.settings.general.edit',
            PermissionCatalog::TAGS_MANAGE => 'admin.settings.tags.index',
            PermissionCatalog::ACTIVITY_TYPES_MANAGE => 'admin.settings.activity-types.index',
            PermissionCatalog::EVENTS_EDIT => 'admin.settings.events.index',
            PermissionCatalog::USERS_MANAGE => 'admin.settings.users.index',
            PermissionCatalog::INTEGRATION_CREDENTIALS_MANAGE => 'admin.settings.integration-credentials.index',
        ])->first(fn (string $route, string $permission) => $request->user()->can($permission));

        abort_unless($route, 403);

        return redirect()->route($route);
    })->name('admin.settings.index');
    Route::middleware('permission:'.PermissionCatalog::GENERAL_SETTINGS_MANAGE)->group(function () {
        Route::get('/admin/settings/general', [GeneralSettingsController::class, 'edit'])->name('admin.settings.general.edit');
        Route::patch('/admin/settings/general', [GeneralSettingsController::class, 'update'])->name('admin.settings.general.update');
    });
    Route::middleware('permission:'.PermissionCatalog::INTEGRATION_CREDENTIALS_MANAGE)->group(function () {
        Route::get('/admin/settings/integration-credentials', [AdminIntegrationCredentialController::class, 'index'])->name('admin.settings.integration-credentials.index');
        Route::post('/admin/settings/integration-credentials', [AdminIntegrationCredentialController::class, 'store'])->name('admin.settings.integration-credentials.store');
        Route::get('/admin/settings/old-paths-registrations', [AdminOldPathsRegistrationController::class, 'index'])->name('admin.settings.old-paths-registrations.index');
    });
    Route::middleware('permission:'.PermissionCatalog::TAGS_MANAGE)->group(function () {
        Route::get('/admin/settings/tags', [AdminTagController::class, 'index'])->name('admin.settings.tags.index');
        Route::post('/admin/settings/tags', [AdminTagController::class, 'store'])->name('admin.settings.tags.store');
        Route::get('/admin/settings/tags/create', [AdminTagController::class, 'drawerCreate'])->name('admin.settings.tags.drawer.create');
        Route::get('/admin/settings/tags/{tag}/row', [AdminTagController::class, 'row'])->name('admin.settings.tags.row');
        Route::get('/admin/settings/tags/{tag}/drawer/edit', [AdminTagController::class, 'drawerEdit'])->name('admin.settings.tags.drawer.edit');
        Route::patch('/admin/settings/tags/{tag}', [AdminTagController::class, 'update'])->name('admin.settings.tags.update');
        Route::patch('/admin/settings/tags/{tag}/status', [AdminTagController::class, 'updateStatus'])->name('admin.settings.tags.status.update');
        Route::delete('/admin/settings/tags/{tag}', [AdminTagController::class, 'destroy'])->name('admin.settings.tags.destroy');
    });
    Route::middleware('permission:'.PermissionCatalog::ACTIVITY_TYPES_MANAGE)->group(function () {
        Route::get('/admin/settings/activities', [AdminActivityTypeController::class, 'index'])->name('admin.settings.activity-types.index');
        Route::post('/admin/settings/activities', [AdminActivityTypeController::class, 'store'])->name('admin.settings.activity-types.store');
        Route::get('/admin/settings/activities/create', [AdminActivityTypeController::class, 'drawerCreate'])->name('admin.settings.activity-types.drawer.create');
        Route::get('/admin/settings/activities/{activityType}/row', [AdminActivityTypeController::class, 'row'])->name('admin.settings.activity-types.row');
        Route::get('/admin/settings/activities/{activityType}/drawer/edit', [AdminActivityTypeController::class, 'drawerEdit'])->name('admin.settings.activity-types.drawer.edit');
        Route::patch('/admin/settings/activities/{activityType}', [AdminActivityTypeController::class, 'update'])->name('admin.settings.activity-types.update');
        Route::patch('/admin/settings/activities/{activityType}/status', [AdminActivityTypeController::class, 'updateStatus'])->name('admin.settings.activity-types.status.update');
        Route::delete('/admin/settings/activities/{activityType}', [AdminActivityTypeController::class, 'destroy'])->name('admin.settings.activity-types.destroy');
    });
    Route::middleware('permission:'.PermissionCatalog::EVENTS_EDIT)->group(function () {
        Route::get('/admin/settings/events', [AdminEventController::class, 'index'])->name('admin.settings.events.index');
        Route::post('/admin/settings/events', [AdminEventController::class, 'store'])->name('admin.settings.events.store');
        Route::get('/admin/settings/events/{event}/row', [AdminEventController::class, 'row'])->name('admin.settings.events.row');
        Route::get('/admin/settings/events/{event}/edit', [AdminEventController::class, 'editRow'])->name('admin.settings.events.edit-row');
        Route::patch('/admin/settings/events/{event}', [AdminEventController::class, 'update'])->name('admin.settings.events.update');
        Route::patch('/admin/settings/events/{event}/status', [AdminEventController::class, 'updateStatus'])->name('admin.settings.events.status.update');
    });
    Route::delete('/admin/settings/events/{event}', [AdminEventController::class, 'destroy'])->middleware('permission:'.PermissionCatalog::EVENTS_DELETE)->name('admin.settings.events.destroy');
    Route::middleware('permission:'.PermissionCatalog::USERS_MANAGE)->group(function () {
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
    });
    Route::middleware('permission:'.PermissionCatalog::DATA_QUALITY_VIEW)->group(function () {
        Route::get('/admin/data-quality', [DataQualityController::class, 'index'])->name('admin.data-quality.index');
        Route::get('/admin/data-quality/duplicates', [DataQualityController::class, 'duplicates'])->name('admin.data-quality.duplicates.index');
        Route::get('/admin/data-quality/duplicates/{groupKey}', [DataQualityController::class, 'compare'])->name('admin.data-quality.duplicates.compare');
        Route::post('/admin/data-quality/duplicates/{groupKey}/merge', [DataQualityController::class, 'merge'])->middleware('permission:'.PermissionCatalog::PEOPLE_MERGE)->name('admin.data-quality.duplicates.merge');
        Route::post('/admin/data-quality/duplicates/{groupKey}/dismiss', [DataQualityController::class, 'dismiss'])->middleware('permission:'.PermissionCatalog::DATA_QUALITY_REVIEW)->name('admin.data-quality.duplicates.dismiss');
        Route::get('/admin/data-quality/no-church', [DataQualityController::class, 'noChurch'])->name('admin.data-quality.no-church');
        Route::get('/admin/data-quality/phone-reviews', [DataQualityController::class, 'phoneReviews'])->name('admin.data-quality.phone-reviews.index');
        Route::get('/admin/data-quality/profile-corrections', [ProfileCorrectionReviewController::class, 'index'])->name('admin.data-quality.profile-corrections.index');
        Route::post('/admin/data-quality/profile-corrections/{proposal}', [ProfileCorrectionReviewController::class, 'review'])
            ->middleware(['permission:'.PermissionCatalog::DATA_QUALITY_REVIEW, 'permission:'.PermissionCatalog::PEOPLE_EDIT])
            ->name('admin.data-quality.profile-corrections.review');
        Route::post('/admin/data-quality/phone-reviews/refresh', [DataQualityController::class, 'refreshPhoneReviews'])->middleware('permission:'.PermissionCatalog::DATA_QUALITY_REVIEW)->name('admin.data-quality.phone-reviews.refresh');
        Route::post('/admin/data-quality/phone-reviews/{phoneReview}', [DataQualityController::class, 'reviewPhone'])->middleware('permission:'.PermissionCatalog::DATA_QUALITY_REVIEW)->name('admin.data-quality.phone-reviews.review');
        Route::post('/admin/data-quality/churches-without-pastor/{church}/link', [DataQualityController::class, 'linkSeniorPastor'])->middleware('permission:'.PermissionCatalog::DATA_QUALITY_REVIEW)->name('admin.data-quality.churches.link');
        Route::post('/admin/data-quality/churches-without-pastor/{church}/review', [DataQualityController::class, 'reviewMissingSeniorPastor'])->middleware('permission:'.PermissionCatalog::DATA_QUALITY_REVIEW)->name('admin.data-quality.churches.review');
        Route::delete('/admin/data-quality/churches-without-pastor/{church}/review', [DataQualityController::class, 'reopenMissingSeniorPastorReview'])->middleware('permission:'.PermissionCatalog::DATA_QUALITY_REVIEW)->name('admin.data-quality.churches.review.reopen');
        Route::get('/admin/data-quality/{category}', [DataQualityController::class, 'show'])->name('admin.data-quality.show');
    });
    Route::middleware('permission:'.PermissionCatalog::IMPORTS_MANAGE)->group(function () {
        Route::get('/import', [ImportController::class, 'index'])->name('import.index');
        Route::get('/import/pipedrive', [ImportController::class, 'pipedriveIndex'])->name('import.pipedrive.index');
        Route::get('/import/pipedrive/event-attendance', [ImportController::class, 'pipedriveEventAttendanceIndex'])->name('import.pipedrive.event-attendance.index');
        Route::get('/import/interest-cards', [ImportController::class, 'interestCardsIndex'])->name('import.interest-cards.index');
        Route::get('/import/coda-prospects', [ImportController::class, 'codaProspectsIndex'])->name('import.coda-prospects.index');
        Route::post('/import/coda-prospects/dry-run', [ImportController::class, 'codaProspectsDryRun'])->name('import.coda-prospects.dry-run');
        Route::post('/import/coda-prospects/runs/{importRun}/import-approved', [ImportController::class, 'codaProspectsImportApproved'])->name('import.coda-prospects.runs.import-approved');
        Route::patch('/import/coda-prospects/review-items/{importReviewItem}', [ImportController::class, 'codaReviewItemUpdate'])->name('import.coda-prospects.review-items.update');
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
    Route::get('/churches/create/drawer', [ChurchController::class, 'drawerCreate'])->middleware('permission:'.PermissionCatalog::CHURCHES_EDIT)->name('churches.drawer.create');
    Route::get('/churches/bulk/emails', [ChurchController::class, 'bulkEmails'])->middleware(['permission:'.PermissionCatalog::CHURCHES_VIEW, 'permission:'.PermissionCatalog::DATA_EXPORT])->name('churches.bulk-emails');
    Route::post('/churches/bulk/export', [ChurchController::class, 'bulkExport'])->middleware(['permission:'.PermissionCatalog::CHURCHES_VIEW, 'permission:'.PermissionCatalog::DATA_EXPORT])->name('churches.bulk-export');
    Route::get('/churches/by-uuid/{publicUuid}', [ChurchController::class, 'showByPublicUuid'])->middleware('permission:'.PermissionCatalog::CHURCHES_VIEW)->name('churches.show-by-public-uuid');
    Route::get('/churches/{church}/drawer', [ChurchController::class, 'drawer'])->middleware('permission:'.PermissionCatalog::CHURCHES_VIEW)->name('churches.drawer');
    Route::get('/churches/{church}/drawer/edit', [ChurchController::class, 'drawerEdit'])->middleware('permission:'.PermissionCatalog::CHURCHES_EDIT)->name('churches.drawer.edit');
    Route::get('/people/create/drawer', [PersonController::class, 'drawerCreate'])->middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->name('people.drawer.create');
    Route::get('/people/church-options', [PersonController::class, 'churchOptions'])->name('people.church-options');
    Route::get('/people/bulk/emails', [PersonController::class, 'bulkEmails'])->middleware('permission:'.PermissionCatalog::DATA_EXPORT)->name('people.bulk-emails');
    Route::post('/people/bulk/export', [PersonController::class, 'bulkExport'])->middleware('permission:'.PermissionCatalog::DATA_EXPORT)->name('people.bulk-export');
    Route::post('/people/bulk/broadcast', [PersonController::class, 'bulkBroadcast'])->middleware('permission:'.PermissionCatalog::BROADCASTS_SEND)->name('people.bulk-broadcast');
    Route::post('/people/bulk/apply-tag', [PersonController::class, 'bulkApplyTag'])->middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->name('people.bulk-apply-tag');
    Route::post('/people/bulk/campaign', [PersonController::class, 'bulkCampaign'])->middleware(['permission:'.PermissionCatalog::PEOPLE_EDIT, 'segment.edit:campaigns'])->name('people.bulk-campaign');
    Route::middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->group(function () {
        Route::get('/people/{person}/profile/fields/{field}/edit', [PersonController::class, 'profileFieldEdit'])->name('people.profile.fields.edit');
        Route::patch('/people/{person}/profile/fields/{field}', [PersonController::class, 'profileFieldUpdate'])->name('people.profile.fields.update');
        Route::get('/people/{person}/profile/church/modal/edit', [PersonController::class, 'profileChurchModalEdit'])->name('people.profile.church.modal.edit');
        Route::get('/people/{person}/profile/profiles/{profile}/modal/create', [PersonController::class, 'profileProfileModalCreate'])->name('people.profile.profiles.modal.create');
        Route::post('/people/{person}/profile/profiles/{profile}', [PersonController::class, 'profileProfileStore'])->name('people.profile.profiles.store');
        Route::get('/people/{person}/profile/recruiting/modal/reactivate', [PersonController::class, 'profileRecruitingReactivateModal'])->name('people.profile.recruiting.modal.reactivate');
        Route::post('/people/{person}/profile/recruiting/reactivate', [PersonController::class, 'profileRecruitingReactivate'])->name('people.profile.recruiting.reactivate');
    });
    Route::get('/people/{person}/drawer', [PersonController::class, 'drawer'])->name('people.drawer');
    Route::middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->group(function () {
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
    });
    Route::get('/events/create/drawer', [EventController::class, 'drawerCreate'])->middleware('permission:'.PermissionCatalog::EVENTS_EDIT)->name('events.drawer.create');
    Route::get('/events/{event}/drawer/edit', [EventController::class, 'drawerEdit'])->middleware('permission:'.PermissionCatalog::EVENTS_EDIT)->name('events.drawer.edit');
    Route::get('/churches', [ChurchController::class, 'index'])->middleware('permission:'.PermissionCatalog::CHURCHES_VIEW)->name('churches.index');
    Route::get('/churches/create', [ChurchController::class, 'create'])->middleware('permission:'.PermissionCatalog::CHURCHES_EDIT)->name('churches.create');
    Route::post('/churches', [ChurchController::class, 'store'])->middleware('permission:'.PermissionCatalog::CHURCHES_EDIT)->name('churches.store');
    Route::get('/churches/{church}', [ChurchController::class, 'show'])->middleware('permission:'.PermissionCatalog::CHURCHES_VIEW)->name('churches.show');
    Route::get('/churches/{church}/edit', [ChurchController::class, 'edit'])->middleware('permission:'.PermissionCatalog::CHURCHES_EDIT)->name('churches.edit');
    Route::match(['put', 'patch'], '/churches/{church}', [ChurchController::class, 'update'])->middleware('permission:'.PermissionCatalog::CHURCHES_EDIT)->name('churches.update');
    Route::delete('/churches/{church}', [ChurchController::class, 'destroy'])->middleware('permission:'.PermissionCatalog::CHURCHES_DELETE)->name('churches.destroy');
    Route::get('/events', [EventController::class, 'index'])->middleware('permission:'.PermissionCatalog::EVENTS_VIEW)->name('events.index');
    Route::get('/events/create', [EventController::class, 'create'])->middleware('permission:'.PermissionCatalog::EVENTS_EDIT)->name('events.create');
    Route::post('/events', [EventController::class, 'store'])->middleware('permission:'.PermissionCatalog::EVENTS_EDIT)->name('events.store');
    Route::get('/events/{event}', [EventController::class, 'show'])->middleware('permission:'.PermissionCatalog::EVENTS_VIEW)->name('events.show');
    Route::match(['put', 'patch'], '/events/{event}', [EventController::class, 'update'])->middleware('permission:'.PermissionCatalog::EVENTS_EDIT)->name('events.update');
    Route::delete('/events/{event}', [EventController::class, 'destroy'])->middleware('permission:'.PermissionCatalog::EVENTS_DELETE)->name('events.destroy');
    Route::delete('/event-years/{eventYear}', [EventYearController::class, 'destroy'])->middleware('permission:'.PermissionCatalog::EVENTS_DELETE)->name('event-years.destroy');
    Route::post('/events/{event}/attendances', [EventAttendanceController::class, 'store'])->middleware('permission:'.PermissionCatalog::EVENT_ATTENDANCE_EDIT)->name('events.attendances.store');
    Route::post('/events/{event}/attendances/bulk', [EventAttendanceController::class, 'bulkStore'])->middleware('permission:'.PermissionCatalog::EVENT_ATTENDANCE_EDIT)->name('events.attendances.bulk-store');
    Route::get('/events/{event}/attendances/church/drawer', [EventAttendanceController::class, 'churchDrawer'])->middleware('permission:'.PermissionCatalog::EVENT_ATTENDANCE_EDIT)->name('events.attendances.drawer.church');
    Route::get('/events/{event}/attendances/church/drawer/group', [EventAttendanceController::class, 'churchDrawerGroup'])->middleware('permission:'.PermissionCatalog::EVENT_ATTENDANCE_EDIT)->name('events.attendances.drawer.church.group');
    Route::get('/events/{event}/attendances/person/drawer', [EventAttendanceController::class, 'personDrawer'])->middleware('permission:'.PermissionCatalog::EVENT_ATTENDANCE_EDIT)->name('events.attendances.drawer.person');
    Route::middleware('segment.edit:guest_speakers')->group(function () {
        Route::get('/events/{event}/speakers/drawer', [EventAttendanceController::class, 'speakerDrawer'])->name('events.speakers.drawer');
        Route::post('/events/{event}/speakers', [EventAttendanceController::class, 'storeSpeaker'])->name('events.speakers.store');
        Route::get('/event-speakers/{eventSpeaker}/drawer', [EventAttendanceController::class, 'speakerEditDrawer'])->name('event-speakers.drawer');
        Route::patch('/event-speakers/{eventSpeaker}', [EventAttendanceController::class, 'updateSpeaker'])->name('event-speakers.update');
        Route::delete('/event-speakers/{eventSpeaker}', [EventAttendanceController::class, 'destroySpeaker'])->name('event-speakers.destroy');
    });
    Route::get('/events/{event}/attendance-groups/{church}/people', [EventAttendanceController::class, 'groupPeople'])->middleware('permission:'.PermissionCatalog::EVENT_ATTENDANCE_EDIT)->name('events.attendance-groups.people');
    Route::get('/events/{event}/attendance-groups/{church}/available-people', [EventAttendanceController::class, 'availableGroupPeople'])->middleware('permission:'.PermissionCatalog::EVENT_ATTENDANCE_EDIT)->name('events.attendance-groups.available-people');
    Route::delete('/event-attendances/{eventAttendance}', [EventAttendanceController::class, 'destroy'])->middleware('permission:'.PermissionCatalog::EVENT_ATTENDANCE_EDIT)->name('event-attendances.destroy');
    Route::get('/people', [PersonController::class, 'index'])->name('people.index');
    Route::get('/people/create', [PersonController::class, 'create'])->middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->name('people.create');
    Route::post('/people', [PersonController::class, 'store'])->middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->name('people.store');
    Route::get('/people/{person}', [PersonController::class, 'show'])->name('people.show');
    Route::get('/people/{person}/edit', [PersonController::class, 'edit'])->middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->name('people.edit');
    Route::match(['put', 'patch'], '/people/{person}', [PersonController::class, 'update'])->middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->name('people.update');
    Route::delete('/people/{person}', [PersonController::class, 'destroy'])->middleware('permission:'.PermissionCatalog::PEOPLE_DELETE)->name('people.destroy');
    Route::get('/activities', [RecruitingActivityController::class, 'index'])->name('activities.index');
    Route::get('/activities/create', [RecruitingActivityController::class, 'create'])->middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->name('activities.create');
    Route::post('/activities', [RecruitingActivityController::class, 'store'])->middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->name('activities.store');
    Route::get('/activities/{activity}', [RecruitingActivityController::class, 'show'])->name('activities.show');
    Route::get('/activities/{activity}/edit', [RecruitingActivityController::class, 'edit'])->middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->name('activities.edit');
    Route::match(['put', 'patch'], '/activities/{activity}', [RecruitingActivityController::class, 'update'])->middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->name('activities.update');
    Route::delete('/activities/{activity}', [RecruitingActivityController::class, 'destroy'])->middleware('permission:'.PermissionCatalog::PEOPLE_EDIT)->name('activities.destroy');
    Route::get('/saved-views/{savedView}/apply', [SavedViewController::class, 'apply'])->name('saved-views.apply');
    Route::post('/saved-views/{savedView}/duplicate', [SavedViewController::class, 'duplicate'])->name('saved-views.duplicate');
    Route::post('/saved-views/{savedView}/default', [SavedViewController::class, 'setDefault'])->name('saved-views.default');
    Route::resource('saved-views', SavedViewController::class)->only(['store', 'update', 'destroy']);
    Route::middleware('permission:'.PermissionCatalog::BROADCASTS_SEND)->group(function () {
        Route::get('/broadcasts/templates', [EmailTemplateController::class, 'index'])->name('broadcasts.templates.index');
        Route::get('/broadcasts/templates/create', [EmailTemplateController::class, 'create'])->name('broadcasts.templates.create');
        Route::post('/broadcasts/templates', [EmailTemplateController::class, 'store'])->name('broadcasts.templates.store');
        Route::get('/broadcasts/templates/{template}/edit', [EmailTemplateController::class, 'edit'])->whereNumber('template')->name('broadcasts.templates.edit');
        Route::patch('/broadcasts/templates/{template}', [EmailTemplateController::class, 'update'])->whereNumber('template')->name('broadcasts.templates.update');
        Route::post('/broadcasts/templates/{template}/archive', [EmailTemplateController::class, 'archive'])->whereNumber('template')->name('broadcasts.templates.archive');
        Route::post('/broadcasts/templates/{template}/restore', [EmailTemplateController::class, 'restore'])->whereNumber('template')->name('broadcasts.templates.restore');
        Route::get('/broadcasts/templates/{template}/preview', [EmailTemplateController::class, 'preview'])->whereNumber('template')->name('broadcasts.templates.preview');

        Route::get('/broadcasts', [EmailBroadcastController::class, 'index'])->name('broadcasts.index');
        Route::get('/broadcasts/{broadcast}', [EmailBroadcastController::class, 'show'])->whereNumber('broadcast')->name('broadcasts.show');
        Route::get('/broadcasts/{broadcast}/edit', [EmailBroadcastController::class, 'edit'])->whereNumber('broadcast')->name('broadcasts.edit');
        Route::patch('/broadcasts/{broadcast}', [EmailBroadcastController::class, 'update'])->whereNumber('broadcast')->name('broadcasts.update');
        Route::delete('/broadcasts/{broadcast}', [EmailBroadcastController::class, 'destroy'])->whereNumber('broadcast')->name('broadcasts.destroy');
        Route::get('/broadcasts/{broadcast}/preview', [EmailBroadcastController::class, 'preview'])->whereNumber('broadcast')->name('broadcasts.preview');
        Route::post('/broadcasts/{broadcast}/images', [EmailBroadcastController::class, 'uploadImage'])->whereNumber('broadcast')->middleware('throttle:60,1')->name('broadcasts.images.store');
        Route::get('/broadcasts/{broadcast}/recipients', [EmailBroadcastController::class, 'recipients'])->whereNumber('broadcast')->name('broadcasts.recipients');
        Route::get('/broadcasts/{broadcast}/progress', [EmailBroadcastController::class, 'progress'])->whereNumber('broadcast')->name('broadcasts.progress');
        Route::post('/broadcasts/{broadcast}/test', [EmailBroadcastController::class, 'sendTest'])->whereNumber('broadcast')->name('broadcasts.test');
        Route::post('/broadcasts/{broadcast}/send', [EmailBroadcastController::class, 'send'])->whereNumber('broadcast')->name('broadcasts.send');
        Route::post('/broadcasts/{broadcast}/cancel', [EmailBroadcastController::class, 'cancel'])->whereNumber('broadcast')->name('broadcasts.cancel');
        Route::post('/broadcasts/{broadcast}/retry-failed', [EmailBroadcastController::class, 'retryFailed'])->whereNumber('broadcast')->name('broadcasts.retry-failed');
    });
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
