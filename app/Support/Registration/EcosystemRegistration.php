<?php

namespace App\Support\Registration;

use App\Enums\AccountRole;
use App\Models\User;
use App\Support\ParentFeatures;
use App\Support\TeacherBeta;
use App\Support\TeacherFeatures;
use App\Support\TeacherOnboarding;

/**
 * Teacher ↔ student ↔ parent signup and the first Connect steps.
 * Individuals keep the single-step register form; ecosystem roles pick a
 * purpose on step 2, then land on role-tailored Connect after verification.
 */
final class EcosystemRegistration
{
    public static function showsRolePickerOnRegister(): bool
    {
        return count(RegistrationProfile::allowedAccountRoles()) > 1
            && ! TeacherBeta::enforced();
    }

    public static function isEcosystemRole(AccountRole $role): bool
    {
        return in_array($role, [
            AccountRole::Student,
            AccountRole::Teacher,
            AccountRole::Parent,
        ], true);
    }

    public static function seedConnectionOnboarding(User $user, AccountRole $role): void
    {
        if (! self::isEcosystemRole($role)) {
            return;
        }

        if (! TeacherFeatures::enabled() && ! ParentFeatures::enabled()) {
            return;
        }

        $state = $user->connectionOnboardingState();
        if ($state['finished'] || $state['role'] !== null) {
            return;
        }

        $user->storeConnectionOnboarding([
            'role' => $role->value,
            'completed' => $state['completed'],
            'skipped' => $state['skipped'],
            'finished' => false,
        ]);
    }

    public static function shouldOfferConnectAfterSignup(User $user): bool
    {
        if (! TeacherFeatures::enabled() && ! ParentFeatures::enabled()) {
            return false;
        }

        if ($user->connectionOnboardingState()['finished']) {
            return false;
        }

        if ($user->isStudent() || $user->isParent()) {
            return true;
        }

        return false;
    }

    /**
     * Post-auth route name when $justRegistered is true; null keeps AuthRedirect defaults.
     */
    public static function justRegisteredRouteName(User $user): ?string
    {
        // Students practise on memorisation first; Connect stays available from the dashboard.
        if ($user->isStudent()) {
            return null;
        }

        if (! self::shouldOfferConnectAfterSignup($user)) {
            return null;
        }

        if (TeacherFeatures::enabled() || ParentFeatures::enabled()) {
            return 'onboarding.connections';
        }

        return null;
    }
}