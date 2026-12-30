<?php

namespace App\Services\Billing;

use App\Enums\AssignmentKind;
use App\Models\FeatureAllowanceReservation;
use App\Models\FeatureUsageIdempotency;
use App\Models\MemorisationSyncState;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Services\Preview\PreviewSandboxService;
use App\Services\Teacher\TeacherAssignmentService;
use App\Services\UserAiReciteUsageService;
use App\Support\Billing\Catalogue;
use App\Support\Billing\PlanCatalog;
use App\Support\MemorisationEngineState;
use App\Support\PreviewSandbox;
use App\Support\PreviewSandboxEntitlement;
use App\Support\TeacherBeta;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Single place for Free / Premium / Premium Plus access and daily quotas.
 */
class SubscriptionEntitlement
{
    public const AI_ASSESSMENT = 'ai_assessment';

    public const MUSHAF = 'mushaf';

    public const MEMORISATION = 'memorisation';

    public const REVISION = 'revision';

    public const BASIC_PROGRESS = 'basic_progress';

    public const PREMIUM_TOOLS = 'premium_tools';

    public const PRO_TOOLS = 'pro_tools';

    public const WORD_BY_WORD = 'word_by_word';

    public const OFFLINE_AUDIO = 'offline_audio';

    public const WEAK_AYAH_INSIGHTS = 'weak_ayah_insights';

    public const FIND_AYAH = 'find_ayah';

    public const ASSIGNED_AI_ASSESSMENT = 'assigned_ai_assessment';

    public function __construct(
        private readonly UserAiReciteUsageService $usage,
        private readonly UsageService $counters,
        private readonly EntitlementService $entitlements,
        private readonly PlanCatalog $plans,
    ) {}

    public function getEffectivePlan(User $user): string
    {
        $request = request();
        if ($request instanceof Request) {
            return PreviewSandboxEntitlement::effectiveTier($request, $user);
        }

        return $user->effectiveSubscriptionTier();
    }

    public function canAccessFeature(User $user, string $feature): bool
    {
        return match ($feature) {
            self::MUSHAF, self::MEMORISATION, self::REVISION, self::BASIC_PROGRESS => true,
            self::AI_ASSESSMENT => $this->canStartAiAssessment($user),
            self::PREMIUM_TOOLS,
            self::WORD_BY_WORD,
            self::WEAK_AYAH_INSIGHTS => $this->userHasPremiumAccess($user),
            self::PRO_TOOLS, self::OFFLINE_AUDIO => $this->userHasProAccess($user),
            self::FIND_AYAH => $this->canStartFindAyah($user),
            default => false,
        };
    }

    public function canStartFindAyah(User $user): bool
    {
        if ($this->entitlements->overridesSubscription($user)) {
            return true;
        }

        $limit = $this->findAyahDailyLimit($user);

        return $limit === null || $this->findAyahUsedToday($user) < $limit;
    }

    public function freeSavedSessionsLimit(): int
    {
        return $this->plans->numericAllowance('free', 'saved_sessions') ?? 0;
    }

    public function savedSessionsLimit(User $user): ?int
    {
        if ($this->userHasProAccess($user)) {
            return null;
        }

        if ($this->userHasPremiumAccess($user)) {
            return $this->plans->numericAllowance('premium', 'saved_sessions') ?? 0;
        }

        return $this->freeSavedSessionsLimit();
    }

    public function wouldExceedSavedSessionsLimit(User $user, int $incomingCount, int $previousCount = 0): bool
    {
        if ($incomingCount <= $previousCount) {
            return false;
        }

        $limit = $this->savedSessionsLimit($user);
        if ($limit === null) {
            return false;
        }

        return $incomingCount > $limit;
    }

    public function canStartAiAssessment(User $user): bool
    {
        return true;
    }

