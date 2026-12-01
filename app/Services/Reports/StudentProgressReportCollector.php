<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\Parent\ParentLearningReportCollector;
use App\Services\Performance\StudentPerformanceEngine;
use App\Services\Performance\StudentPerformanceMetricCatalog;
use App\Services\Performance\StudentPerformancePeriod;
use App\Services\Teacher\StudentHifzProgressService;
use App\Services\Teacher\TeacherReportService;
use App\Support\PerformanceCategoryResolver;
use Illuminate\Support\Carbon;

/**
 * Unified period snapshot for teacher-approved individual student reports.
 * Counts come from existing records; nothing is fabricated.
 */
class StudentProgressReportCollector
{
    public const PAYLOAD_VERSION = 1;

    /** @var list<string> */
    public const CATEGORY_KEYS = PerformanceCategoryResolver::REPORT_CATEGORY_KEYS;

    public function __construct(
        private readonly ParentLearningReportCollector $parentCollector,
        private readonly TeacherReportService $teacherReports,
        private readonly StudentHifzProgressService $hifz,
        private readonly StudentPerformanceEngine $performance,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function collect(User $teacher, User $student, string $periodType, Carbon $from, Carbon $to): array
    {
        $fromDay = $from->copy()->startOfDay();
        $toDay = $to->copy()->endOfDay();
        $fromKey = $fromDay->toDateString();
        $toKey = $toDay->toDateString();

        $comparisonCadence = $periodType === 'month' ? 'month' : 'week';
        $parentSnapshot = $this->parentCollector->collect($student, $comparisonCadence, $fromDay, $toDay);
        $teacherSummary = $this->teacherReports->summary($teacher, $student, $fromKey, $toKey);
        $hifzPeriod = $this->hifz->period($teacher, $student, $fromDay, $toDay);
        $categories = $this->performance->assignmentCategoryBlocks($teacher, $student, $fromDay, $toDay, $hifzPeriod);
        $performancePeriod = StudentPerformancePeriod::inclusive($fromDay, $toDay, $periodType);
        $engineSnapshot = $this->performance->snapshot($teacher, $student, $performancePeriod);
        [$previousFrom, $previousTo] = $performancePeriod->previousWindow();

        $previousSummary = $this->teacherReports->summary(
            $teacher,
            $student,
            $previousFrom->toDateString(),
            $previousTo->toDateString(),
        );

        return [
            'version' => self::PAYLOAD_VERSION,
            'period' => [
                'type' => $periodType,
                'start' => $fromKey,
                'end' => $toKey,
            ],
            'student' => [
                'id' => (int) $student->id,
                'name' => (string) $student->name,
            ],
            'summary' => [
                'sessions_recorded' => (int) ($teacherSummary['sessions_recorded'] ?? 0),
                'scored_checks' => (int) ($teacherSummary['scored_checks'] ?? 0),
                'ai_word_match_average' => $teacherSummary['ai_word_match_average'] ?? null,
                'teacher_tajweed_average' => $teacherSummary['teacher_tajweed_average'] ?? null,
                'tasks_assigned' => (int) ($teacherSummary['tasks_assigned'] ?? 0),
                'attendance' => is_array($teacherSummary['attendance'] ?? null) ? $teacherSummary['attendance'] : [],
                'activity_chart' => $teacherSummary['activity_chart'] ?? null,
            ],
            'assignments' => $parentSnapshot['assignments'] ?? [],
            'activity' => $parentSnapshot['activity'] ?? [],
            'goals' => $parentSnapshot['goals'] ?? [],
            'feedback' => $parentSnapshot['feedback'] ?? [],
            'home_practice' => $parentSnapshot['home_practice'] ?? null,
            'wording' => $parentSnapshot['wording'] ?? [],
            'improve' => $parentSnapshot['improve'] ?? [],
            'hifz' => $hifzPeriod,
            'categories' => $categories,
            'comparison' => $this->comparison($teacherSummary, $previousSummary, $parentSnapshot['comparison'] ?? []),
            'attention' => $parentSnapshot['attention'] ?? [],
            'strengths' => $this->strengths($categories, $hifzPeriod, $teacherSummary),
            'next_targets' => $this->nextTargets($categories, $parentSnapshot, $hifzPeriod),
            'recurring_mistakes' => $hifzPeriod['recurring_mistakes'] ?? [],
            'insufficient' => (bool) ($parentSnapshot['insufficient'] ?? false)
                && $this->categoriesEmpty($categories)
                && (int) ($teacherSummary['sessions_recorded'] ?? 0) === 0,
            'sources' => $this->sources($parentSnapshot['sources'] ?? [], $categories, $teacherSummary),
            'provenance' => StudentPerformanceMetricCatalog::provenanceLegend(),
            'performance_engine' => [
                'version' => StudentPerformanceMetricCatalog::ENGINE_VERSION,
                'homework' => $engineSnapshot['homework'] ?? [],
                'coaching' => $engineSnapshot['coaching'] ?? [],
                'hifz_examinations' => $engineSnapshot['hifz_examinations'] ?? [],
                'progressive_hiding' => $engineSnapshot['progressive_hiding'] ?? [],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $previous
     * @param  array<string, mixed>  $parentComparison
     * @return array<string, mixed>
     */
    private function comparison(array $current, array $previous, array $parentComparison): array
    {
        $sessionsDelta = (int) ($current['sessions_recorded'] ?? 0) - (int) ($previous['sessions_recorded'] ?? 0);
        $checksDelta = (int) ($current['scored_checks'] ?? 0) - (int) ($previous['scored_checks'] ?? 0);

        return array_merge($parentComparison, [
            'sessions_delta' => $sessionsDelta,
            'scored_checks_delta' => $checksDelta,
            'ai_word_match_current' => $current['ai_word_match_average'] ?? null,
            'ai_word_match_previous' => $previous['ai_word_match_average'] ?? null,
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $categories
     * @param  array<string, mixed>  $hifz
     * @param  array<string, mixed>  $summary
     * @return list<array{kind: string, label: string}>
     */
    private function strengths(array $categories, array $hifz, array $summary): array
    {
        $items = [];
        foreach (['sabaq', 'sabqi', 'manzil'] as $key) {
            $block = $categories[$key] ?? [];
            $percent = $block['completion_percent'] ?? null;
            if ($percent !== null && $percent >= 80 && (int) ($block['assigned'] ?? 0) >= 2) {
                $items[] = ['kind' => $key, 'label' => ucfirst($key).' tasks were completed steadily ('.$percent.'%).'];
            }
        }
        $rate = $summary['attendance']['rate_percent'] ?? null;
        if ($rate !== null && $rate >= 85) {
            $items[] = ['kind' => 'attendance', 'label' => 'Attendance stayed strong at '.$rate.'%.'];
        }
        if ((int) ($hifz['newly_memorised_ayahs'] ?? 0) > 0) {
            $items[] = ['kind' => 'memorisation', 'label' => (int) $hifz['newly_memorised_ayahs'].' new ayah(s) were marked memorised in this period.'];
        }

        return array_slice($items, 0, 5);
    }

    /**
     * @param  array<string, array<string, mixed>>  $categories
     * @param  array<string, mixed>  $parentSnapshot
     * @param  array<string, mixed>  $hifz
     * @return list<array{kind: string, label: string}>
     */
    private function nextTargets(array $categories, array $parentSnapshot, array $hifz): array
    {
        $items = [];
        foreach ($parentSnapshot['attention'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $items[] = ['kind' => (string) ($row['kind'] ?? 'attention'), 'label' => (string) ($row['label'] ?? '')];
        }
        foreach (['sabqi', 'manzil'] as $key) {
            $open = (int) ($categories[$key]['open'] ?? 0);
            if ($open > 0) {
                $items[] = ['kind' => $key, 'label' => 'Finish '.$open.' open '.ucfirst($key).' task(s).'];
            }
        }
        foreach ($hifz['recurring_mistakes'] ?? [] as $mistake) {
            if (! is_array($mistake) || ($mistake['label'] ?? '') === '') {
                continue;
            }
            $items[] = ['kind' => 'mistake', 'label' => 'Review recurring spot: '.$mistake['label'].'.'];
            if (count($items) >= 6) {
                break;
            }
        }

        return array_slice($items, 0, 6);
    }

    /**
     * @param  list<array{kind: string, label: string}>  $parentSources
     * @param  array<string, array<string, mixed>>  $categories
     * @param  array<string, mixed>  $summary
     * @return list<array{kind: string, label: string}>
     */
    private function sources(array $parentSources, array $categories, array $summary): array
    {
        $sources = $parentSources;
        if (($summary['ai_word_match_average'] ?? null) !== null) {
            $sources[] = ['kind' => 'ai_word_match', 'label' => 'Automatic wording check (not Tajweed)'];
        }
        if (($summary['teacher_tajweed_average'] ?? null) !== null) {
            $sources[] = ['kind' => 'teacher_tajweed', 'label' => 'Teacher Tajweed assessment'];
        }
        foreach (self::CATEGORY_KEYS as $key) {
            if ((int) ($categories[$key]['assigned'] ?? 0) > 0) {
                $sources[] = ['kind' => 'category_'.$key, 'label' => ucfirst($key).' assignments'];
            }
        }

        $seen = [];
        $unique = [];
        foreach ($sources as $source) {
            $kind = (string) ($source['kind'] ?? '');
            if ($kind === '' || isset($seen[$kind])) {
                continue;
            }
            $seen[$kind] = true;
            $unique[] = $source;
        }

        return $unique;
    }

    /**
     * @param  array<string, array<string, mixed>>  $categories
     */
    private function categoriesEmpty(array $categories): bool
    {
        foreach ($categories as $block) {
            if ((int) ($block['assigned'] ?? 0) > 0) {
                return false;
            }
        }

        return true;
    }
}