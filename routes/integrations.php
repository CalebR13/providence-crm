<?php

use App\Http\Controllers\Integration\Maverick\V1\AcademicPeopleController;
use App\Http\Controllers\Integration\Maverick\V1\ChurchController;
use App\Http\Controllers\Integration\OldPaths\V1\OccurrenceController;
use App\Http\Controllers\Integration\OldPaths\V1\ProfileCorrectionProposalController;
use App\Http\Controllers\Integration\OldPaths\V1\RegistrationProjectionController;
use App\Http\Controllers\Integration\OldPaths\V1\SpeakerFeedController;
use App\Http\Middleware\AuthenticateIntegrationCredential;
use App\Http\Middleware\EnsureIntegrationRequestId;
use Illuminate\Support\Facades\Route;

Route::prefix('integrations/maverick/v1')
    ->middleware(EnsureIntegrationRequestId::class)
    ->group(function (): void {
        Route::middleware(AuthenticateIntegrationCredential::class.':academic_people.read')->group(function (): void {
            Route::get('/academic-people', [AcademicPeopleController::class, 'index']);
            Route::get('/academic-people/{publicUuid}', [AcademicPeopleController::class, 'show']);
            Route::get('/churches', [ChurchController::class, 'index']);
            Route::get('/churches/search', [ChurchController::class, 'search']);
            Route::get('/churches/{publicUuid}', [ChurchController::class, 'show']);
        });

        Route::middleware(AuthenticateIntegrationCredential::class.':academic_people.write')->group(function (): void {
            Route::post('/academic-people', [AcademicPeopleController::class, 'store']);
            Route::patch('/academic-people/{publicUuid}', [AcademicPeopleController::class, 'update']);
            Route::post('/academic-people/{publicUuid}/attach', [AcademicPeopleController::class, 'attach']);
        });

        Route::middleware(AuthenticateIntegrationCredential::class.':academic_people.match')->group(function (): void {
            Route::post('/person-matches', [AcademicPeopleController::class, 'matches']);
        });

        Route::middleware(AuthenticateIntegrationCredential::class.':academic_people.transition')->group(function (): void {
            Route::post('/academic-people/{publicUuid}/transitions/current-student', [AcademicPeopleController::class, 'promote']);
            Route::post('/academic-people/{publicUuid}/transitions/alumni', [AcademicPeopleController::class, 'alumni']);
            Route::post('/academic-people/{publicUuid}/transitions/former-student', [AcademicPeopleController::class, 'former']);
        });
    });

Route::prefix('integrations/old-paths/v1')
    ->middleware(EnsureIntegrationRequestId::class)
    ->group(function (): void {
        Route::middleware(AuthenticateIntegrationCredential::class.':old-paths:occurrences:read')->group(function (): void {
            Route::get('/occurrences', [OccurrenceController::class, 'index']);
            Route::get('/occurrences/{stableId}', [OccurrenceController::class, 'show']);
        });

        Route::get('/occurrences/{stableId}/speakers', [SpeakerFeedController::class, 'show'])
            ->middleware(AuthenticateIntegrationCredential::class.':old-paths:speakers:read');

        Route::post('/registration-projections', [RegistrationProjectionController::class, 'store'])
            ->middleware(AuthenticateIntegrationCredential::class.':old-paths:registrations:write');

        Route::post('/profile-correction-proposals', [ProfileCorrectionProposalController::class, 'store'])
            ->middleware(AuthenticateIntegrationCredential::class.':old-paths:profile-corrections:write');

        Route::middleware(AuthenticateIntegrationCredential::class.':old-paths:receipts:read')->group(function (): void {
            Route::get('/receipts/{messageId}', [RegistrationProjectionController::class, 'receipt']);
            Route::get('/registration-projections/{aggregateId}', [RegistrationProjectionController::class, 'show']);
            Route::get('/profile-correction-proposals/{proposalId}', [ProfileCorrectionProposalController::class, 'show']);
        });
    });
