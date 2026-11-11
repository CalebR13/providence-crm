<?php

namespace App\Http\Controllers;

use App\Support\PermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Lets signed-in staging admins into the staging Mailpit without a second login.
 * nginx calls check() as an auth_request subrequest before proxying /mailpit/;
 * open() is where nginx sends anyone who is not signed in, so the normal login
 * flow returns them to Mailpit. Both answer 404 outside the staging environment.
 */
class StagingMailpitController extends Controller
{
    public function check(Request $request): Response
    {
        abort_unless(app()->environment('staging'), 404);

        $user = $request->user();

        $status = match (true) {
            $user === null || $user->isDisabled() => 401,
            ! $user->can(PermissionCatalog::USERS_MANAGE) => 403,
            default => 204,
        };

        return response('', $status)->header('Cache-Control', 'no-store');
    }

    public function open(Request $request): RedirectResponse
    {
        abort_unless(app()->environment('staging'), 404);
        abort_unless($request->user()->can(PermissionCatalog::USERS_MANAGE), 403);

        return redirect('/mailpit/');
    }
}
