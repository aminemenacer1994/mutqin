<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Notifications\TeacherNoticeInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherNotificationController extends Controller
{
    public function index(Request $request, TeacherNoticeInboxService $inbox): JsonResponse
    {
        $teacher = $this->teacher($request);
        $data = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'cursor' => ['sometimes', 'nullable', 'uuid'],
        ]);

        return response()->json($inbox->list(
            $teacher,
            isset($data['limit']) ? (int) $data['limit'] : 50,
            $data['cursor'] ?? null,
        ))->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
    }

    public function markRead(Request $request, string $notification, TeacherNoticeInboxService $inbox): JsonResponse
    {
        $teacher = $this->teacher($request);
        abort_unless($inbox->markRead($teacher, $notification), 404);

        return response()->json(['ok' => true, 'unread_count' => $inbox->list($teacher, 1)['unread_count']]);
    }

    public function markAllRead(Request $request, TeacherNoticeInboxService $inbox): JsonResponse
    {
        $teacher = $this->teacher($request);

        return response()->json([
            'marked' => $inbox->markAllRead($teacher),
            'unread_count' => 0,
        ]);
    }

    private function teacher(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isTeacher(), 403);

        return $user;
    }
}