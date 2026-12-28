<?php

namespace App\Support;

use App\Models\TeacherBetaSetting;
use App\Models\User;
use App\Services\Auth\SuperAdminProvisioner;
use App\Support\Demo\OrganisationNetworkCatalog;
use App\Support\Demo\PlatformDemoCatalog;
use App\Support\Demo\TeacherDemoCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Teacher-only private beta for beta.mutqin.ai.
 *
 * Guests may only register or sign in; allowed teachers then use the teacher
 * platform navigation. Production mutqin.ai is unchanged because enforcement
 * also requires the beta request host.
 */
final class TeacherBeta
{
    public static function enabled(): bool
    {
        if (! app()->environment('testing')) {
            $raw = self::runtimeEnv('MUTQIN_TEACHER_BETA_ENABLED');
            if ($raw !== null) {
                return filter_var($raw, FILTER_VALIDATE_BOOL);
            }

            // Laravel Cloud config:cache can freeze this flag off when the
            // build did not see the dashboard env var. A deployment whose
            // APP_URL is the beta host is the beta app.
            $betaHost = self::configuredHost();
            if ($betaHost !== '' && self::applicationHost() === $betaHost) {
                return true;
            }
        }

        return (bool) config('mutqin.teacher_beta.enabled', false);
    }

    public static function host(): string
    {
        if (! app()->environment('testing')) {
            $raw = self::runtimeEnv('MUTQIN_TEACHER_BETA_HOST');
            if ($raw !== null) {
                return MutqinDomains::normalizeHost($raw);
            }
        }

        return self::configuredHost();
    }

    public static function deniedMessage(): string
    {
        if (! self::isWithinProgramWindow()) {
            return __('ui.teacher_beta_ended');
        }

        return __('ui.teacher_beta_denied');
    }

    public static function aiReciteDailyLimit(): int
    {
        $configured = self::settings()?->ai_daily_limit;

        if ($configured !== null) {
            return max(0, (int) $configured);
        }

        return max(0, (int) config('mutqin.teacher_beta.ai_recite_daily_limit', 5));
    }

    public static function realStudentImportsEnabled(): bool
    {
        $settings = self::settings();

        if ($settings instanceof TeacherBetaSetting) {
            return (bool) $settings->real_student_imports;
        }

        return (bool) config('mutqin.teacher_beta.real_student_imports', false);
    }

    public static function settings(): ?TeacherBetaSetting
    {
        if (! Schema::hasTable('teacher_beta_settings')) {
            return null;
        }

        return TeacherBetaSetting::query()->orderBy('id')->first();
    }

    public static function billingDisabled(): bool
    {
        return (bool) config('mutqin.teacher_beta.billing_disabled', true);
    }

    public static function isWithinProgramWindow(?Carbon $at = null): bool
    {
        $at ??= now();
        $settings = self::settings();

        if ($settings instanceof TeacherBetaSetting && $settings->active === false) {
            return false;
        }

        [$startsAt, $endsAt] = self::configuredBounds($settings);

        if ($startsAt !== '' && $at->lt(Carbon::parse($startsAt))) {
            return false;
        }

        if ($endsAt !== '' && $at->gt(Carbon::parse($endsAt))) {
            return false;
        }

        return true;
    }

    public static function programWindow(): array
    {
        [$startsAt, $endsAt] = self::configuredBounds(self::settings());

        return [
            'starts_at' => self::normaliseConfigDate($startsAt),
            'ends_at' => self::normaliseConfigDate($endsAt),
            'active' => self::isWithinProgramWindow(),
            'real_student_imports' => self::realStudentImportsEnabled(),
        ];
    }

    public static function isBetaTeacher(User $user): bool
    {
        return $user->isTeacher()
            && self::enforced()
            && self::isWithinProgramWindow();
    }

    public static function blocksBillingFor(?User $user): bool
    {
        if (! self::enforced() || ! self::billingDisabled()) {
            return false;
        }

        if ($user instanceof User && self::isBetaAdministrator($user)) {
            return false;
        }

        return true;
    }

    public static function grantsComplimentaryEntitlements(?User $user): bool
    {
        return self::enforced()
            && self::billingDisabled()
            && $user instanceof User
            && (self::isBetaTeacher($user) || self::isBetaAdministrator($user));
    }

