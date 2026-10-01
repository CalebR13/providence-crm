<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSegmentEditScope
{
    public function handle(Request $request, Closure $next, string ...$segments): Response
    {
        abort_unless($request->user()?->canEditAnySegment($segments), 403);

        return $next($request);
    }
}
