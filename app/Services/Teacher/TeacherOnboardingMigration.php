<?php

namespace App\Services\Teacher;

use App\Enums\AssignmentKind;
use App\Enums\LearningPlanStatus;
use App\Enums\TeacherNoteKind;
use App\Enums\StudentImportRowStatus;
use App\Http\Controllers\LandingPreviewDemoController;
use App\Jobs\CommitStudentImportBatchJob;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\LearningPlan;
use App\Models\OrganisationMembership;
use App\Models\StudentImportBatch;
use App\Models\StudentImportRow;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherAttendanceRecord;
use App\Models\TeacherNote;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\Organisations\StudentImportBatchService;
use App\Services\Organisations\StudentImportCommitService;
use App\Services\Organisations\StudentImportDuplicateResolver;
use App\Services\Organisations\StudentImportRowFinalizer;
use App\Services\Organisations\StudentImportRowValidator;
use App\Support\LandingPreviewAccess;
use App\Support\LandingPreviewDemo;
use App\Support\PreviewSandbox;
use App\Support\TeacherBeta;
use App\Support\TeacherFeatures;
use App\Support\TeacherOnboarding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Step 3 of teacher setup. One screen, then the existing roster import.
 * Name entry never creates accounts: enrollment still requires the import
 * validator, a classroom in the teacher's own institution, and an explicit confirm.
 */
class TeacherOnboardingMigration
{
    private const BATCH_SESSION = 'teacher_onboarding_import_batch_id';

    private const NAMES_SESSION = 'teacher_onboarding_name_preview';

    /**
     * Same threshold as TeacherStudentImportController::commit.
     */
    private const SYNC_COMMIT_LIMIT = 50;

    public function __construct(
        private readonly StudentAccessAuthorizer $access,
        private readonly StudentImportBatchService $batches,
        private readonly StudentImportCommitService $commit,
        private readonly StudentImportRowValidator $validator,
        private readonly StudentImportRowFinalizer $finalizer,
        private readonly StudentImportDuplicateResolver $duplicates,
    ) {}

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function present(User $teacher, array $state): array
    {
        $preferences = is_array($state['preferences'] ?? null) ? $state['preferences'] : [];
        $size = $preferences['classroom_size'] ?? null;
        $size = is_string($size) ? $size : null;
        $method = TeacherOnboarding::activeMigration($preferences);
        $names = $this->storedNames();
        $batch = $method === 'import' ? $this->ownedBatch($teacher) : null;

        return [
            'method' => $method,
            'alternative' => TeacherOnboarding::alternativeMigration($method),
            'name_mode' => TeacherOnboarding::nameEntryMode($size),
            'demo_available' => $this->demoAvailable($teacher),
            'names' => $this->annotate($teacher, $names),
            'batch' => $batch,
            'rows' => $batch instanceof StudentImportBatch ? $this->presentRows($batch) : [],
            'groups' => $this->managedGroups($teacher),
        ];
    }

    /**
     * @param  list<string>  $names
     */
    public function importNamedStudents(User $teacher, array $names): RedirectResponse
    {
        TeacherOnboarding::rememberMethod($teacher, 'names');
        $request = Request::create('/', 'POST', [
            'action' => 'confirm',
            'student_names' => implode("\n", $names),
        ]);

        return $this->handle($teacher, $request);
    }

    public function handle(User $teacher, Request $request): RedirectResponse
    {
        TeacherFeatures::abortUnlessEnabled();

        $action = (string) $request->input('action');

        return match ($action) {
            'switch' => $this->switchMethod($teacher, $request),
            'dashboard' => $this->leave($teacher),
            'clear' => $this->clear($teacher),
            'demo' => $this->enterDemo($teacher, $request),
            'preview' => $this->preview($teacher, $request),
            'confirm' => $this->confirm($teacher, $request),
            default => throw ValidationException::withMessages([
                'action' => __('ui.teacher_onboarding_action_invalid'),
            ]),
        };
    }

    public function demoAvailable(User $teacher): bool
    {
        if (! LandingPreviewAccess::enabled() || ! PreviewSandbox::enabled() || ! LandingPreviewAccess::allowed($teacher)) {
            return false;
        }

        return LandingPreviewDemo::resolveDemoUser('platform_teacher') instanceof User;
    }

