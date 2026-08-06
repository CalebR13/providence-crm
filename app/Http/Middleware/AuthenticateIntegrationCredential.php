<?php

namespace App\Http\Middleware;

use App\Models\IntegrationCredential;
use App\Support\IntegrationApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateIntegrationCredential
{
    public function handle(Request $request, Closure $next, string $requiredScope): Response
    {
        $token = $request->bearerToken();

        if (! is_string($token) || ! preg_match('/^brg_([0-9a-f-]{36})\.([A-Za-z0-9_-]{43})$/i', $token, $matches)) {
            return IntegrationApiResponse::error($request, 401, 'unauthenticated', 'A valid machine bearer credential is required.');
        }

        $credential = IntegrationCredential::query()->where('public_uuid', strtolower($matches[1]))->first();

        if (! $credential || ! $credential->isActive() || ! hash_equals($credential->token_hash, hash('sha256', $matches[2]))) {
            return IntegrationApiResponse::error($request, 401, 'unauthenticated', 'A valid machine bearer credential is required.');
        }

        if (! $credential->hasScope($requiredScope)) {
            return IntegrationApiResponse::error($request, 403, 'insufficient_scope', "Credential requires scope [{$requiredScope}].");
        }

        $credential->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('integration_credential', $credential);

        return $next($request);
    }
}