    /**
     * @return array{limit: int|null, used: int, remaining: int|null, resets_at: string, allowed: bool, reason: string|null}
     */
    public function getRemainingUsage(User $user, string $feature): array
    {
        if ($feature === self::FIND_AYAH) {
            $limit = $this->findAyahDailyLimit($user);
            $used = $this->findAyahUsedToday($user);
            $remaining = $limit === null ? null : max(0, $limit - $used);

            return [
                'limit' => $limit,
                'used' => $used,
                'remaining' => $remaining,
                'resets_at' => $this->resetsAt()->toIso8601String(),
                'allowed' => $this->canStartFindAyah($user),
                'reason' => ($remaining === 0 && $limit !== null) ? UserAiReciteUsageService::REASON_DAILY : null,
            ];
        }

        if ($feature !== self::AI_ASSESSMENT) {
            return [
                'limit' => null,
                'used' => 0,
                'remaining' => null,
                'resets_at' => $this->resetsAt()->toIso8601String(),
                'allowed' => $this->canAccessFeature($user, $feature),
                'reason' => null,
            ];
        }

        $sandboxUsage = $this->sandboxAiUsage($user);
        if ($sandboxUsage !== null) {
            return $sandboxUsage;
        }

        $snapshot = $this->usage->inspect($user);
        $limit = $snapshot['daily_limit'];
        // "Tries left" counts completed scored checks. A hold taken while the
        // microphone opens is not a used try, so Premium still reads 20 of 20
        // until a check is actually saved.
        $completed = $this->usage->dailyAllowanceAssessmentCount($user);
        $shownUsed = $limit === null ? (int) $snapshot['daily_used'] : min($completed, $limit);
        $shownRemaining = $limit === null ? null : max(0, $limit - $completed);

        return [
            'limit' => $limit,
            'used' => $shownUsed,
            'remaining' => $shownRemaining,
            'resets_at' => $this->resetsAt()->toIso8601String(),
            'allowed' => $snapshot['allowed'] && $this->canStartAiAssessment($user),
            'reason' => $snapshot['reason'],
        ];
    }

    public function checkAndConsumeUsage(User $user, string $feature): bool
    {
        if ($this->entitlements->overridesSubscription($user)) {
            $this->counters->recordProviderUsage($user, $feature);

            return true;
        }

        if ($feature === self::FIND_AYAH) {
            if ($this->userHasProAccess($user)) {
                return true;
            }

            $limit = $this->findAyahDailyLimit($user);
            if ($limit === null) {
                return true;
            }

            return $this->counters->tryConsume($user, self::FIND_AYAH, $limit);
        }

        if ($feature !== self::AI_ASSESSMENT) {
            return $this->canAccessFeature($user, $feature);
        }

        if (! $this->canStartAiAssessment($user)) {
            return false;
        }

        $sandbox = PreviewSandbox::resolveSession(request());
        if ($sandbox !== null) {
            return app(PreviewSandboxService::class)->consumeAiAssessmentQuota($sandbox);
        }

        $snapshot = $this->usage->inspect($user);
        if (! $snapshot['allowed']) {
            return false;
        }

        if (! ($snapshot['within_normal_limits'] ?? false)) {
            return $this->usage->consumeBonusCheck($user);
        }

        $limit = $snapshot['daily_limit'];
        if ($limit === null) {
            return true;
        }

        if ($snapshot['daily_used'] >= $limit) {
            return $this->usage->consumeBonusCheck($user);
        }

        return $this->counters->tryConsume($user, $feature, $limit);
    }

    public function consumeFindAyah(User $user): bool
    {
        return $this->checkAndConsumeUsage($user, self::FIND_AYAH);
    }

    public function consumeAiAssessment(User $user): bool
    {
        return $this->checkAndConsumeUsage($user, self::AI_ASSESSMENT);
    }

    public function resetsAt(): Carbon
    {
        return Carbon::now('UTC')->addDay()->startOfDay();
    }

    /**
     * @return array<string, mixed>
     */
    public function quotaPayload(User $user): array
    {
        $usage = $this->getRemainingUsage($user, self::AI_ASSESSMENT);
        $reason = $usage['reason'] ?: UserAiReciteUsageService::REASON_DAILY;

        return [
            'message' => $this->usage->learnerMessageForReason($reason, $user),
            'reason' => $reason,
            'upgrade' => $reason === UserAiReciteUsageService::REASON_DAILY
                && ! $this->userHasProAccess($user)
                && ! $this->entitlements->overridesSubscription($user)
                && ! TeacherBeta::grantsComplimentaryEntitlements($user),
            'upgrade_plans' => app(Catalogue::class)->upgradeTargets(
                'ai_checks_per_day',
                app(AccessResolver::class)->effectivePlan($user),
            ),
            'denial' => 'quota_exhausted',
            'remaining' => $usage['remaining'],
            'limit' => $usage['limit'],
            'resets_at' => $usage['resets_at'],
            'pricing_url' => route('pricing'),
        ];
    }

