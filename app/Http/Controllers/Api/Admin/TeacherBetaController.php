<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\TeacherBeta\TeacherBetaAdminService;
use App\Support\TeacherBeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherBetaController extends Controller
{
    public function show(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $this->assertBetaAdmin($request);

        return response()
            ->json($beta->overview())
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
    }

    public function updateSettings(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $this->assertBetaAdmin($request);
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

    private function assertBetaAdmin(Request $request)
    {
        $user = $request->user();
        abort_unless($user !== null && $user->can('access-admin'), 403);
        // The API route is already inside the access-admin middleware group.
        // Do not hide beta analytics behind a second, optional email list.
        abort_unless(! TeacherBeta::enforced() || $user->can('access-admin'), 404);

        return $user;
    }
}
