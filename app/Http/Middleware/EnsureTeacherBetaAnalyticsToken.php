<?php

namespace App\Http\Middleware;

use App\Support\TeacherBeta;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-to-server access for production mutqin.ai to read beta analytics.
 */
class EnsureTeacherBetaAnalyticsToken
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(TeacherBeta::enforced($request), 404);

        $expected = TeacherBeta::analyticsProxyToken();
        abort_unless($expected !== '', 404);

        $provided = trim((string) $request->header('X-Mutqin-Teacher-Beta-Analytics', ''));
        abort_unless($provided !== '' && hash_equals($expected, $provided), 404);

        return $next($request);
    }
}
