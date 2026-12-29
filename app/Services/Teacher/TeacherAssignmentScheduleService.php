<?php

namespace App\Services\Teacher;

use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentSchedule;
use App\Models\TeacherAssignmentScheduleOccurrence;
use App\Models\TeacherAssignmentScheduleStudent;
use App\Models\User;
use App\Services\Achievements\PracticePreferences;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Support\AppDateTime;
use App\Support\AssignmentListeningSettings;
use App\Support\AssignmentRecurrence;
use App\Support\QuranMetadata;
use App\Support\TeacherFeatures;
use App\Support\TeacherOverviewCache;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeacherAssignmentScheduleService
{
    public function __construct(
        private readonly TeacherAssignmentService $assignments,
        private readonly StudentAccessAuthorizer $access,
        private readonly PracticePreferences $practicePreferences,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{schedule: TeacherAssignmentSchedule, assignment: TeacherAssignment, assignments: list<TeacherAssignment>}
     */
    public function createFromAssignmentInput(User $teacher, array $input): array
    {
        TeacherFeatures::abortUnlessEnabled();
        $this->assertTeacher($teacher);

        $firstDueOn = $this->dateOnlyFromDue($input['due_at'] ?? null);
        $recurrence = AssignmentRecurrence::validated($input, $firstDueOn);
        $studentIds = $this->requestedStudentIds($input);
        $authorized = $this->access->authorizedStudentIds($teacher);
        $recipients = $studentIds->filter(fn (int $id) => $authorized->contains($id))->values();
        if ($recipients->isEmpty()) {
            throw ValidationException::withMessages([
                'student_id' => 'Choose at least one student who has authorised practice sharing.',
            ]);
        }

        $maxStudents = (int) config('mutqin.assignment_schedules.max_students', 80);
        if ($recipients->count() > $maxStudents) {
            throw ValidationException::withMessages([
                'student_ids' => 'This schedule has more students than the current limit.',
            ]);
        }

        $openCount = TeacherAssignmentSchedule::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('status', [AssignmentRecurrence::STATUS_ACTIVE, AssignmentRecurrence::STATUS_PAUSED])
            ->whereNotNull('next_due_on')
            ->count();
        if ($openCount >= (int) config('mutqin.assignment_schedules.max_open_per_teacher', 40)) {
            throw ValidationException::withMessages([
                'repeat' => 'You already have the maximum number of repeating assignments.',
            ]);
        }

        $timezone = $this->practicePreferences->timezone($teacher);
        $today = $this->todayInTimezone($timezone);
        $nextAfterFirst = AssignmentRecurrence::nextAfter(
            $recurrence['frequency'],
            $recurrence['weekdays'],
            $recurrence['starts_on'],
            $recurrence['ends_on'],
        );

        $schedule = DB::transaction(function () use ($teacher, $input, $recurrence, $recipients, $timezone, $nextAfterFirst) {
            $schedule = new TeacherAssignmentSchedule;
            $schedule->forceFill([
                'teacher_id' => $teacher->id,
                'organisation_id' => $teacher->organisation_id,
                'timezone' => $timezone,
                'frequency' => $recurrence['frequency'],
                'weekdays' => $recurrence['weekdays'],
                'starts_on' => $recurrence['starts_on'],
                'ends_on' => $recurrence['ends_on'],
                'generate_from_on' => $recurrence['starts_on'],
                'next_due_on' => $nextAfterFirst,
                'status' => AssignmentRecurrence::STATUS_ACTIVE,
                'kind' => (string) ($input['kind'] ?? 'practice'),
                'hifz_category' => (string) ($input['hifz_category'] ?? 'sabaq'),
                'activity' => $input['activity'] ?? null,
                'recording_required' => (bool) ($input['recording_required'] ?? false),
                'title' => $this->nullableText($input['title'] ?? null),
                'surah_number' => (int) $input['surah_number'],
                'ayah_start' => (int) $input['ayah_start'],
                'ayah_end' => (int) $input['ayah_end'],
                'repetition_target' => $input['repetition_target'] ?? null,
                'priority' => $input['priority'] ?? 'normal',
                'feedback' => $this->nullableText($input['feedback'] ?? null),
                'session_settings' => AssignmentListeningSettings::sanitize(
                    array_key_exists('session_settings', $input) ? $input['session_settings'] : null
                ),
                'source_ai_recite_attempt_id' => isset($input['source_ai_recite_attempt_id'])
                    ? (int) $input['source_ai_recite_attempt_id']
                    : null,
            ])->save();

            foreach ($recipients as $studentId) {
                $row = new TeacherAssignmentScheduleStudent;
                $row->forceFill([
                    'teacher_assignment_schedule_id' => $schedule->id,
                    'student_id' => $studentId,
                ])->save();
            }

            return $schedule;
        });

        $created = [];
        $working = $schedule->fresh(['students']) ?? $schedule;
        foreach ($recipients as $index => $studentId) {
            $assignment = $this->generateOccurrence($working, (int) $studentId, $recurrence['starts_on'], $input, $index === 0);
            if ($assignment !== null) {
                $created[] = $assignment;
                if ($index === 0) {
                    $this->refreshScheduleAudio($working, $assignment);
                    $working = $working->fresh(['students']) ?? $working;
                    $input['instruction_audio'] = null;
                    $input['recitation_demo_audio'] = null;
                }
            }
        }

        if ($created === []) {
            $schedule->delete();
            throw ValidationException::withMessages([
                'assignment' => 'The first assignment could not be created for the selected students.',
            ]);
        }

        $freshSchedule = $working->fresh(['students']) ?? $working;
        if ($freshSchedule->status === AssignmentRecurrence::STATUS_ACTIVE && $freshSchedule->nextDueDate() !== null && $freshSchedule->nextDueDate() <= $today) {
            $this->generateDueForSchedule($freshSchedule, $today);
        }

        TeacherOverviewCache::forget((int) $teacher->id);

        return [
            'schedule' => $freshSchedule->fresh(['students']) ?? $freshSchedule,
            'assignment' => $created[0],
            'assignments' => $created,
        ];
    }

    /**
     * @return array{schedules: int, generated: int, skipped: int, failed: int}
     */
    public function generateDue(?int $limit = null, ?Carbon $now = null): array
    {
        $result = ['schedules' => 0, 'generated' => 0, 'skipped' => 0, 'failed' => 0];
        if (! TeacherFeatures::enabled()) {
            return $result;
        }

        $limit = max(1, $limit ?? (int) config('mutqin.assignment_schedules.generate_limit', 200));
        $schedules = TeacherAssignmentSchedule::query()
            ->where('status', AssignmentRecurrence::STATUS_ACTIVE)
            ->where(function ($query) {
                $query->whereNotNull('next_due_on')
                    ->orWhereHas('occurrences', function ($occurrences) {
                        $occurrences->whereIn('status', ['pending', 'failed']);
                    });
            })
            ->orderBy('next_due_on')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($schedules as $schedule) {
            $teacher = $schedule->teacher;
            if (! $teacher instanceof User || $teacher->trashed() || ! $teacher->isTeacher()) {
                continue;
            }
            $timezone = $this->practicePreferences->timezone($teacher);
            $today = $this->todayInTimezone($timezone, $now);
            $hasRetry = TeacherAssignmentScheduleOccurrence::query()
                ->where('teacher_assignment_schedule_id', $schedule->id)
                ->whereIn('status', ['pending', 'failed'])
                ->whereDate('occurrence_on', '<=', $today)
                ->exists();
            if (! $hasRetry && ($schedule->nextDueDate() === null || $schedule->nextDueDate() > $today)) {
                continue;
            }
            $result['schedules']++;
            $run = $this->generateDueForSchedule($schedule, $today);
            $result['generated'] += $run['generated'];
            $result['skipped'] += $run['skipped'];
            $result['failed'] += $run['failed'];
        }

        return $result;
    }

    public function pause(User $teacher, TeacherAssignmentSchedule $schedule): TeacherAssignmentSchedule
    {
        $locked = $this->ownedSchedule($teacher, $schedule);
        if ($locked->status !== AssignmentRecurrence::STATUS_PAUSED) {
            $locked->forceFill([
                'status' => AssignmentRecurrence::STATUS_PAUSED,
                'paused_at' => now(),
            ])->save();
        }

        return $locked->fresh(['students']) ?? $locked;
    }

    public function resume(User $teacher, TeacherAssignmentSchedule $schedule): TeacherAssignmentSchedule
    {
        $locked = $this->ownedSchedule($teacher, $schedule);

        $timezone = $this->practicePreferences->timezone($teacher);
        $today = $this->todayInTimezone($timezone);
        $from = $today > $locked->generateFromDate() ? $today : $locked->generateFromDate();
        $next = $this->nextUngeneratedOnOrAfter(
            $locked,
            (string) $locked->frequency,
            $locked->weekdayList(),
            $from,
            $locked->endsOnDate(),
        );

        $locked->forceFill([
            'status' => AssignmentRecurrence::STATUS_ACTIVE,
            'timezone' => $timezone,
            'generate_from_on' => $from,
            'next_due_on' => $next,
            'paused_at' => null,
        ])->save();

        $fresh = $locked->fresh(['students']) ?? $locked;
        if ($fresh->isActive() && $next !== null && $next <= $today) {
            $this->generateDueForSchedule($fresh, $today);
        }

        return $fresh->fresh(['students']) ?? $fresh;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function updateFuture(User $teacher, TeacherAssignmentSchedule $schedule, array $input): TeacherAssignmentSchedule
    {
        $locked = $this->ownedSchedule($teacher, $schedule);

        $timezone = $this->practicePreferences->timezone($teacher);
        $today = $this->todayInTimezone($timezone);
        $firstDue = $locked->startsOnDate();
        $payload = array_merge([
            'repeat' => $locked->frequency,
            'repeat_weekdays' => $locked->weekdayList(),
            'repeat_ends_on' => $locked->endsOnDate(),
        ], $input);
        $anchor = $today > $firstDue ? $today : $firstDue;
        if (($payload['repeat'] ?? $locked->frequency) === AssignmentRecurrence::WEEKLY) {
            $weekdays = AssignmentRecurrence::normaliseWeekdays(
                is_array($payload['repeat_weekdays'] ?? null) ? $payload['repeat_weekdays'] : $locked->weekdayList()
            );
            if ($weekdays !== [] && ! in_array(AssignmentRecurrence::isoWeekday($anchor), $weekdays, true)) {
                $anchor = AssignmentRecurrence::nextOnOrAfter(AssignmentRecurrence::WEEKLY, $weekdays, $anchor, null) ?? $anchor;
            }
        }
        $recurrence = AssignmentRecurrence::validated($payload, $anchor);
        $from = $locked->status === AssignmentRecurrence::STATUS_PAUSED
            ? $locked->generateFromDate()
            : ($today > $locked->generateFromDate() ? $today : $locked->generateFromDate());
        $next = $this->nextUngeneratedOnOrAfter(
            $locked,
            $recurrence['frequency'],
            $recurrence['weekdays'],
            $from,
            $recurrence['ends_on'],
        );

        $locked->forceFill([
            'timezone' => $timezone,
            'frequency' => $recurrence['frequency'],
            'weekdays' => $recurrence['weekdays'],
            'ends_on' => $recurrence['ends_on'],
            'next_due_on' => $next,
        ])->save();

        return $locked->fresh(['students']) ?? $locked;
    }

    public function present(TeacherAssignmentSchedule $schedule): array
    {
        $schedule->loadMissing('students');

        return [
            'id' => (int) $schedule->id,
            'frequency' => (string) $schedule->frequency,
            'weekdays' => $schedule->weekdayList(),
            'starts_on' => $schedule->startsOnDate(),
            'ends_on' => $schedule->endsOnDate(),
            'next_due_on' => $schedule->nextDueDate(),
            'status' => (string) $schedule->status,
            'timezone' => (string) $schedule->timezone,
            'student_ids' => $schedule->students->pluck('student_id')->map(fn ($id) => (int) $id)->values()->all(),
            'paused_at' => $schedule->paused_at?->toIso8601String(),
        ];
    }

    public function presentSummary(?TeacherAssignmentSchedule $schedule): ?array
    {
        if ($schedule === null) {
            return null;
        }

        return [
            'id' => (int) $schedule->id,
            'frequency' => (string) $schedule->frequency,
            'weekdays' => $schedule->weekdayList(),
            'starts_on' => $schedule->startsOnDate(),
            'ends_on' => $schedule->endsOnDate(),
            'next_due_on' => $schedule->nextDueDate(),
            'status' => (string) $schedule->status,
        ];
    }

    /**
     * @return array{generated: int, skipped: int, failed: int}
     */
    private function generateDueForSchedule(TeacherAssignmentSchedule $schedule, string $today): array
    {
        $counts = ['generated' => 0, 'skipped' => 0, 'failed' => 0];

        return DB::transaction(function () use ($schedule, $today, $counts) {
            $locked = TeacherAssignmentSchedule::query()->whereKey($schedule->id)->lockForUpdate()->first();
            if ($locked === null || ! $locked->isActive()) {
                return $counts;
            }

            $from = $locked->nextDueDate() ?? $locked->generateFromDate();
            if ($from < $locked->generateFromDate()) {
                $from = $locked->generateFromDate();
            }
            $dates = AssignmentRecurrence::plannedDates(
                (string) $locked->frequency,
                $locked->weekdayList(),
                $from,
                $today,
                $locked->endsOnDate(),
                (int) config('mutqin.assignment_schedules.max_catchup_per_run', 31),
            );

            $studentIds = TeacherAssignmentScheduleStudent::query()
                ->where('teacher_assignment_schedule_id', $locked->id)
                ->pluck('student_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $retryRows = TeacherAssignmentScheduleOccurrence::query()
                ->where('teacher_assignment_schedule_id', $locked->id)
                ->whereIn('status', ['pending', 'failed'])
                ->whereDate('occurrence_on', '>=', $locked->generateFromDate())
                ->whereDate('occurrence_on', '<=', $today)
                ->get();
            foreach ($retryRows as $retry) {
                $occurrenceOn = $retry->occurrenceDate();
                if ($occurrenceOn === '' || in_array($occurrenceOn, $dates, true)) {
                    continue;
                }
                $outcome = $this->generateOccurrence($locked, (int) $retry->student_id, $occurrenceOn, [], false);
                if ($outcome === null) {
                    $retry->refresh();
                    if ($retry->status === 'skipped') {
                        $counts['skipped']++;
                    } elseif ($retry->status === 'failed') {
                        $counts['failed']++;
                    }
                } else {
                    $counts['generated']++;
                }
            }

            foreach ($dates as $occurrenceOn) {
                foreach ($studentIds as $studentId) {
                    $outcome = $this->generateOccurrence($locked, $studentId, $occurrenceOn, [], false);
                    if ($outcome === null) {
                        $existing = TeacherAssignmentScheduleOccurrence::query()
                            ->where('teacher_assignment_schedule_id', $locked->id)
                            ->where('student_id', $studentId)
                            ->whereDate('occurrence_on', $occurrenceOn)
                            ->first();
                        if ($existing?->status === 'skipped') {
                            $counts['skipped']++;
                        } elseif ($existing?->status === 'failed') {
                            $counts['failed']++;
                        }
                    } else {
                        $counts['generated']++;
                    }
                }
            }

            $lastPlanned = $dates === [] ? null : $dates[array_key_last($dates)];
            $next = $lastPlanned !== null
                ? AssignmentRecurrence::nextAfter((string) $locked->frequency, $locked->weekdayList(), $lastPlanned, $locked->endsOnDate())
                : AssignmentRecurrence::nextOnOrAfter((string) $locked->frequency, $locked->weekdayList(), $from, $locked->endsOnDate());

            if ($dates !== [] && $next !== null && $next <= $today) {
                $locked->forceFill(['next_due_on' => $next])->save();
            } else {
                $locked->forceFill([
                    'next_due_on' => $next,
                    'last_error' => $counts['failed'] > 0 ? 'Some occurrences could not be generated.' : null,
                ])->save();
            }

            return $counts;
        });
    }

    /**
     * @param  array<string, mixed>  $createInput
     */
    private function generateOccurrence(
        TeacherAssignmentSchedule $schedule,
        int $studentId,
        string $occurrenceOn,
        array $createInput,
        bool $isFirst,
    ): ?TeacherAssignment {
        $teacher = $schedule->teacher ?? User::query()->find($schedule->teacher_id);
        if (! $teacher instanceof User) {
            return null;
        }

        $occurrence = $this->claimOccurrence($schedule, $studentId, $occurrenceOn);
        if ($occurrence === null) {
            return TeacherAssignment::query()
                ->where('teacher_assignment_schedule_id', $schedule->id)
                ->where('occurrence_on', $occurrenceOn)
                ->whereHas('recipients', fn ($query) => $query->where('student_id', $studentId))
                ->first();
        }
        if ($occurrence->status === 'generated' && $occurrence->teacher_assignment_id) {
            return $occurrence->assignment;
        }

        $student = User::query()->find($studentId);
        if ($student === null || ! $this->access->allows($teacher, $student)) {
            $occurrence->forceFill([
                'status' => 'skipped',
                'last_error' => 'Student is archived or no longer authorised.',
            ])->save();

            return null;
        }

        try {
            $assignment = $this->assignments->create($teacher, array_merge($this->templateInput($schedule, $createInput), [
                'student_id' => $studentId,
                'due_at' => $occurrenceOn,
                'allow_duplicate' => true,
                'teacher_assignment_schedule_id' => (int) $schedule->id,
                'occurrence_on' => $occurrenceOn,
                'instruction_audio' => $isFirst ? ($createInput['instruction_audio'] ?? null) : null,
                'instruction_audio_duration_ms' => $isFirst ? ($createInput['instruction_audio_duration_ms'] ?? null) : null,
                'recitation_demo_audio' => $isFirst ? ($createInput['recitation_demo_audio'] ?? null) : null,
                'recitation_demo_audio_duration_ms' => $isFirst ? ($createInput['recitation_demo_audio_duration_ms'] ?? null) : null,
                'instruction_audio_asset_id' => $schedule->instruction_audio_asset_id,
                'recitation_demo_audio_asset_id' => $schedule->recitation_demo_audio_asset_id,
            ]));
            $occurrence->forceFill([
                'teacher_assignment_id' => $assignment->id,
                'status' => 'generated',
                'last_error' => null,
            ])->save();

            return $assignment;
        } catch (\Throwable $error) {
            $occurrence->forceFill([
                'status' => 'failed',
                'last_error' => mb_substr($error->getMessage(), 0, 500),
            ])->save();
            report($error);

            return null;
        }
    }

    private function claimOccurrence(
        TeacherAssignmentSchedule $schedule,
        int $studentId,
        string $occurrenceOn,
    ): ?TeacherAssignmentScheduleOccurrence {
        $existing = TeacherAssignmentScheduleOccurrence::query()
            ->where('teacher_assignment_schedule_id', $schedule->id)
            ->where('student_id', $studentId)
            ->whereDate('occurrence_on', $occurrenceOn)
            ->first();
        if ($existing !== null) {
            if (in_array($existing->status, ['generated', 'skipped'], true)) {
                return null;
            }

            return $existing;
        }

        try {
            $row = new TeacherAssignmentScheduleOccurrence;
            $row->forceFill([
                'teacher_assignment_schedule_id' => $schedule->id,
                'student_id' => $studentId,
                'occurrence_on' => $occurrenceOn,
                'status' => 'pending',
            ])->save();

            return $row;
        } catch (QueryException) {
            return TeacherAssignmentScheduleOccurrence::query()
                ->where('teacher_assignment_schedule_id', $schedule->id)
                ->where('student_id', $studentId)
                ->whereDate('occurrence_on', $occurrenceOn)
                ->first();
        }
    }

    /**
     * @param  array<string, mixed>  $createInput
     * @return array<string, mixed>
     */
    private function templateInput(TeacherAssignmentSchedule $schedule, array $createInput): array
    {
        return [
            'kind' => $createInput['kind'] ?? $schedule->kind,
            'hifz_category' => $createInput['hifz_category'] ?? $schedule->hifz_category,
            'activity' => $createInput['activity'] ?? $schedule->activity,
            'recording_required' => $createInput['recording_required'] ?? $schedule->recording_required,
            'title' => $createInput['title'] ?? $schedule->title,
            'surah_number' => $createInput['surah_number'] ?? $schedule->surah_number,
            'ayah_start' => $createInput['ayah_start'] ?? $schedule->ayah_start,
            'ayah_end' => $createInput['ayah_end'] ?? $schedule->ayah_end,
            'repetition_target' => $createInput['repetition_target'] ?? $schedule->repetition_target,
            'priority' => $createInput['priority'] ?? $schedule->priority,
            'feedback' => $createInput['feedback'] ?? $schedule->feedback,
            'session_settings' => $createInput['session_settings'] ?? $schedule->session_settings,
            'source_ai_recite_attempt_id' => $createInput['source_ai_recite_attempt_id'] ?? $schedule->source_ai_recite_attempt_id,
        ];
    }

    private function refreshScheduleAudio(TeacherAssignmentSchedule $schedule, TeacherAssignment $assignment): void
    {
        $schedule->forceFill([
            'instruction_audio_asset_id' => $assignment->instruction_audio_asset_id,
            'recitation_demo_audio_asset_id' => $assignment->recitation_demo_audio_asset_id,
            'kind' => $assignment->kind instanceof \App\Enums\AssignmentKind ? $assignment->kind->value : (string) $assignment->kind,
            'activity' => $assignment->activity,
            'recording_required' => (bool) $assignment->recording_required,
            'hifz_category' => $assignment->hifz_category,
        ])->save();
    }

    private function ownedSchedule(User $teacher, TeacherAssignmentSchedule $schedule): TeacherAssignmentSchedule
    {
        TeacherFeatures::abortUnlessEnabled();
        $this->assertTeacher($teacher);
        abort_unless(
            (int) $schedule->teacher_id === (int) $teacher->id
            && (int) $schedule->organisation_id === (int) $teacher->organisation_id,
            404
        );

        return $schedule;
    }

    private function assertTeacher(User $teacher): void
    {
        if (! $teacher->isTeacher() || $teacher->organisation_id === null) {
            throw ValidationException::withMessages([
                'teacher' => 'Only a teacher can assign practice.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return Collection<int, int>
     */
    private function requestedStudentIds(array $input): Collection
    {
        $ids = [];
        if (isset($input['student_ids']) && is_array($input['student_ids'])) {
            foreach ($input['student_ids'] as $id) {
                $ids[] = (int) $id;
            }
        }
        if (isset($input['student_id'])) {
            $ids[] = (int) $input['student_id'];
        }

        return collect($ids)->filter(fn (int $id) => $id > 0)->unique()->values();
    }

    private function dateOnlyFromDue(mixed $due): string
    {
        $value = trim((string) $due);
        if (AppDateTime::isDateOnlyString($value)) {
            return $value;
        }
        if ($value === '') {
            throw ValidationException::withMessages([
                'due_at' => 'Choose a due date for this assignment.',
            ]);
        }

        return Carbon::parse($value)->toDateString();
    }

    /**
     * @param  list<int>  $weekdays
     */
    private function nextUngeneratedOnOrAfter(
        TeacherAssignmentSchedule $schedule,
        string $frequency,
        array $weekdays,
        string $from,
        ?string $endsOn,
    ): ?string {
        $studentCount = TeacherAssignmentScheduleStudent::query()
            ->where('teacher_assignment_schedule_id', $schedule->id)
            ->count();
        $next = AssignmentRecurrence::nextOnOrAfter($frequency, $weekdays, $from, $endsOn);
        for ($i = 0; $next !== null && $i < 370; $i++) {
            $claimed = TeacherAssignmentScheduleOccurrence::query()
                ->where('teacher_assignment_schedule_id', $schedule->id)
                ->whereDate('occurrence_on', $next)
                ->count();
            if ($studentCount === 0 || $claimed < $studentCount) {
                return $next;
            }
            $next = AssignmentRecurrence::nextAfter($frequency, $weekdays, $next, $endsOn);
        }

        return $next;
    }

    private function todayInTimezone(string $timezone, ?Carbon $now = null): string
    {
        return ($now ?? now())->copy()->timezone(AppDateTime::resolveTimezone($timezone))->toDateString();
    }

    private function nullableText(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
