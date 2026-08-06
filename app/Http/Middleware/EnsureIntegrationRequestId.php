<?php

namespace App\Http\Middleware;

use App\Support\IntegrationApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureIntegrationRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $supplied = $request->header('X-Request-ID');
        $requestId = is_string($supplied) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/', $supplied)
            ? $supplied
            : (string) Str::uuid();

        $request->attributes->set('integration_request_id', $requestId);

        if ($supplied !== null && $requestId !== $supplied) {
            $response = IntegrationApiResponse::error(
                $request,
                400,
                'invalid_request_id',
                'X-Request-ID must be 1-128 letters, numbers, periods, underscores, colons, or hyphens.'
            );
        } else {
            $response = $next($request);
        }

        $response->headers->set('X-Request-ID', $requestId);

        return $response;
    }
}
