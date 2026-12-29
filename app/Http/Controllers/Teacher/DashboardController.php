<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Jobs\EnsureBetaDemoClassroomJob;
use App\Services\Auth\TeacherBetaAccountService;
use App\Services\Billing\SubscriptionEntitlement;
use App\Services\UserAiReciteUsageService;
use App\Support\BetaTeacherOnboarding;
use App\Support\ParentFeatures;
use App\Support\TeacherBeta;
use App\Support\TeacherFeatures;
use App\Support\TeacherGettingStarted;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        TeacherFeatures::abortUnlessEnabled();

        $user = $request->user();
        abort_unless($user !== null, 403);

        if (! $user->isTeacher()) {
            if (ParentFeatures::enabled() && $user->isParent()) {
                return redirect()->route('parent.dashboard');
            }

            return redirect()->route($user->hasVerifiedEmail() ? 'memorisation' : 'verification.notice');
        }

        $teacherBeta = TeacherBeta::enforced($request);
        if ($teacherBeta) {
            $user = app(TeacherBetaAccountService::class)->ensurePersonalClassroom($user);
            BetaTeacherOnboarding::primeSpotlightTour($user->fresh() ?? $user);
            $user = $user->fresh() ?? $user;
            EnsureBetaDemoClassroomJob::dispatch($user->id)->afterResponse();
        }
        $aiUsage = $teacherBeta
            ? app(UserAiReciteUsageService::class)->inspect($user)
            : null;

        return view('teacher.dashboard', [
            'auth' => [
                'id' => (int) $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'teacher_features_enabled' => true,
                'teacher_beta' => $teacherBeta,
                'is_super_admin' => $user->isSuperAdmin(),
                'beta_onboarding' => $teacherBeta ? BetaTeacherOnboarding::state($user) : null,
                'getting_started' => TeacherGettingStarted::state($user),
                'onboarding_completed' => (bool) $request->session()->pull('beta_onboarding_completed', false),
                'beta_real_student_imports' => $teacherBeta ? TeacherBeta::realStudentImportsEnabled() : true,
                'ai_recite_usage' => $aiUsage === null ? null : [
                    'daily_used' => $aiUsage['daily_used'],
                    'daily_limit' => $aiUsage['daily_limit'],
                    'daily_remaining' => $aiUsage['daily_remaining'],
                    'resets_at' => app(SubscriptionEntitlement::class)->resetsAt()->toIso8601String(),
                ],
                'csrf_token' => csrf_token(),
                'api_url' => url('/api/teacher'),
                'practice_url' => $teacherBeta ? null : route('dashboard'),
                'memorisation_url' => $teacherBeta ? null : route('memorisation'),
                'profile_url' => route('profile.show'),
                'logout_url' => route('logout'),
            ],
        ]);
    }
}
