<?php

namespace App\Services\Learning;

use App\Models\User;
use App\Services\Achievements\AchievementService;
use App\Services\Billing\EntitlementService;
use App\Services\DashboardService;
use App\Services\Reports\ReportPdfRenderer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Self-serve individual learner exports (PDF / CSV). Uses stored practice data only.
 */
final class IndividualReportService
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly IndividualProgressService $progress,
        private readonly AdvancedAnalyticsService $advancedAnalytics,
        private readonly DashboardService $dashboard,
        private readonly AchievementService $achievements,
        private readonly ReportPdfRenderer $pdf,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function export(User $user, array $input): Response|StreamedResponse
    {
        $type = (string) ($input['type'] ?? '');
        $format = strtolower((string) ($input['format'] ?? 'pdf'));
        if (! in_array($format, ['pdf', 'csv'], true)) {
            throw ValidationException::withMessages(['format' => 'Choose pdf or csv.']);
        }

        $this->assertEntitled($user, $type, $format);
        $period = $this->resolvePeriod($user, $input, $type);
        $presented = $this->present($user, $type, $period);

        if ($format === 'csv') {
            return $this->csvResponse($presented, $period);
        }

        return $this->pdfResponse($presented, $period);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{label: string, from: Carbon, to: Carbon, window: string, range: string}
     */
    private function resolvePeriod(User $user, array $input, string $type): array
    {
        $range = strtolower(trim((string) ($input['range'] ?? 'month')));
        $fromRaw = $input['from'] ?? null;
        $toRaw = $input['to'] ?? null;

        if ($fromRaw !== null && $toRaw !== null) {
            $from = Carbon::parse((string) $fromRaw)->startOfDay();
            $to = Carbon::parse((string) $toRaw)->endOfDay();

            return [
                'label' => $from->toDateString().' – '.$to->toDateString(),
                'from' => $from,
                'to' => $to,
                'window' => 'custom',
                'range' => 'custom',
            ];
        }

        if ($type !== 'advanced_analytics' && in_array($range, ['7', '30', '90', 'all'], true)) {
            $range = match ($range) {
                '7' => 'week',
                'all' => 'all',
                default => 'month',
            };
        }

        if ($type === 'advanced_analytics' && in_array($range, ['7', '30', '90', 'all', 'custom'], true)) {
            $report = $this->advancedAnalytics->build($user, [
                'range' => $range,
                'from' => $fromRaw,
                'to' => $toRaw,
            ]);
            $period = is_array($report['period'] ?? null) ? $report['period'] : [];

            return [
                'label' => ((string) ($period['from'] ?? '')).' – '.((string) ($period['to'] ?? '')),
                'from' => Carbon::parse((string) ($period['from'] ?? now()->toDateString()))->startOfDay(),
                'to' => Carbon::parse((string) ($period['to'] ?? now()->toDateString()))->endOfDay(),
                'window' => $range === 'all' ? 'all' : 'custom',
                'range' => $range,
            ];
        }

        $window = in_array($range, ['week', 'month', 'all'], true) ? $range : 'month';
        $bounds = $window === 'all'
            ? ['from' => null, 'to' => null]
            : [
                'from' => now()->subDays(($window === 'week' ? 7 : 30) - 1)->startOfDay(),
                'to' => now()->endOfDay(),
            ];

        return [
            'label' => $bounds['from'] instanceof Carbon
                ? $bounds['from']->toDateString().' – '.$bounds['to']->toDateString()
                : 'All time',
            'from' => $bounds['from'] ?? now()->subYears(2)->startOfDay(),
            'to' => $bounds['to'] ?? now()->endOfDay(),
            'window' => $window,
            'range' => $window,
        ];
    }

    private function assertEntitled(User $user, string $type, string $format): void
    {
        $feature = match ($type) {
            'basic_analytics' => 'reports.basic_pdf',
            'advanced_analytics' => $format === 'csv' ? 'reports.csv' : 'reports.advanced_pdf',
            'complete_progress' => 'reports.complete_progress',
            'achievements' => null,
            default => null,
        };

        if ($feature === null && $type !== 'achievements') {
            throw ValidationException::withMessages(['type' => 'Unknown report type.']);
        }

        if ($format === 'csv' && $type !== 'advanced_analytics') {
            throw ValidationException::withMessages(['format' => 'CSV is only available for advanced analytics.']);
        }

        if ($type === 'achievements') {
            return;
        }

        if (! $this->entitlements->can($user, (string) $feature)) {
            abort(403, __('billing.plan_required', ['tier' => 'Premium']));
        }
    }

    /**
     * @param  array{label: string, from: Carbon, to: Carbon, window: string, range: string}  $period
     * @return array<string, mixed>
     */
    private function present(User $user, string $type, array $period): array
    {
        $window = (string) $period['window'];
        if (! in_array($window, ['week', 'month', 'all'], true)) {
            $window = 'month';
        }

        $progress = $this->progress->build($user, $window);
        $overview = is_array($progress['overview'] ?? null) ? $progress['overview'] : [];
        $ai = is_array($progress['ai'] ?? null) ? $progress['ai'] : [];
        $memorisation = is_array($progress['memorisation'] ?? null) ? $progress['memorisation'] : [];
        $revision = is_array($progress['revision'] ?? null) ? $progress['revision'] : [];
        $weak = is_array($progress['weak'] ?? null) ? $progress['weak'] : [];

        $base = [
            'type' => $type,
            'learner_name' => $user->name,
            'period_label' => $period['label'],
            'generated_label' => now()->timezone(config('app.timezone'))->format('j M Y, H:i'),
            'disclaimer' => 'AI wording match is practice feedback only, not Tajweed or a formal grade.',
        ];

        if ($type === 'basic_analytics') {
            $dash = $this->dashboard->build($user, $window === 'week' ? 7 : 30);
            $basic = is_array($dash['basic_analytics'] ?? null) ? $dash['basic_analytics'] : [];

            return array_merge($base, [
                'title' => 'Basic analytics',
                'metrics' => [
                    ['label' => 'Confirmed ayahs', 'value' => (string) ($memorisation['confirmed'] ?? 0)],
                    ['label' => 'Ayahs revised (period)', 'value' => (string) ($overview['revised'] ?? 0)],
                    ['label' => 'Memorised in period', 'value' => (string) ($overview['memorised'] ?? 0)],
                    [
                        'label' => 'Wording match (period)',
                        'value' => isset($overview['wording_match']) && $overview['wording_match'] !== null
                            ? ((int) $overview['wording_match']).'%'
                            : '—',
                    ],
                    ['label' => 'AI checks completed', 'value' => (string) ($ai['completed'] ?? 0)],
                    ['label' => 'Sessions (dashboard)', 'value' => (string) ($basic['total_sessions'] ?? 0)],
                ],
                'notes' => [
                    'No score is shown when there are no scored checks in the selected period.',
                ],
            ]);
        }

        if ($type === 'advanced_analytics') {
            $range = (string) $period['range'];
            if ($range === 'week') {
                $range = '7';
            } elseif ($range === 'month') {
                $range = '30';
            }
            $report = $this->advancedAnalytics->build($user, [
                'range' => $range,
                'from' => $period['from']->toDateString(),
                'to' => $period['to']->toDateString(),
            ]);
            $current = is_array($report['overview'] ?? null) ? $report['overview'] : [];

            return array_merge($base, [
                'title' => 'Advanced analytics',
                'overview' => $current,
                'series' => is_array($report['series'] ?? null) ? $report['series'] : [],
                'insights' => is_array($report['insights'] ?? null) ? $report['insights'] : [],
                'period' => is_array($report['period'] ?? null) ? $report['period'] : [],
            ]);
        }

        if ($type === 'complete_progress') {
            return array_merge($base, [
                'title' => 'Complete progress',
                'progress' => $progress,
                'sections' => [
                    'memorisation' => $memorisation,
                    'revision' => $revision,
                    'ai' => $ai,
                    'weak' => $weak,
                ],
            ]);
        }

        $allAchievements = $this->entitlements->can($user, 'reports.achievements_all');
        $payload = $this->achievements->fullPayload($user, true);
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        if (! $allAchievements) {
            $items = array_values(array_filter($items, fn (array $item) => ($item['state'] ?? '') === 'unlocked'));
        }

        return array_merge($base, [
            'title' => 'Practice milestones',
            'achievements_all' => $allAchievements,
            'items' => $items,
            'disclaimer' => 'These practice milestones are not an ijazah or a formal hifz certificate.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $presented
     * @param  array{label: string, from: Carbon, to: Carbon}  $period
     */
    private function pdfResponse(array $presented, array $period): BinaryFileResponse
    {
        $view = match ($presented['type']) {
            'basic_analytics' => 'reports.individual-basic-analytics',
            'advanced_analytics' => 'reports.individual-advanced-analytics',
            'complete_progress' => 'reports.individual-complete-progress',
            'achievements' => 'reports.individual-achievements',
            default => 'reports.individual-basic-analytics',
        };

        $binary = $this->pdf->renderIndividual($view, $presented);
        $filename = $this->filename($presented, $period, 'pdf');
        $path = $this->stageTempFile($binary, 'pdf');

        return response()->download($path, $filename, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    /**
     * @param  array<string, mixed>  $presented
     * @param  array{label: string, from: Carbon, to: Carbon}  $period
     */
    private function csvResponse(array $presented, array $period): StreamedResponse
    {
        $filename = $this->filename($presented, $period, 'csv');
        $overview = is_array($presented['overview'] ?? null) ? $presented['overview'] : [];
        $series = is_array($presented['series'] ?? null) ? $presented['series'] : [];
        $activity = is_array($series['practice_activity'] ?? null) ? $series['practice_activity'] : [];

        return response()->streamDownload(function () use ($overview, $activity, $presented) {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Mutqin advanced analytics export']);
            fputcsv($out, ['Learner', (string) ($presented['learner_name'] ?? '')]);
            fputcsv($out, ['Period', (string) ($presented['period_label'] ?? '')]);
            fputcsv($out, []);
            fputcsv($out, ['Metric', 'Value']);
            foreach ([
                'practice_time_seconds' => $overview['practice_time_seconds'] ?? null,
                'ayahs_practised' => $overview['ayahs_practised'] ?? null,
                'memorisation_progress' => $overview['memorisation_progress'] ?? null,
                'revision_sessions' => $overview['revision_sessions'] ?? null,
                'ai_checks' => $overview['ai_checks'] ?? null,
                'ai_accuracy' => $overview['ai_accuracy'] ?? null,
                'practice_days' => $overview['practice_days'] ?? null,
            ] as $key => $value) {
                if ($value === null || $value === '') {
                    $display = '—';
                } else {
                    $display = is_scalar($value) ? (string) $value : '';
                }
                fputcsv($out, [$key, $display]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Date', 'Practice events']);
            foreach ($activity as $point) {
                if (! is_array($point)) {
                    continue;
                }
                fputcsv($out, [
                    (string) ($point['date'] ?? $point['key'] ?? ''),
                    (string) ($point['value'] ?? $point['total'] ?? 0),
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @param  array<string, mixed>  $presented
     * @param  array{label: string}  $period
     */
    private function filename(array $presented, array $period, string $extension): string
    {
        $name = Str::slug((string) ($presented['learner_name'] ?? 'learner'), '-');
        if ($name === '') {
            $name = 'learner';
        }
        $type = Str::slug((string) ($presented['type'] ?? 'report'), '-');
        $stamp = Str::slug((string) ($period['label'] ?? 'period'), '-');

        return 'mutqin-'.$type.'-'.$name.'-'.$stamp.'.'.$extension;
    }

    private function stageTempFile(string $binary, string $extension): string
    {
        $directory = storage_path('app/private/individual-reports');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        $path = $directory.'/'.Str::uuid()->toString().'.'.$extension;
        file_put_contents($path, $binary);
        chmod($path, 0600);

        return $path;
    }
}