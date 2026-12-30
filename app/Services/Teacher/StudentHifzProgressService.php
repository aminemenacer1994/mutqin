<?php

namespace App\Services\Teacher;

use App\Enums\AssignmentStatus;
use App\Enums\TeacherNoteKind;
use App\Models\AiReciteAttempt;
use App\Models\MemorisationProgress;
use App\Models\MemorisationWeakSpot;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherNote;
use App\Models\TeacherWordCoaching;
use App\Models\TeacherRecitationAssessment;
use App\Models\TeacherRecitationReview;
use App\Models\User;
use App\Services\Learning\ProgressOverviewService;
use App\Services\Learning\StudentRecitationImprovementService;
use App\Services\Learning\StudentAiFeedbackService;
use App\Services\Learning\StudentWeeklyLearningSummaryService;
use App\Services\Performance\StudentLearnerPerformanceService;
use App\Support\ComparableWordingAttemptQuery;
use App\Support\QuranMetadata;
use App\Support\RecitationAlignmentStatus;
use App\Support\ScoredAttemptIdentity;
use App\Support\SmartRevisionSettings;
use App\Support\TeacherTajweedFocus;
use Illuminate\Support\Carbon;

/**
 * Memorisation coverage comes only from memorisation_progress rows.
 * AI wording match is reported separately and is never a Tajweed grade.
 */
class StudentHifzProgressService
{
    public const RECENT_DAYS = 14;

    /** Teacher-confirmed weak spots need at least this many linked attempts. */
    public const WEAK_SPOT_MIN_EVIDENCE = 2;

    /**
     * @return array<string, mixed>
     */
    public function forProfile(User $teacher, User $student): array
    {
        $coverage = $this->coverage($student);
        $validated = $this->validatedMemorisation($teacher, $student);
        $lessons = $this->lessons($teacher, $student);
        $weak = $this->confirmedWeak($student);

        return [
            'coverage' => $this->publicCoverage($coverage),
            'validated_memorisation' => $validated,
            'wording_match' => $this->wordingTrend($student, null, null, $teacher, true),
            'lessons' => $lessons,
            'weak_passages' => $weak,
            'next' => $this->nextActivity($coverage, $weak),
            'last_practice_at' => $lessons['last_completed_at'],
        ];
    }

    /**
     * Read-only progress snapshot for an authorised guardian (no teacher scope).
     *
     * @return array<string, mixed>
     */
    public function forGuardian(User $student, Carbon $from, Carbon $to): array
    {
        return [
            'coverage' => $this->publicCoverage($this->coverage($student)),
            'wording_match' => $this->wordingTrend($student, $from, $to),
            'weak_passages' => $this->confirmedWeak($student),
            'recurring_mistakes' => app(TeacherWordCoachingService::class)->recurringForLearner($student, $from, $to),
            'validated_memorisation' => $this->validatedMemorisationForStudent($student),
        ];
    }

    /**
     * Week, month and quarter use the same inclusive window as the student progress chart.
     *
     * @return array{window: string, days: int, from: Carbon, to: Carbon}
     */
    public function periodBounds(string $window, ?string $timezone = null): array
    {
        $window = match ($window) {
            'day' => 'day',
            'week' => 'week',
            'quarter' => 'quarter',
            default => 'month',
        };
        $days = match ($window) {
            'day' => 1,
            'week' => 7,
            'quarter' => 90,
            default => 30,
        };
        $now = $timezone ? now($timezone) : now();

        return [
            'window' => $window,
            'days' => $days,
            'from' => $now->copy()->subDays($days - 1)->startOfDay(),
            'to' => $now->copy()->endOfDay(),
        ];
    }

    /**
     * Student progress snapshot. Counts come from the same services as teacher and parent views.
     *
     * @return array<string, mixed>
     */
    /**
     * Compact Hifz summary for the student My Learning sidebar (no teacher scope).
     *
     * @return array<string, mixed>
     */
    public function forMyLearningPane(User $student): array
    {
        $coverage = $this->publicCoverage($this->coverage($student));
        $validated = $this->validatedMemorisationForStudent($student);

        return [
            'coverage' => $coverage,
            'validated_memorisation' => $validated,
            'empty' => ((int) ($coverage['memorised_ayahs'] ?? 0)) === 0
                && ((int) ($validated['validated_ayahs'] ?? 0)) === 0
                && empty($coverage['new_memorisation']['items'] ?? [])
                && empty($coverage['recent_revision']['items'] ?? [])
                && empty($coverage['older_revision']['items'] ?? []),
        ];
    }

    public function forLearner(User $student, string $window = 'month', ?Carbon $from = null, ?Carbon $to = null): array
    {
        if ($from !== null && $to !== null && $window === 'custom') {
            $days = \App\Support\CalendarDaySpan::inclusive($from, $to);
            $bounds = [
                'window' => 'custom',
                'days' => $days,
                'from' => $from,
                'to' => $to,
            ];
        } else {
            $bounds = $this->periodBounds($window);
            $from = $bounds['from'];
            $to = $bounds['to'];
            $window = $bounds['window'];
        }
        $coverage = $this->coverage($student);
        $practice = (new ProgressOverviewService)->build($student, $bounds['days'], [], [], $from, $to);
        $weakUnlocked = app(\App\Services\Billing\EntitlementService::class)->can($student, 'weak_ayahs');
        $weakPassages = $this->confirmedWeak($student);

        $performance = app(StudentLearnerPerformanceService::class)->build(
            $student,
            $from,
            $to,
            $window,
            $weakPassages,
        );

        return [
            'window' => $bounds['window'],
            'period_days' => $bounds['days'],
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'overview' => [
                'practice' => $practice['metrics'],
                'assignments' => $this->assignmentCompletion($student, $from, $to),
            ],
            'memorisation' => [
                'coverage' => $this->publicCoverage($coverage),
                'validated_memorisation' => $this->validatedMemorisationForStudent($student),
                'newly_memorised_ayahs' => $this->countNewlyMemorised($coverage['rows'], $from, $to),
            ],
            'recitation' => [
                'wording_match' => $this->wordingTrend($student, $from, $to),
                'improvement' => app(StudentRecitationImprovementService::class)->build($student, $from, $to),
                'teacher_assessments' => $this->learnerTeacherAssessments($student, $from, $to),
            ],
            'improve' => [
                'weak_passages' => $weakPassages,
                'weak_areas_locked' => ! $weakUnlocked,
                'recurring_mistakes' => app(TeacherWordCoachingService::class)->recurringForLearner($student, $from, $to),
                'corrected_mistakes' => $performance['mistakes']['corrected'] ?? [],
                'ai_revision' => $weakUnlocked
                    ? app(StudentAiFeedbackService::class)->repeatedAyahs($student)
                    : ['items' => [], 'locked' => true],
            ],
            'feedback' => $this->learnerFeedback($student, $from, $to),
            'performance' => $performance,
            'weekly_learning_summary' => app(StudentWeeklyLearningSummaryService::class)->build($student),
        ];
    }

