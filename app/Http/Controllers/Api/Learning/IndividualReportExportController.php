<?php

namespace App\Http\Controllers\Api\Learning;

use App\Http\Controllers\Controller;
use App\Services\Learning\IndividualReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IndividualReportExportController extends Controller
{
    public function __invoke(Request $request, IndividualReportService $reports): Response|StreamedResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $data = $request->validate([
            'type' => ['required', 'string', Rule::in([
                'basic_analytics',
                'advanced_analytics',
                'complete_progress',
                'achievements',
            ])],
            'format' => ['sometimes', 'string', Rule::in(['pdf', 'csv'])],
            'range' => ['sometimes', 'string', Rule::in(['week', 'month', 'all', '7', '30', '90', 'custom'])],
            'from' => ['nullable', 'date_format:Y-m-d', 'required_with:to'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'required_with:from'],
        ]);

        return $reports->export($user, $data);
    }
}