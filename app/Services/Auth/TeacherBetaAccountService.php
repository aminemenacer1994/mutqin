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
use App\Models\User;
use App\Services\Organisations\GroupMembershipService;
use App\Jobs\EnsureBetaDemoClassroomJob;
use App\Support\AdminEmails;
use App\Support\Registration\OrganisationName;
use App\Support\BetaTeacherOnboarding;
use App\Support\TeacherBeta;
use App\Support\TeacherOnboarding;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opens a teacher account on the private beta and gives it a classroom.
 */
class TeacherBetaAccountService
{
    public function __construct(
        private readonly UserRoleService $roles,
    ) {}

    public function syncAfterAuthentication(User $user): User
    {
        if (! $this->betaAccountsActive()) {
            return $user;
        }

        // Existing beta sessions may predate owner provisioning at sign-in.
        // Restore only the verified, configured primary operator; never infer
        // ownership from request input or bypass the beta administrator list.
        if (TeacherBeta::enforced()
            && ! $user->hasPersistedAdminRole()
            && $user->email_verified_at !== null
            && AdminEmails::normalize($user->email) === SuperAdminProvisioner::EMAIL
            && TeacherBeta::emailIsAuthorisedAdministrator($user->email)
        ) {
            app(SuperAdminProvisioner::class)->provisionExisting();
            $user->refresh();
        }

        if (TeacherBeta::isBetaAdministrator($user)) {
            return $this->syncBetaAdministrator($user);
        }

        if (! $user->isTeacher()) {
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

    /**
     * Super admins keep their personal account role but get an isolated beta classroom.
     */
    public function syncBetaAdministrator(User $user): User
    {
        if (! $this->betaAccountsActive() || ! TeacherBeta::isBetaAdministrator($user)) {
            return $user;
        }

        $user = $this->provisionBetaAdministratorWorkspace($user);
        EnsureBetaDemoClassroomJob::dispatch((int) $user->id)->afterResponse();

        return $user;
    }

    /**
     * Isolated teacher org + classroom for beta operators (does not change primary account_role).
     */
    public function provisionBetaAdministratorWorkspace(User $user): User
    {
        $this->roles->grant($user, AccountRole::Teacher);
        $user = $user->fresh() ?? $user;

        TeacherOnboarding::offer($user);
        $user = $this->ensurePersonalClassroom($user);
        BetaTeacherOnboarding::primeSpotlightTour($user->fresh() ?? $user);

        return $user->fresh() ?? $user;
    }

    /**
     * Set up a teacher who registered on the beta host.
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

        $user = $this->ensureTeacherRole($user);
        TeacherOnboarding::offer($user->fresh());

        $user = $this->ensurePersonalClassroom($user->fresh() ?? $user);
        // Demo roster seeding runs on the teacher dashboard via EnsureBetaDemoClassroomJob
        // so /register stays within gateway timeouts on beta.
        BetaTeacherOnboarding::primeSpotlightTour($user->fresh() ?? $user);

        return $user->fresh() ?? $user;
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
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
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

            return $user->fresh() ?? $user;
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

    private function betaAccountsActive(): bool
    {
        return TeacherBeta::enforced() || TeacherBeta::provisioningEnabled();
    }
}
