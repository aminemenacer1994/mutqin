<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\TeacherBeta\TeacherBetaAdminService;
use App\Services\TeacherBeta\TeacherBetaAnalyticsProxy;
use App\Support\TeacherBeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherBetaController extends Controller
{
    public function show(Request $request, TeacherBetaAdminService $beta, TeacherBetaAnalyticsProxy $proxy): JsonResponse
    {
        $this->assertBetaAdmin($request);

        if (TeacherBeta::shouldProxyAdminAnalytics()) {
            return $proxy->show($request);
        }

        [$from, $to, $error] = $this->dateRange($request);
        if ($error !== null) {
            return response()->json(['message' => $error], 422);
        }

        return response()
            ->json($beta->overview($from, $to))
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
    }

    public function updateSettings(Request $request, TeacherBetaAdminService $beta, TeacherBetaAnalyticsProxy $proxy): JsonResponse
    {
        $this->assertBetaAdmin($request);
        $validated = $request->validate([
            'active' => ['required', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'ai_daily_limit' => ['nullable', 'integer', 'min:0', 'max:100'],
            'real_student_imports' => ['required', 'boolean'],
        ]);

        if (TeacherBeta::shouldProxyAdminAnalytics()) {
            return $proxy->updateSettings($validated);
        }

        return response()->json([
            'window' => $beta->updateSettings($validated),
        ]);
    }

    private function assertBetaAdmin(Request $request)
    {
        $user = $request->user();
        abort_unless($user !== null && $user->can('access-admin'), 403);
        abort_unless(TeacherBeta::canViewAdminAnalytics($user), 404);

        return $user;
    }

    /**
     * @return array{0: ?\Illuminate\Support\Carbon, 1: ?\Illuminate\Support\Carbon, 2: ?string}
     */
    private function dateRange(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $timezone = \App\Services\TeacherBeta\TeacherBetaAnalyticsService::TIMEZONE;
        $today = now($timezone)->startOfDay();
        $to = isset($validated['to'])
            ? \Illuminate\Support\Carbon::parse($validated['to'], $timezone)->startOfDay()
            : $today->copy();
        $from = isset($validated['from'])
            ? \Illuminate\Support\Carbon::parse($validated['from'], $timezone)->startOfDay()
            : $to->copy()->subDays(29)->startOfDay();

        if ($from->gt($to)) {
            return [null, null, 'The start date must be on or before the end date.'];
        }
        if ($to->gt($today)) {
            return [null, null, 'The end date cannot be after today.'];
        }
        if ($from->diffInDays($to) > 120) {
            return [null, null, 'Choose a range of 120 days or fewer.'];
        }

        return [$from, $to, null];
    }
}
