<?php

namespace App\Support;

use App\Enums\PlatformContext;
use App\Models\User;
use App\Support\Registration\EcosystemRegistration;

/**
 * Single post-auth destination for login / guest redirects.
 * Preferred platform wins when the user still holds that role.
 * Otherwise verified teachers land on classroom setup while that flow is still
 * open, then on the teacher dashboard. Verified parents land on the parent
 * workspace, and everyone else on memorisation.
 * Unverified accounts go to the email verification notice when verification is enabled.
 * Get Pro from /pricing stores a plan and resumes Stripe checkout after auth.
 * New student and parent accounts are steered once into Connect; skipping remains allowed.
 * Existing teachers with no classroom-setup record keep the dashboard.
 * On beta.mutqin.ai, teachers land on the dashboard (no classroom-setup gate).
 */
final class AuthRedirect
{
    public static function routeName(?User $user, bool $justRegistered = false): string
    {
        // Email/password accounts must verify before practice when enabled;
        // Google users with a trusted provider-verified email already have email_verified_at set.
        if ($user !== null && ! $user->hasVerifiedEmail()) {
            return 'verification.notice';
        }

        if ($user !== null && $justRegistered) {
            $connect = EcosystemRegistration::justRegisteredRouteName($user);
            if ($connect !== null) {
                return $connect;
            }
        }

        if ($user !== null && TeacherBeta::enforced()) {
            if (TeacherFeatures::enabled() && $user->isTeacher()) {
                return TeacherOnboarding::homeRouteName($user);
            }

            if (TeacherBeta::isBetaAdministrator($user)) {
                return 'admin.dashboard';
            }
        }

        if ($user !== null) {
            $preferred = $user->preferred_platform;
            if ($preferred instanceof PlatformContext
                && PlatformContextResolver::userCanUsePlatform($user, $preferred)) {
                return match ($preferred) {
                    PlatformContext::Teacher => TeacherOnboarding::homeRouteName($user),
                    PlatformContext::Parent => 'parent.dashboard',
                    PlatformContext::Learner => 'memorisation',
                };
            }
        }

        if ($user !== null && TeacherFeatures::enabled() && $user->isTeacher()) {
            return TeacherOnboarding::homeRouteName($user);
        }

        if ($user !== null && ParentFeatures::enabled() && $user->isParent()) {
            return 'parent.dashboard';
        }

        return 'memorisation';
    }

    public static function to(?User $user, bool $justRegistered = false): string
    {
        return self::url($user, $justRegistered, absolute: true);
    }

    /**
     * Path form used by laravel/ui redirectTo() / $redirectTo.
     */
    public static function path(?User $user, bool $justRegistered = false): string
    {
        return self::url($user, $justRegistered, absolute: false);
    }

    private static function url(?User $user, bool $justRegistered, bool $absolute): string
    {
        if ($user !== null && $user->hasVerifiedEmail() && ! TeacherBeta::enforced()) {
            $plan = BillingIntent::peek();
            if ($plan !== null) {
                return route('pricing', [
                    'plan' => $plan,
                    'checkout' => 1,
                ], $absolute);
            }
        }

        return route(self::routeName($user, $justRegistered), absolute: $absolute);
    }
}
