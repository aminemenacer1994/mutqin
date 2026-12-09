<?php

namespace App\Services;

use App\Models\FeatureUsageCounter;
use App\Models\MemorisationAssessment;
use App\Models\User;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\SubscriptionEntitlement;
use App\Services\Billing\UsageService;
use App\Support\Billing\PlanCatalog;
use App\Support\TeacherBeta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * AI voice-check usage: only completed, persisted, valid scored checks count.
 */
class UserAiReciteUsageService
{
    public const REASON = 'lifetime_limit';

    public const REASON_DAILY = 'daily_limit';

    public const LEARNER_MESSAGE = 'You have reached your AI voice-check limit. Contact support if you need more checks.';

    public const LEARNER_DAILY_MESSAGE = 'You have reached today\'s free AI recitation assessment limit. Please try again tomorrow.';

    public const TEACHER_BETA_DAILY_MESSAGE = 'You have reached today\'s private beta AI Recite limit. Try again after midnight UTC.';

    public function lifetimeCheckCount(User $user): int
    {
        return (int) MemorisationAssessment::query()
            ->where('user_id', $user->id)
            ->validScored()
            ->count();
    }

    public function dailyCheckCount(User $user, ?Carbon $day = null): int
    {
        $period = ($day ?? Carbon::now('UTC'))->copy()->utc()->toDateString();
        $row = FeatureUsageCounter::query()
            ->where('user_id', $user->id)
            ->where('feature', SubscriptionEntitlement::AI_ASSESSMENT)
            ->whereDate('period_on', $period)
            ->first(['consumed', 'reserved']);

        if ($row !== null) {
            return (int) $row->consumed + (int) $row->reserved;
        }

        return $this->dailyAllowanceAssessmentCount($user, $day);
    }

    /**
     * Completed scored checks for the UTC day. Failures and retries that did
     * not create a new scored row are not included.
     */
    public function storedDailyAssessmentCount(User $user, ?Carbon $day = null): int
    {
        $day = ($day ?? Carbon::now('UTC'))->copy()->utc()->startOfDay();
        $end = $day->copy()->endOfDay();

        return (int) MemorisationAssessment::query()
            ->where('user_id', $user->id)
            ->validScored()
            ->whereBetween('created_at', [$day, $end])
            ->count();
    }

    /**
     * Daily checks eligible against the personal plan allowance. Free-plan
     * assessments made before a user's first Premium activation on this date
     * do not reduce the newly granted Premium allowance. The activation marker
     * is written once and survives cancellation/reactivation, so a plan toggle
     * cannot grant a second allowance on the same day.
     */
    public function dailyAllowanceAssessmentCount(User $user, ?Carbon $day = null): int
    {
        $day = ($day ?? Carbon::now('UTC'))->copy()->utc()->startOfDay();
        $end = $day->copy()->endOfDay();
        $activatedAt = $user->premium_ai_allowance_started_at;
        if ($activatedAt !== null && $activatedAt->between($day, $end)) {
            $day = $activatedAt->copy()->utc();
        }

        return (int) MemorisationAssessment::query()
            ->where('user_id', $user->id)
            ->validScored()
            ->whereBetween('created_at', [$day, $end])
            ->count();
    }

    public function isDailyLimitExempt(User $user): bool
    {
        $email = strtolower(trim((string) $user->email));
        $exemptEmails = config('mutqin.ai_recite.daily_limit_exempt_emails', []);
        if ($email !== '' && in_array($email, $exemptEmails, true)) {
            return true;
        }

        $normalizedName = strtolower(preg_replace('/\s+/', ' ', trim((string) $user->name)) ?? '');
        if ($normalizedName === '') {
            return false;
        }

        $exemptNames = config('mutqin.ai_recite.daily_limit_exempt_names', []);

        return in_array($normalizedName, $exemptNames, true);
    }

    public function resolvedLifetimeLimit(User $user): ?int
    {
        if (app(EntitlementService::class)->overridesSubscription($user) || config('mutqin.unrestricted_subscription')) {
            return null;
        }

        if ($user->ai_recite_lifetime_limit !== null) {
            $value = (int) $user->ai_recite_lifetime_limit;

            return $value > 0 ? $value : null;
        }

        $default = config('mutqin.ai_recite.default_lifetime_limit');

        if ($default === null || $default === '') {
            return null;
        }

        $value = (int) $default;

        return $value > 0 ? $value : null;
    }

