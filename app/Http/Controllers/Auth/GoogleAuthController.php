<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminDashboardService;
use App\Services\Analytics\SignupAnalytics;
use App\Services\Auth\GoogleSignInService;
use App\Services\Auth\TeacherBetaInvitationService;
use App\Support\Analytics\Acquisition;
use App\Support\AuthRedirect;
use App\Support\TeacherBeta;
use App\Support\GoogleOAuthRedirect;
use App\Support\ProductionDatabaseEnv;
use App\Support\Registration\RegistrationIntent;
use App\Support\Registration\RegistrationProfile;
use App\Support\Theme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAuthController extends Controller
{
    public function __construct(
        private readonly GoogleSignInService $googleSignIn
    ) {}

    public function prepare(Request $request): RedirectResponse
    {
        if ($error = $this->googleConfigError()) {
            return redirect()
                ->route('register')
                ->withErrors(['google' => $error]);
        }

        RegistrationIntent::forget();

        $request->merge(RegistrationProfile::normalize($request->all()));

        $data = $request->validate(
            RegistrationProfile::rules($request->all()),
            RegistrationProfile::messages(),
        );

        RegistrationIntent::store($data);
        Acquisition::remember($request);

        if ($request->input('intent') === 'first') {
            $request->session()->put('mutqin_start_first_session', true);
        } else {
            $request->session()->forget('mutqin_start_first_session');
        }

        return $this->redirect();
    }

    public function redirect(): RedirectResponse
    {
        if ($error = $this->googleConfigError() ?? $this->googleDatabaseError()) {
            return redirect()
                ->route('login')
                ->withErrors(['google' => $error]);
        }

        if (! RegistrationIntent::pullArmed()) {
            RegistrationIntent::forget();
        }

        $this->syncGoogleConfig();

        // Authenticated users linking from Profile return there after callback.
        if (Auth::check()) {
            request()->session()->put('google_link_intent', true);
        } else {
            request()->session()->forget('google_link_intent');
            Acquisition::remember(request());
        }

        return $this->googleProvider()->redirect();
    }

    public function callback(): RedirectResponse
    {
        if ($error = $this->googleConfigError() ?? $this->googleDatabaseError()) {
            return redirect()
                ->route('login')
                ->withErrors(['google' => $error]);
        }

        $this->syncGoogleConfig();

        try {
            $googleUser = $this->googleProvider()->user();
        } catch (Throwable $exception) {
            Log::warning('Google OAuth callback failed', [
                'message' => $exception->getMessage(),
            ]);

            return redirect()
                ->route('login')
                ->withErrors(['google' => GoogleSignInService::GENERIC_FAILURE]);
        }

        try {
            $result = $this->googleSignIn->resolve(
                $googleUser,
                Auth::user(),
                RegistrationIntent::get(),
            );
        } catch (ValidationException $exception) {
            RegistrationIntent::forget();

            return redirect()
                ->route('register')
                ->withErrors($exception->errors())
                ->withInput($exception->validator->getData());
        } catch (Throwable $exception) {
            return $this->failCallback($exception, 'resolve');
        }

        RegistrationIntent::forget();

        if ($result['error'] !== null || $result['user'] === null) {
            request()->session()->forget('google_link_intent');
            $redirectTo = Auth::check() ? route('profile.show') : route('login');

            return redirect()
                ->to($redirectTo)
                ->withErrors(['google' => $result['error'] ?? GoogleSignInService::GENERIC_FAILURE]);
        }

        try {
            return $this->completeGoogleLogin($result['user'], $result['created']);
        } catch (Throwable $exception) {
            return $this->failCallback($exception, 'complete');
        }
    }

    private function completeGoogleLogin(User $user, bool $created): RedirectResponse
    {
        if (TeacherBeta::enforced()) {
            $invitations = app(TeacherBetaInvitationService::class);
            $user = $invitations->syncAfterAuthentication($user);
            if (! TeacherBeta::allows($user)) {
                return redirect()
                    ->route('login')
                    ->withErrors(['google' => TeacherBeta::deniedMessage()]);
            }

            $invitations->markAccepted($user);
        }

        $linkingFromProfile = (bool) request()->session()->pull('google_link_intent');

        $user->touchLastLogin();
        AdminDashboardService::invalidateCaches();

        Auth::login($user, true);
        request()->session()->regenerate();
        if ($user instanceof User && (! is_string($user->theme) || $user->theme === '')) {
            $user->forceFill(['theme' => Theme::DEFAULT_PREFERENCE])->save();
        }
        request()->session()->put('mutqin_login_event_id', (string) Str::uuid());
        if ($created) {
            request()->session()->put('mutqin_just_registered', true);
            request()->session()->put('mutqin_register_method', 'google');
            app(SignupAnalytics::class)->capture($user, request(), 'google');
            // Existing-user Welcome Back must not win over first-run onboarding.
            request()->session()->forget('mutqin_just_logged_in');
            request()->session()->forget('mutqin_login_method');
            // New Google accounts always start on light across every page.
            $theme = Theme::DEFAULT_PREFERENCE;
            if ($user instanceof User) {
                $user->forceFill(['theme' => $theme])->save();
            }
            request()->session()->put('mutqin_theme', $theme);
            cookie()->queue(cookie(Theme::COOKIE, $theme, 60 * 24 * 365, null, null, false, false, false, 'lax'));
        } else {
            // Put (not flash): survive any hop before /memorisation consumes it.
            request()->session()->put('mutqin_just_logged_in', true);
            request()->session()->put('mutqin_login_method', 'google');
            request()->session()->forget('mutqin_just_registered');
            request()->session()->forget('mutqin_start_first_session');
            $theme = Theme::normalizePreference($user->theme ?: Theme::DEFAULT_PREFERENCE);
            request()->session()->put('mutqin_theme', $theme);
            cookie()->queue(cookie(Theme::COOKIE, $theme, 60 * 24 * 365, null, null, false, false, false, 'lax'));
        }

        if ($linkingFromProfile && ! $created) {
            return redirect()
                ->route('profile.show')
                ->with('profile_status', __('profile.google_linked_success'));
        }

        request()->session()->forget('url.intended');

        return redirect()->to(AuthRedirect::to($user, justRegistered: $created));
    }

    private function failCallback(Throwable $exception, string $phase): RedirectResponse
    {
        Log::error('Google OAuth callback crashed', [
            'phase' => $phase,
            'message' => $exception->getMessage(),
            'exception' => $exception::class,
        ]);

        return redirect()
            ->route('login')
            ->withErrors(['google' => GoogleSignInService::GENERIC_FAILURE]);
    }

    private function googleProvider()
    {
        $provider = Socialite::driver('google')
            ->redirectUrl($this->googleRedirectUrl());

        if (is_callable([$provider, 'stateless'])) {
            $provider = $provider->stateless();
        }

        return $provider;
    }

    /**
     * Prefer live process env over config cache so Laravel Cloud deploys cannot
     * keep serving a stale/empty GOOGLE_CLIENT_ID after secrets are updated.
     */
    private function syncGoogleConfig(): void
    {
        config([
            'services.google.client_id' => $this->googleClientId(),
            'services.google.client_secret' => $this->googleClientSecret(),
            'services.google.redirect' => $this->googleRedirectUrl(),
        ]);
    }

    private function googleConfigError(): ?string
    {
        $clientId = $this->googleClientId();
        $clientSecret = $this->googleClientSecret();

        if ($clientId === '' || $clientSecret === '') {
            return 'Google sign-in is not configured on this server. Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET, then redeploy.';
        }

        if (! str_ends_with($clientId, '.apps.googleusercontent.com')) {
            return 'GOOGLE_CLIENT_ID looks invalid. Paste the full Client ID from Google Cloud Console (ends with .apps.googleusercontent.com).';
        }

        return null;
    }

    private function googleDatabaseError(): ?string
    {
        if (app()->environment('testing')) {
            return null;
        }

        $driver = ProductionDatabaseEnv::driver();
        if (app()->environment('production') && ProductionDatabaseEnv::isSqlite()) {
            Log::error('auth.google.database_misconfigured', [
                'driver' => $driver,
            ]);

            return 'Google sign-in is unavailable because the server database is not configured. Set DB_CONNECTION=mysql on Laravel Cloud, link MySQL, then run php artisan migrate --force.';
        }

        if (app()->environment('production') && ProductionDatabaseEnv::usesDefaultLocalMysqlCredentials()) {
            Log::error('auth.google.database_misconfigured', [
                'driver' => $driver,
                'host' => config('database.connections.mysql.host'),
                'database' => config('database.connections.mysql.database'),
            ]);

            return 'Google sign-in is unavailable because MySQL is not linked on Laravel Cloud. '.ProductionDatabaseEnv::cloudMysqlLinkMessage();
        }

        try {
            DB::connection()->getPdo();
            DB::select('select 1 as ok');
        } catch (Throwable $exception) {
            Log::error('auth.google.database_unavailable', [
                'driver' => $driver,
                'message' => $exception->getMessage(),
            ]);

            return 'Google sign-in is temporarily unavailable. The application database is not reachable. Try again shortly.';
        }

        return null;
    }

    private function googleClientId(): string
    {
        if (app()->environment('testing')) {
            return trim((string) config('services.google.client_id', ''));
        }

        return $this->runtimeEnv('GOOGLE_CLIENT_ID')
            ?: trim((string) config('services.google.client_id', ''));
    }

    private function googleClientSecret(): string
    {
        if (app()->environment('testing')) {
            return trim((string) config('services.google.client_secret', ''));
        }

        return $this->runtimeEnv('GOOGLE_CLIENT_SECRET')
            ?: trim((string) config('services.google.client_secret', ''));
    }

    private function runtimeEnv(string $key): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false || $value === null) {
            return '';
        }

        return trim((string) $value);
    }

    private function googleRedirectUrl(): string
    {
        return GoogleOAuthRedirect::uri(request());
    }
}
