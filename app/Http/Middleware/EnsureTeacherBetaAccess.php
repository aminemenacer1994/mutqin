<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\TeacherBetaAccountService;
use App\Support\AuthRedirect;
use App\Support\TeacherBeta;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * On beta.mutqin.ai, teacher accounts and authorised beta administrators may
 * enter. Student, parent, institution, and unauthorised admin surfaces 404.
 * Other hosts skip this middleware entirely.
 */
class EnsureTeacherBetaAccess
{
    public function __construct(
        private readonly TeacherBetaAccountService $accounts,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! TeacherBeta::enforced($request)) {
            return $next($request);
        }

        if (TeacherBeta::isClosedPath($request)) {
            abort(404);
        }

        $user = $request->user();
        if ($user instanceof User) {
            if (TeacherBeta::isBetaAdministrator($user) || $user->isTeacher()) {
                $user = $this->accounts->syncAfterAuthentication($user);
                Auth::setUser($user);
            }
        }

        if ($user instanceof User && ! TeacherBeta::allows($user)) {
            $ended = $user->isTeacher() && ! TeacherBeta::isWithinProgramWindow();
            $this->logout($request);
            $user = null;

            if ($ended && ! $request->expectsJson() && ! $request->is('api/*') && ! $request->routeIs('teacher-beta.ended')) {
                return redirect()->route('teacher-beta.ended');
            }

            if (! TeacherBeta::isOpenPath($request)) {
                if ($request->expectsJson() || $request->is('api/*')) {
                    abort(403, TeacherBeta::deniedMessage());
                }

                return redirect()
                    ->route('login')
                    ->withErrors(['email' => TeacherBeta::deniedMessage()]);
            }
        }

        if (TeacherBeta::isOpenPath($request)) {
            return $next($request);
        }

        if (! $user instanceof User) {
            if ($request->expectsJson() || $request->is('api/*')) {
                abort(401);
            }

            if ($request->is('/')) {
                return redirect()->guest(route('register'));
            }

            return redirect()->guest(route('login'));
        }

        if (TeacherBeta::isBlockedPlatform($request, $user)) {
            abort(404);
        }

        if ($request->is('/')) {
            return redirect()->to(AuthRedirect::to($user));
        }

        return $next($request);
    }

    private function logout(Request $request): void
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
