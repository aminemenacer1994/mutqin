<?php

namespace App\Support;

use App\Models\TeacherBetaInvitation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Teacher-only private beta for beta.mutqin.ai.
 *
 * The flag defaults off. Production mutqin.ai is unchanged even when the flag
 * is on, because enforcement also requires the beta host.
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

    public static function maxTeachers(): int
    {
        return max(1, (int) config('mutqin.teacher_beta.max_teachers', 50));
    }

    public static function aiReciteDailyLimit(): int
    {
        return max(0, (int) config('mutqin.teacher_beta.ai_recite_daily_limit', 5));
    }

    public static function billingDisabled(): bool
    {
        return (bool) config('mutqin.teacher_beta.billing_disabled', true);
    }

    public static function isWithinProgramWindow(?Carbon $at = null): bool
    {
        $at ??= now();

        $startsAt = trim((string) config('mutqin.teacher_beta.starts_at', ''));
        if ($startsAt !== '' && $at->lt(Carbon::parse($startsAt))) {
            return false;
        }

        $endsAt = trim((string) config('mutqin.teacher_beta.ends_at', ''));
        if ($endsAt !== '' && $at->gt(Carbon::parse($endsAt))) {
            return false;
        }

        return true;
    }

    public static function programWindow(): array
    {
        return [
            'starts_at' => self::normaliseConfigDate(config('mutqin.teacher_beta.starts_at')),
            'ends_at' => self::normaliseConfigDate(config('mutqin.teacher_beta.ends_at')),
            'active' => self::isWithinProgramWindow(),
        ];
    }

    public static function isInvitedTeacher(User $user): bool
    {
        if (! $user->isTeacher()) {
            return false;
        }

        return self::emailHasActiveInvitation((string) $user->email);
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
            && (self::isInvitedTeacher($user) || self::isBetaAdministrator($user));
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

        // beta.mutqin.ai is this product's teacher beta. A cached
        // MUTQIN_TEACHER_BETA_ENABLED=false must not bring the public site back.
        if (! app()->environment('testing') && $host === 'beta.mutqin.ai') {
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

        return self::emailHasActiveInvitation((string) $user->email) && $user->isTeacher();
    }

    public static function emailMayAuthenticate(string $email): bool
    {
        return self::emailIsAuthorisedAdministrator($email)
            || self::emailHasActiveInvitation($email);
    }

    public static function emailHasActiveInvitation(string $email): bool
    {
        $email = AdminEmails::normalize($email);
        if ($email === '') {
            return false;
        }

        if (! self::isWithinProgramWindow()) {
            return false;
        }

        $invitation = TeacherBetaInvitation::query()
            ->where('email', $email)
            ->first();

        return self::invitationGrantsAccess($invitation);
    }

    public static function invitationGrantsAccess(?TeacherBetaInvitation $invitation): bool
    {
        if (! $invitation instanceof TeacherBetaInvitation || $invitation->isRevoked()) {
            return false;
        }

        if ($invitation->isSuspended()) {
            return false;
        }

        if ($invitation->access_expires_at !== null && now()->greaterThan($invitation->access_expires_at)) {
            return false;
        }

        return self::isWithinProgramWindow();
    }

    public static function reservedTeacherSlots(): int
    {
        return TeacherBetaInvitation::query()
            ->whereNull('revoked_at')
            ->count();
    }

    public static function canInviteAdditionalTeachers(): bool
    {
        return self::reservedTeacherSlots() < self::maxTeachers();
    }

    public static function isBetaAdministrator(User $user): bool
    {
        return $user->isAdmin()
            && self::emailIsAuthorisedAdministrator((string) $user->email);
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

    public static function isClosedPath(Request $request): bool
    {
        return $request->is(
            'login/demo',
            'auth/google/prepare',
        );
    }

    public static function isOpenPath(Request $request): bool
    {
        return $request->is(
            'invite/teacher',
            'invite/teacher/*',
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
            'preview',
            'preview/*',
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

    private static function normaliseConfigDate(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : Carbon::parse($value)->toIso8601String();
    }
}
