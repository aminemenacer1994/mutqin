<?php

namespace App\Http\Controllers\Api\Widgets\V1;

use App\Http\Controllers\Controller;
use App\Services\Widgets\WidgetPreferencesService;
use App\Services\Widgets\WidgetSnapshotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WidgetSnapshotController extends Controller
{
    public function show(Request $request, WidgetSnapshotService $snapshots, WidgetPreferencesService $preferences): JsonResponse
    {
        $only = null;
        $raw = trim((string) $request->query('widgets', ''));
        if ($raw !== '') {
            $only = array_values(array_filter(array_map('trim', explode(',', $raw))));
        }

        $groupRaw = $request->query('learning_group_id');
        $learningGroupId = is_numeric($groupRaw) ? max(0, (int) $groupRaw) : null;
        if ($learningGroupId === 0) {
            $learningGroupId = null;
        }
        if ($learningGroupId === null) {
            $learningGroupId = $preferences->preferredLearningGroupId($request->user());
        }

        $studentRaw = $request->query('student_id');
        $studentId = is_numeric($studentRaw) ? max(0, (int) $studentRaw) : null;
        if ($studentId === 0) {
            $studentId = null;
        }

        $payload = $snapshots->build($request->user(), $only, $learningGroupId, $studentId);

        return response()
            ->json($payload)
            ->header('Cache-Control', 'private, max-age='.(int) config('widgets.cache_ttl_seconds', 120))
            ->header('Vary', 'Authorization');
    }
}