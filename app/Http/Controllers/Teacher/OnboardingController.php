<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Analytics\ProductEventRecorder;
use App\Services\Auth\TeacherBetaInvitationService;
use App\Services\Teacher\TeacherOnboardingMigration;
use App\Support\Analytics\ProductEventName;
use App\Support\TeacherBeta;
use App\Support\TeacherFeatures;
use App\Support\TeacherOnboarding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

    public function dismissChecklist(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $user = $this->betaTeacher($request);
        TeacherOnboarding::rememberBetaPreferences($user, ['beta_checklist_dismissed' => '1']);

        return $this->checklistResponse($request, $user);
    }

    public function resetDemo(Request $request, TeacherOnboardingMigration $migration): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $user = $this->betaTeacher($request);
        $migration->removeDemoClassroom($user);
        TeacherOnboarding::rememberBetaPreferences($user->fresh() ?? $user, ['beta_demo_seeded' => '0']);

        return $this->checklistResponse($request, $user->fresh() ?? $user);
    }

    public function updatePreferences(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $user = $this->betaTeacher($request);
        if ($request->boolean('skip')) {
            TeacherOnboarding::rememberBetaPreferences($user, [
                'beta_welcome_choice' => 'setup',
                'beta_setup_step' => 'students',
            ]);

            return $this->checklistResponse($request, $user);
        }

        $validated = $request->validate([
            'teaching_context' => ['nullable', 'string', Rule::in(['independent', 'tutor', 'madrassah', 'academy', 'mosque', 'school'])],
            'classroom_size' => ['nullable', 'string', Rule::in(['1_10', '11_30', '31_50', '50_plus'])],
            'learning_focus' => ['nullable', 'array'],
            'learning_focus.*' => ['string', Rule::in(['hifz', 'nazra', 'tajweed', 'revision'])],
        ]);

        $focus = array_values(array_unique($validated['learning_focus'] ?? []));
        $stored = [];
        if (! $request->boolean('stay')) {
            $stored['beta_welcome_choice'] = 'setup';
            $stored['beta_setup_step'] = 'students';
        }
        if (is_string($validated['teaching_context'] ?? null) && $validated['teaching_context'] !== '') {
            $stored['beta_teaching_context'] = $validated['teaching_context'];
        }
        if (is_string($validated['classroom_size'] ?? null) && $validated['classroom_size'] !== '') {
            $stored['beta_classroom_size'] = $validated['classroom_size'];
        }
        if ($request->exists('learning_focus')) {
            $stored['beta_learning_focus'] = implode(',', $focus);
        }
        TeacherOnboarding::rememberBetaPreferences($user, $stored);

        return $this->checklistResponse($request, $user);
    }

    public function updateSetup(Request $request, TeacherOnboardingMigration $migration): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $user = $this->betaTeacher($request);
        $action = (string) $request->input('action');

        if ($action === 'welcome_setup') {
            TeacherOnboarding::rememberBetaPreferences($user, [
                'beta_welcome_choice' => 'setup',
                'beta_setup_step' => 'preferences',
                'beta_checklist_dismissed' => '0',
            ]);
        } elseif ($action === 'welcome_explore') {
            TeacherOnboarding::rememberBetaPreferences($user, [
                'beta_welcome_choice' => 'explore',
                'beta_setup_completed' => '1',
                'beta_setup_step' => 'done',
            ]);
            $this->finishIfActive($user->fresh() ?? $user, 'later');
        } elseif ($action === 'skip_students') {
            TeacherOnboarding::rememberBetaPreferences($user, [
                'beta_welcome_choice' => 'setup',
                'beta_setup_step' => 'explore',
                'beta_student_setup' => 'skip',
            ]);
        } elseif ($action === 'demo') {
            $this->seedDemoStudents($user, $migration);
            TeacherOnboarding::rememberBetaPreferences(($user->fresh() ?? $user), [
                'beta_welcome_choice' => 'setup',
                'beta_setup_step' => 'explore',
                'beta_student_setup' => 'sample',
                'beta_demo_seeded' => '1',
            ]);
        } elseif ($action === 'names') {
            $names = $request->validate([
                'names' => ['required', 'string', 'max:2000'],
            ])['names'];
            $lines = array_values(array_filter(array_map(
                static fn (string $line): string => trim($line),
                preg_split('/\R/u', $names) ?: [],
            )));
            $migration->importNamedStudents($user, $lines);
            TeacherOnboarding::rememberBetaPreferences(($user->fresh() ?? $user), [
                'beta_welcome_choice' => 'setup',
                'beta_setup_step' => 'explore',
                'beta_student_setup' => 'names',
            ]);
        } elseif ($action === 'explore_finish') {
            TeacherOnboarding::rememberBetaPreferences($user, [
                'beta_welcome_choice' => $request->input('choice') === 'explore' ? 'explore' : 'setup',
                'beta_setup_step' => 'done',
                'beta_setup_completed' => '1',
            ]);
            $fresh = $user->fresh() ?? $user;
            $method = (TeacherOnboarding::normalize($fresh)['preferences']['beta_demo_seeded'] ?? null) === '1' ? 'demo' : 'later';
            $this->finishIfActive($fresh, $method);
        } elseif ($action === 'dismiss') {
            TeacherOnboarding::rememberBetaPreferences($user, ['beta_checklist_dismissed' => '1']);
        } elseif ($action === 'reopen') {
            TeacherOnboarding::rememberBetaPreferences($user, ['beta_checklist_dismissed' => '0']);
        } else {
            throw ValidationException::withMessages([
                'action' => __('ui.teacher_onboarding_action_invalid'),
            ]);
        }

        return $this->checklistResponse($request, $user->fresh() ?? $user);
    }

    public function updateTour(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $user = $this->betaTeacher($request);
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['active', 'paused', 'completed', 'skipped'])],
            'step' => ['required', 'integer', 'min:0', 'max:4'],
            'version' => ['required', 'integer', 'min:1', 'max:20'],
        ]);
        TeacherOnboarding::rememberBetaPreferences($user, [
            'beta_tour_status' => $validated['status'],
            'beta_tour_step' => (string) $validated['step'],
            'beta_tour_version' => (string) $validated['version'],
        ]);

        return $this->checklistResponse($request, $user->fresh() ?? $user);
    }

    public function checklist(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $this->betaTeacher($request);

        return response()->json([
            'checklist' => app(\App\Services\TeacherBeta\TeacherBetaChecklist::class)->forTeacher($user),
        ]);
    }

    private function updateBeta(Request $request, User $user, TeacherOnboardingMigration $migration): RedirectResponse
    {
        $action = (string) $request->input('action');
        $step = $this->spotlightStep(TeacherOnboarding::normalize($user)['preferences']);

        if ($action === 'spotlight_back') {
            TeacherOnboarding::rememberBetaPreferences($user, [
                'beta_spotlight_step' => (string) max(0, $step - 1),
            ]);

            return redirect()->route('teacher.onboarding');
        }

        if ($action === 'spotlight_next') {
            $next = min(4, $step + 1);
            TeacherOnboarding::rememberBetaPreferences($user, [
                'beta_spotlight_step' => (string) $next,
            ]);
            $this->recordBeta($user, ProductEventName::ONBOARDING_STEP_COMPLETED, 'beta-spotlight-'.$step, 'teacher-beta:step:'.$user->id.':spotlight-'.$step);

            return redirect()->route('teacher.onboarding');
        }

        if ($action === 'spotlight_finish' || $action === 'dismiss' || $action === 'students') {
            return $this->finishSpotlight($user, $migration, $action === 'spotlight_finish' || $action === 'students');
        }

        throw ValidationException::withMessages([
            'action' => __('ui.teacher_onboarding_action_invalid'),
        ]);
    }

    private function finishSpotlight(User $user, TeacherOnboardingMigration $migration, bool $seedDemo): RedirectResponse
    {
        app(TeacherBetaInvitationService::class)->ensurePersonalClassroom($user);
        $user = $user->fresh() ?? $user;
        $preferences = TeacherOnboarding::normalize($user)['preferences'];

        if ($seedDemo && ($preferences['beta_demo_seeded'] ?? null) !== '1') {
            try {
                $migration->importNamedStudents($user, TeacherOnboardingMigration::DEMO_NAMES);
            } catch (ValidationException $exception) {
                $messages = $exception->errors()['names'] ?? [];
                $duplicate = in_array(__('ui.teacher_onboarding_names_duplicate'), $messages, true);
                if (! $duplicate) {
                    throw $exception;
                }
            }
            $migration->seedDemoClassroom($user->fresh() ?? $user);
            TeacherOnboarding::rememberBetaPreferences($user->fresh() ?? $user, ['beta_demo_seeded' => '1']);
        }

        TeacherOnboarding::rememberBetaPreferences($user->fresh() ?? $user, [
            'beta_spotlight_step' => '4',
            'beta_student_setup' => $seedDemo ? 'sample' : 'skip',
        ]);

        $fresh = $user->fresh();
        if ($fresh instanceof User && TeacherOnboarding::isActive($fresh)) {
            TeacherOnboarding::finish($fresh, $seedDemo ? 'demo' : 'later');
        }
        if ($fresh instanceof User) {
            $this->recordBeta($fresh, ProductEventName::ONBOARDING_COMPLETED, 'beta-spotlight', 'teacher-beta:completed:'.$fresh->id);
        }

        return redirect()->route('teacher.dashboard');
    }

    /**
     * @param  array<string, ?string>  $preferences
     */
    private function spotlightStep(array $preferences): int
    {
        $step = (int) ($preferences['beta_spotlight_step'] ?? 0);

        return max(0, min(4, $step));
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function recordBeta(User $user, string $event, string $feature, string $key, array $properties = []): void
    {
        app(ProductEventRecorder::class)->recordQuietly(
            $event,
            $user,
            null,
            $key,
            array_merge(['feature_id' => $feature], $properties),
        );
    }

    private function betaTeacher(Request $request): User
    {
        abort_unless(TeacherBeta::enforced($request), 404);

        return $this->teacher($request);
    }

    private function finishIfActive(User $user, string $method): void
    {
        if (TeacherOnboarding::isActive($user)) {
            TeacherOnboarding::finish($user, $method);
        }
    }

    private function seedDemoStudents(User $user, TeacherOnboardingMigration $migration): void
    {
        app(TeacherBetaInvitationService::class)->ensurePersonalClassroom($user);
        $user = $user->fresh() ?? $user;
        try {
            $migration->importNamedStudents($user, TeacherOnboardingMigration::DEMO_NAMES);
        } catch (ValidationException $exception) {
            $messages = $exception->errors()['names'] ?? [];
            $duplicate = in_array(__('ui.teacher_onboarding_names_duplicate'), $messages, true);
            if (! $duplicate) {
                throw $exception;
            }
        }
        $migration->seedDemoClassroom($user->fresh() ?? $user);
    }

    private function checklistResponse(Request $request, User $user): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $payload = app(\App\Services\TeacherBeta\TeacherBetaChecklist::class)->forTeacher($user->fresh() ?? $user);
        if ($request->expectsJson()) {
            return response()->json(['checklist' => $payload]);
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
