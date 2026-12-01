<?php

namespace App\Services\Reports;

use Dompdf\Dompdf;
use Dompdf\Options;

final class ReportPdfRenderer
{
    /**
     * @param  array<string, mixed>  $presented
     */
    public function renderWeeklyStudentProgress(array $presented): string
    {
        $html = view('reports.weekly-student-progress', ['report' => $presented])->render();

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }
}