<?php

namespace App\Services\Reports;

use Illuminate\Support\Carbon;

/**
 * Normalises parent weekly reports and teacher progress snapshots for one printable PDF layout.
 */
class WeeklyStudentReportPdfPresenter
{
    /**
     * @param  array<string, mixed>  $report  Output of ParentLearningReportReader::show()
     * @return array<string, mixed>
     */
    public function fromParentLearningReport(array $report): array
    {
        return $this->compose(
            variant: 'parent',
            studentName: (string) ($report['name'] ?? 'Student'),
            periodLabel: (string) ($report['period_label'] ?? ''),
            periodStart: (string) ($report['period_start'] ?? ''),
            periodEnd: (string) ($report['period_end'] ?? ''),
            cadence: (string) ($report['cadence'] ?? 'week'),
            preparedAt: isset($report['generated_at']) ? (string) $report['generated_at'] : null,
            approvedAt: null,
            teacherNotes: null,
            assignments: is_array($report['assignments'] ?? null) ? $report['assignments'] : null,
            activity: is_array($report['activity'] ?? null) ? $report['activity'] : null,
            attendance: is_array($report['attendance'] ?? null) ? $report['attendance'] : null,
            feedback: is_array($report['feedback'] ?? null) ? $report['feedback'] : null,
            homePractice: is_array($report['home_practice'] ?? null) ? $report['home_practice'] : null,
            wording: is_array($report['wording'] ?? null) ? $report['wording'] : null,
            improve: is_array($report['improve'] ?? null) ? $report['improve'] : null,
            attention: is_array($report['attention'] ?? null) ? $report['attention'] : [],
            sources: is_array($report['sources'] ?? null) ? $report['sources'] : [],
            narrative: is_array($report['narrative'] ?? null) ? $report['narrative'] : null,
            categories: [],
            summary: null,
            performanceEngine: [],
        );
    }

    /**
     * @param  array<string, mixed>  $report  Output of StudentProgressReportService::show() / presentForParent()
     * @return array<string, mixed>
     */
    public function fromTeacherProgressReport(array $report): array
    {
        $payload = is_array($report['payload'] ?? null) ? $report['payload'] : [];
        $summary = is_array($payload['summary'] ?? null) ? $payload['summary'] : [];
        $attendance = is_array($summary['attendance'] ?? null) ? $summary['attendance'] : null;

        return $this->compose(
            variant: 'teacher',
            studentName: (string) ($payload['student']['name'] ?? 'Student'),
            periodLabel: (string) ($report['period_label'] ?? ''),
            periodStart: (string) ($report['period_start'] ?? ($payload['period']['start'] ?? '')),
            periodEnd: (string) ($report['period_end'] ?? ($payload['period']['end'] ?? '')),
            cadence: (string) ($report['period_type'] ?? ($payload['period']['type'] ?? 'week')),
            preparedAt: isset($report['generated_at']) ? (string) $report['generated_at'] : null,
            approvedAt: isset($report['approved_at']) ? (string) $report['approved_at'] : null,
            teacherNotes: isset($report['teacher_notes']) ? (string) $report['teacher_notes'] : null,
            assignments: is_array($payload['assignments'] ?? null) ? $payload['assignments'] : null,
            activity: is_array($payload['activity'] ?? null) ? $payload['activity'] : null,
            attendance: $attendance,
            feedback: is_array($payload['feedback'] ?? null) ? $payload['feedback'] : null,
            homePractice: is_array($payload['home_practice'] ?? null) ? $payload['home_practice'] : null,
            wording: is_array($payload['wording'] ?? null) ? $payload['wording'] : null,
            improve: is_array($payload['improve'] ?? null) ? $payload['improve'] : null,
            attention: is_array($payload['attention'] ?? null) ? $payload['attention'] : [],
            sources: is_array($payload['sources'] ?? null) ? $payload['sources'] : [],
            narrative: null,
            categories: is_array($payload['categories'] ?? null) ? $payload['categories'] : [],
            summary: $summary,
            performanceEngine: is_array($payload['performance_engine'] ?? null) ? $payload['performance_engine'] : [],
        );
    }

    /**
     * @param  array<string, mixed>|null  $assignments
     * @param  array<string, mixed>|null  $activity
     * @param  array<string, mixed>|null  $attendance
     * @param  array<string, mixed>|null  $feedback
     * @param  array<string, mixed>|null  $homePractice
     * @param  array<string, mixed>|null  $wording
     * @param  array<string, mixed>|null  $improve
     * @param  list<array<string, mixed>>  $attention
     * @param  list<array<string, mixed>>  $sources
     * @param  array<string, mixed>|null  $narrative
     * @param  array<string, array<string, mixed>>  $categories
     * @param  array<string, mixed>|null  $summary
     * @param  array<string, mixed>  $performanceEngine
     * @return array<string, mixed>
     */
    private function compose(
        string $variant,
        string $studentName,
        string $periodLabel,
        string $periodStart,
        string $periodEnd,
        string $cadence,
        ?string $preparedAt,
        ?string $approvedAt,
        ?string $teacherNotes,
        ?array $assignments,
        ?array $activity,
        ?array $attendance,
        ?array $feedback,
        ?array $homePractice,
        ?array $wording,
        ?array $improve,
        array $attention,
        array $sources,
        ?array $narrative,
        array $categories,
        ?array $summary,
        array $performanceEngine,
    ): array {
        $generatedLabel = $this->preparedLabel($preparedAt, $approvedAt, $variant);

        return [
            'variant' => $variant,
            'student_name' => $studentName,
            'period_label' => $periodLabel !== '' ? $periodLabel : $this->periodLabel($periodStart, $periodEnd),
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'cadence' => $cadence,
            'generated_label' => $generatedLabel,
            'teacher_notes' => $teacherNotes !== null && trim($teacherNotes) !== '' ? trim($teacherNotes) : null,
            'assignments' => $assignments,
            'activity' => $activity,
            'attendance' => $attendance,
            'feedback' => $feedback,
            'home_practice' => $homePractice,
            'wording' => $wording,
            'improve' => $improve,
            'attention' => $attention,
            'sources' => $sources,
            'narrative' => $narrative,
            'categories' => $categories,
            'summary' => $summary,
            'performance_engine' => $performanceEngine,
            'ai_word_match_average' => $summary['ai_word_match_average'] ?? null,
            'teacher_tajweed_average' => $summary['teacher_tajweed_average'] ?? null,
        ];
    }

    private function periodLabel(string $start, string $end): string
    {
        if ($start === '' || $end === '') {
            return '';
        }
        try {
            $from = Carbon::parse($start);
            $to = Carbon::parse($end);

            return $from->format('j M Y').' – '.$to->format('j M Y');
        } catch (\Throwable) {
            return $start.' – '.$end;
        }
    }

    private function preparedLabel(?string $preparedAt, ?string $approvedAt, string $variant): string
    {
        $stamp = $variant === 'teacher' && $approvedAt ? $approvedAt : $preparedAt;
        if ($stamp === null || trim($stamp) === '') {
            return '';
        }
        try {
            $date = Carbon::parse($stamp)->format('j M Y');
        } catch (\Throwable) {
            return '';
        }

        return $variant === 'teacher' && $approvedAt
            ? 'Approved '.$date
            : 'Prepared '.$date;
    }
}