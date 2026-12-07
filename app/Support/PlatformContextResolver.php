<?php

namespace App\Support;

use App\Enums\PlatformContext;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Session-backed active platform for users with multiple roles.
 */
final class PlatformContextResolver
{
    public const SESSION_KEY = 'mutqin_active_platform';

    public static function current(Request $request): PlatformContext
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return PlatformContext::Learner;
        }

        $stored = $request->session()->get(self::SESSION_KEY);
        if (is_string($stored)) {
            $context = PlatformContext::tryFrom($stored);
            if ($context !== null && self::userCanUsePlatform($user, $context)) {
                return $context;
            }
        }

        if (TeacherFeatures::enabled() && $user->isTeacher()) {
            return PlatformContext::Teacher;
        }

        if (ParentFeatures::enabled() && $user->isParent()) {
            return PlatformContext::Parent;
        }

        return PlatformContext::Learner;
    }

    public static function set(Request $request, PlatformContext $context): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && self::userCanUsePlatform($user, $context), 403);

        self::remember($request, $context);

        if ($user->preferred_platform !== $context) {
            $user->forceFill(['preferred_platform' => $context->value])->save();
        }
    }

    /**
     * Record the workspace the user actually opened.
     * Direct URLs and refreshes update the session only. Preferred platform
     * stays on the explicit switch so a practice visit does not change login.
     */
    public static function remember(Request $request, PlatformContext $context): void
    {
        $user = $request->user();
        if (! $user instanceof User || ! self::userCanUsePlatform($user, $context)) {
            return;
        }

        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $context->value);
        }
    }

    /**
     * Workspace declared by the current HTML route, if this request is one.
     */
    public static function declaredByRequest(Request $request): ?PlatformContext
    {
        if ($request->routeIs(
            'parent.dashboard',
            'parent.settings',
            'parent.profile',
            'parent.children',
            'parent.invitation.show',
            'parent.link-code',
            'guardian.children.messages',
        ) || $request->is('parent', 'parent/*', 'guardian', 'guardian/*')) {
            return PlatformContext::Parent;
        }

        if ($request->routeIs('teacher.dashboard', 'teacher.onboarding', 'teacher.tutorial.revise-surah')
            || $request->is('teacher', 'teacher/*')) {
            return PlatformContext::Teacher;
        }

        if ($request->routeIs('dashboard', 'progress.dashboard', 'memorisation')) {
            return PlatformContext::Learner;
        }

        return null;
    }


    /**
     * @return list<PlatformContext>
     */
    public static function availableFor(User $user): array
    {
        if (TeacherBeta::enforced()) {
            return TeacherFeatures::enabled() && $user->isTeacher()
                ? [PlatformContext::Teacher]
                : [];
        }

        $platforms = [PlatformContext::Learner];

        if (TeacherFeatures::enabled() && $user->isTeacher()) {
            $platforms[] = PlatformContext::Teacher;
        }

        if (ParentFeatures::enabled() && $user->isParent()) {
            $platforms[] = PlatformContext::Parent;
        }

        return $platforms;
    }

    public static function userCanUsePlatform(User $user, PlatformContext $context): bool
    {
        if (TeacherBeta::enforced()) {
            return $context === PlatformContext::Teacher
                && TeacherFeatures::enabled()
                && $user->isTeacher();
        }

        return match ($context) {
            PlatformContext::Learner => true,
            PlatformContext::Teacher => TeacherFeatures::enabled() && $user->isTeacher(),
            PlatformContext::Parent => ParentFeatures::enabled() && $user->isParent(),
        };
    }

    /**
     * @return array<string, string|null>
     */
    public static function routeUrls(User $user): array
    {
        if (TeacherBeta::enforced()) {
            return [
                PlatformContext::Learner->value => null,
                PlatformContext::Teacher->value => TeacherFeatures::enabled() && $user->isTeacher()
                    ? route('teacher.dashboard')
                    : null,
                PlatformContext::Parent->value => null,
            ];
        }

        return [
            PlatformContext::Learner->value => route('memorisation'),
            PlatformContext::Teacher->value => TeacherFeatures::enabled() && $user->isTeacher()
                ? route(TeacherOnboarding::homeRouteName($user))
                : null,
            PlatformContext::Parent->value => ParentFeatures::enabled() && $user->isParent()
                ? route('parent.dashboard')
                : null,
        ];
    }
}
