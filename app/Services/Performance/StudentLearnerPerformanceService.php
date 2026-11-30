<?php

namespace App\Services\Performance;

use App\Enums\LearningPlanStatus;
use App\Models\AiReciteAttempt;
use App\Models\LearningPlan;
use App\Models\LearningPlanItem;
use App\Models\TeacherRecitationAssessment;
use App\Models\TeacherWordCoaching;
use App\Models\User;
use App\Services\Learning\StudentCircleService;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\Teacher\TeacherWordCoachingService;
use App\Support\ScoredAttemptIdentity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Personal performance for the signed-in student only.
 * Composes StudentPerformanceEngine per authorised teacher; never invents scores.
 */
class StudentLearnerPerformanceService
{
    public function __construct(
        private readonly StudentAccessAuthorizer $access,
        private readonly StudentPerformanceEngine $engine,
        private readonly StudentCircleService $circle,
        private readonly TeacherWordCoachingService $coaching,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $weakPassages
     * @return array<string, mixed>
     */
    public function build(User $student, Carbon $from, Carbon $to, string $periodType = 'month', array $weakPassages = []): array
    {
        $period = StudentPerformancePeriod::inclusive($from, $to, $periodType);
        [$previousFrom, $previousTo] = $period->previousWindow();
        $previous = StudentPerformancePeriod::inclusive($previousFrom, $previousTo, $periodType);

        $teachers = $this->authorisedTeachers($student);
        $current = $this->aggregateEngineSnapshots($student, $teachers, $period);
        $prior = $this->aggregateEngineSnapshots($student, $teachers, $previous);

        $wording = $this->engine->wordingMatch($student, $from->toDateString(), $to->toDateString());
        $priorWording = $this->engine->wordingMatch(
            $student,
            $previousFrom->toDateString(),
            $previousTo->toDateString(),
        );

        $recall = $this->recallBreakdown($student, $from, $to);
        $mistakes = $this->mistakeRollup($student, $from, $to);
        $circle = $this->circle->present($student);

        return [
            'engine_version' => StudentPerformanceMetricCatalog::ENGINE_VERSION,
            'period' => [
                'type' => $period->type,
                'start' => $from->toDateString(),
                'end' => $to->toDateString(),
            ],
            'previous_period' => [
                'type' => $periodType,
                'start' => $previousFrom->toDateString(),
                'end' => $previousTo->toDateString(),
            ],
            'overview' => $this->overviewBlock($current, $prior, $wording, $priorWording),
            'tracks' => $this->trackBlocks($current),
            'homework' => $current['homework'] ?? $this->emptyHomework(),
            'attendance' => $current['summary']['attendance'] ?? $this->emptyAttendance(),
            'revision_consistency' => $current['homework']['revision_consistency'] ?? null,
            'recall' => $recall,
            'assessments' => $this->assessmentSplit($student, $from, $to),
            'mistakes' => $mistakes,
            'targets' => $this->learningTargets($student, $circle),
            'needs_practice' => $this->needsPractice($weakPassages, $mistakes),
            'coaching' => $current['coaching'] ?? ['makharij_mark_count' => 0, 'tajweed_mark_count' => 0, 'evidence' => 'unassessed'],
            'progressive_hiding' => $current['progressive_hiding'] ?? ['assignments_with_hiding' => 0, 'evidence' => 'unassessed'],
            'trends' => [
                'activity' => $current['summary']['activity_chart'] ?? null,
            ],
            'comparison' => $this->periodComparison($current, $prior, $wording, $priorWording),
            'actionable' => $this->actionableLinks($student, $mistakes),
            'metric_definitions' => StudentPerformanceMetricCatalog::definitions(),
            'provenance' => StudentPerformanceMetricCatalog::provenanceLegend(),
            'teacher_scope_count' => $teachers->count(),
        ];
    }

    /**
     * @return Collection<int, User>
     */
    private function authorisedTeachers(User $student): Collection
    {
        $ids = collect($this->circle->present($student)['teachers'] ?? [])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $ids->all())
            ->get(['id', 'name', 'organisation_id']);
    }

