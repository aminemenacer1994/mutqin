<?php

namespace App\Http\Middleware;

use App\Support\PlatformContextResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * HTML workspace navigations set the active platform.
 * API calls keep the session they inherited so a background request
 * cannot pull another role's workspace into this tab.
 */
class BindActivePlatform
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') || $request->expectsJson() || $request->ajax()) {
            return $response;
        }

        if (! $response->isSuccessful()) {
            return $response;
        }

        $context = PlatformContextResolver::declaredByRequest($request);
        if ($context !== null) {
            PlatformContextResolver::remember($request, $context);
        }

        return $response;
    }
}
