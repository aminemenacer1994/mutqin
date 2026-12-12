<?php

namespace App\Support;

use App\Models\TeacherBetaGroup;
use App\Models\TeacherBetaInvitation;
use App\Models\TeacherBetaSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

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
        $configured = self::settings()?->max_teachers;

        if (is_int($configured) && $configured > 0) {
            return $configured;
        }

        return max(1, (int) config('mutqin.teacher_beta.max_teachers', 50));
    }

    public static function aiReciteDailyLimit(): int
    {
        $configured = self::settings()?->ai_daily_limit;

        if ($configured !== null) {
            return max(0, (int) $configured);
        }

        return max(0, (int) config('mutqin.teacher_beta.ai_recite_daily_limit', 5));
    }

    public static function inviteLinkTtlHours(): int
    {
        $configured = self::settings()?->invite_ttl_hours;

        if (is_int($configured) && $configured > 0) {
            return $configured;
        }

        return max(1, (int) config('mutqin.teacher_beta.invite_link_ttl_hours', 168));
    }

    public static function realStudentImportsEnabled(): bool
    {
        $settings = self::settings();

        if ($settings instanceof TeacherBetaSetting) {
            return (bool) $settings->real_student_imports;
        }

        return (bool) config('mutqin.teacher_beta.real_student_imports', false);
    }

    public static function personalAiDailyLimit(User $user): ?int
    {
        if (! Schema::hasTable('teacher_beta_invitations')) {
            return null;
        }

        $limit = TeacherBetaInvitation::query()
            ->where('email', AdminEmails::normalize((string) $user->email))
            ->value('ai_daily_limit');

        return $limit === null ? null : max(0, (int) $limit);
    }

    public static function effectiveInviteCap(): int
    {
        $cap = self::maxTeachers();
        $group = self::currentGroup();

        if ($group instanceof TeacherBetaGroup && $group->participant_limit > 0) {
            return min($cap, (int) $group->participant_limit);
        }

        return $cap;
    }

    public static function currentGroup(): ?TeacherBetaGroup
    {
        if (! Schema::hasTable('teacher_beta_groups')) {
            return null;
        }

        $now = now();

        return TeacherBetaGroup::query()
            ->where(function ($query) use ($now) {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($query) use ($now) {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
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

        if ($invitation->access_expires_at !== null) {
            return now()->lessThanOrEqualTo($invitation->access_expires_at);
        }

        return self::isWithinProgramWindow();
    }

    public static function participantAccessEnded(User $user): bool
    {
        $invitation = TeacherBetaInvitation::query()
            ->where('email', AdminEmails::normalize((string) $user->email))
            ->first();

        if (! $invitation instanceof TeacherBetaInvitation || $invitation->isRevoked() || $invitation->isSuspended()) {
            return false;
        }

        return ! self::invitationGrantsAccess($invitation);
    }

    public static function reservedTeacherSlots(): int
    {
        return TeacherBetaInvitation::query()
            ->whereNull('revoked_at')
            ->count();
    }

    public static function canInviteAdditionalTeachers(): bool
    {
        return self::reservedTeacherSlots() < self::effectiveInviteCap();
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