    /**
     * @return Collection<int, LearningGroup>
     */
    public function managedGroups(User $teacher): Collection
    {
        $ids = $this->access->teacherGroupIds($teacher);
        if ($ids->isEmpty()) {
            return collect();
        }

        return LearningGroup::query()
            ->whereIn('id', $ids->all())
            ->orderBy('name')
            ->get();
    }

    private function switchMethod(User $teacher, Request $request): RedirectResponse
    {
        TeacherOnboarding::rememberMethod($teacher, (string) $request->input('migration_method'));

        return redirect()->route('teacher.onboarding');
    }

    private function leave(User $teacher): RedirectResponse
    {
        TeacherOnboarding::finish($teacher, 'dashboard');
        $this->forgetDraft();

        return redirect()->route('teacher.dashboard');
    }

    private function clear(User $teacher): RedirectResponse
    {
        abort_unless($teacher->isTeacher(), 403);
        $this->forgetDraft();

        return redirect()->route('teacher.onboarding');
    }

    private function enterDemo(User $teacher, Request $request): RedirectResponse
    {
        if (! $this->demoAvailable($teacher)) {
            throw ValidationException::withMessages([
                'demo' => __('ui.teacher_onboarding_demo_unavailable'),
            ]);
        }

        TeacherOnboarding::finish($teacher, 'demo');
        $this->forgetDraft();
        $request->merge([
            'persona' => 'platform_teacher',
            'guided' => 0,
        ]);
        $request->session()->forget(LandingPreviewDemo::WALKTHROUGH_ID_SESSION_KEY);

        return app(LandingPreviewDemoController::class)->enter($request);
    }

    private function preview(User $teacher, Request $request): RedirectResponse
    {
        $method = $this->active($teacher);
        if ($method === 'import') {
            $this->stageImport($teacher, $request);

            return redirect()->route('teacher.onboarding');
        }

        if ($method === 'demo') {
            return $this->enterDemo($teacher, $request);
        }

        $names = $this->namesFromRequest($request);
        if ($names === []) {
            throw ValidationException::withMessages([
                'names' => __('ui.teacher_onboarding_names_empty'),
            ]);
        }

        session([self::NAMES_SESSION => $names]);

        return redirect()->route('teacher.onboarding');
    }

    private function confirm(User $teacher, Request $request): RedirectResponse
    {
        $method = $this->active($teacher);
        if ($method === 'demo') {
            return $this->enterDemo($teacher, $request);
        }

        if ($method === 'import') {
            return $this->confirmImport($teacher, $request);
        }

        return $this->confirmNames($teacher, $request);
    }

    private function confirmNames(User $teacher, Request $request): RedirectResponse
    {
        session([self::NAMES_SESSION => $this->namesFromRequest($request)]);
        $batch = $this->createNamedStudentBatch($teacher, $request);
        session([self::BATCH_SESSION => $batch->id]);

        return $this->confirmImport($teacher, $request);
    }

    public function createNamedStudentBatch(User $teacher, Request $request): StudentImportBatch
    {
        $names = $this->namesFromRequest($request);
        if ($names === []) {
            throw ValidationException::withMessages([
                'names' => __('ui.teacher_onboarding_names_empty'),
            ]);
        }

        $annotated = $this->annotate($teacher, $names);
        foreach ($annotated as $row) {
            if ($row['duplicate'] === true) {
                throw ValidationException::withMessages([
                    'names' => __('ui.teacher_onboarding_names_duplicate'),
                ]);
            }
        }

        $group = $this->resolveGroup($teacher, $request->input('group_id'));
        $practiceEmails = TeacherBeta::enforced();
        $lines = [$practiceEmails ? 'name,email' : 'name'];
        foreach ($names as $index => $name) {
            $payload = ['name' => $name];
            if ($practiceEmails) {
                $payload['email'] = $this->practiceStudentEmail($teacher, $name, $index);
            }
            $validation = $this->validator->validate($payload);
            if ($validation['valid'] !== true) {
                $message = $validation['errors'][0] ?? __('ui.teacher_onboarding_names_blocked');
                throw ValidationException::withMessages([
                    'names' => $message,
                ]);
            }
            if ($practiceEmails) {
                $lines[] = $this->csvCell($name).','.$payload['email'];
            } else {
                $lines[] = $name;
            }
        }

        $batch = $this->batches->create($teacher, $group, null, implode("\n", $lines));

        return $batch;
    }

