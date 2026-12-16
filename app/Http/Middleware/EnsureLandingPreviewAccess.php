<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\LandingPreviewAccess;
use App\Support\TeacherBeta;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marketing preview routes return 404 unless the signed-in user is on the allowlist.
 */
class EnsureLandingPreviewAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (TeacherBeta::enforced($request)) {
            if (! $request->is('preview')) {
                abort(404);
            }

            $user = $request->user();
            if (! ($user instanceof User && TeacherBeta::allows($user))) {
                abort(404);
            }

            return $next($request);
        }

        if (! LandingPreviewAccess::enabled()) {
            abort(404);
        }

        LandingPreviewAccess::abortUnlessAllowedForRequest($request);

        return $next($request);
    }
}
