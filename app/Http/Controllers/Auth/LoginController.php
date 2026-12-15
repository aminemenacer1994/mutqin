<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\SuperAdminProvisioner;
use App\Services\Auth\TeacherBetaInvitationService;
use App\Support\AuthRedirect;
use App\Support\BillingIntent;
use App\Support\GoogleOAuthConfig;
use App\Support\EmailVerification;
use App\Support\MutqinDomains;
use App\Support\TeacherBeta;
use App\Services\Widgets\WidgetDeviceService;
use App\Support\Theme;
use App\Support\Widgets\WidgetFeatures;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait to
    | conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers {
        logout as protected traitLogout;
    }

    public function showLoginForm(): View
    {
        BillingIntent::rememberFromRequest(request());

        // Demo emails, passwords, and sample results are never shown on the login form.
        $demoLogin = null;
        $googleLoginAvailable = GoogleOAuthConfig::isConfigured();

        return view('auth.login', compact('demoLogin', 'googleLoginAvailable'));
    }

    /**
     * Where to redirect users after login (role-aware).
     */
    protected function redirectTo(): string
    {
        return AuthRedirect::path($this->guard()->user());
    }

    protected function authenticated(Request $request, $user): RedirectResponse
    {
        if ($user instanceof User && TeacherBeta::enforced($request)) {
            $user = app(TeacherBetaInvitationService::class)->syncAfterAuthentication($user);
            if (
                ! TeacherBeta::allows($user)
                || (
                    $user->isTeacher()
                    && ! TeacherBeta::isBetaAdministrator($user)
                    && ! TeacherBeta::emailHasActiveInvitation((string) $user->email)
                )
            ) {
                $this->guard()->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()
                    ->route('login')
                    ->withErrors(['email' => TeacherBeta::deniedMessage()]);
            }

            app(TeacherBetaInvitationService::class)->markAccepted($user);
        }

        if ($user instanceof User) {
            app(SuperAdminProvisioner::class)->provisionExisting();
            $user->refresh();
            $user->touchLastLogin();
            \App\Services\AdminDashboardService::invalidateCaches();

            $plainPassword = $request->input('password');
            if ($user->email_verified_at === null
                && is_string($plainPassword)
                && EmailVerification::bypassesForDemo((string) $user->email, $plainPassword)
            ) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            if (! is_string($user->theme) || $user->theme === '') {
                $user->forceFill(['theme' => Theme::DEFAULT_PREFERENCE])->save();
            }

            // Bind session theme to this account immediately so a prior guest/other
            // user's cookie cannot bleed into the first authenticated responses.
            $theme = Theme::normalizePreference($user->theme);
            $request->session()->put('mutqin_theme', $theme);
            cookie()->queue(cookie(Theme::COOKIE, $theme, 60 * 24 * 365, null, null, false, false, false, 'lax'));
        }

        $request->session()->put('mutqin_login_event_id', (string) Str::uuid());
        $request->session()->put('mutqin_login_method', 'email');
        // Put (not flash): Welcome Back is consumed on first /memorisation visit.
        $request->session()->put('mutqin_just_logged_in', true);
        $request->session()->forget('mutqin_start_first_session');

        $intended = $request->session()->pull('url.intended');
        $follow = $user instanceof User
            ? EmailVerification::signedVerificationIntended(is_string($intended) ? $intended : null, $user)
            : null;

        if ($follow !== null) {
            return redirect()->to($follow);
        }

        return redirect()->to(AuthRedirect::to($user instanceof User ? $user : null));
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        if ($user instanceof User && WidgetFeatures::enabled()) {
            app(WidgetDeviceService::class)->revokeAllForUser($user);
        }

        return $this->traitLogout($request);
    }

    /**
     * Where to redirect users after logout.
     */
    protected function loggedOut($request): RedirectResponse
    {
        // Reset guest theme so the next person on this device does not inherit this account.
        $request->session()->put('mutqin_theme', Theme::DEFAULT_PREFERENCE);
        $request->session()->forget('mutqin_theme_set');

        return redirect()
            ->to(MutqinDomains::canonicalUrl('/login'))
            ->withCookie(cookie(Theme::COOKIE, Theme::DEFAULT_PREFERENCE, 60 * 24 * 365, null, null, false, false, false, 'lax'))
            ->withCookie(cookie(Theme::CHOSEN_COOKIE, '', -2628000, null, null, false, false, false, 'lax'));
    }

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
        $this->middleware('auth')->only('logout');
    }
}
