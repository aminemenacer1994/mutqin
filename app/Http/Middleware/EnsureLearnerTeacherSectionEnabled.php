<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\TeacherFeatures;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Learner-facing teacher tasks. The student role is required; a personal
 * subscription never grants this surface.
 */
class EnsureLearnerTeacherSectionEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        TeacherFeatures::abortUnlessLearnerSectionEnabled();

        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->isStudent(), 404);

        return $next($request);
    }
}