    /**
     * @param  Collection<int, User>  $teachers
     * @return array<string, mixed>
     */
    private function aggregateEngineSnapshots(User $student, Collection $teachers, StudentPerformancePeriod $period): array
    {
        if ($teachers->isEmpty()) {
            return $this->emptyAggregate();
        }

        $snapshots = $teachers
            ->filter(fn (User $teacher) => $this->access->allows($teacher, $student))
            ->map(fn (User $teacher) => $this->engine->snapshot($teacher, $student, $period))
            ->values();

        return $this->mergeSnapshots($snapshots, $period);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $snapshots
     * @return array<string, mixed>
     */
    private function mergeSnapshots(Collection $snapshots, StudentPerformancePeriod $period): array
    {
        if ($snapshots->isEmpty()) {
            return $this->emptyAggregate();
        }

        $first = $snapshots->first();
        $summary = [
            'sessions_recorded' => 0,
            'scored_checks' => 0,
            'tasks_assigned' => 0,
            'teacher_tajweed_count' => 0,
            'ai_word_match_average' => null,
            'teacher_tajweed_average' => null,
            'attendance' => [
                'present' => 0,
                'absent' => 0,
                'late' => 0,
                'excused' => 0,
                'total' => 0,
                'rate_percent' => null,
            ],
            'activity_chart' => $first['summary']['activity_chart'] ?? null,
            'missing_data' => [
                'wording' => true,
                'teacher_tajweed' => true,
                'attendance' => true,
            ],
        ];

        $wordingWeighted = 0.0;
        $wordingWeight = 0;
        $tajweedWeighted = 0.0;
        $tajweedWeight = 0;

        $categories = [];
        foreach ($snapshots as $snapshot) {
            $piece = is_array($snapshot['summary'] ?? null) ? $snapshot['summary'] : [];
            $summary['sessions_recorded'] += (int) ($piece['sessions_recorded'] ?? 0);
            $summary['scored_checks'] += (int) ($piece['scored_checks'] ?? 0);
            $summary['tasks_assigned'] += (int) ($piece['tasks_assigned'] ?? 0);
            $summary['teacher_tajweed_count'] += (int) ($piece['teacher_tajweed_count'] ?? 0);

            $checks = (int) ($piece['scored_checks'] ?? 0);
            if ($checks > 0 && $piece['ai_word_match_average'] !== null) {
                $wordingWeighted += (float) $piece['ai_word_match_average'] * $checks;
                $wordingWeight += $checks;
            }
            $tajweedCount = (int) ($piece['teacher_tajweed_count'] ?? 0);
            if ($tajweedCount > 0 && $piece['teacher_tajweed_average'] !== null) {
                $tajweedWeighted += (float) $piece['teacher_tajweed_average'] * $tajweedCount;
                $tajweedWeight += $tajweedCount;
            }

            $att = is_array($piece['attendance'] ?? null) ? $piece['attendance'] : [];
            foreach (['present', 'absent', 'late', 'excused'] as $key) {
                $summary['attendance'][$key] += (int) ($att[$key] ?? 0);
            }

            $cats = is_array($snapshot['categories'] ?? null) ? $snapshot['categories'] : [];
            foreach ($cats as $key => $block) {
                if (! is_array($block)) {
                    continue;
                }
                $categories[$key] ??= ['assigned' => 0, 'completed' => 0, 'open' => 0];
                $categories[$key]['assigned'] += (int) ($block['assigned'] ?? 0);
                $categories[$key]['completed'] += (int) ($block['completed'] ?? 0);
                $categories[$key]['open'] += (int) ($block['open'] ?? 0);
            }
        }

        $attTotal = $summary['attendance']['present']
            + $summary['attendance']['absent']
            + $summary['attendance']['late']
            + $summary['attendance']['excused'];
        $summary['attendance']['total'] = $attTotal;
        $summary['attendance']['rate_percent'] = $attTotal > 0
            ? (int) round(100 * ($summary['attendance']['present'] + $summary['attendance']['late']) / $attTotal)
            : null;

        if ($wordingWeight > 0) {
            $summary['ai_word_match_average'] = round($wordingWeighted / $wordingWeight, 1);
        }
        if ($tajweedWeight > 0) {
            $summary['teacher_tajweed_average'] = round($tajweedWeighted / $tajweedWeight, 1);
        }

        $summary['missing_data'] = [
            'wording' => $summary['scored_checks'] < StudentPerformanceMetricCatalog::MIN_SCORED_WORDING_CHECKS,
            'teacher_tajweed' => $summary['teacher_tajweed_count'] < StudentPerformanceMetricCatalog::MIN_TEACHER_TAJWEED_CHECKS,
            'attendance' => $attTotal === 0,
        ];

        foreach ($categories as $key => &$block) {
            $assigned = (int) $block['assigned'];
            $completed = (int) $block['completed'];
            $block['completion_percent'] = $assigned >= StudentPerformanceMetricCatalog::MIN_ASSIGNMENTS_FOR_COMPLETION_RATE
                ? (int) round(100 * $completed / $assigned)
                : null;
            $block['missing_data'] = $assigned === 0;
            $block['key'] = $key;
        }
        unset($block);

        $homework = $this->mergeHomework($snapshots);
        $coaching = $this->mergeCoaching($snapshots);
        $hiding = $this->mergeProgressiveHiding($snapshots);

        return [
            'summary' => $summary,
            'categories' => $categories,
            'homework' => $homework,
            'coaching' => $coaching,
            'progressive_hiding' => $hiding,
            'hifz_examinations' => $this->mergeList($snapshots, 'hifz_examinations'),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $snapshots
     * @return array<string, mixed>
     */
    private function mergeHomework(Collection $snapshots): array
    {
        $consistency = null;
        $completion = ['due' => 0, 'completed' => 0, 'missed' => 0, 'submitted' => 0];
        foreach ($snapshots as $snapshot) {
            $block = is_array($snapshot['homework'] ?? null) ? $snapshot['homework'] : [];
            $row = is_array($block['completion'] ?? null) ? $block['completion'] : [];
            foreach (['due', 'completed', 'missed', 'submitted'] as $key) {
                $completion[$key] += (int) ($row[$key] ?? 0);
            }
            if (($block['revision_consistency'] ?? null) !== null) {
                $consistency = $consistency === null
                    ? (int) $block['revision_consistency']
                    : (int) round(($consistency + (int) $block['revision_consistency']) / 2);
            }
        }
        $due = (int) $completion['due'];

        return [
            'revision_consistency' => $consistency,
            'completion' => $completion + [
                'completion_percent' => $due > 0 ? (int) round(100 * (int) $completion['completed'] / $due) : null,
            ],
            'missing_data' => $consistency === null && $due === 0,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $snapshots
     * @return array<string, mixed>
     */
    private function mergeCoaching(Collection $snapshots): array
    {
        $makharij = 0;
        $tajweed = 0;
        foreach ($snapshots as $snapshot) {
            $block = is_array($snapshot['coaching'] ?? null) ? $snapshot['coaching'] : [];
            $makharij += (int) ($block['makharij_mark_count'] ?? 0);
            $tajweed += (int) ($block['tajweed_mark_count'] ?? 0);
        }

        return [
            'makharij_mark_count' => $makharij,
            'tajweed_mark_count' => $tajweed,
            'evidence' => ($makharij + $tajweed) > 0 ? 'teacher_verified' : 'unassessed',
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $snapshots
     * @return array<string, mixed>
     */
    private function mergeProgressiveHiding(Collection $snapshots): array
    {
        $enabled = 0;
        $levels = [];
        foreach ($snapshots as $snapshot) {
            $block = is_array($snapshot['progressive_hiding'] ?? null) ? $snapshot['progressive_hiding'] : [];
            $enabled += (int) ($block['assignments_with_hiding'] ?? 0);
            foreach (is_array($block['starting_visibility_levels'] ?? null) ? $block['starting_visibility_levels'] : [] as $level => $count) {
                $levels[(string) $level] = ($levels[(string) $level] ?? 0) + (int) $count;
            }
        }
        ksort($levels, SORT_NUMERIC);

        return [
            'assignments_with_hiding' => $enabled,
            'starting_visibility_levels' => $levels,
            'evidence' => $enabled > 0 ? 'teacher_verified' : 'unassessed',
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $snapshots
     * @return list<mixed>
     */
    private function mergeList(Collection $snapshots, string $key): array
    {
        $rows = [];
        foreach ($snapshots as $snapshot) {
            $chunk = is_array($snapshot[$key] ?? null) ? $snapshot[$key] : [];
            foreach ($chunk as $row) {
                $rows[] = $row;
            }
        }

        return array_slice($rows, 0, 20);
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>
     */
    private function emptyAggregate(): array
    {
        return [
            'summary' => [
                'sessions_recorded' => 0,
                'scored_checks' => 0,
                'ai_word_match_average' => null,
                'teacher_tajweed_average' => null,
                'teacher_tajweed_count' => 0,
                'tasks_assigned' => 0,
                'attendance' => $this->emptyAttendance(),
                'activity_chart' => null,
                'missing_data' => [
                    'wording' => true,
                    'teacher_tajweed' => true,
                    'attendance' => true,
                ],
            ],
            'categories' => [],
            'homework' => $this->emptyHomework(),
            'coaching' => ['makharij_mark_count' => 0, 'tajweed_mark_count' => 0, 'evidence' => 'unassessed'],
            'progressive_hiding' => ['assignments_with_hiding' => 0, 'evidence' => 'unassessed'],
            'hifz_examinations' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $prior
     * @param  array{average: ?float, attempts: mixed}  $wording
     * @param  array{average: ?float, attempts: mixed}  $priorWording
     * @return array<string, mixed>
     */
    private function overviewBlock(array $current, array $prior, array $wording, array $priorWording): array
    {
        $summary = is_array($current['summary'] ?? null) ? $current['summary'] : [];
        $priorSummary = is_array($prior['summary'] ?? null) ? $prior['summary'] : [];
        $homework = is_array($current['homework'] ?? null) ? $current['homework'] : [];

        return [
            'ai_word_match_average' => $wording['average'] ?? $summary['ai_word_match_average'] ?? null,
            'prior_ai_word_match_average' => $priorWording['average'] ?? $priorSummary['ai_word_match_average'] ?? null,
            'teacher_tajweed_average' => $summary['teacher_tajweed_average'] ?? null,
            'prior_teacher_tajweed_average' => $priorSummary['teacher_tajweed_average'] ?? null,
            'homework_completion_percent' => $homework['completion']['completion_percent'] ?? null,
            'prior_homework_completion_percent' => is_array($prior['homework']['completion'] ?? null)
                ? ($prior['homework']['completion']['completion_percent'] ?? null)
                : null,
            'attendance_rate_percent' => $summary['attendance']['rate_percent'] ?? null,
            'prior_attendance_rate_percent' => is_array($priorSummary['attendance'] ?? null)
                ? ($priorSummary['attendance']['rate_percent'] ?? null)
                : null,
            'revision_consistency' => $homework['revision_consistency'] ?? null,
            'scored_checks' => (int) ($summary['scored_checks'] ?? 0),
            'missing_data' => $summary['missing_data'] ?? [],
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    private function trackBlocks(array $current): array
    {
        $categories = is_array($current['categories'] ?? null) ? $current['categories'] : [];
        $keys = ['sabaq', 'sabqi', 'manzil'];
        $tracks = [];
        foreach ($keys as $key) {
            $block = is_array($categories[$key] ?? null) ? $categories[$key] : [];
            $tracks[$key] = [
                'assigned' => (int) ($block['assigned'] ?? 0),
                'completed' => (int) ($block['completed'] ?? 0),
                'open' => (int) ($block['open'] ?? 0),
                'completion_percent' => $block['completion_percent'] ?? null,
                'missing_data' => (bool) ($block['missing_data'] ?? true),
            ];
        }

        return $tracks;
    }

    /**
     * @return array<string, mixed>
     */
    private function recallBreakdown(User $student, Carbon $from, Carbon $to): array
    {
        $attempts = ScoredAttemptIdentity::unique(
            AiReciteAttempt::query()->validScored()
                ->where('user_id', $student->id)
                ->whereBetween('created_at', [$from, $to])
                ->get(['id', 'teacher_assignment_recipient_id', 'accuracy_percent'])
        );

        $assisted = 0;
        $independent = 0;
        foreach ($attempts as $attempt) {
            if ($attempt->teacher_assignment_recipient_id) {
                $assisted++;
            } else {
                $independent++;
            }
        }

        return [
            'assisted_checks' => $assisted,
            'independent_checks' => $independent,
            'denominator' => 'valid_scored_unique_checks',
            'notes' => 'Teacher-assigned checks are assisted; self-started checks are independent.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function assessmentSplit(User $student, Carbon $from, Carbon $to): array
    {
        $assessments = TeacherRecitationAssessment::query()
            ->where('student_id', $student->id)
            ->whereHas('attempt', function ($query) use ($student, $from, $to) {
                $query->where('user_id', $student->id)
                    ->validScored()
                    ->whereBetween('created_at', [$from, $to]);
            })
            ->latest('id')
            ->limit(12)
            ->get(['id', 'teacher_id', 'tajweed_score', 'annotation', 'updated_at']);

        $scores = $assessments
            ->pluck('tajweed_score')
            ->filter(fn ($score) => $score !== null)
            ->map(fn ($score) => (int) $score);

        return [
            'ai_wording' => [
                'source' => 'automated',
                'is_tajweed' => false,
                'provenance' => 'automated',
            ],
            'teacher_verified' => [
                'source' => 'teacher_recitation_assessments',
                'count' => $assessments->count(),
                'average_tajweed' => $scores->isEmpty() ? null : round($scores->avg(), 1),
                'provenance' => 'teacher_verified',
            ],
            'window' => [
                'from' => $from->toIso8601String(),
                'to' => $to->toIso8601String(),
            ],
        ];
    }

    /**
     * @return array{recurring: list<array<string, mixed>>, corrected: list<array<string, mixed>>}
     */
    private function mistakeRollup(User $student, Carbon $from, Carbon $to): array
    {
        $recurring = $this->coaching->recurringForLearner($student, $from, $to);

        $corrected = TeacherWordCoaching::query()
            ->where('student_id', $student->id)
            ->whereIn('review_status', [TeacherWordCoaching::IMPROVED, TeacherWordCoaching::RESOLVED])
            ->whereBetween('updated_at', [$from, $to])
            ->orderByDesc('updated_at')
            ->limit(8)
            ->get(['id', 'surah_number', 'ayah_number', 'word_index', 'review_status', 'updated_at'])
            ->map(fn (TeacherWordCoaching $row) => [
                'id' => (int) $row->id,
                'label' => (int) $row->surah_number.':'.(int) $row->ayah_number,
                'word_index' => (int) $row->word_index,
                'status' => (string) $row->review_status,
                'at' => $row->updated_at?->toIso8601String(),
                'evidence' => 'teacher_verified',
            ])
            ->all();

        return [
            'recurring' => $recurring,
            'corrected' => $corrected,
        ];
    }

    /**
     * @param  array<string, mixed>  $circle
     * @return array<string, mixed>
     */
    private function learningTargets(User $student, array $circle): array
    {
        $revisionTargets = is_array($circle['revision_targets'] ?? null) ? $circle['revision_targets'] : [];
        $plans = LearningPlan::query()
            ->where('student_id', $student->id)
            ->where('status', LearningPlanStatus::Active->value)
            ->with(['items' => fn ($q) => $q->orderBy('id')->limit(6)])
            ->orderByDesc('id')
            ->limit(2)
            ->get();

        $planRows = [];
        foreach ($plans as $plan) {
            $items = $plan->relationLoaded('items') ? $plan->items : collect();
            $planRows[] = [
                'id' => (int) $plan->id,
                'title' => (string) $plan->title,
                'goal' => $plan->student_goal,
                'items' => $items->map(fn (LearningPlanItem $item) => [
                    'id' => (int) $item->id,
                    'label' => trim((string) ($item->activity ?? $item->notes ?? '')),
                    'activity' => $item->activity,
                ])->values()->all(),
            ];
        }

        return [
            'revision_recommendations' => array_slice($revisionTargets, 0, 6),
            'learning_plans' => $planRows,
        ];
    }

    /**
     * @param  array{recurring: list<array<string, mixed>>, corrected: list<array<string, mixed>>}  $mistakes
     * @return list<array<string, mixed>>
     */
    /**
     * @param  list<array<string, mixed>>  $weakPassages
     * @param  array{recurring: list<array<string, mixed>>}  $mistakes
     * @return list<array<string, mixed>>
     */
    private function needsPractice(array $weakPassages, array $mistakes): array
    {
        $weak = $weakPassages;
        $recurring = $mistakes['recurring'];

        $rows = [];
        foreach (array_slice($weak, 0, 4) as $row) {
            $rows[] = [
                'kind' => 'weak_passage',
                'label' => $row['label'] ?? '',
                'evidence' => 'teacher_verified',
            ];
        }
        foreach (array_slice($recurring, 0, 4) as $row) {
            $rows[] = [
                'kind' => 'recurring_mistake',
                'label' => $row['label'] ?? '',
                'evidence' => 'teacher_verified',
            ];
        }

        return array_slice($rows, 0, 8);
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $prior
     * @param  array{average: ?float}  $wording
     * @param  array{average: ?float}  $priorWording
     * @return array<string, mixed>
     */
    private function periodComparison(array $current, array $prior, array $wording, array $priorWording): array
    {
        $currentAvg = $wording['average'] ?? null;
        $priorAvg = $priorWording['average'] ?? null;
        $wordingDelta = ($currentAvg !== null && $priorAvg !== null)
            ? round($currentAvg - $priorAvg, 1)
            : null;

        $homeworkNow = is_array($current['homework']['completion'] ?? null)
            ? ($current['homework']['completion']['completion_percent'] ?? null)
            : null;
        $homeworkPrior = is_array($prior['homework']['completion'] ?? null)
            ? ($prior['homework']['completion']['completion_percent'] ?? null)
            : null;
        $homeworkDelta = ($homeworkNow !== null && $homeworkPrior !== null)
            ? $homeworkNow - $homeworkPrior
            : null;

        return [
            'wording_average_delta' => $wordingDelta,
            'homework_completion_delta' => $homeworkDelta,
            'direction' => $this->improvementDirection($wordingDelta, $homeworkDelta),
            'comparable' => $wordingDelta !== null || $homeworkDelta !== null,
        ];
    }

    private function improvementDirection(?float $wordingDelta, ?int $homeworkDelta): string
    {
        $score = 0;
        if ($wordingDelta !== null) {
            $score += $wordingDelta >= 2 ? 1 : ($wordingDelta <= -2 ? -1 : 0);
        }
        if ($homeworkDelta !== null) {
            $score += $homeworkDelta >= 5 ? 1 : ($homeworkDelta <= -5 ? -1 : 0);
        }
        if ($score > 0) {
            return 'improving';
        }
        if ($score < 0) {
            return 'needs_attention';
        }

        return 'steady';
    }

    /**
     * @param  array{recurring: list<array<string, mixed>>}  $mistakes
     * @return list<array<string, mixed>>
     */
    private function actionableLinks(User $student, array $mistakes): array
    {
        return [
            [
                'key' => 'mushaf_marks',
                'pane' => 'practice',
                'href' => '/memorisation?view=madani_mushaf',
                'evidence' => 'teacher_verified',
            ],
            [
                'key' => 'teacher_voice',
                'pane' => 'progress',
                'section' => 'progress-feedback',
                'evidence' => 'teacher_verified',
            ],
            [
                'key' => 'my_mistakes',
                'pane' => 'progress',
                'section' => 'progress-memorisation',
                'evidence' => 'teacher_verified',
            ],
            [
                'key' => 'smart_revision',
                'href' => '/memorisation?review=1',
                'evidence' => 'automated',
            ],
            [
                'key' => 'progressive_hiding',
                'pane' => 'learning',
                'evidence' => 'teacher_verified',
            ],
            [
                'key' => 'ai_recite',
                'pane' => 'progress',
                'section' => 'progress-recitation',
                'evidence' => 'automated',
            ],
        ];
    }

    /**
     * @return array<string, int|null>
     */
    private function emptyAttendance(): array
    {
        return [
            'present' => 0,
            'absent' => 0,
            'late' => 0,
            'excused' => 0,
            'total' => 0,
            'rate_percent' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyHomework(): array
    {
        return [
            'revision_consistency' => null,
            'completion' => [
                'due' => 0,
                'completed' => 0,
                'missed' => 0,
                'submitted' => 0,
                'completion_percent' => null,
            ],
            'missing_data' => true,
        ];
    }
}