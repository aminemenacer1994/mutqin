<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Services\TeacherBeta\TeacherBetaAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherBetaAnalyticsController extends Controller
{
    public function show(TeacherBetaAdminService $beta): JsonResponse
    {
        return response()
            ->json($beta->overview())
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
    }

    public function updateSettings(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $validated = $request->validate([
            'active' => ['required', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'ai_daily_limit' => ['nullable', 'integer', 'min:0', 'max:100'],
            'real_student_imports' => ['required', 'boolean'],
        ]);

        return response()->json([
            'window' => $beta->updateSettings($validated),
        ]);
    }
}