    /**
     * Hold a daily AI check before Speechmatics starts. Unlimited plans are
     * authorised without a hold. A held id is settled on success or released
     * on failure so an authorised attempt is not interrupted later.
     *
     * @return array{allowed: bool, reservation_id: string|null}
     */
    public function authoriseAiAssessmentStart(User $user): array
    {
        if (PreviewSandbox::resolveSession(request()) !== null) {
            return ['allowed' => true, 'reservation_id' => null];
        }

        $snapshot = $this->usage->inspect($user);
        if (! ($snapshot['allowed'] ?? false)) {
            return ['allowed' => false, 'reservation_id' => null];
        }

        $limit = $snapshot['daily_limit'];
        if ($limit === null) {
            return ['allowed' => true, 'reservation_id' => null];
        }

        if (($snapshot['within_normal_limits'] ?? false) && (int) $snapshot['daily_used'] < (int) $limit) {
            $id = $this->counters->tryReserve($user, self::AI_ASSESSMENT, (int) $limit, true);
            if (is_string($id)) {
                return ['allowed' => true, 'reservation_id' => $id];
            }
        }

        if ($this->usage->consumeBonusCheck($user)) {
            $id = $this->counters->tryReserve($user, self::AI_ASSESSMENT, null, false);
            if (is_string($id)) {
                return ['allowed' => true, 'reservation_id' => $id];
            }
            $this->usage->grantBonusChecks($user, 1);
        }

        return ['allowed' => false, 'reservation_id' => null];
    }

    public function holdsAiAssessment(User $user, string $reservationId): bool
    {
        return $this->counters->holdsReservation($user, $reservationId);
    }

    public function releaseAiAssessment(User $user, string $reservationId): bool
    {
        return $this->counters->releaseReservation($user, $reservationId);
    }