    private function stageImport(User $teacher, Request $request): StudentImportBatch
    {
        $group = $this->resolveGroup($teacher, $request->input('group_id'));
        /** @var list<UploadedFile> $uploaded */
        $uploaded = $request->file('files', []);
        $pasted = $request->input('pasted_text');
        $batch = $this->batches->create(
            $teacher,
            $group,
            is_array($uploaded) ? $uploaded : [],
            is_string($pasted) ? $pasted : null,
        );
        session([self::BATCH_SESSION => $batch->id]);

        return $batch;
    }

    private function confirmImport(User $teacher, Request $request): RedirectResponse
    {
        $batch = $this->ownedBatch($teacher);
        if (! $batch instanceof StudentImportBatch) {
            throw ValidationException::withMessages([
                'import' => __('ui.teacher_onboarding_import_missing'),
            ]);
        }

        if ($batch->status->isTerminal()) {
            return $this->afterTerminal($teacher, $batch);
        }

        $posted = $request->input('rows');
        if (is_array($posted)) {
            $this->applyCorrections($teacher, $batch, $posted);
            $batch = $this->ownedBatch($teacher) ?? $batch;
        }

        if ($this->duplicateEmails($batch) !== []) {
            throw ValidationException::withMessages([
                'import' => __('ui.teacher_onboarding_import_duplicate'),
            ]);
        }

        $invalid = $batch->rows()->where('status', StudentImportRowStatus::Invalid->value)->count();
        $valid = $batch->rows()->where('status', StudentImportRowStatus::Valid->value)->count();
        if ($invalid > 0 || $valid < 1) {
            throw ValidationException::withMessages([
                'import' => __('ui.teacher_onboarding_import_invalid'),
            ]);
        }

        if ($valid > self::SYNC_COMMIT_LIMIT) {
            Gate::forUser($teacher)->authorize('manage', $batch);
            CommitStudentImportBatchJob::dispatch($batch->id, $teacher->id);
            TeacherOnboarding::finish($teacher, 'import');
            $this->forgetDraft();

            return redirect()->route('teacher.dashboard');
        }

        $committed = $this->commit->commit($teacher, $batch->fresh());
        if ($committed->error_summary !== null || (int) $committed->rows_imported < 1) {
            session([self::BATCH_SESSION => $committed->id]);
            throw ValidationException::withMessages([
                'import' => $committed->error_summary ?: __('ui.teacher_onboarding_import_failed'),
            ]);
        }

        TeacherOnboarding::finish($teacher, 'import');
        $this->forgetDraft();

        return redirect()->route('teacher.dashboard');
    }

    private function afterTerminal(User $teacher, StudentImportBatch $batch): RedirectResponse
    {
        if ((int) $batch->rows_imported > 0 && $batch->error_summary === null) {
            TeacherOnboarding::finish($teacher, 'import');
            $this->forgetDraft();

            return redirect()->route('teacher.dashboard');
        }

        throw ValidationException::withMessages([
            'import' => $batch->error_summary ?: __('ui.teacher_onboarding_import_failed'),
        ]);
    }

    /**
     * @param  array<mixed>  $posted
     */
    private function applyCorrections(User $teacher, StudentImportBatch $batch, array $posted): void
    {
        foreach ($posted as $rowId => $fields) {
            if (! is_array($fields)) {
                continue;
            }

            $row = StudentImportRow::query()
                ->where('student_import_batch_id', $batch->id)
                ->whereKey((int) $rowId)
                ->first();
            if (! $row instanceof StudentImportRow) {
                continue;
            }

            $name = array_key_exists('name', $fields) ? trim((string) $fields['name']) : null;
            $email = array_key_exists('email', $fields) ? trim((string) $fields['email']) : null;
            if ($name === '' && $email === '') {
                if (in_array($row->status, [StudentImportRowStatus::Valid, StudentImportRowStatus::Invalid], true)) {
                    $row->forceFill(['status' => StudentImportRowStatus::Skipped])->save();
                }

                continue;
            }

            $existing = is_array($row->normalized) ? $row->normalized : [];
            unset(
                $existing['warnings'],
                $existing['learning_group_id'],
                $existing['already_enrolled'],
                $existing['hifz_category'],
                $existing['level'],
                $existing['memorisation_target'],
            );
            if ($name !== null) {
                $existing['name'] = $name;
            }
            if ($email !== null) {
                $existing['email'] = $email;
            }

            $finalized = $this->finalizer->finalize($teacher, $batch, $existing);
            $row->forceFill([
                'normalized' => $finalized['normalized'],
                'errors' => $finalized['errors'],
                'status' => $finalized['status'],
                'matched_user_id' => $finalized['matched_user_id'],
            ])->save();
        }

        $this->duplicates->resolve($batch);
        $this->batches->refreshRowCounts($batch->fresh());
    }

