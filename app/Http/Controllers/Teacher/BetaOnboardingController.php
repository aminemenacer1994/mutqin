<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\TeacherBetaAccountService;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\Organisations\StudentImportCommitService;
use App\Services\Teacher\TeacherOnboardingMigration;
use App\Support\BetaTeacherOnboarding;
use App\Support\TeacherBeta;
use App\Support\TeacherGettingStarted;
use App\Support\TeacherOnboarding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BetaOnboardingController extends Controller
{
    private function teacher(Request $request): User
    {
        $user = $request->user();
        abort_unless(TeacherBeta::enforced($request) && $user instanceof User && $user->isTeacher() && TeacherBeta::allows($user), 403);

        return $user;
    }

    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->teacher($request);
        if (! TeacherOnboarding::isActive($user)) {
            return redirect()->route('teacher.dashboard');
        }
        $user = app(TeacherBetaAccountService::class)->ensurePersonalClassroom($user);

        return view('teacher.beta-onboarding', [
            'onboarding' => [
                'name' => $user->name,
                'has_students' => app(StudentAccessAuthorizer::class)->authorizedStudentIds($user)->isNotEmpty(),
                'state' => BetaTeacherOnboarding::state($user),
                'groups' => app(TeacherOnboardingMigration::class)->managedGroups($user)->map(fn ($group) => [
                    'id' => $group->id, 'name' => $group->name, 'teaches' => true,
                ])->values(),
                'real_imports' => TeacherBeta::realStudentImportsEnabled(),
                'sample_names' => TeacherOnboardingMigration::DEMO_NAMES,
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isTeacher(), 403);

        if (! TeacherBeta::enforced($request)) {
            abort_unless(in_array($request->input('action'), ['hide_checklist', 'show_checklist'], true), 403);
            $data = $request->validate([
                'action' => ['required', Rule::in(['hide_checklist', 'show_checklist'])],
            ]);
            $state = TeacherGettingStarted::setHidden($user, $data['action'] === 'hide_checklist');

            return response()->json(['state' => $state, 'redirect' => route('teacher.dashboard')]);
        }

        $user = $this->teacher($request);
        $data = $request->validate([
            'action' => ['required', Rule::in(['continue', 'back', 'complete', 'dismiss', 'restart', 'check', 'hide_checklist', 'show_checklist', 'tour'])],
            'status' => ['required_if:action,tour', Rule::in(['pending', 'active', 'completed', 'skipped'])],
            'step' => ['required_if:action,tour', 'integer', 'min:0', 'max:20'],
            'version' => ['nullable', 'integer', 'min:1', 'max:20'],
            'name' => ['nullable', 'string', 'max:255'],
            'environment' => ['nullable', Rule::in(['independent', 'institution'])],
            'context' => ['nullable', Rule::in(BetaTeacherOnboarding::CONTEXTS)],
            'classroom_size' => ['nullable', Rule::in(BetaTeacherOnboarding::SIZES)],
            'focus' => ['nullable', 'array'],
            'focus.*' => [Rule::in(BetaTeacherOnboarding::FOCUS)],
            'section' => ['required_if:action,dismiss', Rule::in(BetaTeacherOnboarding::SECTIONS)],
            // Older open tabs can still save their learning-plan checklist item.
            'item' => ['required_if:action,check', Rule::in([...BetaTeacherOnboarding::CHECKLIST, 'plans'])],
            'checked' => ['required_if:action,check', 'boolean'],
        ]);
        // Serialize changes so multiple tabs cannot lose dismissals or repeat a step.
        $state = DB::transaction(function () use ($user, $data, $request) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $stored = $user->teacher_onboarding ?? [];
            $beta = $stored['beta'] ?? [];
            $state = BetaTeacherOnboarding::state($user);
            if (
                $state['completed']
                && in_array($data['action'], ['continue', 'back', 'complete'], true)
            ) {
                abort(422);
            }

            if ($data['action'] === 'dismiss') {
                $beta['dismissed'] = array_values(array_unique([...$state['dismissed'], $data['section']]));
            } elseif ($data['action'] === 'restart') {
                $beta['dismissed'] = [];
                $beta['checklist_hidden'] = false;
                $stored['getting_started'] = array_merge(
                    is_array($stored['getting_started'] ?? null) ? $stored['getting_started'] : [],
                    ['hidden' => false],
                );
                $beta['tour'] = ['status' => 'pending', 'step' => 0, 'version' => BetaTeacherOnboarding::TOUR_VERSION];
            } elseif ($data['action'] === 'tour') {
                $beta['tour'] = [
                    'status' => $data['status'],
                    'step' => (int) $data['step'],
                    'version' => (int) ($data['version'] ?? 2),
                ];
            } elseif ($data['action'] === 'check') {
                $items = array_values(array_diff($beta['checklist'] ?? [], [$data['item']]));
                $beta['checklist'] = $data['checked'] ? [...$items, $data['item']] : $items;
            } elseif (in_array($data['action'], ['hide_checklist', 'show_checklist'], true)) {
                $hidden = $data['action'] === 'hide_checklist';
                $beta['checklist_hidden'] = $hidden;
                $stored['getting_started'] = array_merge(
                    is_array($stored['getting_started'] ?? null) ? $stored['getting_started'] : [],
                    ['hidden' => $hidden],
                );
            } elseif (! $state['completed'] && $data['action'] === 'back') {
                $beta['step'] = match ($state['step']) {
                    'students' => 'focus',
                    'focus' => 'profile',
                    'profile' => 'welcome',
                    default => 'welcome',
                };
            } elseif (! $state['completed'] && $data['action'] === 'continue') {
                $context = $data['context'] ?? $state['context'] ?: null;
                $environment = $data['environment']
                    ?? BetaTeacherOnboarding::environmentFromContext($context)
                    ?: ($state['environment'] ?: null);
                if ($state['step'] === 'welcome') {
                    $stored['status'] = 'in_progress';
                    $beta['step'] = 'profile';
                } elseif ($state['step'] === 'profile') {
                    $name = trim((string) ($data['name'] ?? ''));
                    abort_unless($name !== '', 422);
                    $user->name = $name;
                    $stored['status'] = 'in_progress';
                    $beta['step'] = 'focus';
                    $beta['context'] = $context ?? '';
                    $beta['environment'] = $environment ?? '';
                    $beta['classroom_size'] = $data['classroom_size'] ?? $state['classroom_size'] ?: '';
                } elseif ($state['step'] === 'focus') {
                    $stored['status'] = 'in_progress';
                    $beta['step'] = 'students';
                    $beta['focus'] = array_values(array_intersect(
                        BetaTeacherOnboarding::FOCUS,
                        is_array($data['focus'] ?? null) ? $data['focus'] : $state['focus']
                    ));
                    $name = trim((string) ($data['name'] ?? ''));
                    if ($name !== '') {
                        $user->name = $name;
                    }
                    if ($context) {
                        $beta['context'] = $context;
                        $beta['environment'] = $environment ?? BetaTeacherOnboarding::environmentFromContext($context);
                    }
                    if (array_key_exists('classroom_size', $data)) {
                        $beta['classroom_size'] = $data['classroom_size'] ?? '';
                    }
                } elseif ($state['step'] === 'students') {
                    // Ignore duplicate continues on the final step.
                } else {
                    abort(422);
                }
            } elseif (! $state['completed'] && $data['action'] === 'complete') {
                abort_unless($state['step'] === 'students', 422);
                app(TeacherOnboardingMigration::class)->ensureBetaDemoClassroom($user);
                $stored['status'] = 'completed';
                $stored['completed_at'] = now()->toIso8601String();
                if ($request->hasSession()) {
                    $request->session()->flash('beta_onboarding_completed', true);
                }
                app(\App\Services\TeacherBeta\TeacherBetaEventRecorder::class)->onboardingCompleted($user);
            }
            $stored['beta'] = $beta;
            $user->storeTeacherOnboarding($stored);

            return BetaTeacherOnboarding::state($user);
        });

        return response()->json(['state' => $state, 'redirect' => route('teacher.dashboard')]);
    }

    public function restart(Request $request): RedirectResponse
    {
        abort_unless($request->input('action') === 'restart', 422);
        $this->update($request);

        return redirect()->route('teacher.dashboard');
    }

    public function addStudent(Request $request): JsonResponse
    {
        $teacher = $this->teacher($request);
        $request->validate(['student_name' => ['required', 'string', 'max:120'], 'request_id' => ['required', 'uuid']]);

        return DB::transaction(function () use ($teacher, $request) {
            $teacher = User::query()->lockForUpdate()->findOrFail($teacher->id);
            $stored = $teacher->teacher_onboarding ?? [];
            $receipts = $stored['beta']['student_requests'] ?? [];
            if (isset($receipts[$request->input('request_id')])) {
                return response()->json(['created' => true]);
            }
            $state = BetaTeacherOnboarding::state($teacher);
            abort_unless(! $state['completed'] && $state['step'] === 'students', 409);
            $creation = Request::create('/', 'POST', ['student_name' => $request->input('student_name')]);
            $batch = app(TeacherOnboardingMigration::class)->createNamedStudentBatch($teacher, $creation);
            $batch = app(StudentImportCommitService::class)->commit($teacher, $batch->fresh());
            if ($batch->rows_imported < 1 || $batch->error_summary) {
                throw ValidationException::withMessages(['student_name' => __('ui.teacher_onboarding_import_failed')]);
            }
            $receipts[$request->input('request_id')] = $batch->id;
            $stored['beta']['student_requests'] = $receipts;
            $teacher->storeTeacherOnboarding($stored);

            return response()->json(['created' => true], 201);
        });
    }

    public function addSampleStudents(Request $request): JsonResponse
    {
        $teacher = $this->teacher($request);
        $request->validate(['request_id' => ['required', 'uuid']]);

        return DB::transaction(function () use ($teacher, $request) {
            $teacher = User::query()->lockForUpdate()->findOrFail($teacher->id);
            $stored = $teacher->teacher_onboarding ?? [];
            $receipts = $stored['beta']['student_requests'] ?? [];
            $requestId = $request->input('request_id');
            if (isset($receipts[$requestId])) {
                return response()->json(['created' => true, 'sample' => true, 'count' => count(TeacherOnboardingMigration::DEMO_NAMES)]);
            }
            $state = BetaTeacherOnboarding::state($teacher);
            abort_unless(! $state['completed'] && $state['step'] === 'students', 409);

            $migration = app(TeacherOnboardingMigration::class);
            $existing = app(StudentAccessAuthorizer::class)->authorizedStudentIds($teacher);
            if ($existing->isEmpty()) {
                $migration->ensureBetaDemoClassroom($teacher);
                $receipts[$requestId] = 'seeded';
            } else {
                $migration->seedDemoClassroom($teacher);
                $receipts[$requestId] = 'existing';
            }
            $stored['beta']['student_requests'] = $receipts;
            $teacher->storeTeacherOnboarding($stored);

            return response()->json([
                'created' => true,
                'sample' => true,
                'count' => count(TeacherOnboardingMigration::DEMO_NAMES),
            ], 201);
        });
    }
}
