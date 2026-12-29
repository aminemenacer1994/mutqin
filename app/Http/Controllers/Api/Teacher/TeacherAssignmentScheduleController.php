<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\TeacherAssignmentSchedule;
use App\Models\User;
use App\Services\Teacher\TeacherAssignmentScheduleService;
use App\Support\TeacherFeatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TeacherAssignmentScheduleController extends Controller
{
    public function show(Request $request, TeacherAssignmentSchedule $schedule, TeacherAssignmentScheduleService $schedules): JsonResponse
    {
        $teacher = $this->teacher($request);
        abort_unless((int) $schedule->teacher_id === (int) $teacher->id, 404);

        return $this->json(['schedule' => $schedules->present($schedule)]);
    }

    public function pause(Request $request, TeacherAssignmentSchedule $schedule, TeacherAssignmentScheduleService $schedules): JsonResponse
    {
        return $this->json(['schedule' => $schedules->present($schedules->pause($this->teacher($request), $schedule))]);
    }

    public function resume(Request $request, TeacherAssignmentSchedule $schedule, TeacherAssignmentScheduleService $schedules): JsonResponse
    {
        return $this->json(['schedule' => $schedules->present($schedules->resume($this->teacher($request), $schedule))]);
    }

    public function update(Request $request, TeacherAssignmentSchedule $schedule, TeacherAssignmentScheduleService $schedules): JsonResponse
    {
        $data = $request->validate([
            'repeat' => ['nullable', Rule::in(['daily', 'weekly'])],
            'repeat_weekdays' => ['nullable', 'array'],
            'repeat_weekdays.*' => ['integer', 'between:1,7'],
            'repeat_ends_on' => ['nullable', 'date'],
        ]);

        return $this->json([
            'schedule' => $schedules->present($schedules->updateFuture($this->teacher($request), $schedule, $data)),
        ]);
    }

    private function teacher(Request $request): User
    {
        TeacherFeatures::abortUnlessEnabled();
        $user = $request->user();
        abort_unless($user instanceof User && $user->isTeacher(), 403);

        return $user;
    }

    private function json(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
    }
}
