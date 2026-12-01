<?php

namespace App\Services\Reports;

use Illuminate\Support\Str;

class StudentProgressReportExporter
{
    public function __construct(
        private readonly WeeklyStudentReportPdfPresenter $presenter,
        private readonly ReportPdfRenderer $renderer,
    ) {}

    /**
     * @param  array<string, mixed>  $report
     */
    public function pdf(array $report): string
    {
        return $this->renderer->renderWeeklyStudentProgress(
            $this->presenter->fromTeacherProgressReport($report),
        );
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public function filename(array $report): string
    {
        $name = Str::slug((string) (($report['payload']['student']['name'] ?? $report['name'] ?? 'student')), '-');
        if ($name === '') {
            $name = 'student';
        }
        $period = (string) ($report['period_start'] ?? 'period');

        return 'mutqin-progress-'.$name.'-'.$period.'.pdf';
    }
}