<?php

namespace App\Services\Parent;

use App\Services\Reports\ReportPdfRenderer;
use App\Services\Reports\WeeklyStudentReportPdfPresenter;
use Illuminate\Support\Str;

class ParentLearningReportExporter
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
            $this->presenter->fromParentLearningReport($report),
        );
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public function filename(array $report): string
    {
        $child = Str::slug((string) ($report['name'] ?? 'child'), '-');
        if ($child === '') {
            $child = 'child';
        }
        $period = (string) ($report['period_start'] ?? 'period');

        return 'mutqin-report-'.$child.'-'.$period.'.pdf';
    }
}