    public function resolvedDailyLimit(User $user): ?int
    {
        if (app(EntitlementService::class)->overridesSubscription($user) || config('mutqin.unrestricted_subscription')) {
            return null;
        }

        if (TeacherBeta::enforced() && TeacherBeta::isInvitedTeacher($user)) {
            $personal = TeacherBeta::personalAiDailyLimit($user);
            if ($personal !== null) {
                return $personal > 0 ? $personal : 0;
            }

            $limit = TeacherBeta::aiReciteDailyLimit();

            return $limit > 0 ? $limit : null;
        }

        if ($this->isDailyLimitExempt($user) || $user->hasProAccess()) {
            return null;
        }

        $plans = app(PlanCatalog::class);
        if ($user->hasPremiumAccess()) {
            $value = $plans->numericAllowance('premium', 'ai_assessments_per_day');

            return $value === null || $value > 0 ? $value : null;
        }

        $value = $plans->numericAllowance('free', 'ai_assessments_per_day');
        if ($value === null) {
            $default = config('mutqin.ai_recite.default_daily_limit', 5);
            $value = (int) $default;

            return $value > 0 ? $value : null;
        }

        return $value > 0 ? $value : null;
    }

    public function bonusChecks(User $user): int
    {
        return max(0, (int) ($user->ai_recite_bonus_checks ?? 0));
    }

    public function learnerMessageForReason(?string $reason, ?User $user = null): string
    {
        if ($reason === self::REASON_DAILY && $user instanceof User && TeacherBeta::enforced() && TeacherBeta::isInvitedTeacher($user)) {
            return __('ui.teacher_beta_ai_daily_limit', [
                'limit' => TeacherBeta::aiReciteDailyLimit(),
            ]);
        }

        return match ($reason) {
            self::REASON_DAILY => __('billing.daily_limit', [
                'limit' => (int) config('billing.limits.free.ai_assessments_per_day', 5),
            ]),
            default => self::LEARNER_MESSAGE,
        };
    }

    /**
     * @return array{
     *     used: int,
     *     limit: int|null,
     *     remaining: int|null,
     *     daily_used: int,
     *     daily_limit: int|null,
     *     daily_remaining: int|null,
     *     bonus_remaining: int,
     *     within_normal_limits: bool,
     *     allowed: bool,
     *     reason: string|null
     * }
     */
    public function inspect(User $user): array
    {
        app(UsageService::class)->releaseExpiredHolds($user, SubscriptionEntitlement::AI_ASSESSMENT);

        $used = $this->lifetimeCheckCount($user);
        $limit = $this->resolvedLifetimeLimit($user);
        $lifetimeAllowed = $limit === null || $used < $limit;
        $remaining = $limit === null ? null : max(0, $limit - $used);

        $dailyUsed = $this->dailyCheckCount($user);
        $dailyLimit = $this->resolvedDailyLimit($user);
        $dailyAllowed = $dailyLimit === null || $dailyUsed < $dailyLimit;
        $dailyRemaining = $dailyLimit === null ? null : max(0, $dailyLimit - $dailyUsed);

        $bonus = $this->bonusChecks($user);
        $withinNormal = $lifetimeAllowed && $dailyAllowed;
        $allowed = $withinNormal || $bonus > 0;

        $reason = null;
        if (! $allowed) {
            $reason = ! $lifetimeAllowed ? self::REASON : self::REASON_DAILY;
        }

        return [
            'used' => $used,
            'limit' => $limit,
            'remaining' => $remaining,
            'daily_used' => $dailyUsed,
            'daily_limit' => $dailyLimit,
            'daily_remaining' => $dailyRemaining,
            'bonus_remaining' => $bonus,
            'within_normal_limits' => $withinNormal,
            'allowed' => $allowed,
            'reason' => $reason,
        ];
    }

    public function wouldAllowAnotherCheck(User $user): bool
    {
        return $this->inspect($user)['allowed'];
    }

    /**
     * Atomically spend one referral/bonus AI check. Returns false if none left.
     */
    public function consumeBonusCheck(User $user): bool
    {
        $updated = DB::update(
            'update users set ai_recite_bonus_checks = ai_recite_bonus_checks - 1, updated_at = ? where id = ? and ai_recite_bonus_checks > 0',
            [now(), $user->id]
        );

        if ($updated === 1) {
            $user->refresh();

            return true;
        }

        return false;
    }

    public function grantBonusChecks(User $user, int $amount): int
    {
        $amount = max(0, $amount);
        if ($amount < 1) {
            return $this->bonusChecks($user);
        }

        DB::update(
            'update users set ai_recite_bonus_checks = ai_recite_bonus_checks + ?, updated_at = ? where id = ?',
            [$amount, now(), $user->id]
        );
        $user->refresh();

        return $this->bonusChecks($user);
    }
}