    /**
     * HTTP policy. Uses the request host so mutqin.ai never inherits beta rules.
     */
    public static function enforced(?Request $request = null): bool
    {
        $request ??= app()->bound('request') ? request() : null;
        $host = '';
        if ($request instanceof Request && $request->getHost() !== '') {
            $host = MutqinDomains::normalizeHost($request->getHost());
        }

        if ($host === '') {
            $host = self::applicationHost();
        }

        // beta.mutqin.ai is register/login → teacher platform only. A cached
        // MUTQIN_TEACHER_BETA_ENABLED=false must not reopen the public site.
        if (! app()->environment('testing') && $host === self::configuredHost()) {
            return true;
        }

        if (! self::enabled() || self::host() === '') {
            return false;
        }

        return $host === self::host();
    }

    /**
     * Artisan provisioning. Tied to this deployment's APP_URL, not a spoofed Host.
     */
    public static function provisioningEnabled(): bool
    {
        return self::enabled()
            && self::host() !== ''
            && self::applicationHost() === self::host();
    }

    public static function allows(User $user): bool
    {
        if (self::isBetaAdministrator($user)) {
            return true;
        }

        return $user->isTeacher() && self::isWithinProgramWindow();
    }

    public static function emailMayAuthenticate(string $email): bool
    {
        return AdminEmails::normalize($email) !== '' && self::isWithinProgramWindow();
    }

    public static function isPrimaryOperatorEmail(string $email): bool
    {
        return AdminEmails::normalize($email) === AdminEmails::normalize(SuperAdminProvisioner::EMAIL);
    }

    /**
     * Primary operator on the beta host: verified mailbox with persisted admin,
     * even when Cloud allowlists drift from MUTQIN_ADMIN_EMAILS.
     */
    public static function primaryOperatorHasBetaAdminAccess(User $user): bool
    {
        return self::enforced()
            && self::isPrimaryOperatorEmail((string) $user->email)
            && $user->email_verified_at !== null
            && $user->hasPersistedAdminRole();
    }

    public static function isBetaAdministrator(User $user): bool
    {
        if (self::primaryOperatorHasBetaAdminAccess($user)) {
            return true;
        }

        return $user->isAdmin()
            && self::emailIsAuthorisedAdministrator((string) $user->email);
    }

    /**
     * Owner navigation on mutqin.ai, or a beta administrator on the beta host.
     */
    public static function canViewAdminAnalytics(?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if (self::enforced()) {
            return self::isBetaAdministrator($user);
        }

        return $user->showsAdminNavigation();
    }

    public static function analyticsProxyToken(): string
    {
        return trim((string) config('mutqin.teacher_beta.analytics_token', ''));
    }

    /**
     * Production mutqin.ai reads beta analytics from the beta app. Local and
     * testing keep using the current database so the page can be exercised
     * without a second deployment.
     */
    public static function shouldProxyAdminAnalytics(): bool
    {
        if (self::enforced() || self::analyticsProxyToken() === '' || self::host() === '') {
            return false;
        }

        return ! app()->environment('local', 'testing');
    }

    public static function adminAnalyticsUrl(?User $user = null): ?string
    {
        if ($user instanceof User && ! self::canViewAdminAnalytics($user)) {
            return null;
        }

        if (self::enforced()
            || app()->environment('local', 'testing')
            || self::shouldProxyAdminAnalytics()
        ) {
            return route('admin.teacher-beta.index');
        }

        $host = self::host();

        return $host !== ''
            ? 'https://'.$host.'/admin/teacher-beta'
            : route('admin.teacher-beta.index');
    }

    public static function analyticsProxyBaseUrl(): string
    {
        return 'https://'.self::host();
    }

    /**
     * Registered beta teachers — excludes local/platform demo seed identities so
     * operator metrics stay on private-beta sign-ups only.
     */
    public static function countsAsProgramTeacher(User $user): bool
    {
        if (! $user->isTeacher()) {
            return false;
        }

        $marker = strtolower(trim((string) $user->stripe_customer_id));
        if ($marker !== '') {
            foreach ([
                TeacherDemoCatalog::MARKER,
                OrganisationNetworkCatalog::MARKER,
                PlatformDemoCatalog::MARKER_PREFIX,
            ] as $prefix) {
                if (str_starts_with($marker, strtolower($prefix))) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Authorised beta operators. Requires the persisted admin allowlist.
     * An optional narrower list (MUTQIN_TEACHER_BETA_ADMIN_EMAILS) can exclude
     * other production admins from the beta admin platform.
     */
    public static function emailIsAuthorisedAdministrator(string $email): bool
    {
        $email = AdminEmails::normalize($email);
        if ($email === '' || ! AdminEmails::isAllowlisted($email)) {
            return false;
        }

        $narrow = self::configuredAdministratorEmails();
        if ($narrow === []) {
            return true;
        }

        return in_array($email, $narrow, true);
    }

    /**
     * @return list<string>
     */
    public static function configuredAdministratorEmails(): array
    {
        $configured = config('mutqin.teacher_beta.admin_emails', []);
        if (! is_array($configured)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn ($email): string => AdminEmails::normalize(is_string($email) ? $email : ''),
            $configured
        ))));
    }

