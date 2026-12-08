<?php

namespace App\Services\TeacherBeta;

use App\Enums\AccountRole;
use App\Models\Feedback;
use App\Models\TeacherBetaGroup;
use App\Models\TeacherBetaInvitation;
use App\Models\TeacherBetaSetting;
use App\Models\User;
use App\Services\Auth\TeacherBetaInvitationService;
use App\Services\UserAiReciteUsageService;
use App\Support\TeacherBeta;
use App\Support\TeacherOnboarding;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class TeacherBetaAdminService
{
    public function __construct(
        private readonly TeacherBetaInvitationService $invitations,
        private readonly UserAiReciteUsageService $aiUsage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $invitations = TeacherBetaInvitation::query()
            ->with(['user', 'invitedBy', 'group'])
            ->orderByDesc('updated_at')
            ->get();

        $rows = $invitations->map(fn (TeacherBetaInvitation $row) => $this->presentInvitation($row))->values();
        $window = TeacherBeta::programWindow();
        $ends = is_string($window['ends_at'] ?? null) ? Carbon::parse($window['ends_at']) : null;

        return [
            'window' => $window,
            'limits' => [
                'max_teachers' => TeacherBeta::maxTeachers(),
                'effective_cap' => TeacherBeta::effectiveInviteCap(),
                'reserved_slots' => TeacherBeta::reservedTeacherSlots(),
                'remaining_slots' => max(0, TeacherBeta::effectiveInviteCap() - TeacherBeta::reservedTeacherSlots()),
                'ai_recite_daily_limit' => TeacherBeta::aiReciteDailyLimit(),
                'billing_disabled' => TeacherBeta::billingDisabled(),
                'real_student_imports' => TeacherBeta::realStudentImportsEnabled(),
                'invite_ttl_hours' => TeacherBeta::inviteLinkTtlHours(),
            ],
            'metrics' => [
                'invited' => $rows->count(),
                'accepted' => $rows->whereNotNull('accepted_at')->count(),
                'onboarding_completed' => $rows->where('onboarding_status', 'completed')->count(),
                'active_teachers' => $rows->where('status', 'active')->count(),
                'students' => (int) $rows->sum('student_count'),
                'ai_used_today' => (int) $rows->sum(fn (array $row) => (int) ($row['ai_recite_usage']['daily_used'] ?? 0)),
                'feedback' => Feedback::query()->count(),
                'days_remaining' => $ends === null ? null : max(0, now()->startOfDay()->diffInDays($ends->copy()->startOfDay(), false)),
            ],
            'groups' => TeacherBetaGroup::query()->orderBy('sort_order')->get()->map(fn (TeacherBetaGroup $group) => [
                'id' => (int) $group->id,
                'name' => $group->name,
                'participant_limit' => (int) $group->participant_limit,
                'starts_at' => $group->starts_at?->toIso8601String(),
                'ends_at' => $group->ends_at?->toIso8601String(),
                'current' => TeacherBeta::currentGroup()?->id === $group->id,
            ])->values(),
            'invitations' => $rows,
            'counts' => [
                'pending' => $rows->where('status', 'invited')->count(),
                'active' => $rows->where('status', 'active')->count(),
                'suspended' => $rows->where('status', 'suspended')->count(),
                'revoked' => $rows->where('status', 'revoked')->count(),
            ],
        ];
    }

    /**
     * @param  list<string>  $emails
     * @return list<array<string, mixed>>
     */
    public function storeMany(array $emails, ?string $name, ?User $actor): array
    {
        $results = [];
        foreach ($emails as $email) {
            $email = trim($email);
            if ($email === '') {
                continue;
            }
            try {
                $created = $this->store($email, $name, $actor);
                $results[] = [
                    'email' => $email,
                    'ok' => true,
                    'invite_url' => $created['invite_url'],
                ];
            } catch (ValidationException $exception) {
                $results[] = [
                    'email' => $email,
                    'ok' => false,
                    'message' => collect($exception->errors())->flatten()->first(),
                ];
            }
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateSettings(array $input): array
    {
        $settings = TeacherBetaSetting::query()->first() ?? new TeacherBetaSetting;
        $settings->fill([
            'active' => (bool) ($input['active'] ?? true),
            'max_teachers' => $input['max_teachers'] ?? null,
            'starts_at' => $input['starts_at'] ?? null,
            'ends_at' => $input['ends_at'] ?? null,
            'invite_ttl_hours' => $input['invite_ttl_hours'] ?? null,
            'ai_daily_limit' => $input['ai_daily_limit'] ?? null,
            'real_student_imports' => (bool) ($input['real_student_imports'] ?? false),
        ])->save();

        return TeacherBeta::programWindow();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateGroup(int $groupId, array $input): array
    {
        $group = TeacherBetaGroup::query()->find($groupId);
        if (! $group instanceof TeacherBetaGroup) {
            throw ValidationException::withMessages([
                'group' => 'That beta group does not exist.',
            ]);
        }

        $group->fill([
            'name' => $input['name'] ?? $group->name,
            'participant_limit' => $input['participant_limit'] ?? $group->participant_limit,
            'starts_at' => $input['starts_at'] ?? $group->starts_at,
            'ends_at' => $input['ends_at'] ?? $group->ends_at,
        ])->save();

        return [
            'id' => (int) $group->id,
            'name' => $group->name,
            'participant_limit' => (int) $group->participant_limit,
            'starts_at' => $group->starts_at?->toIso8601String(),
            'ends_at' => $group->ends_at?->toIso8601String(),
        ];
    }

    public function resend(string $email): array
    {
        $result = $this->invitations->resend($email);

        return [
            'invite_url' => $result['invite_url'],
            'invitation' => $this->presentInvitation($result['invitation']),
        ];
    }

    public function assignGroup(string $email, int $groupId): array
    {
        $invitation = $this->invitationFor($email);
        $group = TeacherBetaGroup::query()->find($groupId);
        if (! $group instanceof TeacherBetaGroup) {
            throw ValidationException::withMessages([
                'group_id' => 'Choose a beta group.',
            ]);
        }

        $invitation->forceFill(['group_id' => $group->id])->save();

        return $this->presentInvitation($invitation->fresh());
    }

    public function setAiLimit(string $email, ?int $limit): array
    {
        $invitation = $this->invitationFor($email);
        $invitation->forceFill(['ai_daily_limit' => $limit])->save();

        return $this->presentInvitation($invitation->fresh());
    }

  /**
     * @return array{user: User, invitation: array<string, mixed>, password: string|null, invite_url: string|null}
     */
    public function store(string $email, ?string $name, ?User $actor): array
    {
        $result = $this->invitations->invite($email, $name, $actor);

        return [
            'user' => $result['user'],
            'password' => $result['password'],
            'invite_url' => $result['invite_url'] ?? null,
            'invitation' => $this->presentInvitation($result['invitation']),
        ];
    }

    public function revoke(string $email): array
    {
        return $this->presentInvitation($this->invitations->revoke($email));
    }

    public function suspend(string $email): array
    {
        return $this->presentInvitation($this->invitations->suspend($email));
    }

    public function reactivate(string $email): array
    {
        return $this->presentInvitation($this->invitations->reactivate($email));
    }

    public function extend(string $email, ?string $until): array
    {
        if ($until === null || trim($until) === '') {
            throw ValidationException::withMessages([
                'access_expires_at' => 'Choose an access end date.',
            ]);
        }

        $ends = Carbon::parse($until)->endOfDay();

        return $this->presentInvitation($this->invitations->extendAccess($email, $ends));
    }

    /**
     * @return array<string, mixed>
     */
    private function presentInvitation(TeacherBetaInvitation $invitation): array
    {
        $user = $invitation->user;
        $onboarding = $user instanceof User ? TeacherOnboarding::normalize($user) : null;
        $usage = $user instanceof User ? $this->aiUsage->inspect($user) : null;

        $students = 0;
        if ($user instanceof User && $user->organisation_id !== null) {
            $students = User::query()
                ->where('organisation_id', $user->organisation_id)
                ->where('account_role', AccountRole::Student->value)
                ->count();
        }

        return [
            'id' => (int) $invitation->id,
            'email' => $invitation->email,
            'name' => $invitation->name,
            'status' => $this->statusFor($invitation, $onboarding),
            'group' => $invitation->group ? [
                'id' => (int) $invitation->group->id,
                'name' => $invitation->group->name,
            ] : null,
            'student_count' => $students,
            'last_active_at' => $user?->last_login_at?->toIso8601String(),
            'onboarding_status' => is_array($onboarding) ? ($onboarding['status'] ?? null) : null,
            'ai_daily_limit' => $invitation->ai_daily_limit,
            'accepted_at' => $invitation->accepted_at?->toIso8601String(),
            'revoked_at' => $invitation->revoked_at?->toIso8601String(),
            'suspended_at' => $invitation->suspended_at?->toIso8601String(),
            'access_expires_at' => $invitation->access_expires_at?->toIso8601String(),
            'invite_token_expires_at' => $invitation->invite_token_expires_at?->toIso8601String(),
            'user_id' => $invitation->user_id ? (int) $invitation->user_id : null,
            'invited_by' => $invitation->invitedBy?->only(['id', 'name', 'email']),
            'onboarding' => $onboarding,
            'ai_recite_usage' => $usage === null ? null : [
                'daily_used' => $usage['daily_used'],
                'daily_limit' => $usage['daily_limit'],
                'daily_remaining' => $usage['daily_remaining'],
            ],
            'updated_at' => $invitation->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $onboarding
     */
    private function statusFor(TeacherBetaInvitation $invitation, ?array $onboarding = null): string
    {
        if ($invitation->isRevoked()) {
            return 'revoked';
        }

        if ($invitation->isSuspended()) {
            return 'suspended';
        }

        if (! TeacherBeta::invitationGrantsAccess($invitation) && $invitation->accepted_at !== null) {
            return 'beta_ended';
        }

        if ($invitation->accepted_at === null) {
            return 'invited';
        }

        $status = is_array($onboarding) ? ($onboarding['status'] ?? null) : null;
        if ($status === 'in_progress') {
            return 'onboarding';
        }

        if ($status === 'pending') {
            return 'registered';
        }

        return 'active';
    }

    private function invitationFor(string $email): TeacherBetaInvitation
    {
        $invitation = TeacherBetaInvitation::query()->where('email', strtolower(trim($email)))->first();
        if (! $invitation instanceof TeacherBetaInvitation || $invitation->isRevoked()) {
            throw ValidationException::withMessages([
                'email' => 'No active invitation exists for that email.',
            ]);
        }

        return $invitation;
    }
}