    /**
     * Assignments due in the window. Completion percent is omitted when nothing was due.
     *
     * @return array<string, mixed>
     */
    public function assignmentCompletion(User $student, ?Carbon $from, ?Carbon $to, ?int $teacherId = null): array
    {
        $due = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->whereHas('assignment', function ($query) use ($teacherId, $from, $to) {
                $query->whereNotNull('due_at');
                if ($teacherId) {
                    $query->where('teacher_id', $teacherId);
                }
                if ($from) {
                    $query->where('due_at', '>=', $from);
                }
                if ($to) {
                    $query->where('due_at', '<=', $to);
                }
            })
            ->with('assignment:id,surah_number,ayah_start,ayah_end,due_at,activity,hifz_category')
            ->get();

        $completed = 0;
        $missed = 0;
        $submitted = 0;
        $items = [];
        foreach ($due as $recipient) {
            $status = $recipient->status instanceof AssignmentStatus
                ? $recipient->status->value
                : (string) $recipient->status;
            $dueAt = $recipient->assignment?->due_at;
            if ($status === AssignmentStatus::Completed->value) {
                $completed++;
            } elseif ($status === AssignmentStatus::AwaitingConfirmation->value) {
                $submitted++;
            } elseif ($dueAt !== null && $dueAt->isPast()) {
                $missed++;
            }
            if (count($items) < 6 && $recipient->assignment !== null) {
                $items[] = [
                    'id' => (int) $recipient->id,
                    'label' => $this->passageLabel(
                        (int) $recipient->assignment->surah_number,
                        (int) $recipient->assignment->ayah_start,
                        (int) ($recipient->assignment->ayah_end ?: $recipient->assignment->ayah_start),
                    ),
                    'activity' => (string) $recipient->assignment->activity,
                    'hifz_category' => $recipient->assignment->hifz_category,
                    'status' => $status,
                    'due_at' => $dueAt?->toIso8601String(),
                ];
            }
        }
        $dueCount = $due->count();

        return [
            'due' => $dueCount,
            'completed' => $completed,
            'missed' => $missed,
            'submitted' => $submitted,
            'completion_percent' => $dueCount > 0 ? (int) round(100 * $completed / $dueCount) : null,
            'denominator' => 'tasks_due',
            'items' => $items,
        ];
    }

    /**
     * Class totals use the same memorised / in-progress buckets as the student list.
     *
     * @param  array<int, array<string, mixed>>  $metrics
     * @return array<string, mixed>
     */
    public function classSummary(array $metrics): array
    {
        $memorised = 0;
        $learning = 0;
        $withMemorised = 0;
        foreach ($metrics as $row) {
            $memorisedAyahs = (int) ($row['memorised_ayahs'] ?? 0);
            $memorised += $memorisedAyahs;
            $learning += (int) ($row['learning_ayahs'] ?? 0);
            if ($memorisedAyahs > 0) {
                $withMemorised++;
            }
        }

        return [
            'source' => 'memorisation_progress',
            'counting' => 'sum_of_student_ayahs',
            'students' => count($metrics),
            'students_with_memorised_ayahs' => $withMemorised,
            'memorised_ayahs' => $memorised,
            'in_progress_ayahs' => $learning,
            'mushaf_ayahs' => QuranMetadata::totalAyahCount(),
        ];
    }

