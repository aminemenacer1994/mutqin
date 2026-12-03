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