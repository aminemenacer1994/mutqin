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

    public function store(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $actor = $this->assertBetaAdmin($request);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);

        return response()->json($beta->store(
            (string) $validated['email'],
            isset($validated['name']) ? (string) $validated['name'] : null,
            $actor,
        ));
    }

    public function revoke(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $this->assertBetaAdmin($request);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        return response()->json([
            'invitation' => $beta->revoke((string) $validated['email']),
        ]);
    }

    public function suspend(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $this->assertBetaAdmin($request);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        return response()->json([
            'invitation' => $beta->suspend((string) $validated['email']),
        ]);
    }

    public function reactivate(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $this->assertBetaAdmin($request);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        return response()->json([
            'invitation' => $beta->reactivate((string) $validated['email']),
        ]);
    }

    public function bulk(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $actor = $this->assertBetaAdmin($request);
        $validated = $request->validate([
            'emails' => ['required', 'string', 'max:5000'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);
        $emails = preg_split('/[\s,;]+/', (string) $validated['emails']) ?: [];
        $emails = array_values(array_unique(array_filter(array_map('trim', $emails))));
        if (count($emails) > 50) {
            $emails = array_slice($emails, 0, 50);
        }

        return response()->json([
            'results' => $beta->storeMany($emails, $validated['name'] ?? null, $actor),
        ]);
    }

    public function resend(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $this->assertBetaAdmin($request);
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        return response()->json($beta->resend((string) $validated['email']));
    }

    public function assignGroup(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $this->assertBetaAdmin($request);
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'group_id' => ['required', 'integer'],
        ]);

        return response()->json([
            'invitation' => $beta->assignGroup((string) $validated['email'], (int) $validated['group_id']),
        ]);
    }

    public function aiLimit(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $this->assertBetaAdmin($request);
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'ai_daily_limit' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        return response()->json([
            'invitation' => $beta->setAiLimit(
                (string) $validated['email'],
                array_key_exists('ai_daily_limit', $validated) && $validated['ai_daily_limit'] !== null
                    ? (int) $validated['ai_daily_limit']
                    : null,
            ),
        ]);
    }

    public function updateSettings(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $this->assertBetaAdmin($request);
        $validated = $request->validate([
            'active' => ['required', 'boolean'],
            'max_teachers' => ['nullable', 'integer', 'min:1', 'max:500'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'invite_ttl_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'ai_daily_limit' => ['nullable', 'integer', 'min:0', 'max:100'],
            'real_student_imports' => ['required', 'boolean'],
        ]);

        return response()->json([
            'window' => $beta->updateSettings($validated),
        ]);
    }

    public function updateGroup(Request $request, TeacherBetaAdminService $beta, int $group): JsonResponse
    {
        $this->assertBetaAdmin($request);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'participant_limit' => ['required', 'integer', 'min:1', 'max:500'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        return response()->json([
            'group' => $beta->updateGroup($group, $validated),
        ]);
    }

    public function extend(Request $request, TeacherBetaAdminService $beta): JsonResponse
    {
        $this->assertBetaAdmin($request);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'access_expires_at' => ['required', 'date'],
        ]);

        return response()->json([
            'invitation' => $beta->extend(
                (string) $validated['email'],
                (string) $validated['access_expires_at'],
            ),
        ]);
    }

    private function assertBetaAdmin(Request $request)
    {
        $user = $request->user();
        abort_unless($user !== null && $user->can('access-admin'), 403);
        abort_unless(! TeacherBeta::enforced() || TeacherBeta::isBetaAdministrator($user), 404);

        return $user;
    }
}