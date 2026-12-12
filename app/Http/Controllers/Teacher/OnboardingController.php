<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Teacher\TeacherOnboardingMigration;
use App\Support\TeacherBeta;
use App\Support\TeacherFeatures;
use App\Support\TeacherOnboarding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function show(Request $request, TeacherOnboardingMigration $migration): View|RedirectResponse
    {
        TeacherFeatures::abortUnlessEnabled();

        if (TeacherBeta::enforced($request)) {
            return app(BetaOnboardingController::class)->show($request);
        }

        $user = $this->teacher($request);
        if (! TeacherOnboarding::isActive($user)) {
            return redirect()->route('teacher.dashboard');
        }

        $state = TeacherOnboarding::normalize($user);

        return view('teacher.onboarding', [
            'state' => $state,
            'steps' => TeacherOnboarding::STEPS,
            'greetingName' => TeacherOnboarding::greetingName($user),
            'migration' => $state['step'] === 'migration' ? $migration->present($user, $state) : null,
        ]);
    }

    public function update(Request $request, TeacherOnboardingMigration $migration): RedirectResponse
    {
        TeacherFeatures::abortUnlessEnabled();

        if (TeacherBeta::enforced($request)) {
            return app(BetaOnboardingController::class)->restart($request);
        }

        $user = $this->teacher($request);
        if (! TeacherOnboarding::isActive($user)) {
            return redirect()->route('teacher.dashboard');
        }

        $state = TeacherOnboarding::normalize($user);
        $action = $request->input('action');
        if (
            $state['step'] === 'migration'
            && is_string($action)
            && in_array($action, ['preview', 'confirm', 'switch', 'demo', 'dashboard', 'clear'], true)
        ) {
            return $migration->handle($user, $request);
        }

        TeacherOnboarding::apply($user, $request->all());

        $user = $user->fresh();
        if (! $user instanceof User || ! TeacherOnboarding::isActive($user)) {
            return redirect()->route('teacher.dashboard');
        }

        return redirect()->route('teacher.onboarding');
    }

    private function teacher(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isTeacher(), 403);

        return $user;
    }
}