    /**
     * Distinct Mushaf ayahs across the class. This is not the summed student total.
     *
     * @param  list<int>  $studentIds
     */
    public function uniqueMemorisedAyahs(array $studentIds): int
    {
        if ($studentIds === []) {
            return 0;
        }

        return MemorisationProgress::query()
            ->whereIn('user_id', $studentIds)
            ->whereIn('status', ['memorised', 'mastered'])
            ->get(['surah_number', 'ayah_number'])
            ->unique(fn (MemorisationProgress $row) => (int) $row->surah_number.':'.(int) $row->ayah_number)
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    public function period(User $teacher, User $student, ?Carbon $from, ?Carbon $to): array
    {
        $coverage = $this->coverage($student);
        $tasks = $this->assignmentCompletion($student, $from, $to, (int) $teacher->id);
        unset($tasks['items']);

        $reviewed = 0;
        foreach ($coverage['rows'] as $row) {
            if (! $row['memorised'] || $row['last_review_at'] === null) {
                continue;
            }
            $at = Carbon::parse($row['last_review_at']);
            if (($from === null || $at->gte($from)) && ($to === null || $at->lte($to))) {
                $reviewed++;
            }
        }

        $newlyMemorised = $this->countNewlyMemorised($coverage['rows'], $from, $to);

        $wording = $this->wordingTrend($student, $from, $to, $teacher, true);
        $reviewedAttempts = $this->teacherApprovedAttempts($teacher, $student, $from, $to);
        $recurring = $this->progressDifficulties($teacher, $student, $from, $to, $reviewedAttempts);
        $latestReviewed = $this->latestReviewedWording($reviewedAttempts);

        return [
            'from' => $from?->toDateString(),
            'to' => $to?->toDateString(),
            'coverage' => $this->publicCoverage($coverage),
            'tasks' => $tasks,
            'revision' => [
                'reviewed_ayahs' => $reviewed,
                'memorised_ayahs' => $coverage['memorised_ayahs'],
                'percent' => $coverage['memorised_ayahs'] > 0
                    ? (int) round(100 * $reviewed / $coverage['memorised_ayahs'])
                    : null,
                'denominator' => 'memorised_ayahs',
            ],
            'newly_memorised_ayahs' => $newlyMemorised,
            'newly_validated_ayahs' => $this->countNewlyValidatedAyahs($teacher, $student, $from, $to),
            'wording' => $wording,
            'latest_reviewed_wording' => $latestReviewed,
            'recent_assessments' => $this->recentAssessments($reviewedAttempts),
            'improvement' => app(StudentRecitationImprovementService::class)->build($student, $from, $to),
            'recurring_mistakes' => array_slice($recurring, 0, 8),
            'recurring_mistake_count' => count($recurring),
            'corrected_mistakes' => $this->correctedMistakesInPeriod($student, $from, $to),
            'submissions' => $this->submissions($teacher, $student, $from, $to),
            'reviews' => $this->reviews($teacher, $student, $from, $to),
            'summary' => [
                'completed' => (int) ($tasks['completed'] ?? 0),
                'assigned' => (int) ($tasks['due'] ?? 0),
                'assigned_available' => ((int) ($tasks['due'] ?? 0)) > 0,
                'latest_reviewed_wording_percent' => $latestReviewed['percent'],
                'wording_available' => $latestReviewed['percent'] !== null,
                'comparable' => ((int) ($wording['comparable_passages'] ?? 0)) > 0,
                'sample_count' => (int) ($wording['sample_count'] ?? 0),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function coverage(User $student): array
    {
        $cutoff = now()->subDays(self::RECENT_DAYS);
        $records = MemorisationProgress::query()
            ->where('user_id', $student->id)
            ->orderBy('surah_number')
            ->orderBy('ayah_number')
            ->get(['surah_number', 'ayah_number', 'status', 'metadata', 'completed_at', 'updated_at']);

        $collapsed = [];
        foreach ($records as $record) {
            $key = (int) $record->surah_number.':'.(int) $record->ayah_number;
            $collapsed[$key] = isset($collapsed[$key])
                ? $this->preferProgressRow($collapsed[$key], $record)
                : $record;
        }

        $rows = [];
        $lastProgress = null;
        foreach ($collapsed as $record) {
            $meta = is_array($record->metadata) ? $record->metadata : [];
            $reviewAt = isset($meta['last_review_at']) && trim((string) $meta['last_review_at']) !== ''
                ? (string) $meta['last_review_at']
                : null;
            $status = (string) $record->status;
            $memorised = in_array($status, ['memorised', 'mastered'], true);
            $updated = $record->updated_at?->toIso8601String();
            if ($updated !== null && ($lastProgress === null || $updated > $lastProgress)) {
                $lastProgress = $updated;
            }
            $rows[] = [
                'surah_number' => (int) $record->surah_number,
                'ayah_number' => (int) $record->ayah_number,
                'status' => $status,
                'memorised' => $memorised,
                'mastered' => $status === 'mastered',
                'learning' => $status === 'learning',
                'reviewing' => $status === 'reviewing',
                'last_review_at' => $reviewAt,
                'recent_review' => $memorised && $reviewAt !== null && Carbon::parse($reviewAt)->gte($cutoff),
                'completed_at' => $record->completed_at?->toIso8601String(),
            ];
        }
        usort($rows, fn (array $a, array $b) => [$a['surah_number'], $a['ayah_number']] <=> [$b['surah_number'], $b['ayah_number']]);

        $memorisedRows = array_values(array_filter($rows, fn (array $row) => $row['memorised']));
        $learningRows = array_values(array_filter($rows, fn (array $row) => $row['learning']));
        $reviewingRows = array_values(array_filter($rows, fn (array $row) => $row['reviewing']));
        $recentRows = array_values(array_filter($memorisedRows, fn (array $row) => $row['recent_review']));
        $recentKeys = [];
        foreach ($recentRows as $row) {
            $recentKeys[$row['surah_number'].':'.$row['ayah_number']] = true;
        }
        $olderRows = array_values(array_filter(
            $memorisedRows,
            fn (array $row) => $row['last_review_at'] !== null
                && ! isset($recentKeys[$row['surah_number'].':'.$row['ayah_number']])
        ));
        $mushaf = QuranMetadata::totalAyahCount();
        $memorisedCount = count($memorisedRows);

        return [
            'source' => 'memorisation_progress',
            'recent_days' => self::RECENT_DAYS,
            'mushaf_ayahs' => $mushaf,
            'memorised_ayahs' => $memorisedCount,
            'mastered_ayahs' => count(array_filter($memorisedRows, fn (array $row) => $row['mastered'])),
            'learning_ayahs' => count($learningRows),
            'reviewing_ayahs' => count($reviewingRows),
            'coverage_percent' => $mushaf > 0 ? round(100 * $memorisedCount / $mushaf, 1) : 0,
            'ranges' => $this->limitRanges($this->ranges($memorisedRows)),
            'new_memorisation' => $this->limitRanges($this->ranges($learningRows)),
            'recent_revision' => $this->limitRanges($this->ranges($recentRows)),
            'older_revision' => $this->limitRanges($this->ranges($olderRows)),
            'last_progress_at' => $lastProgress,
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $coverage
     * @return array<string, mixed>
     */
    private function publicCoverage(array $coverage): array
    {
        unset($coverage['rows']);

        return $coverage;
    }

    /**
     * Teacher-approved Sabaq is the only source presented as validated
     * memorisation. AI-derived memorisation_progress remains visible as a
     * learning record, but is intentionally not included here.
     *
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>
     */
    private function validatedMemorisationForStudent(User $student): array
    {
        $recipients = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->where('status', AssignmentStatus::Completed->value)
            ->whereHas('assignment', function ($query) {
                $query->where('hifz_category', 'sabaq')
                    ->where(function ($activity) {
                        $activity->where('activity', 'hifz')
                            ->orWhere(function ($legacy) {
                                $legacy->whereNull('activity')
                                    ->whereIn('kind', ['practice', 'ai_recite']);
                            });
                    });
            })
            ->with('assignment:id,surah_number,ayah_start,ayah_end,activity,hifz_category')
            ->orderBy('completed_at')
            ->get();

        $ayahs = [];
        $latest = null;
        foreach ($recipients as $recipient) {
            $assignment = $recipient->assignment;
            if ($assignment === null) {
                continue;
            }
            $completedAt = $recipient->completed_at?->toIso8601String();
            if ($completedAt !== null && ($latest === null || $completedAt > $latest)) {
                $latest = $completedAt;
            }
            foreach ($this->validatedAyahRows($assignment, $completedAt) as $key => $row) {
                $previous = $ayahs[$key]['last_review_at'] ?? null;
                $row['last_review_at'] = $completedAt !== null && ($previous === null || $completedAt > $previous)
                    ? $completedAt
                    : $previous;
                $ayahs[$key] = $row;
            }
        }
        $rows = array_values($ayahs);
        usort($rows, fn (array $a, array $b) => [$a['surah_number'], $a['ayah_number']] <=> [$b['surah_number'], $b['ayah_number']]);

        return [
            'source' => 'teacher_approved_assignments',
            'validated_ayahs' => count($rows),
            'ranges' => $this->limitRanges($this->ranges($rows)),
            'last_validated_at' => $latest,
            'empty' => $rows === [],
        ];
    }

    private function validatedMemorisation(User $teacher, User $student): array
    {
        $recipients = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->where('status', AssignmentStatus::Completed->value)
            ->whereHas('assignment', function ($query) use ($teacher) {
                $query->where('teacher_id', $teacher->id)
                    ->where('hifz_category', 'sabaq')
                    ->where(function ($activity) {
                        $activity->where('activity', 'hifz')
                            ->orWhere(function ($legacy) {
                                $legacy->whereNull('activity')
                                    ->whereIn('kind', ['practice', 'ai_recite']);
                            });
                    });
            })
            ->with('assignment:id,surah_number,ayah_start,ayah_end,activity,hifz_category')
            ->orderBy('completed_at')
            ->get();

        $ayahs = [];
        $latest = null;
        foreach ($recipients as $recipient) {
            $assignment = $recipient->assignment;
            if ($assignment === null) {
                continue;
            }
            $completedAt = $recipient->completed_at?->toIso8601String();
            if ($completedAt !== null && ($latest === null || $completedAt > $latest)) {
                $latest = $completedAt;
            }
            foreach ($this->validatedAyahRows($assignment, $completedAt) as $key => $row) {
                $previous = $ayahs[$key]['last_review_at'] ?? null;
                $row['last_review_at'] = $completedAt !== null && ($previous === null || $completedAt > $previous)
                    ? $completedAt
                    : $previous;
                $ayahs[$key] = $row;
            }
        }
        $rows = array_values($ayahs);
        usort($rows, fn (array $a, array $b) => [$a['surah_number'], $a['ayah_number']] <=> [$b['surah_number'], $b['ayah_number']]);

        return [
            'source' => 'teacher_approved_assignments',
            'validated_ayahs' => count($rows),
            'ranges' => $this->limitRanges($this->ranges($rows)),
            'last_validated_at' => $latest,
            'empty' => $rows === [],
        ];
    }

    /**
     * A completed lesson with no stored end still validates its starting ayah.
     *
     * @return array<string, array{surah_number: int, ayah_number: int, last_review_at: ?string}>
     */
    private function validatedAyahRows(TeacherAssignment $assignment, ?string $completedAt): array
    {
        $start = (int) $assignment->ayah_start;
        $end = (int) $assignment->ayah_end;
        if ($start < 1) {
            return [];
        }
        if ($end < $start) {
            $end = $start;
        }

        $rows = [];
        for ($ayah = $start; $ayah <= $end; $ayah++) {
            $key = (int) $assignment->surah_number.':'.$ayah;
            $rows[$key] = [
                'surah_number' => (int) $assignment->surah_number,
                'ayah_number' => $ayah,
                'last_review_at' => $completedAt,
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function lessons(User $teacher, User $student): array
    {
        $recipients = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->with('assignment:id,surah_number,ayah_start,ayah_end,activity,hifz_category,due_at')
            ->get();

        $completed = 0;
        $pending = 0;
        $overdue = 0;
        $revisionDue = 0;
        $upcomingLessons = 0;
        $lastCompleted = null;
        $next = null;
        foreach ($recipients as $recipient) {
            $status = $recipient->status instanceof AssignmentStatus
                ? $recipient->status->value
                : (string) $recipient->status;
            if ($status === AssignmentStatus::Completed->value) {
                $completed++;
                $at = $recipient->completed_at?->toIso8601String();
                if ($at !== null && ($lastCompleted === null || $at > $lastCompleted)) {
                    $lastCompleted = $at;
                }

                continue;
            }
            $pending++;
            $due = $recipient->assignment?->due_at?->toIso8601String();
            if ($recipient->assignment?->due_at?->copy()->endOfDay()->isPast()) {
                $overdue++;
            }
            if ($recipient->assignment?->hifz_category === 'sabaq') {
                $upcomingLessons++;
            } elseif (in_array($recipient->assignment?->hifz_category, ['sabqi', 'manzil'], true)
                && $recipient->assignment?->due_at?->copy()->endOfDay()->lte(now()->endOfDay())) {
                $revisionDue++;
            }
            if ($next === null || ($due !== null && ($next['due_at'] === null || $due < $next['due_at']))) {
                $next = $this->presentLesson($recipient, $due);
            }
        }

        return [
            'completed' => $completed,
            'pending' => $pending,
            'total' => $completed + $pending,
            'overdue' => $overdue,
            'upcoming_lessons' => $upcomingLessons,
            'revision_due' => $revisionDue,
            'last_completed_at' => $lastCompleted,
            'next' => $next,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentLesson(TeacherAssignmentRecipient $recipient, ?string $due): array
    {
        $assignment = $recipient->assignment;
        $surah = (int) ($assignment->surah_number ?? 0);
        $start = (int) ($assignment->ayah_start ?? 0);
        $end = (int) ($assignment->ayah_end ?: $start);

        return [
            'recipient_id' => (int) $recipient->id,
            'label' => trim(QuranMetadata::name($surah).' · '.$start.($end !== $start ? '–'.$end : '')),
            'activity' => $assignment?->activity,
            'hifz_category' => $assignment?->hifz_category,
            'due_at' => $due,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function confirmedWeak(User $student): array
    {
        return MemorisationWeakSpot::query()
            ->where('user_id', $student->id)
            ->where('status', MemorisationWeakSpot::STATUS_ACTIVE)
            ->where('teacher_review_status', MemorisationWeakSpot::REVIEW_CONFIRMED)
            ->where('affected_attempt_count', '>=', SmartRevisionSettings::minWeakSpotAttempts())
            ->orderByDesc('affected_attempt_count')
            ->limit(8)
            ->get()
            ->map(fn (MemorisationWeakSpot $spot) => [
                'id' => (int) $spot->id,
                'surah_number' => (int) $spot->surah_number,
                'ayah_number' => (int) $spot->ayah_number,
                'label' => QuranMetadata::name((int) $spot->surah_number).' · '.(int) $spot->ayah_number,
                'count' => (int) $spot->affected_attempt_count,
                'source' => 'teacher_confirmed',
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $coverage
     * @param  list<array<string, mixed>>  $weak
     * @return array<string, mixed>|null
     */
    private function nextActivity(array $coverage, array $weak): ?array
    {
        if ($weak !== []) {
            $spot = $weak[0];
            $match = null;
            foreach ($coverage['rows'] ?? [] as $row) {
                if ($row['surah_number'] === $spot['surah_number'] && $row['ayah_number'] === $spot['ayah_number']) {
                    $match = $row;
                    break;
                }
            }
            $category = ($match && $match['memorised'] && ! $match['recent_review']) ? 'manzil' : 'sabqi';

            return [
                'source' => 'teacher_confirmed',
                'activity' => 'revision',
                'hifz_category' => $category,
                'surah_number' => $spot['surah_number'],
                'ayah_start' => $spot['ayah_number'],
                'ayah_end' => $spot['ayah_number'],
                'label' => $spot['label'],
            ];
        }

        $reviewing = $coverage['rows'] ?? [];
        foreach ($reviewing as $row) {
            if (! $row['reviewing']) {
                continue;
            }

            return [
                'source' => 'reviewing_progress',
                'activity' => 'revision',
                'hifz_category' => 'sabqi',
                'surah_number' => $row['surah_number'],
                'ayah_start' => $row['ayah_number'],
                'ayah_end' => $row['ayah_number'],
                'label' => QuranMetadata::name($row['surah_number']).' · '.$row['ayah_number'],
            ];
        }

        foreach ($coverage['rows'] ?? [] as $row) {
            if (! $row['learning']) {
                continue;
            }

            return [
                'source' => 'learning_progress',
                'activity' => 'hifz',
                'hifz_category' => 'sabaq',
                'surah_number' => $row['surah_number'],
                'ayah_start' => $row['ayah_number'],
                'ayah_end' => $row['ayah_number'],
                'label' => QuranMetadata::name($row['surah_number']).' · '.$row['ayah_number'],
            ];
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function wordingTrend(
        User $student,
        ?Carbon $from,
        ?Carbon $to,
        ?User $teacher = null,
        bool $reviewedOnly = false,
    ): array {
        $attempts = app(ComparableWordingAttemptQuery::class)->eligibleAttempts($student, $from, $to);
        if ($reviewedOnly && $teacher instanceof User) {
            $approved = $this->teacherApprovedAttemptIds($teacher, $student, $attempts);
            $attempts = $attempts->filter(fn (AiReciteAttempt $attempt) => $approved->contains((int) $attempt->id))->values();
        }

        $groups = [];
        $sampleCount = 0;
        foreach ($attempts as $attempt) {
            $range = ComparableWordingAttemptQuery::attemptRange($attempt);
            $key = ComparableWordingAttemptQuery::groupKey($attempt);
            if ($key === null || $attempt->accuracy_percent === null) {
                continue;
            }
            $sampleCount++;
            $groups[$key] ??= [
                'key' => $key,
                'surah_number' => $range['surah'],
                'ayah_start' => $range['from'],
                'ayah_end' => $range['to'],
                'label' => QuranMetadata::name($range['surah']).' · '.$range['from'].($range['to'] !== $range['from'] ? '–'.$range['to'] : ''),
                'scores' => [],
            ];
            $groups[$key]['scores'][] = [
                'value' => (float) $attempt->accuracy_percent,
                'at' => $attempt->created_at?->toIso8601String(),
                'attempt_id' => (int) $attempt->id,
            ];
        }

        $passages = [];
        $up = 0;
        $down = 0;
        foreach ($groups as $group) {
            if (count($group['scores']) < 2) {
                continue;
            }
            $first = $group['scores'][0];
            $last = $group['scores'][count($group['scores']) - 1];
            $firstValue = is_array($first) ? (float) ($first['value'] ?? 0) : (float) $first;
            $lastValue = is_array($last) ? (float) ($last['value'] ?? 0) : (float) $last;
            $delta = round($lastValue - $firstValue, 1);
            $direction = $delta > 0 ? 'up' : ($delta < 0 ? 'down' : 'steady');
            if ($direction === 'up') {
                $up++;
            } elseif ($direction === 'down') {
                $down++;
            }
            $passages[] = [
                'key' => $group['key'],
                'label' => $group['label'],
                'checks' => count($group['scores']),
                'first' => round($firstValue, 1),
                'latest' => round($lastValue, 1),
                'delta' => $delta,
                'direction' => $direction,
                'first_at' => is_array($first) ? ($first['at'] ?? null) : null,
                'latest_at' => is_array($last) ? ($last['at'] ?? null) : null,
                'scores' => array_map(static function ($score): array {
                    $point = is_array($score) ? $score : ['value' => $score];

                    return [
                        'value' => round((float) ($point['value'] ?? 0), 1),
                        'at' => $point['at'] ?? null,
                        'attempt_id' => isset($point['attempt_id']) ? (int) $point['attempt_id'] : null,
                    ];
                }, array_slice($group['scores'], -12)),
            ];
        }

        $direction = 'insufficient';
        if ($passages !== []) {
            if ($up > 0 && $down === 0) {
                $direction = 'improving';
            } elseif ($down > 0 && $up === 0) {
                $direction = 'slipping';
            } elseif ($up > 0 && $down > 0) {
                $direction = 'mixed';
            } else {
                $direction = 'steady';
            }
        }

        return [
            'source' => 'ai_word_match',
            'is_tajweed' => false,
            'teacher_reviewed_only' => $reviewedOnly,
            'direction' => $direction,
            'comparable_passages' => count($passages),
            'sample_count' => $sampleCount,
            'insufficient' => $passages === [],
            'passages' => array_slice($passages, 0, 6),
        ];
    }

    /**
     * Teacher-approved recitations: reviewed, assessed, or assignment completed.
     *
     * @param  \Illuminate\Support\Collection<int, AiReciteAttempt>  $attempts
     * @return \Illuminate\Support\Collection<int, int>
     */
    private function teacherApprovedAttemptIds(User $teacher, User $student, $attempts)
    {
        $ids = $attempts->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return collect();
        }

        $fromReviews = TeacherRecitationReview::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->where('status', TeacherRecitationReview::REVIEWED)
            ->whereIn('ai_recite_attempt_id', $ids)
            ->pluck('ai_recite_attempt_id');

        $fromAssessments = TeacherRecitationAssessment::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->whereIn('ai_recite_attempt_id', $ids)
            ->pluck('ai_recite_attempt_id');

        $fromApprovals = $attempts
            ->filter(function (AiReciteAttempt $attempt) use ($teacher) {
                $recipient = $attempt->assignmentRecipient;
                if ($recipient === null) {
                    return false;
                }
                if ((int) ($recipient->assignment?->teacher_id ?? 0) !== (int) $teacher->id) {
                    return false;
                }
                $status = $recipient->status instanceof AssignmentStatus
                    ? $recipient->status->value
                    : (string) $recipient->status;

                return $status === AssignmentStatus::Completed->value;
            })
            ->pluck('id');

        return $fromReviews->merge($fromAssessments)->merge($fromApprovals)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, AiReciteAttempt>
     */
    private function teacherApprovedAttempts(User $teacher, User $student, ?Carbon $from, ?Carbon $to)
    {
        $attempts = app(ComparableWordingAttemptQuery::class)->eligibleAttempts($student, $from, $to);
        $approved = $this->teacherApprovedAttemptIds($teacher, $student, $attempts);

        return $attempts->filter(fn (AiReciteAttempt $attempt) => $approved->contains((int) $attempt->id))->values();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, AiReciteAttempt>  $attempts
     * @return array{percent: int|null, at: string|null, attempt_id: int|null, source: string, is_tajweed: bool, teacher_reviewed: bool, label: string|null, surah_number: int|null, ayah_start: int|null, ayah_end: int|null}
     */
    private function latestReviewedWording($attempts): array
    {
        $latest = $attempts
            ->filter(fn (AiReciteAttempt $attempt) => $attempt->accuracy_percent !== null)
            ->sortBy(fn (AiReciteAttempt $attempt) => [
                $attempt->created_at?->getTimestamp() ?? 0,
                $attempt->id,
            ])
            ->last();

        if (! $latest instanceof AiReciteAttempt) {
            return [
                'percent' => null,
                'at' => null,
                'attempt_id' => null,
                'source' => 'ai_word_match',
                'is_tajweed' => false,
                'teacher_reviewed' => true,
                'label' => null,
                'surah_number' => null,
                'ayah_start' => null,
                'ayah_end' => null,
            ];
        }

        $range = $this->attemptPassage($latest);

        return [
            'percent' => (int) round((float) $latest->accuracy_percent),
            'at' => $latest->created_at?->toIso8601String(),
            'attempt_id' => (int) $latest->id,
            'source' => 'ai_word_match',
            'is_tajweed' => false,
            'teacher_reviewed' => true,
            'label' => $range['label'],
            'surah_number' => $range['surah_number'],
            'ayah_start' => $range['ayah_start'],
            'ayah_end' => $range['ayah_end'],
        ];
    }

    /**
     * Newest reviewed wording checks in the selected window.
     *
     * @param  \Illuminate\Support\Collection<int, AiReciteAttempt>  $attempts
     * @return list<array<string, mixed>>
     */
    private function recentAssessments($attempts): array
    {
        return $attempts
            ->filter(fn (AiReciteAttempt $attempt) => $attempt->accuracy_percent !== null)
            ->sortByDesc(fn (AiReciteAttempt $attempt) => [
                $attempt->created_at?->getTimestamp() ?? 0,
                $attempt->id,
            ])
            ->take(12)
            ->map(function (AiReciteAttempt $attempt) {
                $range = $this->attemptPassage($attempt);

                return [
                    'attempt_id' => (int) $attempt->id,
                    'percent' => (int) round((float) $attempt->accuracy_percent),
                    'at' => $attempt->created_at?->toIso8601String(),
                    'label' => $range['label'],
                    'surah_number' => $range['surah_number'],
                    'ayah_start' => $range['ayah_start'],
                    'ayah_end' => $range['ayah_end'],
                    'status' => 'reviewed',
                    'source' => 'ai_word_match',
                    'is_tajweed' => false,
                    'teacher_reviewed' => true,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{label: string|null, surah_number: int|null, ayah_start: int|null, ayah_end: int|null}
     */
    private function attemptPassage(AiReciteAttempt $attempt): array
    {
        $range = ComparableWordingAttemptQuery::attemptRange($attempt);
        $surah = (int) ($range['surah'] ?? 0);
        $from = (int) ($range['from'] ?? 0);
        $to = (int) ($range['to'] ?? $from);
        if ($surah < 1 || $from < 1) {
            return [
                'label' => null,
                'surah_number' => null,
                'ayah_start' => null,
                'ayah_end' => null,
            ];
        }

        $name = QuranMetadata::name($surah);
        $span = $to > $from ? $from.'–'.$to : (string) $from;

        return [
            'label' => trim($name.' · '.$span),
            'surah_number' => $surah,
            'ayah_start' => $from,
            'ayah_end' => max($from, $to),
        ];
    }

    /**
     * Recurring difficulties from teacher-approved evidence in the selected window.
     *
     * @param  \Illuminate\Support\Collection<int, AiReciteAttempt>  $reviewedAttempts
     * @return list<array<string, mixed>>
     */
    private function progressDifficulties(
        User $teacher,
        User $student,
        ?Carbon $from,
        ?Carbon $to,
        $reviewedAttempts,
    ): array {
        $groups = [];

        foreach (app(TeacherWordCoachingService::class)->recurringTeacherMistakes($teacher, $student, $from, $to) as $row) {
            if ((int) ($row['count'] ?? 0) < 2) {
                continue;
            }
            $ayah = (int) ($row['ayah'] ?? 0);
            $ayahStart = (int) ($row['ayah_start'] ?? $ayah);
            $ayahEnd = (int) ($row['ayah_end'] ?? $ayahStart);
            $groups[(string) $row['id']] = $row + [
                'ayah_start' => $ayahStart > 0 ? $ayahStart : $ayah,
                'ayah_end' => max($ayahStart > 0 ? $ayahStart : $ayah, $ayahEnd),
            ];
        }

        foreach ($reviewedAttempts as $attempt) {
            $words = is_array($attempt->word_statuses) ? $attempt->word_statuses : [];
            if ($words === []) {
                continue;
            }
            $range = ComparableWordingAttemptQuery::attemptRange($attempt);
            if ($range['surah'] < 1) {
                continue;
            }
            foreach ($words as $word) {
                if (! is_array($word)) {
                    continue;
                }
                $state = RecitationAlignmentStatus::classify($word);
                if ($state === RecitationAlignmentStatus::UNCERTAIN || $state === RecitationAlignmentStatus::UNASSESSED) {
                    continue;
                }
                if (! in_array($state, [RecitationAlignmentStatus::MISMATCH, RecitationAlignmentStatus::SKIPPED], true)) {
                    continue;
                }
                $ayah = (int) ($word['ayah_number'] ?? $word['ayah'] ?? 0);
                $wordIndex = $word['ayah_word_index'] ?? $word['word_index'] ?? null;
                if ($ayah < 1 || $wordIndex === null || $wordIndex === '') {
                    continue;
                }
                $key = implode(':', ['wording', $range['surah'], $ayah, (int) $wordIndex, $state]);
                if (! isset($groups[$key])) {
                    $groups[$key] = [
                        'id' => $key,
                        'kind' => 'reviewed_wording',
                        'source' => 'teacher_reviewed_wording',
                        'category' => $state,
                        'label' => QuranMetadata::name($range['surah']).' · '.$ayah,
                        'surah_number' => $range['surah'],
                        'ayah' => $ayah,
                        'ayah_start' => $ayah,
                        'ayah_end' => $ayah,
                        'word_index' => (int) $wordIndex,
                        'note' => null,
                        'ai_wording_flag' => true,
                        'is_tajweed_assessment' => false,
                        'attempt_ids' => [],
                        'count' => 0,
                        'first_at' => null,
                        'last_at' => null,
                        'last_attempt_id' => null,
                    ];
                }
                $attemptId = (int) $attempt->id;
                if (! in_array($attemptId, $groups[$key]['attempt_ids'], true)) {
                    $groups[$key]['attempt_ids'][] = $attemptId;
                }
                $groups[$key]['count'] = count($groups[$key]['attempt_ids']);
                $stamp = $attempt->created_at?->toIso8601String();
                if ($stamp !== null && ($groups[$key]['first_at'] === null || $stamp < $groups[$key]['first_at'])) {
                    $groups[$key]['first_at'] = $stamp;
                }
                if ($stamp !== null && ($groups[$key]['last_at'] === null || $stamp > $groups[$key]['last_at'])) {
                    $groups[$key]['last_at'] = $stamp;
                    $groups[$key]['last_attempt_id'] = $attemptId;
                }
            }
        }

        $rows = array_values(array_filter($groups, function (array $row) {
            if ((int) ($row['count'] ?? 0) < 2) {
                return false;
            }
            if (($row['ai_wording_flag'] ?? false) && TeacherTajweedFocus::isTajweedFocus($row['category'] ?? null)) {
                return false;
            }

            return true;
        }));

        usort($rows, function (array $left, array $right) {
            $byCount = ((int) ($right['count'] ?? 0)) <=> ((int) ($left['count'] ?? 0));
            if ($byCount !== 0) {
                return $byCount;
            }

            return strcmp((string) ($right['last_at'] ?? ''), (string) ($left['last_at'] ?? ''));
        });

        return array_map(function (array $row) {
            unset($row['attempt_ids']);

            return $row;
        }, $rows);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function submissions(User $teacher, User $student, ?Carbon $from, ?Carbon $to): array
    {
        return TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->whereNotNull('student_completed_at')
            ->when($from, fn ($query) => $query->where('student_completed_at', '>=', $from))
            ->when($to, fn ($query) => $query->where('student_completed_at', '<=', $to))
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->with('assignment:id,surah_number,ayah_start,ayah_end')
            ->latest('student_completed_at')
            ->limit(8)
            ->get()
            ->map(function (TeacherAssignmentRecipient $recipient) {
                $assignment = $recipient->assignment;
                $surah = (int) ($assignment->surah_number ?? 0);
                $start = (int) ($assignment->ayah_start ?? 0);
                $end = (int) ($assignment->ayah_end ?: $start);

                return [
                    'id' => (int) $recipient->id,
                    'label' => trim(QuranMetadata::name($surah).' · '.$start.($end !== $start ? '–'.$end : '')),
                    'at' => $recipient->student_completed_at?->toIso8601String(),
                ];
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function reviews(User $teacher, User $student, ?Carbon $from, ?Carbon $to): array
    {
        return TeacherRecitationReview::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->where('status', TeacherRecitationReview::REVIEWED)
            ->when($from, fn ($query) => $query->where('reviewed_at', '>=', $from))
            ->when($to, fn ($query) => $query->where('reviewed_at', '<=', $to))
            ->latest('reviewed_at')
            ->limit(8)
            ->get(['id', 'reviewed_at'])
            ->map(fn (TeacherRecitationReview $review) => [
                'id' => (int) $review->id,
                'at' => $review->reviewed_at?->toIso8601String(),
            ])
            ->all();
    }

    private function preferProgressRow(MemorisationProgress $current, MemorisationProgress $candidate): MemorisationProgress
    {
        $rank = function (MemorisationProgress $row): int {
            return match ((string) $row->status) {
                'mastered', 'memorised' => 3,
                'reviewing' => 2,
                'learning' => 1,
                default => 0,
            };
        };
        $chosen = $rank($candidate) > $rank($current) ? $candidate : $current;
        $other = $chosen === $candidate ? $current : $candidate;
        $chosenMeta = is_array($chosen->metadata) ? $chosen->metadata : [];
        $otherMeta = is_array($other->metadata) ? $other->metadata : [];
        $chosenReview = isset($chosenMeta['last_review_at']) ? strtotime((string) $chosenMeta['last_review_at']) : false;
        $otherReview = isset($otherMeta['last_review_at']) ? strtotime((string) $otherMeta['last_review_at']) : false;
        if ($otherReview !== false && ($chosenReview === false || $otherReview > $chosenReview)) {
            $chosenMeta['last_review_at'] = $otherMeta['last_review_at'];
            $chosen->metadata = $chosenMeta;
        }

        return $chosen;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function ranges(array $rows): array
    {
        $ranges = [];
        foreach ($rows as $row) {
            $last = $ranges === [] ? null : $ranges[count($ranges) - 1];
            if ($last && $last['surah_number'] === $row['surah_number'] && $row['ayah_number'] === $last['ayah_end'] + 1) {
                $ranges[count($ranges) - 1]['ayah_end'] = $row['ayah_number'];
                $ranges[count($ranges) - 1]['ayahs']++;
                $reviewedAt = $row['last_review_at'] ?? null;
                if ($reviewedAt !== null && (! $ranges[count($ranges) - 1]['last_reviewed_at'] || $reviewedAt > $ranges[count($ranges) - 1]['last_reviewed_at'])) {
                    $ranges[count($ranges) - 1]['last_reviewed_at'] = $reviewedAt;
                }

                continue;
            }
            $ranges[] = [
                'surah_number' => $row['surah_number'],
                'surah_name' => QuranMetadata::name($row['surah_number']),
                'ayah_start' => $row['ayah_number'],
                'ayah_end' => $row['ayah_number'],
                'ayahs' => 1,
                'last_reviewed_at' => $row['last_review_at'] ?? null,
            ];
        }

        return $ranges;
    }

    /**
     * @param  list<array<string, mixed>>  $ranges
     * @return array{items: list<array<string, mixed>>, total: int, omitted: int}
     */
    private function limitRanges(array $ranges): array
    {
        $items = array_slice($ranges, 0, 12);

        return [
            'items' => $items,
            'total' => count($ranges),
            'ayahs' => array_sum(array_column($ranges, 'ayahs')),
            'omitted' => max(0, count($ranges) - count($items)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function countNewlyMemorised(array $rows, ?Carbon $from, ?Carbon $to): int
    {
        $count = 0;
        foreach ($rows as $row) {
            if (! ($row['memorised'] ?? false) || ($row['completed_at'] ?? null) === null) {
                continue;
            }
            $at = Carbon::parse($row['completed_at']);
            if (($from === null || $at->gte($from)) && ($to === null || $at->lte($to))) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Teacher-approved Sabaq completions in the window, deduplicated by ayah.
     */
    private function countNewlyValidatedAyahs(User $teacher, User $student, ?Carbon $from, ?Carbon $to): int
    {
        if ($from === null || $to === null) {
            return 0;
        }

        $recipients = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->where('status', AssignmentStatus::Completed->value)
            ->whereNotNull('completed_at')
            ->whereBetween('completed_at', [$from, $to])
            ->whereHas('assignment', function ($query) use ($teacher) {
                $query->where('teacher_id', $teacher->id)
                    ->where('hifz_category', 'sabaq')
                    ->where(function ($activity) {
                        $activity->where('activity', 'hifz')
                            ->orWhere(function ($legacy) {
                                $legacy->whereNull('activity')
                                    ->whereIn('kind', ['practice', 'ai_recite']);
                            });
                    });
            })
            ->with('assignment:id,surah_number,ayah_start,ayah_end')
            ->get();

        $ayahs = [];
        foreach ($recipients as $recipient) {
            $assignment = $recipient->assignment;
            if ($assignment === null) {
                continue;
            }
            foreach (array_keys($this->validatedAyahRows($assignment, null)) as $key) {
                $ayahs[$key] = true;
            }
        }

        return count($ayahs);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function correctedMistakesInPeriod(User $student, ?Carbon $from, ?Carbon $to): array
    {
        if ($from === null || $to === null) {
            return [];
        }

        return TeacherWordCoaching::query()
            ->where('student_id', $student->id)
            ->whereIn('review_status', [TeacherWordCoaching::IMPROVED, TeacherWordCoaching::RESOLVED])
            ->whereBetween('updated_at', [$from, $to])
            ->orderByDesc('updated_at')
            ->limit(8)
            ->get(['id', 'surah_number', 'ayah_number', 'word_index', 'review_status', 'updated_at'])
            ->map(fn (TeacherWordCoaching $row) => [
                'id' => (int) $row->id,
                'label' => $this->passageLabel((int) $row->surah_number, (int) $row->ayah_number, (int) $row->ayah_number),
                'word_index' => (int) $row->word_index,
                'status' => (string) $row->review_status,
                'at' => $row->updated_at?->toIso8601String(),
                'evidence' => 'teacher_verified',
            ])
            ->all();
    }

    /**
     * Teacher Tajweed assessments only. AI wording-match scores are not copied onto these rows.
     *
     * @return array<string, mixed>
     */
    private function learnerTeacherAssessments(User $student, Carbon $from, Carbon $to): array
    {
        $assessments = TeacherRecitationAssessment::query()
            ->where('student_id', $student->id)
            ->whereHas('attempt', function ($query) use ($student, $from, $to) {
                $query->where('user_id', $student->id)
                    ->validScored()
                    ->whereBetween('created_at', [$from, $to]);
            })
            ->with('attempt')
            ->latest('id')
            ->get();

        $kept = [];
        foreach ($assessments as $assessment) {
            $attempt = $assessment->attempt;
            if (! $attempt instanceof AiReciteAttempt) {
                continue;
            }
            $key = ScoredAttemptIdentity::key($attempt);
            if (isset($kept[$key])) {
                continue;
            }
            $kept[$key] = $assessment;
        }

        $teacherNames = User::query()
            ->whereIn('id', collect($kept)->pluck('teacher_id')->filter()->all())
            ->pluck('name', 'id');

        $items = [];
        $scores = [];
        foreach ($kept as $assessment) {
            $attempt = $assessment->attempt;
            $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
            $surah = (int) ($range['surah'] ?? $range['surah_number'] ?? 0);
            $start = (int) ($range['from'] ?? $range['start'] ?? 0);
            $end = (int) ($range['to'] ?? $range['end'] ?? $start);
            $observations = is_array($assessment->observations) ? $assessment->observations : [];
            $areas = [];
            foreach (TeacherRecitationAssessment::AREAS as $area) {
                $entry = is_array($observations[$area] ?? null) ? $observations[$area] : [];
                if (($entry['rating'] ?? null) === 'needs_work') {
                    $areas[] = $area;
                }
            }
            $score = $assessment->tajweed_score !== null ? (int) $assessment->tajweed_score : null;
            if ($score !== null) {
                $scores[] = $score;
            }
            $items[] = [
                'id' => (int) $assessment->id,
                'attempt_id' => (int) $attempt->id,
                'teacher_name' => $teacherNames[$assessment->teacher_id] ?? null,
                'label' => $surah > 0 && $start > 0 ? $this->passageLabel($surah, $start, $end) : null,
                'tajweed_score' => $score,
                'is_tajweed' => $score !== null,
                'note' => $this->teacherAssessmentNote($assessment),
                'areas' => $areas,
                'at' => $assessment->updated_at?->toIso8601String(),
                'recipient_id' => $attempt->teacher_assignment_recipient_id ? (int) $attempt->teacher_assignment_recipient_id : null,
            ];
            if (count($items) >= 8) {
                break;
            }
        }

        return [
            'source' => 'teacher_recitation_assessments',
            'is_tajweed' => true,
            'count' => count($items),
            'average' => $scores === [] ? null : round(array_sum($scores) / count($scores), 1),
            'items' => $items,
        ];
    }

    private function teacherAssessmentNote(TeacherRecitationAssessment $assessment): ?string
    {
        $text = trim((string) $assessment->annotation);
        if ($text !== '') {
            return $text;
        }
        $observations = is_array($assessment->observations) ? $assessment->observations : [];
        $published = trim((string) ($observations['published_feedback'] ?? ''));

        return $published !== '' ? $published : null;
    }

    /**
     * Student-visible comments and reviewed submissions. Private notes are excluded.
     *
     * @return list<array<string, mixed>>
     */
    private function learnerFeedback(User $student, Carbon $from, Carbon $to): array
    {
        $items = [];
        $noteIds = [];

        $notes = TeacherNote::query()
            ->where('student_id', $student->id)
            ->where('kind', TeacherNoteKind::Feedback->value)
            ->whereBetween('created_at', [$from, $to])
            ->with(['teacher:id,name', 'assignment:id,surah_number,ayah_start,ayah_end'])
            ->latest('id')
            ->limit(12)
            ->get();

        foreach ($notes as $note) {
            $body = trim((string) $note->body);
            if ($body === '') {
                continue;
            }
            $noteIds[(int) $note->id] = true;
            $assignment = $note->assignment;
            $items[] = [
                'id' => 'note-'.$note->id,
                'kind' => 'comment',
                'teacher_name' => $note->teacher?->name,
                'body' => $body,
                'label' => $assignment ? $this->passageLabel((int) $assignment->surah_number, (int) $assignment->ayah_start, (int) ($assignment->ayah_end ?: $assignment->ayah_start)) : null,
                'at' => $note->created_at?->toIso8601String(),
                'recipient_id' => $this->recipientIdForAssignment($student, $note->teacher_assignment_id ? (int) $note->teacher_assignment_id : null),
            ];
        }

        $recipients = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->whereHas('assignment', fn ($query) => $query->whereNotNull('feedback')->where('feedback', '!=', ''))
            ->with('assignment.teacher:id,name')
            ->latest('id')
            ->limit(12)
            ->get();

        foreach ($recipients as $recipient) {
            $assignment = $recipient->assignment;
            $body = trim((string) ($assignment?->feedback ?? ''));
            $updated = $assignment?->updated_at;
            if ($body === '' || $updated === null || $updated->lt($from) || $updated->gt($to)) {
                continue;
            }
            $items[] = [
                'id' => 'assignment-feedback-'.$recipient->id,
                'kind' => 'assignment_feedback',
                'teacher_name' => $assignment->teacher?->name,
                'body' => $body,
                'label' => $this->passageLabel((int) $assignment->surah_number, (int) $assignment->ayah_start, (int) ($assignment->ayah_end ?: $assignment->ayah_start)),
                'at' => $updated->toIso8601String(),
                'recipient_id' => (int) $recipient->id,
            ];
        }

        $reviews = TeacherRecitationReview::query()
            ->where('student_id', $student->id)
            ->where('status', TeacherRecitationReview::REVIEWED)
            ->whereBetween('reviewed_at', [$from, $to])
            ->with(['attempt', 'teacher:id,name', 'feedbackNote'])
            ->latest('reviewed_at')
            ->limit(8)
            ->get();

        foreach ($reviews as $review) {
            if ($review->feedback_note_id && isset($noteIds[(int) $review->feedback_note_id])) {
                continue;
            }
            $attempt = $review->attempt;
            $range = $attempt instanceof AiReciteAttempt && is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
            $surah = (int) ($range['surah'] ?? $range['surah_number'] ?? 0);
            $start = (int) ($range['from'] ?? $range['start'] ?? 0);
            $end = (int) ($range['to'] ?? $range['end'] ?? $start);
            $body = trim((string) ($review->feedbackNote?->body ?? ''));
            $items[] = [
                'id' => 'review-'.$review->id,
                'kind' => $body !== '' ? 'comment' : 'reviewed_submission',
                'teacher_name' => $review->teacher?->name,
                'body' => $body !== '' ? $body : null,
                'label' => $surah > 0 && $start > 0 ? $this->passageLabel($surah, $start, $end) : null,
                'at' => $review->reviewed_at?->toIso8601String(),
                'recipient_id' => $attempt?->teacher_assignment_recipient_id ? (int) $attempt->teacher_assignment_recipient_id : null,
            ];
        }

        usort($items, fn (array $left, array $right) => strcmp((string) ($right['at'] ?? ''), (string) ($left['at'] ?? '')));

        return array_slice($items, 0, 8);
    }

    private function recipientIdForAssignment(User $student, ?int $assignmentId): ?int
    {
        if (! $assignmentId) {
            return null;
        }
        $id = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->where('teacher_assignment_id', $assignmentId)
            ->value('id');

        return $id ? (int) $id : null;
    }

    private function passageLabel(int $surah, int $start, int $end): string
    {
        if ($surah < 1 || $start < 1) {
            return '';
        }

        return QuranMetadata::passageLabel($surah, $start, $end);
    }
}