    /**
     * @return list<string>
     */
    public static function betaAdministratorEmails(): array
    {
        $allowlisted = AdminEmails::allowlist();
        if ($allowlisted === []) {
            return [];
        }

        $narrow = self::configuredAdministratorEmails();
        if ($narrow === []) {
            return $allowlisted;
        }

        return array_values(array_intersect($allowlisted, $narrow));
    }

    public static function isClosedPath(Request $request): bool
    {
        return $request->is(
            'login/demo',
            'auth/google/prepare',
            'invite/teacher',
            'invite/teacher/*',
        );
    }

    public static function isOpenPath(Request $request): bool
    {
        return $request->is(
            'beta/ended',
            'register',
            'register/*',
            'teacher',
            'teacher/*',
            'login',
            'sign-out',
            'logout',
            'password',
            'password/*',
            'email/verify',
            'email/verify/*',
            'email/resend',
            'email/verification-notification',
            'auth/google',
            'auth/google/redirect',
            'auth/google/callback',
            'auth/redirect',
            'auth/callback',
            'up',
            'health',
            'internal/health',
            'internal/health/*',
            'sanctum/csrf-cookie',
            'api/product-events',
            'api/client-errors',
            'api/internal/teacher-beta',
            'api/internal/teacher-beta/*',
            'stripe/webhook',
            'api/stripe/webhook',
            'robots.txt',
            'favicon.ico',
        );
    }

    /**
     * Class codes and guardian invites require learner or parent sign-in.
     */
    public static function allowsLearnerInvitations(?Request $request = null): bool
    {
        return ! self::enforced($request);
    }

    public static function isBlockedPlatform(Request $request, User $user): bool
    {
        if ($request->is('preview/*')) {
            return true;
        }

        if (self::isStudentPlatform($request) || self::isParentPlatform($request) || self::isInstitutionPlatform($request)) {
            return true;
        }

        if (self::isAdminPlatform($request) && ! self::isBetaAdministrator($user)) {
            return true;
        }

        return false;
    }

    public static function isStudentPlatform(Request $request): bool
    {
        return $request->is(
            'memorisation',
            'memorisation/demo',
            'hifz-examination',
            'dashboard',
            'progress',
            'referrals',
            'api/dashboard',
            'api/dashboard/*',
            'api/me',
            'api/me/*',
            'api/referrals',
            'api/referrals/*',
            'api/achievements',
            'api/achievements/*',
            'api/session',
            'api/session/*',
            'api/sessions',
            'api/sessions/*',
        );
    }

    public static function isParentPlatform(Request $request): bool
    {
        return $request->is(
            'parent',
            'parent/*',
            'guardian',
            'guardian/*',
            'api/parent',
            'api/parent/*',
        );
    }

    public static function isInstitutionPlatform(Request $request): bool
    {
        return $request->is(
            'onboarding/connections',
            'onboarding/connections/*',
            'api/organisations/active/institution',
            'api/organisations/active/institution/*',
            'api/organisations/active/staff',
            'api/organisations/active/staff/*',
            'api/organisations/active/teacher-invitations',
            'api/organisations/active/teacher-invitations/*',
        );
    }

    public static function isAdminPlatform(Request $request): bool
    {
        return $request->is(
            'admin',
            'admin/*',
            'api/admin',
            'api/admin/*',
        );
    }

    private static function configuredHost(): string
    {
        return MutqinDomains::normalizeHost((string) config('mutqin.teacher_beta.host', 'beta.mutqin.ai'));
    }

    private static function applicationHost(): string
    {
        if (! app()->environment('testing')) {
            $raw = self::runtimeEnv('APP_URL');
            if ($raw !== null) {
                return MutqinDomains::normalizeHost((string) parse_url($raw, PHP_URL_HOST));
            }
        }

        return MutqinDomains::normalizeHost((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    private static function runtimeEnv(string $key): ?string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($value === false || $value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function configuredBounds(?TeacherBetaSetting $settings): array
    {
        $starts = $settings?->starts_at?->toIso8601String();
        if (! is_string($starts) || trim($starts) === '') {
            $starts = trim((string) config('mutqin.teacher_beta.starts_at', ''));
        }

        $ends = $settings?->ends_at?->toIso8601String();
        if (! is_string($ends) || trim($ends) === '') {
            $ends = trim((string) config('mutqin.teacher_beta.ends_at', ''));
        }

        return [$starts, $ends];
    }

    private static function normaliseConfigDate(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : Carbon::parse($value)->toIso8601String();
    }
}
