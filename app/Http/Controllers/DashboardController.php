<?php

namespace App\Http\Controllers;

use App\Services\Achievements\PracticePreferences;
use App\Services\AskMutqin\SessionVoiceInterpreter;
use App\Services\DashboardService;
use App\Support\AdvancedAnalyticsAccess;
use App\Support\ParentFeatures;
use App\Support\SessionVoiceAccess;
use App\Services\Learning\LearnerConnectionGate;
use App\Support\TeacherFeatures;
use App\Support\TeacherBeta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request, DashboardService $dashboard): Response|RedirectResponse
    {
        $user = $request->user();
        $studentPlatform = $user->isStudent();

        if (! $studentPlatform && $request->routeIs('dashboard')) {
            $tab = strtolower((string) $request->query('tab', ''));
            if ($tab === 'progress') {
                return redirect()->route('progress.dashboard', $request->query());
            }
            if (in_array($tab, ['home', 'learning', 'messages', 'settings'], true)) {
                return redirect()->route('progress.dashboard');
            }
        }

        try {
            $data = $dashboard->build($user, 30);
        } catch (\Throwable $e) {
            report($e);
            $data = $dashboard->emptyPayload($user);
        }

        return response()
            ->view('dashboard', [
                'dashboard' => $data,
                'dashboardAuth' => [
                    'check' => true,
                    'id' => (int) $user->id,
                    'email' => $user->email,
                    'name' => $user->name,
                    'first_name' => $data['welcome']['first_name'] ?? null,
                    'locale' => $user->locale ?? 'en',
                    'timezone' => app(PracticePreferences::class)->timezone($user),
                    'csrf_token' => csrf_token(),
                    'memorisation_url' => route('memorisation'),
                    'dashboard_api_url' => url('/api/dashboard'),
                    'login_url' => route('login'),
                    'logout_url' => route('logout'),
                    'pricing_url' => route('pricing'),
                    'subscription_tier' => $user->effectiveSubscriptionTier(),
                    'subscription_status' => $user->subscription_status ?? 'free',
                    'has_premium_access' => $user->hasPremiumAccess(),
                    'has_paid_access' => $user->hasPaidAccess(),
                    'is_admin' => $user->isAdmin(),
                    'can_view_private_beta' => TeacherBeta::canViewAdminAnalytics($user),
                    'private_beta_url' => TeacherBeta::adminAnalyticsUrl($user),
                    'advanced_analytics_enabled' => AdvancedAnalyticsAccess::visible($user),
                    'session_voice_enabled' => SessionVoiceAccess::visible($user),
                    'session_voice_hints' => SessionVoiceAccess::visible($user)
                        ? app(SessionVoiceInterpreter::class)->recognitionVocabulary(
                            str_starts_with((string) app()->getLocale(), 'ar') ? 'ar' : 'en'
                        )
                        : [],
                    'teacher_features_enabled' => TeacherFeatures::enabled(),
                    'student_platform' => $studentPlatform,
                    'learner_teacher_section_enabled' => $studentPlatform && TeacherFeatures::learnerSectionEnabled(),
                    'learner_learning_network_connected' => app(LearnerConnectionGate::class)->connected($user),
                    'account_role' => TeacherFeatures::enabled() ? $user->account_role?->value : null,
                    'teacher_dashboard_url' => TeacherFeatures::enabled() && $user->isTeacher()
                        ? route('teacher.dashboard')
                        : null,
                    'parent_features_enabled' => ParentFeatures::enabled(),
                    'parent_dashboard_url' => ParentFeatures::enabled() && $user->isParent()
                        ? route('parent.dashboard')
                        : null,
                    'platform_switch_url' => route('platform.switch'),
                ],
            ])
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
    }
}
