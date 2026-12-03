<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\TeacherBetaInvitationService;
use App\Services\Teacher\TeacherOnboardingMigration;
use App\Support\TeacherBeta;
use App\Support\TeacherFeatures;
use App\Support\TeacherOnboarding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function show(Request $request, TeacherOnboardingMigration $migration): View|RedirectResponse
    {
        TeacherFeatures::abortUnlessEnabled();

        $user = $this->teacher($request);
        if (! TeacherOnboarding::isActive($user)) {
            return redirect()->route('teacher.dashboard');
        }

        if (TeacherBeta::enforced($request)) {
            app(TeacherBetaInvitationService::class)->ensurePersonalClassroom($user);
            $sessionStep = (string) $request->session()->get('teacher_beta_setup_step', 'welcome');

            return view('teacher.beta-onboarding', [
                'betaStep' => match ($sessionStep) {
                    'students' => 'students',
                    'tour' => 'tour',
                    default => 'welcome',
                },
                'greetingName' => TeacherOnboarding::greetingName($user),
            ]);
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

        $user = $this->teacher($request);
        if (! TeacherOnboarding::isActive($user)) {
            return redirect()->route('teacher.dashboard');
        }

        if (TeacherBeta::enforced($request)) {
            return $this->updateBeta($request, $user, $migration);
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

    private function updateBeta(Request $request, User $user, TeacherOnboardingMigration $migration): RedirectResponse
    {
        $action = (string) $request->input('action');

        if ($action === 'beta_back') {
            $current = (string) $request->session()->get('teacher_beta_setup_step', 'welcome');
            if ($current === 'students') {
                $request->session()->put('teacher_beta_setup_step', 'tour');
            } else {
                $request->session()->put('teacher_beta_setup_step', 'welcome');
            }

            return redirect()->route('teacher.onboarding');
        }

        if ($action === 'beta_tour') {
            $request->session()->put('teacher_beta_setup_step', 'tour');

            return redirect()->route('teacher.onboarding');
        }

        if ($action === 'beta_students') {
            $request->session()->put('teacher_beta_setup_step', 'students');

            return redirect()->route('teacher.onboarding');
        }

        if ($action === 'dismiss') {
            TeacherOnboarding::apply($user, ['action' => 'dismiss']);
            $request->session()->forget('teacher_beta_setup_step');

            return redirect()->route('teacher.dashboard');
        }

        if ($action !== 'students') {
            throw ValidationException::withMessages([
                'action' => __('ui.teacher_onboarding_action_invalid'),
            ]);
        }

        app(TeacherBetaInvitationService::class)->ensurePersonalClassroom($user);
        $user = $user->fresh() ?? $user;

        $setup = (string) $request->input('setup', 'sample');
        if (! in_array($setup, ['sample', 'own', 'import'], true)) {
            throw ValidationException::withMessages([
                'setup' => __('ui.teacher_onboarding_action_invalid'),
            ]);
        }

        if ($setup === 'own') {
            $names = preg_split('/\r\n|\r|\n/', (string) $request->input('student_names')) ?: [];
            $names = array_values(array_filter(array_map('trim', $names)));
            if ($names === []) {
                throw ValidationException::withMessages([
                    'student_names' => __('ui.teacher_onboarding_names_empty'),
                ]);
            }
        }

        if ($setup === 'import' && ! $request->hasFile('files')) {
            throw ValidationException::withMessages([
                'files' => __('ui.teacher_onboarding_import_missing'),
            ]);
        }

        if ($setup === 'sample') {
            $migration->importNamedStudents($user, [
                'Amina Rahman',
                'Yusuf Ali',
                'Maryam Hassan',
                'Omar Farooq',
                'Layla Noor',
            ]);
        } elseif ($setup === 'own') {
            $names = preg_split('/\r\n|\r|\n/', (string) $request->input('student_names')) ?: [];
            $names = array_values(array_filter(array_map('trim', $names)));
            $migration->importNamedStudents($user, $names);
        } else {
            TeacherOnboarding::rememberMethod($user, 'import');
            $migration->handle($user->fresh() ?? $user, $request->duplicate(['action' => 'preview']));
        }

        $request->session()->forget('teacher_beta_setup_step');
        $fresh = $user->fresh();
        if ($fresh instanceof User && TeacherOnboarding::isActive($fresh)) {
            TeacherOnboarding::finish($fresh, $setup === 'import' ? 'import' : 'names');
        }

        return redirect()->route('teacher.dashboard');
    }

    private function teacher(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isTeacher(), 403);

        return $user;
    }
}
