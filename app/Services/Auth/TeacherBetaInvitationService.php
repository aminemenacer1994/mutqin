<?php

namespace App\Services\Auth;

use App\Enums\AccountRole;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\OrganisationType;
use App\Enums\PlatformContext;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\TeacherBetaInvitation;
use App\Models\User;
use App\Services\Organisations\GroupMembershipService;
use App\Mail\TeacherBetaInvitationMail;
use App\Services\Analytics\ProductEventRecorder;
use App\Support\AdminEmails;
use App\Support\Analytics\ProductEventName;
use App\Support\Registration\OrganisationName;
use App\Support\TeacherBeta;
use App\Support\TeacherOnboarding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Issues one unique password per invited teacher. The plaintext is returned to
 * the operator once and is stored only as the account password hash.
 */
class TeacherBetaInvitationService
{
    public function __construct(
        private readonly UserRoleService $roles,
    ) {}

    /**
     * @return array{user: User, password: string, invitation: TeacherBetaInvitation, rotated: bool, invite_url: string|null, invite_token: string|null}
     */
    public function invite(string $email, ?string $name = null, ?User $invitedBy = null): array
    {
        if (! TeacherBeta::provisioningEnabled()) {
            throw new RuntimeException('Teacher invitations are only available on the beta.mutqin.ai environment.');
        }

        $email = AdminEmails::normalize($email);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'email' => 'Enter a valid email address.',
            ]);
        }

        $displayName = trim((string) $name);
        if ($displayName === '') {
            $displayName = Str::before($email, '@');
        }

        $password = Str::password(24);

        $existingSlot = TeacherBetaInvitation::query()
            ->where('email', $email)
            ->whereNull('revoked_at')
            ->exists();

        if (! $existingSlot && ! TeacherBeta::canInviteAdditionalTeachers()) {
            throw ValidationException::withMessages([
                'email' => 'This beta is limited to '.TeacherBeta::effectiveInviteCap().' invited teachers in the current group.',
            ]);
        }

        $result = DB::transaction(function () use ($email, $displayName, $password, $invitedBy) {
            $existing = User::withTrashed()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->lockForUpdate()
                ->first();

            if ($existing?->trashed()) {
                throw ValidationException::withMessages([
                    'email' => 'That account is deleted and cannot be invited.',
                ]);
            }

            $invitation = TeacherBetaInvitation::query()
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            $rotated = $invitation !== null && $invitation->revoked_at === null;

            if ($existing instanceof User) {
                $user = $existing;
                $user->forceFill([
                    'name' => $displayName,
                    'password' => $password,
                    'password_set_at' => now(),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();
            } else {
                $user = new User;
                $user->forceFill([
                    'name' => $displayName,
                    'email' => $email,
                    'password' => $password,
                    'password_set_at' => now(),
                    'email_verified_at' => now(),
                    'theme' => 'light',
                ])->save();
            }

            $user = $this->ensureTeacherRole($user);
            TeacherOnboarding::offer($user);

            $group = TeacherBeta::currentGroup();
            $registerUrl = route('register');

            $invitation ??= new TeacherBetaInvitation;
            $invitation->forceFill([
                'email' => $email,
                'name' => $displayName,
                'user_id' => $user->id,
                'invited_by_user_id' => $invitedBy?->id,
                'group_id' => $invitation->group_id ?? $group?->id,
                'revoked_at' => null,
                'suspended_at' => null,
                'accepted_at' => null,
                'invite_token_hash' => null,
                'invite_token_expires_at' => null,
            ])->save();

            return [
                'user' => $user->fresh(),
                'password' => $password,
                'invitation' => $invitation->fresh(),
                'rotated' => $rotated,
                'invite_url' => $registerUrl,
                'invite_token' => null,
            ];
        });

        $this->sendInvitationMail($displayName, $email, (string) $result['invite_url']);
        app(ProductEventRecorder::class)->recordQuietly(
            ProductEventName::TEACHER_BETA_INVITATION_SENT,
            $result['user'],
            null,
            'teacher-beta:invite:'.$result['invitation']->id.':'.$result['invitation']->updated_at?->timestamp,
            ['feature_id' => 'beta-invite'],
        );

        return $result;
    }

    /**
     * @return array{invitation: TeacherBetaInvitation, invite_url: string, invite_token: null}
     */
    public function resend(string $email): array
    {
        if (! TeacherBeta::provisioningEnabled()) {
            throw new RuntimeException('Teacher invitations are only available on the beta.mutqin.ai environment.');
        }

        $email = AdminEmails::normalize($email);
        $invitation = TeacherBetaInvitation::query()->where('email', $email)->first();

        if (! $invitation instanceof TeacherBetaInvitation || $invitation->isRevoked() || $invitation->accepted_at !== null) {
            throw ValidationException::withMessages([
                'email' => 'Only a pending invitation can be resent.',
            ]);
        }

        $registerUrl = route('register');
        $invitation->forceFill([
            'invite_token_hash' => null,
            'invite_token_expires_at' => null,
        ])->save();

        $this->sendInvitationMail((string) ($invitation->name ?? ''), $email, $registerUrl);

        return [
            'invitation' => $invitation->fresh(),
            'invite_url' => $registerUrl,
            'invite_token' => null,
        ];
    }

    public function revoke(string $email): TeacherBetaInvitation
    {
        if (! TeacherBeta::provisioningEnabled()) {
            throw new RuntimeException('Teacher invitations are only available on the beta.mutqin.ai environment.');
        }

        $email = AdminEmails::normalize($email);
        $invitation = TeacherBetaInvitation::query()->where('email', $email)->first();

        if (! $invitation instanceof TeacherBetaInvitation || $invitation->revoked_at !== null) {
            throw ValidationException::withMessages([
                'email' => 'No active invitation exists for that email.',
            ]);
        }

        $invitation->forceFill(['revoked_at' => now()])->save();

        $invitation->forceFill([
            'invite_token_hash' => null,
            'invite_token_expires_at' => null,
        ])->save();

        return $invitation->refresh();
    }

    public function suspend(string $email): TeacherBetaInvitation
    {
        return $this->transitionFlag($email, 'suspended_at', now());
    }

    public function reactivate(string $email): TeacherBetaInvitation
    {
        return $this->transitionFlag($email, 'suspended_at', null);
    }

    public function extendAccess(string $email, \Illuminate\Support\Carbon $until): TeacherBetaInvitation
    {
        if (! TeacherBeta::provisioningEnabled()) {
            throw new RuntimeException('Teacher invitations are only available on the beta.mutqin.ai environment.');
        }

        $email = AdminEmails::normalize($email);
        $invitation = TeacherBetaInvitation::query()->where('email', $email)->first();

        if (! $invitation instanceof TeacherBetaInvitation || $invitation->isRevoked()) {
            throw ValidationException::withMessages([
                'email' => 'No active invitation exists for that email.',
            ]);
        }

        $invitation->forceFill(['access_expires_at' => $until])->save();

        return $invitation->refresh();
    }

    /**
     * @return array{invitation: TeacherBetaInvitation, email: string, name: string}
     */
    public function resolveInviteToken(string $token): array
    {
        $token = trim($token);
        if ($token === '') {
            throw ValidationException::withMessages([
                'token' => 'This invitation link is invalid.',
            ]);
        }

        $invitation = TeacherBetaInvitation::query()
            ->where('invite_token_hash', hash('sha256', $token))
            ->first();

        if (! $invitation instanceof TeacherBetaInvitation
            || $invitation->invite_token_expires_at === null
            || now()->greaterThan($invitation->invite_token_expires_at)
            || ! TeacherBeta::invitationGrantsAccess($invitation)) {
            throw ValidationException::withMessages([
                'token' => 'This invitation link has expired or is no longer valid.',
            ]);
        }

        return [
            'invitation' => $invitation,
            'email' => (string) $invitation->email,
            'name' => (string) ($invitation->name ?? ''),
        ];
    }

    public function claimInviteToken(string $token, string $password, ?string $name = null): User
    {
        $resolved = $this->resolveInviteToken($token);
        /** @var TeacherBetaInvitation $invitation */
        $invitation = $resolved['invitation'];

        $user = User::query()->findOrFail($invitation->user_id);
        $attributes = [
            'password' => $password,
            'password_set_at' => now(),
            'email_verified_at' => $user->email_verified_at ?? now(),
        ];
        $name = trim((string) $name);
        if ($name !== '') {
            $attributes['name'] = $name;
        }
        $user->forceFill($attributes)->save();

        $invitation->forceFill([
            'invite_token_hash' => null,
            'invite_token_expires_at' => null,
        ])->save();

        return User::query()->findOrFail($invitation->user_id);
    }

    private function transitionFlag(string $email, string $field, mixed $value): TeacherBetaInvitation
    {
        if (! TeacherBeta::provisioningEnabled()) {
            throw new RuntimeException('Teacher invitations are only available on the beta.mutqin.ai environment.');
        }

        $email = AdminEmails::normalize($email);
        $invitation = TeacherBetaInvitation::query()->where('email', $email)->first();

        if (! $invitation instanceof TeacherBetaInvitation || $invitation->isRevoked()) {
            throw ValidationException::withMessages([
                'email' => 'No active invitation exists for that email.',
            ]);
        }

        $invitation->forceFill([$field => $value])->save();

        return $invitation->refresh();
    }

    public function syncAfterAuthentication(User $user): User
    {
        if (! TeacherBeta::enforced() || ! TeacherBeta::emailHasActiveInvitation((string) $user->email)) {
            return $user;
        }

        $user->unsetRelation('accountRoles');
        if (
            $user->isTeacher()
            && ! $user->isParent()
            && ! $user->isStudent()
            && $user->preferred_platform === PlatformContext::Teacher
        ) {
            return $user;
        }

        return $this->ensureTeacherRole($user);
    }

    public function markAccepted(User $user): void
    {
        if (! TeacherBeta::enforced()) {
            return;
        }

        $updated = TeacherBetaInvitation::query()
            ->where('email', AdminEmails::normalize((string) $user->email))
            ->whereNull('revoked_at')
            ->whereNull('accepted_at')
            ->update([
                'accepted_at' => now(),
                'user_id' => $user->id,
            ]);

        if ($updated > 0) {
            app(ProductEventRecorder::class)->recordQuietly(
                ProductEventName::TEACHER_BETA_INVITATION_ACCEPTED,
                $user,
                null,
                'teacher-beta:accepted:'.$user->id,
                ['feature_id' => 'beta-invite-accepted'],
            );
        }
    }

    /**
     * Reserve beta access for a teacher who registered on beta.mutqin.ai.
     */
    public function provisionSelfRegisteredTeacher(User $user): User
    {
        if (! TeacherBeta::enforced()) {
            return $user;
        }

        $email = AdminEmails::normalize((string) $user->email);
        if ($email === '') {
            throw ValidationException::withMessages([
                'email' => TeacherBeta::deniedMessage(),
            ]);
        }

        $existing = TeacherBetaInvitation::query()
            ->where('email', $email)
            ->first();

        if ($existing instanceof TeacherBetaInvitation && $existing->isRevoked()) {
            throw ValidationException::withMessages([
                'email' => TeacherBeta::deniedMessage(),
            ]);
        }

        if (! $existing instanceof TeacherBetaInvitation && ! TeacherBeta::canInviteAdditionalTeachers()) {
            throw ValidationException::withMessages([
                'email' => 'This beta is limited to '.TeacherBeta::effectiveInviteCap().' teachers.',
            ]);
        }

        return DB::transaction(function () use ($user, $email, $existing) {
            $user = $this->ensureTeacherRole($user);
            TeacherOnboarding::offer($user->fresh());

            if (! $existing instanceof TeacherBetaInvitation) {
                TeacherBetaInvitation::query()->create([
                    'email' => $email,
                    'name' => (string) $user->name,
                    'user_id' => $user->id,
                    'accepted_at' => now(),
                ]);
            } else {
                $existing->forceFill([
                    'user_id' => $user->id,
                    'name' => (string) $user->name,
                    'accepted_at' => $existing->accepted_at ?? now(),
                    'invite_token_hash' => null,
                    'invite_token_expires_at' => null,
                ])->save();
            }

            return $this->ensurePersonalClassroom($user->fresh() ?? $user);
        });
    }

    /**
     * Beta teachers need one class before sample students, imports, or assignments can be saved.
     */
    public function ensurePersonalClassroom(User $user): User
    {
        if (! $user->isTeacher()) {
            return $user;
        }

        return DB::transaction(function () use ($user) {
            $user = $user->fresh() ?? $user;
            if ($user->organisation_id === null) {
                $label = 'Class '.$user->id;
                $organisation = new Organisation;
                $organisation->forceFill([
                    'type' => OrganisationType::Halaqa->value,
                    'name' => OrganisationName::display('My class'),
                    'name_canonical' => OrganisationName::canonical($label),
                ])->save();

                $user->forceFill(['organisation_id' => $organisation->id])->save();

                OrganisationMembership::query()->create([
                    'user_id' => $user->id,
                    'organisation_id' => $organisation->id,
                    'membership_role' => MembershipRole::Teacher->value,
                    'status' => MembershipStatus::Approved->value,
                    'decided_by' => $user->id,
                    'decided_at' => now(),
                    'is_institution_admin' => true,
                ]);
            }

            $user = $user->fresh() ?? $user;
            $hasGroup = LearningGroup::query()
                ->where('organisation_id', $user->organisation_id)
                ->exists();

            if (! $hasGroup) {
                $group = new LearningGroup;
                $group->forceFill([
                    'organisation_id' => $user->organisation_id,
                    'name' => OrganisationName::display('My students'),
                    'name_canonical' => OrganisationName::canonical('My students'),
                ])->save();

                app(GroupMembershipService::class)->joinAsTeacher($user, $group);
            }

            $user = $user->fresh() ?? $user;
            TeacherOnboarding::completeBetaAccess($user);

            return $user;
        });
    }

    public function ensureTeacherRole(User $user): User
    {
        $user->forceFill([
            'account_role' => AccountRole::Teacher->value,
            'preferred_platform' => PlatformContext::Teacher->value,
        ])->save();

        $this->roles->syncPrimaryRoleGrant($user->refresh(), AccountRole::Teacher);
        $this->roles->revoke($user->refresh(), AccountRole::Parent);
        $this->roles->revoke($user->refresh(), AccountRole::Student);

        return $user->fresh();
    }

    private function sendInvitationMail(string $name, string $email, string $inviteUrl): void
    {
        if ($inviteUrl === '' || $email === '') {
            return;
        }

        try {
            Mail::to($email)->send(new TeacherBetaInvitationMail($name, $inviteUrl));
        } catch (\Throwable $error) {
            report($error);
        }
    }
}
