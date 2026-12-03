<?php

namespace App\Services\TeacherBeta;

use App\Models\TeacherBetaInvitation;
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
            ->with(['user', 'invitedBy'])
            ->orderByDesc('updated_at')
            ->get();

        $rows = $invitations->map(fn (TeacherBetaInvitation $row) => $this->presentInvitation($row))->values();

        return [
            'window' => TeacherBeta::programWindow(),
            'limits' => [
                'max_teachers' => TeacherBeta::maxTeachers(),
                'reserved_slots' => TeacherBeta::reservedTeacherSlots(),
                'remaining_slots' => max(0, TeacherBeta::maxTeachers() - TeacherBeta::reservedTeacherSlots()),
                'ai_recite_daily_limit' => TeacherBeta::aiReciteDailyLimit(),
                'billing_disabled' => TeacherBeta::billingDisabled(),
            ],
            'invitations' => $rows,
            'counts' => [
                'pending' => $rows->where('status', 'pending')->count(),
                'active' => $rows->where('status', 'active')->count(),
                'suspended' => $rows->where('status', 'suspended')->count(),
                'revoked' => $rows->where('status', 'revoked')->count(),
            ],
        ];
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

        return [
            'id' => (int) $invitation->id,
            'email' => $invitation->email,
            'name' => $invitation->name,
            'status' => $this->statusFor($invitation),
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

    private function statusFor(TeacherBetaInvitation $invitation): string
    {
        if ($invitation->isRevoked()) {
            return 'revoked';
        }

        if ($invitation->isSuspended()) {
            return 'suspended';
        }

        if ($invitation->access_expires_at !== null && now()->greaterThan($invitation->access_expires_at)) {
            return 'expired';
        }

        if (! TeacherBeta::isWithinProgramWindow()) {
            return 'expired';
        }

        if ($invitation->accepted_at === null) {
            return 'pending';
        }

        return 'active';
    }
}