    /**
     * Teacher-assigned recitation uses the teacher or institution allowance.
     * A missing or forged task link does not fall back to the learner's personal meter.
     *
     * @return array{allowed: bool, reservation_id: string|null, reason: string|null, payer_user_id: int|null}
     */
    public function authoriseAssignedAiAssessment(User $student, int $recipientId, int $surah, int $ayahStart, int $ayahEnd): array
    {
        $resolved = $this->assignedTeacher($student, $recipientId, $surah, $ayahStart, $ayahEnd);
        if ($resolved === null) {
            return ['allowed' => false, 'reservation_id' => null, 'reason' => 'assignment_unavailable', 'payer_user_id' => null];
        }

        [$teacher, $recipient] = $resolved;
        $limit = $this->assignedAiDailyLimit($recipient);
        if ($limit === null) {
            return ['allowed' => true, 'reservation_id' => null, 'reason' => null, 'payer_user_id' => (int) $teacher->id];
        }
        if ($limit < 1) {
            return ['allowed' => false, 'reservation_id' => null, 'reason' => 'teacher_allowance', 'payer_user_id' => (int) $teacher->id];
        }

        $id = $this->counters->tryReserve($teacher, self::ASSIGNED_AI_ASSESSMENT, $limit, true);
        if (! is_string($id)) {
            return ['allowed' => false, 'reservation_id' => null, 'reason' => 'teacher_allowance', 'payer_user_id' => (int) $teacher->id];
        }

        return ['allowed' => true, 'reservation_id' => $id, 'reason' => null, 'payer_user_id' => (int) $teacher->id];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function consumeAssignedAiAssessment(User $student, array $payload): bool
    {
        $resolved = $this->assignedTeacher(
            $student,
            (int) ($payload['teacher_assignment_recipient_id'] ?? 0),
            (int) ($payload['surah_number'] ?? 0),
            (int) ($payload['start_ayah'] ?? $payload['ayah_start'] ?? 0),
            (int) ($payload['end_ayah'] ?? $payload['ayah_end'] ?? 0),
        );
        if ($resolved === null) {
            return false;
        }

        [$teacher, $recipient] = $resolved;
        $limit = $this->assignedAiDailyLimit($recipient);
        if ($limit === null) {
            return true;
        }

        return $this->counters->tryConsume($teacher, self::ASSIGNED_AI_ASSESSMENT, $limit);
    }

    public function settleAiAssessment(User $user, string $reservationId): bool
    {
        if ($this->counters->settleReservation($user, $reservationId)) {
            return true;
        }

        $row = FeatureAllowanceReservation::query()
            ->where('public_id', $reservationId)
            ->where('feature', self::ASSIGNED_AI_ASSESSMENT)
            ->first();
        if ($row === null || ! $this->studentCanUseTeacherHold($user, (int) $row->user_id)) {
            return false;
        }

        $teacher = User::query()->find($row->user_id);

        return $teacher instanceof User && $this->counters->settleReservation($teacher, $reservationId);
    }

    public function releaseAssignedAiAssessment(User $student, string $reservationId): bool
    {
        $row = FeatureAllowanceReservation::query()
            ->where('public_id', $reservationId)
            ->where('feature', self::ASSIGNED_AI_ASSESSMENT)
            ->first();
        if ($row === null || ! $this->studentCanUseTeacherHold($student, (int) $row->user_id)) {
            return false;
        }

        $teacher = User::query()->find($row->user_id);

        return $teacher instanceof User && $this->counters->releaseReservation($teacher, $reservationId);
    }

    public function noteSpeechmaticsCost(User $user, string $feature): void
    {
        $this->counters->recordProviderUsage($user, $feature);
    }

    /**
     * @return array{allowed: bool, duplicate: bool, usage: array<string, mixed>}
     */
    public function consumeSubmittedFindAyah(User $user, string $idempotencyKey): array
    {
        $idempotencyKey = substr(preg_replace('/[^a-zA-Z0-9:_-]/', '', $idempotencyKey) ?? '', 0, 80);
        $usage = $this->getRemainingUsage($user, self::FIND_AYAH);
        if ($idempotencyKey === '') {
            return ['allowed' => false, 'duplicate' => false, 'usage' => $usage];
        }

        $period = Carbon::now('UTC')->toDateString();
        $durable = Schema::hasTable('feature_usage_idempotency');
        if ($durable) {
            try {
                FeatureUsageIdempotency::query()->create([
                    'user_id' => $user->id,
                    'feature' => self::FIND_AYAH,
                    'idempotency_key' => $idempotencyKey,
                    'period_on' => $period,
                ]);
            } catch (UniqueConstraintViolationException) {
                return [
                    'allowed' => true,
                    'duplicate' => true,
                    'usage' => $this->getRemainingUsage($user, self::FIND_AYAH),
                ];
            }
        } else {
            $cacheKey = 'find_ayah_submit:'.$user->id.':'.$idempotencyKey;
            if (! Cache::add($cacheKey, 1, $this->resetsAt())) {
                return [
                    'allowed' => true,
                    'duplicate' => true,
                    'usage' => $this->getRemainingUsage($user, self::FIND_AYAH),
                ];
            }
        }

        if (! $this->consumeFindAyah($user)) {
            if ($durable) {
                FeatureUsageIdempotency::query()
                    ->where('user_id', $user->id)
                    ->where('feature', self::FIND_AYAH)
                    ->where('idempotency_key', $idempotencyKey)
                    ->delete();
            } else {
                Cache::forget('find_ayah_submit:'.$user->id.':'.$idempotencyKey);
            }

            return [
                'allowed' => false,
                'duplicate' => false,
                'usage' => $this->getRemainingUsage($user, self::FIND_AYAH),
            ];
        }

        return [
            'allowed' => true,
            'duplicate' => false,
            'usage' => $this->getRemainingUsage($user, self::FIND_AYAH),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function allowanceSnapshot(User $user): array
    {
        $ai = $this->getRemainingUsage($user, self::AI_ASSESSMENT);
        $find = $this->getRemainingUsage($user, self::FIND_AYAH);
        $savedLimit = $this->savedSessionsLimit($user);
        $savedUsed = $this->personalSavedSessionCount($user);

        return [
            'ai_assessment' => $this->presentMeter($ai),
            'find_ayah' => $this->presentMeter($find),
            'saved_sessions' => [
                'limit' => $savedLimit,
                'used' => $savedUsed,
                'remaining' => $savedLimit === null ? null : max(0, $savedLimit - $savedUsed),
                'unlimited' => $savedLimit === null,
                'allowed' => $savedLimit === null || $savedUsed < $savedLimit,
                'resets_at' => null,
            ],
            'word_by_word' => $this->entitlements->can($user, self::WORD_BY_WORD),
            'memorisation_advanced' => $this->entitlements->can($user, 'memorisation.advanced'),
            'resets_at' => $this->resetsAt()->toIso8601String(),
        ];
    }

    /**
     * @param  array{limit: int|null, used: int, remaining: int|null, resets_at: string, allowed: bool, reason: string|null}  $usage
     * @return array<string, mixed>
     */
    private function presentMeter(array $usage): array
    {
        return [
            'limit' => $usage['limit'],
            'used' => $usage['used'],
            'remaining' => $usage['remaining'],
            'unlimited' => $usage['limit'] === null,
            'allowed' => $usage['allowed'],
            'resets_at' => $usage['resets_at'],
            'reason' => $usage['reason'],
        ];
    }

    private function personalSavedSessionCount(User $user): int
    {
        $record = MemorisationSyncState::query()->where('user_id', $user->id)->first(['state']);
        if (! is_string($record?->state) || $record->state === '') {
            return 0;
        }

        $state = json_decode($record->state, true);

        return MemorisationEngineState::countSavedSessions(is_array($state) ? $state : null);
    }

    private function userHasPremiumAccess(User $user): bool
    {
        if (TeacherBeta::grantsComplimentaryEntitlements($user)) {
            return true;
        }

        $request = request();
        if ($request instanceof Request) {
            return PreviewSandboxEntitlement::hasPremiumAccess($request, $user);
        }

        return $this->entitlements->hasPremiumAccess($user);
    }

    private function userHasProAccess(User $user): bool
    {
        if (TeacherBeta::grantsComplimentaryEntitlements($user)) {
            return true;
        }

        $request = request();
        if ($request instanceof Request) {
            return PreviewSandboxEntitlement::hasProAccess($request, $user);
        }

        return $this->entitlements->hasProAccess($user);
    }

    /**
     * @return array{limit: int|null, used: int, remaining: int|null, resets_at: string, allowed: bool, reason: string|null}|null
     */
    private function sandboxAiUsage(User $user): ?array
    {
        $session = PreviewSandbox::resolveSession(request());
        if ($session === null) {
            return null;
        }

        $service = app(PreviewSandboxService::class);
        $limit = $service->aiAssessmentQuota();
        if ($limit === 0) {
            return null;
        }

        $used = $session->quotaCount('ai_assessments');
        $remaining = max(0, $limit - $used);

        return [
            'limit' => $limit,
            'used' => $used,
            'remaining' => $remaining,
            'resets_at' => $this->resetsAt()->toIso8601String(),
            'allowed' => $remaining > 0 && $this->canStartAiAssessment($user),
            'reason' => $remaining === 0 ? UserAiReciteUsageService::REASON_DAILY : null,
        ];
    }

    private function findAyahDailyLimit(User $user): ?int
    {
        if ($this->entitlements->overridesSubscription($user) || $this->userHasProAccess($user)) {
            return null;
        }

        $tier = $this->userHasPremiumAccess($user) ? 'premium' : 'free';
        $value = $this->plans->numericAllowance($tier, 'find_ayah_per_day');

        if ($value === null) {
            return null;
        }

        return $value > 0 ? $value : 0;
    }

    private function findAyahUsedToday(User $user): int
    {
        return $this->counters->consumedToday($user, self::FIND_AYAH);
    }

    /**
     * @return array{0: User, 1: TeacherAssignmentRecipient}|null
     */
    private function assignedTeacher(User $student, int $recipientId, int $surah, int $ayahStart, int $ayahEnd): ?array
    {
        $recipient = app(TeacherAssignmentService::class)->linkedRecipientForActivity(
            $student,
            $recipientId,
            AssignmentKind::AiRecite,
            $surah,
            $ayahStart,
            $ayahEnd,
        );
        $teacher = $recipient?->assignment?->teacher;
        if ($recipient === null || ! $teacher instanceof User) {
            return null;
        }

        return [$teacher, $recipient];
    }

    private function assignedAiDailyLimit(TeacherAssignmentRecipient $recipient): ?int
    {
        $assignment = $recipient->assignment;
        $audience = $assignment !== null && $assignment->organisation_id ? 'institution' : 'teacher';
        $override = config('plans.audiences.'.$audience.'.plan');
        if (is_string($override) && $override !== '' && is_array(config('plans.plans.'.$override))) {
            $value = $this->plans->resolvedFeatures($override)['ai_checks_per_day'] ?? null;

            return $value === null ? null : max(0, (int) $value);
        }

        return max(0, (int) config('mutqin.assigned_ai.checks_per_day', 20));
    }

    private function studentCanUseTeacherHold(User $student, int $teacherId): bool
    {
        if ($teacherId < 1) {
            return false;
        }

        return TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacherId))
            ->exists();
    }
}
