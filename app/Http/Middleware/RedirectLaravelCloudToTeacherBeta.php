<?php

namespace App\Http\Middleware;

use App\Support\MutqinDomains;
use App\Support\TeacherBeta;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The default *.laravel.cloud hostname is not the teacher beta.
 * When the beta flag is on, send that host to https://beta.mutqin.ai
 * so teachers never land on the public marketing homepage.
 */
class RedirectLaravelCloudToTeacherBeta
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        if (! TeacherBeta::enabled()) {
            return $next($request);
        }

        $canonical = TeacherBeta::host();
        $host = MutqinDomains::normalizeHost($request->getHost());
        if ($canonical === '' || $host === '' || $host === $canonical || ! str_ends_with($host, '.laravel.cloud')) {
            return $next($request);
        }

        $path = '/'.ltrim($request->path(), '/');
        if ($path === '//') {
            $path = '/';
        }

        $target = 'https://'.$canonical.($path === '/' ? '/' : $path);
        $query = $request->getQueryString();
        if (is_string($query) && $query !== '') {
            $target .= '?'.$query;
        }

        return redirect()->away($target, 302);
    }
}