    /**
     * @return list<string>
     */
    private function duplicateEmails(StudentImportBatch $batch): array
    {
        $counts = [];
        $rows = StudentImportRow::query()
            ->where('student_import_batch_id', $batch->id)
            ->where('status', '!=', StudentImportRowStatus::Skipped->value)
            ->get(['normalized']);

        foreach ($rows as $row) {
            $email = strtolower(trim((string) ($row->normalized['email'] ?? '')));
            if ($email === '') {
                continue;
            }
            $counts[$email] = ($counts[$email] ?? 0) + 1;
        }

        return array_keys(array_filter($counts, static fn (int $count): bool => $count > 1));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function presentRows(StudentImportBatch $batch): array
    {
        $duplicates = array_fill_keys($this->duplicateEmails($batch), true);
        $rows = [];
        foreach ($batch->rows as $row) {
            $email = strtolower(trim((string) ($row->normalized['email'] ?? '')));
            $rows[] = [
                'id' => (int) $row->id,
                'name' => (string) ($row->normalized['name'] ?? ''),
                'email' => (string) ($row->normalized['email'] ?? ''),
                'status' => $row->status->value,
                'errors' => array_values(array_filter(
                    is_array($row->errors) ? $row->errors : [],
                    static fn (mixed $error): bool => is_string($error) && $error !== '',
                )),
                'duplicate' => $email !== '' && isset($duplicates[$email]),
            ];
        }

        return $rows;
    }

    private function practiceStudentEmail(User $teacher, string $name, int $index): string
    {
        $slug = Str::slug($name);
        if ($slug === '') {
            $slug = 'student';
        }

        return $slug.'+'.$teacher->id.'.'.$index.'@students.beta.mutqin.test';
    }

    private function csvCell(string $value): string
    {
        return '"'.str_replace('"', '""', $value).'"';
    }

    private function resolveGroup(User $teacher, mixed $groupId): LearningGroup
    {
        $groups = $this->managedGroups($teacher);
        if ($groups->isEmpty()) {
            throw ValidationException::withMessages([
                'group' => __('ui.teacher_onboarding_classroom_required'),
            ]);
        }

        if ($groups->count() === 1) {
            $only = $groups->first();
            if ($only instanceof LearningGroup) {
                return $only;
            }
        }

        $id = is_numeric($groupId) ? (int) $groupId : 0;
        $selected = $groups->firstWhere('id', $id);
        if (! $selected instanceof LearningGroup) {
            throw ValidationException::withMessages([
                'group' => __('ui.teacher_onboarding_classroom_required'),
            ]);
        }

        return $selected;
    }

    private function ownedBatch(User $teacher): ?StudentImportBatch
    {
        $id = session(self::BATCH_SESSION);
        if (! is_numeric($id)) {
            return null;
        }

        $batch = StudentImportBatch::query()->find((int) $id);
        if (! $batch instanceof StudentImportBatch || ! Gate::forUser($teacher)->allows('view', $batch)) {
            session()->forget(self::BATCH_SESSION);

            return null;
        }

        return $batch->load(['rows' => fn ($query) => $query->orderBy('row_index')->limit(500)]);
    }

    /**
     * @return list<string>
     */
    private function namesFromRequest(Request $request): array
    {
        if ($request->exists('names')) {
            return $this->parseNames($request->input('names'));
        }

        if ($request->exists('student_names')) {
            return $this->parseNames($request->input('student_names'));
        }

        if ($request->exists('student_name')) {
            return $this->parseNames($request->input('student_name'));
        }

        return $this->storedNames();
    }

    /**
     * @return list<string>
     */
    private function parseNames(mixed $input): array
    {
        $lines = [];
        if (is_array($input)) {
            foreach ($input as $value) {
                if (is_string($value)) {
                    $lines[] = $value;
                }
            }
        } elseif (is_string($input)) {
            $lines = preg_split('/\R/u', $input) ?: [];
        }

        $names = [];
        foreach ($lines as $line) {
            $name = trim((string) (preg_replace('/\s+/u', ' ', $line) ?? ''));
            if ($name === '') {
                continue;
            }
            if (mb_strlen($name) > 120) {
                throw ValidationException::withMessages([
                    'names' => __('ui.teacher_onboarding_names_long'),
                ]);
            }
            $names[] = $name;
        }

        if (count($names) > 50) {
            throw ValidationException::withMessages([
                'names' => __('ui.teacher_onboarding_names_too_many'),
            ]);
        }

        return $names;
    }

    /**
     * @param  list<string>  $names
     * @return list<array{name: string, duplicate: bool}>
     */
    private function annotate(User $teacher, array $names): array
    {
        $existing = [];
        foreach ($this->existingNames($teacher) as $name) {
            $existing[$this->nameKey($name)] = true;
        }

        $counts = [];
        foreach ($names as $name) {
            $key = $this->nameKey($name);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $rows = [];
        foreach ($names as $name) {
            $key = $this->nameKey($name);
            $rows[] = [
                'name' => $name,
                'duplicate' => ($counts[$key] ?? 0) > 1 || isset($existing[$key]),
            ];
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function existingNames(User $teacher): array
    {
        $ids = $this->access->authorizedStudentIds($teacher);
        if ($ids->isEmpty()) {
            return [];
        }

        return User::query()
            ->whereIn('id', $ids->all())
            ->pluck('name')
            ->filter(static fn (mixed $name): bool => is_string($name) && trim($name) !== '')
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function storedNames(): array
    {
        $stored = session(self::NAMES_SESSION, []);
        if (! is_array($stored)) {
            return [];
        }

        return array_values(array_filter($stored, static fn (mixed $name): bool => is_string($name) && $name !== ''));
    }

    private function nameKey(string $name): string
    {
        $collapsed = trim((string) (preg_replace('/\s+/u', ' ', $name) ?? ''));

        return mb_strtolower($collapsed);
    }

    private function active(User $teacher): string
    {
        return TeacherOnboarding::activeMigration(TeacherOnboarding::normalize($teacher)['preferences']);
    }

    private function forgetDraft(): void
    {
        session()->forget([self::BATCH_SESSION, self::NAMES_SESSION]);
    }

    public const DEMO_MARKER = 'Mutqin demo sample';

    /** @var list<string> */
    public const DEMO_NAMES = [
        'Amina Rahman',
        'Yusuf Ali',
        'Maryam Hassan',
        'Omar Farooq',
        'Layla Noor',
    ];

    /**
     * @return list<string>
     */
    public function demoStudentEmails(User $teacher): array
    {
        $emails = [];
        foreach (self::DEMO_NAMES as $index => $name) {
            $emails[] = $this->practiceStudentEmail($teacher, $name, $index);
        }

        return $emails;
    }

    /** Idempotent demo roster + assignments + plan for private beta onboarding completion. */
    public function ensureBetaDemoClassroom(User $teacher): void
    {
        $authorizer = app(StudentAccessAuthorizer::class);
        if ($authorizer->authorizedStudentIds($teacher)->isEmpty()) {
            $creation = Request::create('/', 'POST', [
                'student_names' => implode("\n", self::DEMO_NAMES),
            ]);
            $batch = $this->createNamedStudentBatch($teacher, $creation);
            $batch = app(StudentImportCommitService::class)->commit($teacher, $batch->fresh());
            if ($batch->rows_imported < 1 || $batch->error_summary) {
                throw ValidationException::withMessages(['demo' => __('ui.teacher_onboarding_import_failed')]);
            }
        }

        $this->seedDemoClassroom($teacher);
    }

    public function seedDemoClassroom(User $teacher): void
    {
        try {
            $students = User::query()->whereIn('email', $this->demoStudentEmails($teacher))->orderBy('id')->get();
            $student = $students->first();
            if (! $student instanceof User || $teacher->organisation_id === null) {
                return;
            }

            $group = LearningGroup::query()->where('organisation_id', $teacher->organisation_id)->first();
            if (! $group instanceof LearningGroup) {
                return;
            }

            if (TeacherAssignment::query()->where('teacher_id', $teacher->id)->where('feedback', 'like', self::DEMO_MARKER.'%')->exists()) {
                $this->seedDemoAttendanceAndMessages($teacher, $student, $group);

                return;
            }
            $samples = [
                ['hifz', 1, 1, 7],
                ['nazra', 112, 1, 4],
                ['revision', 2, 1, 5],
                ['tajweed', 1, 1, 4],
            ];

            foreach ($samples as [$activity, $surah, $start, $end]) {
                $payload = [
                    'teacher_id' => $teacher->id,
                    'organisation_id' => $teacher->organisation_id,
                    'learning_group_id' => $group?->id,
                    'kind' => AssignmentKind::Practice->value,
                    'surah_number' => $surah,
                    'ayah_start' => $start,
                    'ayah_end' => $end,
                    'repetition_target' => 3,
                    'priority' => 'normal',
                    'feedback' => self::DEMO_MARKER.' · '.$activity,
                ];
                if (Schema::hasColumn('teacher_assignments', 'activity')) {
                    $payload['activity'] = $activity;
                }
                if ($activity === 'hifz' && Schema::hasColumn('teacher_assignments', 'hifz_category')) {
                    $payload['hifz_category'] = 'sabaq';
                }

                $assignment = new TeacherAssignment;
                $assignment->forceFill($payload)->save();

                $recipient = new TeacherAssignmentRecipient;
                $recipient->forceFill([
                    'teacher_assignment_id' => $assignment->id,
                    'student_id' => $student->id,
                    'status' => 'pending',
                ])->save();
            }

            $plan = new LearningPlan;
            $plan->forceFill([
                'teacher_id' => $teacher->id,
                'student_id' => $student->id,
                'organisation_id' => $teacher->organisation_id,
                'title' => 'Demo memorisation plan',
                'cadence' => 'weekly',
                'status' => LearningPlanStatus::Active->value,
                'starts_on' => now()->toDateString(),
                'notes' => self::DEMO_MARKER,
            ])->save();

            $this->seedDemoAttendanceAndMessages($teacher, $student, $group);
        } catch (\Throwable $error) {
            if (app()->environment('testing')) {
                throw $error;
            }

            report($error);
        }
    }

    private function seedDemoAttendanceAndMessages(User $teacher, User $student, LearningGroup $group): void
    {
        if (! TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->where('learning_group_id', $group->id)
            ->where('student_id', $student->id)
            ->exists()) {
            foreach ([0, 1, 2] as $dayOffset) {
                $date = now()->subDays($dayOffset);
                (new TeacherAttendanceRecord)->forceFill([
                    'teacher_id' => $teacher->id,
                    'learning_group_id' => $group->id,
                    'student_id' => $student->id,
                    'attendance_date' => $date->toDateString(),
                    'status' => $dayOffset === 1 ? 'late' : 'present',
                    'created_at' => $date,
                    'updated_at' => $date,
                ])->save();
            }
        }

        $messageMarker = self::DEMO_MARKER.' · welcome';
        if (TeacherNote::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->where('body', $messageMarker)
            ->exists()) {
            return;
        }

        (new TeacherNote)->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'organisation_id' => $teacher->organisation_id,
            'kind' => TeacherNoteKind::TeacherMessage,
            'body' => $messageMarker,
        ])->save();
    }

    public function removeDemoClassroom(User $teacher): int
    {
        TeacherNote::query()
            ->where('teacher_id', $teacher->id)
            ->where('body', 'like', self::DEMO_MARKER.'%')
            ->delete();

        TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('student_id', User::query()->whereIn('email', $this->demoStudentEmails($teacher))->select('id'))
            ->delete();

        TeacherAssignment::query()
            ->where('teacher_id', $teacher->id)
            ->where('feedback', 'like', self::DEMO_MARKER.'%')
            ->delete();

        LearningPlan::query()
            ->where('teacher_id', $teacher->id)
            ->where('notes', self::DEMO_MARKER)
            ->delete();

        $removed = 0;
        $students = User::query()->whereIn('email', $this->demoStudentEmails($teacher))->get();
        foreach ($students as $student) {
            GroupMembership::query()->where('user_id', $student->id)->delete();
            OrganisationMembership::query()->where('user_id', $student->id)->delete();
            $student->delete();
            $removed++;
        }

        return $removed;
    }
}
