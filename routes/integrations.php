<?php

use App\Http\Controllers\Integration\Maverick\V1\AcademicPeopleController;
use App\Http\Controllers\Integration\Maverick\V1\ChurchController;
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
